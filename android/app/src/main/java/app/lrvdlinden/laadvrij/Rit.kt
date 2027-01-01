package app.lrvdlinden.laadvrij

import android.annotation.SuppressLint
import android.content.Context
import android.content.Intent
import android.location.Location
import android.location.LocationManager
import android.media.AudioAttributes
import android.media.AudioFocusRequest
import android.media.AudioManager
import android.media.audiofx.LoudnessEnhancer
import android.os.Bundle
import android.speech.tts.TextToSpeech
import android.speech.tts.UtteranceProgressListener
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.core.content.ContextCompat
import androidx.core.location.LocationListenerCompat
import androidx.core.location.LocationManagerCompat
import androidx.core.location.LocationRequestCompat
import kotlinx.coroutines.*
import java.util.Locale

/** Haal je het met je accu, en zo nee: waar laad je bij. */
sealed interface Bereik { data object Rekent : Bereik; data class Haalt(val over: Double) : Bereik; data class Stops(val plan: Reisplan) : Bereik; data object Niet : Bereik; data object GeenGegevens : Bereik }
data class Voorstel(val soort: Int, val kop: String, val tekst: String, val ja: String, val nee: String, val route: NaviRoute? = null, val paal: Paal? = null, val via: List<Via>? = null, val tot: Long = 0) {
    companion object { const val SNELLER = 0; const val VOL = 1; const val LADEN = 2 }
}
enum class Fase { UIT, ZOEKEN, KIEZEN, RIJDEN, ER, FOUT, MEERIJDEN }
/** "Is dit er nog?", acht seconden in beeld. */
data class Bevestig(val vraag: Vraag, val tot: Long)
data class Aankomst(val seconden: Int, val meters: Double) { val gemiddeld get() = if (seconden < 30) 0 else Math.round(meters / seconden * 3.6).toInt() }

/** Eén rit, van route kiezen tot aankomst, of meerijden zonder route. Telefoon en Android Auto kijken naar hetzelfde object. */
class Rit(private val c: Context, private val staat: Staat, private val scope: CoroutineScope) {
    var fase by mutableStateOf(Fase.UIT); private set
    var fout by mutableStateOf(""); private set
    var doel by mutableStateOf<Plek?>(null); private set
    var paal by mutableStateOf<Paal?>(null); private set
    var modus by mutableStateOf("auto"); private set
    var routes by mutableStateOf<List<NaviRoute>>(emptyList()); private set
    var verkeerIn by mutableStateOf<List<String>>(emptyList()); private set
    var keuze by mutableStateOf(0); private set
    var v by mutableStateOf<Voortgang?>(null); private set
    /** Rijden zonder route. */
    var mee by mutableStateOf<Mee?>(null); private set
    /** Telt op bij elke gps-plek (tik) en bij elke nieuwe lijn of nieuw verkeer (lijn), zodat schermen weten wat ze moeten bijwerken. */
    var tik by mutableStateOf(0); private set
    var lijn by mutableStateOf(0); private set
    var zoekt by mutableStateOf(false); private set
    var voorstel by mutableStateOf<Voorstel?>(null); private set
    var overzicht by mutableStateOf(false)
    val bereik = mutableStateMapOf<Int, Bereik>()
    var accu by mutableStateOf(staat.opslag.getal("accu", 80).toInt()); private set
    /** Alle punten die nog komen, in volgorde: tussenstops en laadstops door elkaar. Bij het kiezen alleen tussenstops. */
    var via by mutableStateOf<List<Via>>(emptyList()); private set
    val stops get() = via.mapNotNull { it.laad }
    val tussen get() = via.filter { it.laad == null }
    var bijStop by mutableStateOf<Laadstop?>(null); private set
    var accuNu by mutableStateOf<Double?>(null); private set
    var vertrek by mutableStateOf<Vertrek?>(null); private set
    var gepauzeerd by mutableStateOf(false); private set
    var bevestig by mutableStateOf<Bevestig?>(null); private set
    /** Korte mededeling, zoals "Dank je, gemeld". */
    var bericht by mutableStateOf<String?>(null); private set
    var aankomstVan by mutableStateOf<Aankomst?>(null); private set
    /** Waar je lopend heen wilt nadat je de auto hebt weggezet. */
    var loopDoel by mutableStateOf<Plek?>(null); private set
    var garages by mutableStateOf<List<Garage>?>(null); private set

    val navi = staat.navi; private val k get() = navi.keuzes
    val stil get() = k.stil
    val omrijden get() = k.omrijden
    private var vermijdOok: Set<String> = emptySet()
    private var fix: Location? = null; val hier: Punt? get() = fix?.let { Punt(it.latitude, it.longitude) }
    private var haal: Job? = null; private var klok: Job? = null; private var planTaak: Job? = null; private var berichtTaak: Job? = null; private var vraagTaak: Job? = null; private var garageTaak: Job? = null
    private var laatsteZoek = 0L; private var laatsteVerkeer = 0L; private var laatsteAnders = 0L; private var laatstePaal = 0L; private var laatsteAccu = 0L; private var laatsteBewaar = 0L; private var laatsteRond = 0L; private var rondBij: Punt? = null
    /** De bewaarde rit die we weer oppakken: blijft staan tot de route er is. */
    private var verderMet: BewaardeRit? = null
    private var moet = false; private var inRoute = 0; private var begonnen = 0L; private var pauzeVan = 0L; private var gereden = 0.0
    private val gezegd = HashSet<String>(); private val gemeld = HashSet<String>(); private val eigen = HashSet<String>(); private val meting = TrajectMeting()
    private val laders = HashMap<String, List<Snellader>>(); private var langs: List<Snellader> = emptyList()
    private val stem = Stem(c)
    private val gps = LocationListenerCompat { verwerk(it) }

    val bezig get() = fase != Fase.UIT
    /** Rijdt of rijdt mee: dan volgt de kaart en kan er gemeld worden. */
    val onderweg get() = (fase == Fase.RIJDEN || fase == Fase.MEERIJDEN) && !gepauzeerd
    val laadSeconden get() = stops.sumOf { (it.minuten * 60).toInt() + 300 }
    val restSeconden get() = (v?.restSeconden ?: 0) + laadSeconden
    val aankomst get() = System.currentTimeMillis() + restSeconden * 1000L

    // ---- beginnen en stoppen

    fun begin(p: Plek, tussen: List<Via> = emptyList(), modus: String = "auto", vermijd: Set<String> = emptySet(), vertrek: Vertrek? = null) {
        stop(); doel = p; paal = staat.status[p.id]; via = tussen.filter { it.laad == null }.take(MAX_STOPS); this.modus = modus; vermijdOok = vermijd; this.vertrek = vertrek; fase = Fase.ZOEKEN
        if (p.id == "adres") navi.bezocht(p)
        haal = scope.launch { zoekRoutes() }
    }
    fun opnieuw() { verderMet?.let { verder(it); return }; val d = doel; if (d == null) meerijden() else begin(d, via, modus, vermijdOok, vertrek) }
    private fun mislukt(t: String) { fout = t; fase = Fase.FOUT }
    /** Wacht op een verse plek; null (en een uitleg in beeld) als die niet komt. */
    private suspend fun plek(): Location? {
        if (!staat.magLocatie()) { mislukt("Laadvrij heeft je locatie nodig om te navigeren. Geef toestemming en probeer het opnieuw."); return null }
        volgGps(); for (i in 0 until 40) { if (fix?.let { System.currentTimeMillis() - it.time < 20_000 && it.accuracy < 150 } == true) break; delay(300) }
        return fix ?: run { mislukt("We kunnen je locatie niet vinden. Probeer het buiten nog eens."); null }
    }
    private suspend fun zoekRoutes() {
        val h = plek() ?: return
        runCatching { vraag(h, via) }.onSuccess { a -> routes = a.routes.take(3); verkeerIn = a.verkeerIn; fase = Fase.KIEZEN; kies(0); plan() }
            .onFailure { if (it is CancellationException) throw it; mislukt((it as? ServerFout)?.tekst ?: "Er is nu geen route te vinden. Controleer je internet en probeer het opnieuw.") }
    }
    /** Andere tussenstops, modus of voorkeuren: de routes opnieuw ophalen terwijl het keuzescherm blijft staan. */
    fun herkies() { if (fase != Fase.KIEZEN) return; haal?.cancel(); planTaak?.cancel(); zoekt = true; haal = scope.launch { val ik = coroutineContext[Job]; try { zoekRoutes() } finally { if (haal === ik) zoekt = false } } }
    fun zetModus(m: String) { if (m == modus) return; modus = m; if (m != "auto") bereik.clear(); herkies() }
    fun zetVertrek(x: Vertrek?) { vertrek = x }
    fun kies(i: Int) { val r = routes.getOrNull(i) ?: return; keuze = i; neem(r) }
    fun start() {
        if (fase != Fase.KIEZEN || zoekt) return
        accuNu = if (modus != "auto" || staat.opslag.stand.value.auto == null) null else accu.toDouble(); begonnen = System.currentTimeMillis(); gereden = 0.0
        val p = (bereik[keuze] as? Bereik.Stops)?.plan; val h = fix; val g = v
        if (p != null && h != null && g != null) {
            fase = Fase.ZOEKEN
            haal = scope.launch {
                val n = Stops.samen(tussen, p.stops, g.spoor); val a = runCatching { vraag(h, n) }.getOrElse { if (it is CancellationException) throw it; fase = Fase.KIEZEN; return@launch }
                via = n; langs = p.langs.map { it.lader }; verkeerIn = a.verkeerIn; neem(a.routes.first()); vertrek()
            }
        } else vertrek()
    }
    private fun vertrek() {
        verderMet = null
        fase = Fase.RIJDEN; overzicht = false; laatsteVerkeer = nuSec(); laatsteAnders = nuSec(); if (navi.gepland?.doel == doel) Herinnering.wis(c)
        dienst(); v?.let { zeg("${if (modus == "auto") "Rijd" else if (modus == "fiets") "Fiets" else "Loop"} ${NaviTekst.gesproken(it.route.stappen.first().m.toDouble())} door. ${it.huidig.zin}.") }
        bewaar(); tikker()
    }
    private fun dienst() { runCatching { ContextCompat.startForegroundService(c, Intent(c, RitService::class.java)) } }
    private fun tikker() { klok?.cancel(); klok = scope.launch { while (isActive) { delay(5000)
        if (gepauzeerd) { if (System.currentTimeMillis() - pauzeVan > 6 * 3600_000L) stop() } else if (fase == Fase.RIJDEN) bewaak() else if (fase == Fase.MEERIJDEN) haalRond() } } }
    /** Verder met een rit die nog liep toen de app werd afgesloten. */
    fun verder(b: BewaardeRit) {
        stop(); verderMet = b; doel = b.doel; paal = staat.status[b.doel.id]; via = b.via; modus = b.modus; accuNu = b.accu; loopDoel = null; fase = Fase.ZOEKEN
        haal = scope.launch {
            val h = plek() ?: return@launch
            runCatching { vraag(h, via) }.onSuccess { a -> routes = a.routes; verkeerIn = a.verkeerIn; begonnen = System.currentTimeMillis() - (b.at - b.begonnen); gereden = b.gereden; neem(a.routes.first()); vertrek() }
                .onFailure { if (it is CancellationException) throw it; mislukt((it as? ServerFout)?.tekst ?: "Er is nu geen route te vinden. Controleer je internet en probeer het opnieuw.") }
        }
    }
    fun stop() {
        haal?.cancel(); klok?.cancel(); planTaak?.cancel(); vraagTaak?.cancel(); garageTaak?.cancel(); stem.stop(); stopGps()
        c.stopService(Intent(c, RitService::class.java)); if (fase != Fase.UIT && verderMet == null) navi.bewaarRit(null); verderMet = null
        fase = Fase.UIT; routes = emptyList(); v = null; mee = null; voorstel = null; zoekt = false; paal = null; doel = null; via = emptyList(); modus = "auto"; vermijdOok = emptySet(); vertrek = null; bijStop = null; accuNu = null; gepauzeerd = false; bevestig = null; aankomstVan = null; loopDoel = null; garages = null
        bereik.clear(); laders.clear(); langs = emptyList(); gezegd.clear(); gemeld.clear(); meting.weg(); overzicht = false; moet = false; inRoute = 0; laatstePaal = 0; laatsteAccu = 0; laatsteRond = 0; rondBij = null; lijn++
    }
    private fun neem(r: NaviRoute) { v = Voortgang(r, gezegd, meting, modus) { k }; inRoute = viaStappen(r).size; lijn++; fix?.let(::verwerk) }
    /** Voor "Verder met je rit?" als Android de app onderweg afsluit. */
    private fun bewaar() { val d = doel ?: return; if (fase != Fase.RIJDEN) return; laatsteBewaar = nuSec(); navi.bewaarRit(BewaardeRit(d, via, modus, accuNu, begonnen, gereden, System.currentTimeMillis())) }

    // ---- pauzeren

    fun pauzeer() { if (fase != Fase.RIJDEN || gepauzeerd) return; gepauzeerd = true; pauzeVan = System.currentTimeMillis(); stem.stop(); stopGps(); voorstel = null; bevestig = null; meting.weg(); bewaar(); tik++ }
    fun hervat() { if (!gepauzeerd) return; gepauzeerd = false; begonnen += System.currentTimeMillis() - pauzeVan; laatsteVerkeer = 0; volgGps(); v?.let { zeg("We gaan verder. Over ${NaviTekst.gesproken(it.totStap)}, ${NaviTekst.straks(it.huidig) ?: it.huidig.zin.klein()}.") }; bewaar(); tik++ }

    // ---- tussenstops

    /** Nieuwe volgorde of andere tussenstops. Onderweg blijven de laadstops erbij, op de plek met de kleinste omweg. */
    fun zetTussen(l: List<Via>) {
        val n = l.filter { it.laad == null }.take(MAX_STOPS); if (n == tussen) return
        if (fase == Fase.KIEZEN) { via = n; herkies() } else if (fase == Fase.RIJDEN) { val h = hier; val d = doel ?: return; via = if (h == null) n + via.filter { it.laad != null } else via.filter { it.laad != null }.fold(n) { u, s -> Stops.voegIn(u, s, h, Punt(d.lat, d.lon)) }; bewaar(); herbereken(true) }
    }
    /** Voegt een stop toe op de plek met de kleinste omweg. Zonder rit wordt het de bestemming. */
    fun voegToe(p: Plek) { val h = hier; val d = doel
        if (d == null || fase != Fase.KIEZEN && fase != Fase.RIJDEN) { begin(p); return }
        if (tussen.size >= MAX_STOPS) { zegBericht("Je kunt hooguit $MAX_STOPS stops toevoegen."); return }
        via = if (h == null) via + p.via() else Stops.plaats(via, p.via(), v?.spoor, v?.op ?: 0.0, h, Punt(d.lat, d.lon)); zegBericht("${p.naam} is toegevoegd."); if (fase == Fase.KIEZEN) herkies() else { bewaar(); herbereken(true) } }
    fun slaOver() { if (fase != Fase.RIJDEN || via.isEmpty()) return; val s = via.first(); via = via.drop(1); if (bijStop == s.laad) bijStop = null; bewaar(); zegBericht("${s.naam} overgeslagen."); herbereken(true) }
    private fun viaStappen(r: NaviRoute) = r.stappen.indices.filter { r.stappen[it].soort == "stop" || r.stappen[it].soort == "laadstop" }
    /** Meters op de route van de eerstvolgende stop; stops die je al had staan ook nog in de route. */
    private fun viaOp(g: Voortgang): Double? = viaStappen(g.route).let { l -> if (inRoute == 0) null else l.getOrNull(l.size - inRoute) }?.let { g.spoor.stapOp[it] }
    /** Meer dan tien stops past niet in één vraag; de rest halen we op zodra de eerste tien op zijn. */
    private fun gehad(s: Via) { via = via - s; if (inRoute > 0) inRoute--; lijn++; bewaar(); if (inRoute == 0 && via.isNotEmpty()) herbereken(true) }
    /** Nieuwe instellingen: de route opnieuw als de voorkeuren ervoor anders zijn. */
    fun zet(n: NaviKeuzes) { val o = k; navi.zet(n); if (n.stil) stem.stop(); lijn++; tik++
        if (o.vermijd != n.vermijd || o.rustig != n.rustig || o.flits != n.flits || (o.borden == "uit") != (n.borden == "uit")) { if (fase == Fase.KIEZEN) herkies() else if (fase == Fase.RIJDEN) herbereken(true) else laatsteRond = 0 } }
    /** Koffie, toilet, eten of een snellader langs wat er nog van de route over is. */
    suspend fun zoekLangs(soort: String): List<LangsPlek> { val g = v ?: return emptyList(); return Net.langs(uitgedund(g.spoor.stuk(g.op, g.spoor.lengte)), soort).sortedBy { it.op } }

    // ---- server

    private suspend fun vraag(h: Location, via: List<Via>) = Net.navi(Punt(h.latitude, h.longitude), doel!!.let { Punt(it.lat, it.lon) }, if (h.hasBearing() && h.speed > 3) h.bearing.toInt() else null, via, modus, k, vermijdOok, navi.nummer)
    private suspend fun bewaak() {
        val g = v ?: return
        voorstel?.let { if (it.tot in 1..System.currentTimeMillis()) neemVoorstel() }
        if (nuSec() - laatsteBewaar > 30) bewaar()
        if (moet && !zoekt && nuSec() - laatsteZoek > 10) herbereken()
        if (modus != "auto") return
        if (nuSec() - laatsteVerkeer > 120) {
            laatsteVerkeer = nuSec(); val van = g.op
            val n = runCatching { Net.naviVerkeer(g.spoor.stuk(van, minOf(g.spoor.lengte, van + 150_000)), g.route.wegen, g.route.landen, van.toInt(), k.flits, k.borden != "uit", navi.nummer) }.getOrElse { if (it is CancellationException) throw it; null }
            if (n != null && v === g && fase == Fase.RIJDEN) { verkeerIn = n.verkeerIn; g.verkeer(n); lijn++; tik++
                if (g.route.vertraging >= 240 || n.verkeer.any { it.soort == "dicht" }) zoekSneller(g) }
        }
        if (nuSec() - laatsteAccu > 120) { laatsteAccu = nuSec(); bewaakAccu(g) }
        if (nuSec() - laatstePaal > 60) { laatstePaal = nuSec(); val s = stops.firstOrNull(); if (s != null) { if (s.lader.vrij >= 0) controleerStop(s) } else paal?.let { controleerPaal(it) } }
    }
    private suspend fun zoekSneller(g: Voortgang) {
        val h = fix ?: return; if (voorstel != null || nuSec() - laatsteAnders < 180) return
        laatsteAnders = nuSec(); val met = via; val b = runCatching { vraag(h, via) }.getOrNull()?.routes?.firstOrNull() ?: return
        val winst = g.restSeconden - b.totaal; if (v !== g || via != met || fase != Fase.RIJDEN || gepauzeerd || winst < 180) return
        val min = Math.round(winst / 60.0)
        voorstel = Voorstel(Voorstel.SNELLER, "$min minuten sneller", (if (b.via.isEmpty()) "" else "Via ${b.via}. ") + if (omrijden) "We rijden zo om, tenzij je blijft." else "Wil je omrijden?", "Rijd om", "Blijf op deze route", route = b, tot = if (omrijden) System.currentTimeMillis() + 20_000 else 0)
        zeg("Er is een snellere route. Die scheelt $min minuten.")
    }
    private suspend fun controleerPaal(p: Paal) {
        val nu = runCatching { Net.rond(p.lat, p.lon, 60.0).firstOrNull { it.id == p.id } }.getOrNull() ?: return; paal = nu; staat.status[nu.id] = nu
        if (nu.isVrij || nu.totaal == 0 || voorstel != null || !gemeld.add(nu.id)) return
        val a = runCatching { Net.rond(nu.lat, nu.lon, 1500.0) }.getOrNull()?.firstOrNull { it.isVrij && it.id != nu.id && staat.filter.past(it) && (nu.maxKw < 50 || it.maxKw >= 50) }
        if (fase != Fase.RIJDEN) return
        if (a == null) { zeg("Je laadpaal is nu vol."); return }
        voorstel = Voorstel(Voorstel.VOL, "${nu.naam} is nu vol", "${a.naam} heeft ${a.vrij} van ${a.totaal} plekken vrij, ${NaviTekst.afstand(meters(nu.lat, nu.lon, a.lat, a.lon))} verderop.", "Rijd erheen", "Blijf bij ${nu.naam}", paal = a)
        zeg("Je laadpaal is nu vol. In de buurt is nog plek bij ${a.naam}.")
    }
    fun neemVoorstel() {
        val x = voorstel ?: return; voorstel = null
        x.via?.let { via = it; bewaar(); laatstePaal = nuSec(); herbereken(true); return }
        x.route?.let { neem(it); v?.let { g -> zeg("Nieuwe route. Over ${NaviTekst.gesproken(g.totStap)}, ${NaviTekst.straks(g.huidig) ?: g.huidig.zin.klein()}.") } }
        x.paal?.let { doel = it.plek(); paal = it; laatstePaal = nuSec(); bewaar(); herbereken(true) }
    }
    fun wijsAf() { if (voorstel?.soort == Voorstel.SNELLER) laatsteAnders = nuSec() + 600; voorstel = null }
    /** Zelf: de gebruiker veranderde iets. Dan telt de lopende vraag niet meer, en proberen we het opnieuw als er geen verbinding is. */
    private fun herbereken(zelf: Boolean = false) {
        if (zelf && voorstel?.paal == null) voorstel = null      // dat voorstel kent de nieuwe stops of voorkeuren niet en zou ze terugdraaien
        val h = fix ?: return; if (zoekt && !zelf) return; if (zelf) { haal?.cancel(); moet = true }; if (gepauzeerd) return; zoekt = true; laatsteZoek = nuSec()
        haal = scope.launch { val ik = coroutineContext[Job]
            try { val a = vraag(h, via); if (fase == Fase.RIJDEN) { moet = false; verkeerIn = a.verkeerIn; neem(a.routes.first()); laatsteVerkeer = nuSec(); v?.let { zeg("Over ${NaviTekst.gesproken(it.totStap)}, ${NaviTekst.straks(it.huidig) ?: it.huidig.zin.klein()}.") } } }
            catch (e: CancellationException) { throw e } catch (e: Exception) { if (zelf) zegBericht((e as? ServerFout)?.tekst ?: "Een nieuwe route lukt nu niet. We proberen het zo opnieuw.") } finally { if (haal === ik) zoekt = false }
        }
    }

    // ---- accu en laadstops

    fun zetAccu(p: Int) { if (p == accu) return; accu = p; staat.opslag.zet("accu", p.toLong()); if (fase == Fase.KIEZEN) plan() }
    private fun reisvraag(start: Double): ReisVraag? { val a = staat.opslag.stand.value.auto?.takeIf { it.kWh > 0 } ?: return null; val r = staat.reis; return ReisVraag(a, start, r.aankomst.toDouble(), r.minKW, r.kou, r.aanbieders) }
    val kmBereik: Int? get() = reisvraag(accu.toDouble())?.let { (accu * it.kmPerProcent / 5).toInt() * 5 }
    fun plan() {
        planTaak?.cancel(); bereik.clear(); if (modus != "auto") return; val q = reisvraag(accu.toDouble()) ?: return
        routes.forEachIndexed { i, r -> val over = q.start - r.m / 1000.0 / q.kmPerProcent; bereik[i] = if (over >= q.aankomst) Bereik.Haalt(over) else Bereik.Rekent }
        planTaak = scope.launch { delay(250); routes.forEachIndexed { i, r -> if (bereik[i] == Bereik.Rekent) { bereik[i] = reken(r.lijn, ontcijfer(r.lijn), r.m / 1000.0, r.totaal / 60.0, q); lijn++ } } }
    }
    private suspend fun reken(sleutel: String, punten: List<Punt>, km: Double, minuten: Double, q: ReisVraag): Bereik {
        val dun = uitgedund(punten)
        val l = laders[sleutel] ?: runCatching { Net.naviLaders(dun, q.auto.stekker) }.getOrElse { if (it is CancellationException) throw it; return Bereik.GeenGegevens }.also { laders[sleutel] = it }
        // liever een tragere lader dan stilstaan
        val p = withContext(Dispatchers.Default) { Planner.plan(dun, km, minuten, l, q) ?: Planner.plan(dun, km, minuten, l, q.copy(minKW = 50, aanbieders = emptySet())) } ?: return Bereik.Niet
        return if (p.stops.isEmpty()) Bereik.Haalt(p.over) else Bereik.Stops(p)
    }
    /** Percentage bij aankomst op de volgende laadstop of de bestemming. */
    val accuStraks: Double? get() { val a = accuNu ?: return null; val g = v ?: return null; val q = reisvraag(a) ?: return null
        val s = (g.stap until g.route.stappen.size).firstOrNull { g.route.stappen[it].soort == "laadstop" }?.let { g.spoor.stapOp[it] } ?: g.spoor.lengte
        return a - maxOf(0.0, s - g.op) / 1000 / q.kmPerProcent }
    private suspend fun bewaakAccu(g: Voortgang) {
        if (voorstel != null || bijStop != null || stops.isNotEmpty()) return
        val a = accuNu ?: return; val n = accuStraks ?: return; if (n >= 7 || !gezegd.add("accu$lijn")) return
        val rest = g.spoor.stuk(g.op, g.spoor.lengte); val p = (reken("rest$lijn", rest, g.restMeters / 1000, g.restSeconden / 60.0, reisvraag(a) ?: return) as? Bereik.Stops)?.plan ?: return
        if (fase != Fase.RIJDEN || voorstel != null) return
        val e = p.stops.first(); langs = p.langs.map { it.lader }
        voorstel = Voorstel(Voorstel.LADEN, "Laadstop nodig", "Met je accu haal je de bestemming niet. Laad ${Math.ceil(e.minuten).toInt()} minuten bij ${e.lader.naam}.", "Rijd erlangs", "Niet nodig", via = Stops.samen(tussen, p.stops, Spoor(rest)))
        zeg("Je accu is niet genoeg voor deze rit. Er is een snellader bij ${e.lader.naam}.")
    }
    private suspend fun controleerStop(s: Laadstop) {
        suspend fun stand(x: Snellader) = runCatching { Net.rond(x.lat, x.lon, 60.0).firstOrNull { it.id == x.id } }.getOrNull()
        val nu = stand(s.lader) ?: return; val auto = staat.opslag.stand.value.auto ?: return
        if (nu.isVrij || nu.totaal == 0 || voorstel != null || !gemeld.add(s.lader.id)) return
        val l = langs.filter { it.id != s.lader.id && it.vrij != 0 && it.kW(auto.stekker) * 2 >= s.lader.kW(auto.stekker) }.map { it to meters(it.lat, it.lon, s.lader.lat, s.lader.lon) }.filter { it.second < 20_000 }.sortedBy { it.second }.take(4)
        for ((x, _) in l) {
            if (x.vrij >= 0 && stand(x)?.isVrij == false) continue
            if (fase != Fase.RIJDEN || voorstel != null) return
            val n = s.copy(lader = x, minuten = auto.laadtijd(s.van, s.tot, x.kW(auto.stekker).toDouble()))
            voorstel = Voorstel(Voorstel.LADEN, "${s.lader.naam} is nu vol", "Laad bij ${x.naam}, ${x.aanbieder}, ${x.kW(auto.stekker)} kW.", "Rijd erheen", "Blijf bij ${s.lader.naam}", via = via.map { if (it.laad == s) n.via() else it })
            zeg("Je laadstop is nu vol. We hebben een andere gevonden: ${x.naam}."); return
        }
    }

    // ---- volgen

    @SuppressLint("MissingPermission") private fun volgGps() {
        if (!staat.magLocatie()) return; val m = c.getSystemService(LocationManager::class.java); val b = m.getProviders(true)
        val vraag = LocationRequestCompat.Builder(1000).setQuality(LocationRequestCompat.QUALITY_HIGH_ACCURACY).setMinUpdateIntervalMillis(500).build()
        val bron = listOf("fused", LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER).firstOrNull { it in b } ?: return
        runCatching { LocationManagerCompat.requestLocationUpdates(m, bron, vraag, ContextCompat.getMainExecutor(c), gps) }
        fix = b.mapNotNull { runCatching { m.getLastKnownLocation(it) }.getOrNull() }.maxByOrNull { it.time }?.takeIf { System.currentTimeMillis() - it.time < 20_000 }
    }
    private fun naarAuto() = doel?.id == "auto"
    private fun stopGps() { runCatching { LocationManagerCompat.removeUpdates(c.getSystemService(LocationManager::class.java), gps) } }
    internal fun verwerk(p: Location) {
        if (p.hasAccuracy() && p.accuracy > 200) return
        fix = p; val snel = if (p.hasSpeed()) p.speed.toDouble() else 0.0; val nu = if (p.time > 0) p.time else System.currentTimeMillis()
        if (gepauzeerd) return
        mee?.let { paaltje(Punt(p.latitude, p.longitude), if (snel > 3) it.koers else null, null); it.gps(p.latitude, p.longitude, snel, if (p.hasBearing()) p.bearing.toDouble() else null, nu); tik++; spreek(emptyList(), it.waarschuwen); it.waarschuwen.clear(); vraagNog(it.voorbij); if (rondBij?.let { b -> meters(b.lat, b.lon, p.latitude, p.longitude) > 4000 } == true) haalRond(); return }
        val g = v ?: return; if (fase != Fase.RIJDEN && fase != Fase.KIEZEN) return
        val rijdt = fase == Fase.RIJDEN
        val d = g.gps(p.latitude, p.longitude, snel, if (p.hasBearing()) p.bearing.toDouble() else null, if (p.hasAccuracy()) p.accuracy.toDouble() else 20.0, rijdt && bijStop == null, nu); tik++
        g.plek?.let { paaltje(it, g.koers, g.route.stappen.getOrNull(g.stap - 1)?.weg?.ifEmpty { null }) }
        if (!rijdt) return; gereden += d
        accuNu?.let { a -> reisvraag(a)?.let { accuNu = maxOf(0.0, a - d / 1000 / it.kmPerProcent) } }
        stops.firstOrNull()?.let { s -> if (meters(p.latitude, p.longitude, s.lader.lat, s.lader.lon) < 90 && snel < 4) {
            bijStop = s; gehad(via.first { it.laad == s }); accuNu = maxOf(accuNu ?: s.van, s.tot); g.zeggen.clear(); g.waarschuwen.clear()
            zeg("Je bent bij de laadstop. Laad tot ${Math.ceil(s.tot).toInt()} procent. Dat duurt ongeveer ${Math.ceil(s.minuten).toInt()} minuten.") } }
        bijStop?.let { if (meters(p.latitude, p.longitude, it.lader.lat, it.lader.lon) > 250) bijStop = null else return }
        via.firstOrNull()?.takeIf { it.laad == null }?.let { s -> val o = viaOp(g)
            if (meters(p.latitude, p.longitude, s.lat, s.lon) < (if (modus == "auto") 90 else 40) && snel < 4 || o != null && g.op > o + 100) { val er = o == null || g.op <= o + 100; gehad(s); if (er) zeg("Je bent bij je tussenstop, ${s.naam}.") } }
        // een laadstop waar je ruim een kilometer voorbij bent wilde je niet: anders stuurt een nieuwe route je terug
        via.firstOrNull()?.takeIf { it.laad != null }?.let { s -> val o = viaOp(g); if (o != null && g.op > o + 1000) { gehad(s); zegBericht("${s.naam} overgeslagen.") } }
        if (g.er) { fase = Fase.ER; klok?.cancel(); vraagTaak?.cancel(); bevestig = null; voorstel = null; navi.bewaarRit(null); aankomstVan = Aankomst(((System.currentTimeMillis() - begonnen) / 1000).toInt(), gereden); if (modus == "auto") haalGarages()
            if (naarAuto()) { navi.parkeer(null); zeg("Je bent bij je auto.") } else zeg(if (paal == null) "Je bent er." else "Je bent er. De laadpaal is vlakbij."); c.stopService(Intent(c, RitService::class.java)); return }
        spreek(g.zeggen, g.waarschuwen); g.zeggen.clear(); g.waarschuwen.clear(); vraagNog(g.voorbij)
        if (g.ernaast >= 4 && nuSec() - laatsteZoek > 10) herbereken()
    }
    /** De hectometerpaal waar je nu langs rijdt. */
    var hecto by mutableStateOf<HectoPaal?>(null); private set
    /** "Waar ben ik?" staat open. */
    var waar by mutableStateOf(false)
    private var hectoBij: Punt? = null
    private fun paaltje(p: Punt, koers: Double?, weg: String?) { if (modus != "auto" && mee == null) { hecto = null; return }
        if (!Palen.klaar) { Palen.laad(c); return }; if (hectoBij?.let { meters(it.lat, it.lon, p.lat, p.lon) < 20 } == true) return; hectoBij = p; hecto = Palen.bij(p, koers, weg = weg) }
    /** Alleen na een tik van de gebruiker, dus ook als de aanwijzingen uit staan. */
    fun zegNu(t: String) = stem.zeg(t, k.volume)
    fun wisselStem() { navi.zet(k.copy(stil = !k.stil)); if (stil) stem.stop() }
    private fun zeg(t: String, letOp: Boolean = false) { if (!stil && !gepauzeerd && (letOp || !k.alleenLetOp)) stem.zeg(t, k.volume) }
    /** Alles van dit moment in één keer: een tweede zin zou de eerste afkappen. */
    private fun spreek(zeggen: List<String>, letOp: List<String>) { val l = (if (k.alleenLetOp) emptyList() else zeggen) + letOp; if (l.isNotEmpty()) zeg(l.joinToString(" "), true) }
    fun proefStem() = stem.zeg("Over 300 meter, sla rechtsaf.", k.volume)

    // ---- meerijden

    fun meerijden() {
        stop(); fase = Fase.ZOEKEN
        haal = scope.launch { plek() ?: return@launch; mee = Mee(meting) { k }; fase = Fase.MEERIJDEN; lijn++; dienst(); fix?.let(::verwerk); haalRond(); tikker() }
    }
    private fun haalRond() { val h = fix ?: return; val m = mee ?: return; val ver = rondBij?.let { meters(it.lat, it.lon, h.latitude, h.longitude) > 4000 } ?: true
        if (!ver && nuSec() - laatsteRond < 60 || nuSec() - laatsteRond < 5) return; laatsteRond = nuSec(); rondBij = Punt(h.latitude, h.longitude)
        scope.launch { runCatching { Net.rond(Punt(h.latitude, h.longitude), if (h.hasBearing()) h.bearing.toInt() else null, k.flits, k.borden != "uit", navi.nummer) }.onSuccess { if (mee === m) { m.nieuw(it); lijn++; tik++ } }.onFailure { if (mee === m) { m.mislukt(); tik++ } } } }

    // ---- melden en bevestigen

    /** Meldt iets op de plek waar je nu bent. Alleen na een tik van de gebruiker. */
    fun meld(soort: String) { if (MELDINGEN.none { it.first == soort }) return
        scope.launch {
            val los = !bezig; if (los) volgGps(); var n = 0; fun vers() = fix?.takeIf { System.currentTimeMillis() - it.time < 30_000 }
            while (vers() == null && n++ < 25) delay(200); val h = vers(); if (los && !bezig) stopGps()
            if (h == null) { zegBericht("We weten niet waar je bent. Zet je locatie aan."); return@launch }
            runCatching { Net.melding(soort, Punt(h.latitude, h.longitude), if (h.hasBearing() && h.speed > 3) h.bearing.toInt() else null, navi.nummer) }
                .onSuccess { eigen += it; listOf("v", "f", "b").forEach { x -> gezegd += x + it }; zegBericht("Dank je, gemeld"); laatsteVerkeer = minOf(laatsteVerkeer, nuSec() - 110); laatsteRond = minOf(laatsteRond, nuSec() - 50) }
                .onFailure { if (it is CancellationException) throw it; zegBericht((it as? ServerFout)?.tekst ?: if (it is ServerFout) "Melden lukt nu niet. Probeer het zo nog eens." else "Melden lukt niet zonder internet.") }
        }
    }
    fun zegBericht(t: String) { bericht = t; berichtTaak?.cancel(); berichtTaak = scope.launch { delay(4000); bericht = null } }
    private fun vraagNog(l: MutableList<Vraag>) { val x = l.firstOrNull { it.mid !in eigen }; l.clear(); if (x == null || bevestig != null || voorstel != null) return
        bevestig = Bevestig(x, System.currentTimeMillis() + 8000); vraagTaak?.cancel(); vraagTaak = scope.launch { delay(8000); bevestig = null } }
    fun antwoord(ja: Boolean) { val x = bevestig?.vraag ?: return; vraagTaak?.cancel(); bevestig = null; zegBericht("Dank je wel"); scope.launch { runCatching { Net.stem(x.mid, ja, navi.nummer) } } }

    // ---- parkeren en lopen

    fun haalGarages() { val d = loopDoel ?: doel ?: return; garageTaak?.cancel(); garageTaak = scope.launch { garages = runCatching { Net.garages(Punt(d.lat, d.lon)) }.getOrElse { if (it is CancellationException) throw it; emptyList() } } }
    fun naarGarage(g: Garage) { val eind = loopDoel ?: doel; val p = Plek("garage", g.naam, g.lat, g.lon)
        if (fase == Fase.RIJDEN) { doel = p; paal = null; loopDoel = eind; bewaar(); herbereken(true) } else { begin(p); loopDoel = eind } }
    fun parkeer() { val h = hier ?: v?.plek ?: return zegBericht("We weten niet waar je staat. Probeer het buiten nog eens."); navi.parkeer(Parkeerplek(h.lat, h.lon, System.currentTimeMillis())) }
    /** Meters van waar je staat naar waar je eigenlijk heen wilde. */
    val nogLopen: Double? get() { val h = hier ?: v?.plek ?: return null; val d = loopDoel ?: doel ?: return null; return meters(h.lat, h.lon, d.lat, d.lon) }
    fun loopNaarDoel() { (loopDoel ?: doel)?.let { begin(it, modus = "lopen") } }
    fun loopNaarAuto() { navi.auto?.let { begin(Plek("auto", "Je auto", it.lat, it.lon), modus = "lopen") } }

    /** Voor tests en voorbeeldbeelden: een rit zonder gps en netwerk. */
    internal fun demo(a: NaviAntwoord, d: Plek, p: Paal?, op: Double, rijden: Boolean, kmu: Double = 96.0, x: Voorstel? = null, b: Map<Int, Bereik> = emptyMap(), l: List<Via> = emptyList(), modus: String = "auto") {
        stop(); doel = d; paal = p; this.modus = modus; routes = a.routes; verkeerIn = a.verkeerIn; keuze = 0; v = Voortgang(a.routes[0], gezegd, meting, modus) { k }; bereik.putAll(b); via = l; inRoute = viaStappen(a.routes[0]).size; voorstel = x; fase = if (rijden) Fase.RIJDEN else Fase.KIEZEN; begonnen = System.currentTimeMillis() - 2_100_000
        if (rijden) { val g = v!!; var m = 0.0; var t = System.currentTimeMillis() - (op / (kmu / 3.6) * 1000).toLong(); while (m < op) { val s = minOf(200.0, op - m); m += s; t += (s / (kmu / 3.6) * 1000).toLong(); val q = g.spoor.plek(m); g.gps(q.lat, q.lon, kmu / 3.6, null, 5.0, false, t) }; gereden = op }
        tik++; lijn++
    }
    internal fun demoBord(l: List<NaviBord>) { val g = v ?: return; g.verkeer(NaviStand(emptyList(), verkeerIn, null, null, l)); g.plek?.let { hectoBij = null; paaltje(it, g.koers, "A1") }; tik++ }
    internal fun demoMee(m: Mee) { stop(); mee = m; fase = Fase.MEERIJDEN; tik++; lijn++ }
    internal fun demoVraag(x: Vraag, ms: Long = 8000) { bevestig = Bevestig(x, System.currentTimeMillis() + ms) }
    internal fun demoEr(a: Aankomst, h: Punt, g: List<Garage>?) { fase = Fase.ER; aankomstVan = a; garages = g; fix = Location("demo").apply { latitude = h.lat; longitude = h.lon } }
    internal fun demoPlek(h: Punt) { fix = Location("demo").apply { latitude = h.lat; longitude = h.lon; time = System.currentTimeMillis(); accuracy = 5f } }

    companion object {
        /** Wat je kunt melden: soort voor de server en de naam op de knop. */
        val MELDINGEN = listOf("flitser" to "Flitser", "file" to "File", "ongeval" to "Ongeval", "pech" to "Stilstaande auto", "obstakel" to "Iets op de weg", "zicht" to "Slecht zicht", "glad" to "Glad")
        val LANGS = listOf("koffie" to "Koffie", "toilet" to "Toilet", "supermarkt" to "Supermarkt", "eten" to "Eten", "snellader" to "Snellader")
    }
}

/** Leest aanwijzingen voor en zet muziek even zachter. */
private class Stem(private val c: Context) : TextToSpeech.OnInitListener {
    private var t: TextToSpeech? = null; private var klaar = false; private var straks: Pair<String, Int>? = null; private var harder: LoudnessEnhancer? = null; private var sessie = 0
    private val am = c.getSystemService(AudioManager::class.java)
    private val soort = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ASSISTANCE_NAVIGATION_GUIDANCE).setContentType(AudioAttributes.CONTENT_TYPE_SPEECH).build()
    private val focus = AudioFocusRequest.Builder(AudioManager.AUDIOFOCUS_GAIN_TRANSIENT_MAY_DUCK).setAudioAttributes(soort).build()
    /** Volume 0 is zacht, 1 normaal en 2 hard. Harder dan de telefoon zelf kan alleen met een versterker op een eigen geluidssessie. */
    fun zeg(s: String, volume: Int) { val x = t; if (x == null) { straks = s to volume; t = TextToSpeech(c, this); return }; if (!klaar) { straks = s to volume; return }; am.requestAudioFocus(focus)
        if (volume == 2 && harder == null) runCatching { sessie = am.generateAudioSessionId(); harder = LoudnessEnhancer(sessie).apply { setTargetGain(700) } }
        runCatching { harder?.enabled = volume == 2 }
        x.speak(s, TextToSpeech.QUEUE_FLUSH, Bundle().apply { putFloat(TextToSpeech.Engine.KEY_PARAM_VOLUME, if (volume == 0) .45f else 1f); if (harder != null) putInt(TextToSpeech.Engine.KEY_PARAM_SESSION_ID, sessie) }, "navi") }
    override fun onInit(st: Int) {
        val x = t ?: return; if (st != TextToSpeech.SUCCESS) return
        x.language = Locale("nl", "NL"); x.setAudioAttributes(soort); klaar = true
        x.setOnUtteranceProgressListener(object : UtteranceProgressListener() { override fun onStart(i: String?) {}; override fun onDone(i: String?) { am.abandonAudioFocusRequest(focus) }; @Deprecated("") override fun onError(i: String?) { am.abandonAudioFocusRequest(focus) } })
        straks?.let { straks = null; zeg(it.first, it.second) }
    }
    fun stop() { straks = null; t?.stop(); am.abandonAudioFocusRequest(focus) }
}

