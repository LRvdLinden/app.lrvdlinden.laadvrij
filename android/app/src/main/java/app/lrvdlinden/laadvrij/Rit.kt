package app.lrvdlinden.laadvrij

import android.annotation.SuppressLint
import android.app.Notification
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.ServiceInfo
import android.location.Location
import android.location.LocationManager
import android.media.AudioAttributes
import android.media.AudioFocusRequest
import android.media.AudioManager
import android.net.Uri
import android.os.Build
import android.speech.tts.TextToSpeech
import android.speech.tts.UtteranceProgressListener
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import androidx.core.location.LocationListenerCompat
import androidx.core.location.LocationManagerCompat
import androidx.core.location.LocationRequestCompat
import kotlinx.coroutines.*
import java.util.Locale

/** Haal je het met je accu, en zo nee: waar laad je bij. */
sealed interface Bereik { data object Rekent : Bereik; data class Haalt(val over: Double) : Bereik; data class Stops(val plan: Reisplan) : Bereik; data object Niet : Bereik; data object GeenGegevens : Bereik }
data class Voorstel(val soort: Int, val kop: String, val tekst: String, val ja: String, val nee: String, val route: NaviRoute? = null, val paal: Paal? = null, val stops: List<Laadstop>? = null, val tot: Long = 0) {
    companion object { const val SNELLER = 0; const val VOL = 1; const val LADEN = 2 }
}
enum class Fase { UIT, ZOEKEN, KIEZEN, RIJDEN, ER, FOUT }

/** Eén rit, van route kiezen tot aankomst. Telefoon en Android Auto kijken naar hetzelfde object. */
class Rit(private val c: Context, private val staat: Staat, private val scope: CoroutineScope) {
    var fase by mutableStateOf(Fase.UIT); private set
    var fout by mutableStateOf(""); private set
    var doel by mutableStateOf<Plek?>(null); private set
    var paal by mutableStateOf<Paal?>(null); private set
    var routes by mutableStateOf<List<NaviRoute>>(emptyList()); private set
    var verkeerIn by mutableStateOf<List<String>>(emptyList()); private set
    var keuze by mutableStateOf(0); private set
    var v by mutableStateOf<Voortgang?>(null); private set
    /** Telt op bij elke gps-plek (tik) en bij elke nieuwe lijn of nieuw verkeer (lijn), zodat schermen weten wat ze moeten bijwerken. */
    var tik by mutableStateOf(0); private set
    var lijn by mutableStateOf(0); private set
    var zoekt by mutableStateOf(false); private set
    var voorstel by mutableStateOf<Voorstel?>(null); private set
    var stil by mutableStateOf(staat.opslag.getal("navi.stil") == 1L); private set
    var omrijden by mutableStateOf(staat.opslag.getal("navi.omrijden", 1) == 1L); private set
    var overzicht by mutableStateOf(false)
    val bereik = mutableStateMapOf<Int, Bereik>()
    var accu by mutableStateOf(staat.opslag.getal("accu", 80).toInt()); private set
    var stops by mutableStateOf<List<Laadstop>>(emptyList()); private set
    var bijStop by mutableStateOf<Laadstop?>(null); private set
    var accuNu by mutableStateOf<Double?>(null); private set

    private var fix: Location? = null
    private var haal: Job? = null; private var klok: Job? = null; private var planTaak: Job? = null
    private var laatsteZoek = 0L; private var laatsteVerkeer = 0L; private var laatsteAnders = 0L; private var laatstePaal = 0L; private var laatsteAccu = 0L
    private val gezegd = HashSet<String>(); private val gemeld = HashSet<String>()
    private val laders = HashMap<String, List<Snellader>>(); private var langs: List<Snellader> = emptyList()
    private val stem = Stem(c)
    private val gps = LocationListenerCompat { verwerk(it) }

    val bezig get() = fase != Fase.UIT
    val laadSeconden get() = stops.sumOf { (it.minuten * 60).toInt() + 300 }
    val restSeconden get() = (v?.restSeconden ?: 0) + laadSeconden
    val aankomst get() = System.currentTimeMillis() + restSeconden * 1000L

    // ---- beginnen en stoppen

    fun begin(p: Plek) {
        stop(); doel = p; paal = staat.status[p.id]; fase = Fase.ZOEKEN; volgGps()
        if (!staat.magLocatie()) { mislukt("Laadvrij heeft je locatie nodig om te navigeren. Geef toestemming en probeer het opnieuw."); return }
        haal = scope.launch {
            for (i in 0 until 40) { if (fix?.let { System.currentTimeMillis() - it.time < 20_000 && it.accuracy < 150 } == true) break; delay(300) }
            val h = fix ?: return@launch mislukt("We kunnen je locatie niet vinden. Probeer het buiten nog eens.")
            runCatching { vraag(h, emptyList()) }.onSuccess { a -> routes = a.routes; verkeerIn = a.verkeerIn; fase = Fase.KIEZEN; kies(0); plan() }
                .onFailure { if (it is CancellationException) throw it; mislukt((it as? ServerFout)?.tekst ?: "Er is nu geen route te vinden. Controleer je internet en probeer het opnieuw.") }
        }
    }
    private fun mislukt(t: String) { fout = t; fase = Fase.FOUT }
    fun kies(i: Int) { val r = routes.getOrNull(i) ?: return; keuze = i; neem(r) }
    fun start() {
        if (fase != Fase.KIEZEN) return
        accuNu = if (staat.opslag.stand.value.auto == null) null else accu.toDouble()
        val p = (bereik[keuze] as? Bereik.Stops)?.plan; val h = fix
        if (p != null && h != null) {
            fase = Fase.ZOEKEN
            haal = scope.launch {
                val a = runCatching { vraag(h, p.stops) }.getOrElse { if (it is CancellationException) throw it; fase = Fase.KIEZEN; return@launch }
                stops = p.stops; langs = p.langs.map { it.lader }; verkeerIn = a.verkeerIn; neem(a.routes.first()); vertrek()
            }
        } else vertrek()
    }
    private fun vertrek() {
        fase = Fase.RIJDEN; overzicht = false; laatsteVerkeer = nuSec(); laatsteAnders = nuSec()
        runCatching { ContextCompat.startForegroundService(c, Intent(c, RitService::class.java)) }
        v?.let { zeg("Rijd ${NaviTekst.gesproken(it.route.stappen.first().m.toDouble())} door. ${it.huidig.zin}.") }
        klok?.cancel(); klok = scope.launch { while (isActive) { delay(5000); if (fase == Fase.RIJDEN) bewaak() } }
    }
    fun stop() {
        haal?.cancel(); klok?.cancel(); planTaak?.cancel(); stem.stop(); runCatching { LocationManagerCompat.removeUpdates(c.getSystemService(LocationManager::class.java), gps) }
        c.stopService(Intent(c, RitService::class.java))
        fase = Fase.UIT; routes = emptyList(); v = null; voorstel = null; zoekt = false; paal = null; stops = emptyList(); bijStop = null; accuNu = null; bereik.clear(); laders.clear(); langs = emptyList(); gezegd.clear(); gemeld.clear(); overzicht = false; laatstePaal = 0; laatsteAccu = 0; lijn++
    }
    private fun neem(r: NaviRoute) { v = Voortgang(r, gezegd); lijn++; fix?.let(::verwerk) }

    // ---- server

    private suspend fun vraag(h: Location, via: List<Laadstop>) = Net.navi(Punt(h.latitude, h.longitude), doel!!.let { Punt(it.lat, it.lon) }, if (h.hasBearing() && h.speed > 3) h.bearing.toInt() else null, via.map { Punt(it.lader.lat, it.lader.lon) })
    private suspend fun bewaak() {
        val g = v ?: return
        voorstel?.let { if (it.tot in 1..System.currentTimeMillis()) neemVoorstel() }
        if (nuSec() - laatsteVerkeer > 120) {
            laatsteVerkeer = nuSec(); val van = g.op
            val n = runCatching { Net.naviVerkeer(g.spoor.stuk(van, minOf(g.spoor.lengte, van + 150_000)), g.route.wegen, g.route.landen, van.toInt()) }.getOrElse { if (it is CancellationException) throw it; null }
            if (n != null && v === g && fase == Fase.RIJDEN) { verkeerIn = n.second; g.verkeer(n.first, n.first.sumOf { it.vertraging }); lijn++; tik++
                if (g.route.vertraging >= 240 || n.first.any { it.soort == "dicht" }) zoekSneller(g) }
        }
        if (nuSec() - laatsteAccu > 120) { laatsteAccu = nuSec(); bewaakAccu(g) }
        if (nuSec() - laatstePaal > 60) { laatstePaal = nuSec(); val s = stops.firstOrNull(); if (s != null) { if (s.lader.vrij >= 0) controleerStop(s) } else paal?.let { controleerPaal(it) } }
    }
    private suspend fun zoekSneller(g: Voortgang) {
        val h = fix ?: return; if (voorstel != null || nuSec() - laatsteAnders < 180) return
        laatsteAnders = nuSec(); val b = runCatching { vraag(h, stops) }.getOrNull()?.routes?.firstOrNull() ?: return
        val winst = g.restSeconden - b.totaal; if (v !== g || fase != Fase.RIJDEN || winst < 180) return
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
        x.stops?.let { stops = it; laatstePaal = nuSec(); herbereken(); return }
        x.route?.let { neem(it); v?.let { g -> zeg("Nieuwe route. Over ${NaviTekst.gesproken(g.totStap)}, ${g.huidig.zin.klein()}.") } }
        x.paal?.let { doel = it.plek(); paal = it; laatstePaal = nuSec(); herbereken() }
    }
    fun wijsAf() { if (voorstel?.soort == Voorstel.SNELLER) laatsteAnders = nuSec() + 600; voorstel = null }
    private fun herbereken() {
        val h = fix ?: return; if (zoekt) return; zoekt = true; laatsteZoek = nuSec()
        haal = scope.launch {
            try { val a = vraag(h, stops); if (fase == Fase.RIJDEN) { verkeerIn = a.verkeerIn; neem(a.routes.first()); laatsteVerkeer = nuSec(); v?.let { zeg("Over ${NaviTekst.gesproken(it.totStap)}, ${it.huidig.zin.klein()}.") } } }
            catch (e: CancellationException) { throw e } catch (_: Exception) {} finally { zoekt = false }
        }
    }

    // ---- accu en laadstops

    fun zetAccu(p: Int) { if (p == accu) return; accu = p; staat.opslag.zet("accu", p.toLong()); if (fase == Fase.KIEZEN) plan() }
    private fun reisvraag(start: Double): ReisVraag? { val a = staat.opslag.stand.value.auto?.takeIf { it.kWh > 0 } ?: return null; val r = staat.reis; return ReisVraag(a, start, r.aankomst.toDouble(), r.minKW, r.kou, r.aanbieders) }
    val kmBereik: Int? get() = reisvraag(accu.toDouble())?.let { (accu * it.kmPerProcent / 5).toInt() * 5 }
    fun plan() {
        planTaak?.cancel(); bereik.clear(); val q = reisvraag(accu.toDouble()) ?: return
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
        val p = (reken("rest$lijn", g.spoor.stuk(g.op, g.spoor.lengte), g.restMeters / 1000, g.restSeconden / 60.0, reisvraag(a) ?: return) as? Bereik.Stops)?.plan ?: return
        if (fase != Fase.RIJDEN || voorstel != null) return
        val e = p.stops.first(); langs = p.langs.map { it.lader }
        voorstel = Voorstel(Voorstel.LADEN, "Laadstop nodig", "Met je accu haal je de bestemming niet. Laad ${Math.ceil(e.minuten).toInt()} minuten bij ${e.lader.naam}.", "Rijd erlangs", "Niet nodig", stops = p.stops)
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
            val n = listOf(s.copy(lader = x, minuten = auto.laadtijd(s.van, s.tot, x.kW(auto.stekker).toDouble()))) + stops.drop(1)
            voorstel = Voorstel(Voorstel.LADEN, "${s.lader.naam} is nu vol", "Laad bij ${x.naam}, ${x.aanbieder}, ${x.kW(auto.stekker)} kW.", "Rijd erheen", "Blijf bij ${s.lader.naam}", stops = n)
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
    private fun verwerk(p: Location) {
        if (p.hasAccuracy() && p.accuracy > 200) return
        fix = p; val g = v ?: return; if (fase != Fase.RIJDEN && fase != Fase.KIEZEN) return
        val rijdt = fase == Fase.RIJDEN; val snel = if (p.hasSpeed()) p.speed.toDouble() else 0.0
        val d = g.gps(p.latitude, p.longitude, snel, if (p.hasBearing()) p.bearing.toDouble() else null, if (p.hasAccuracy()) p.accuracy.toDouble() else 20.0, rijdt && bijStop == null); tik++
        if (!rijdt) return
        accuNu?.let { a -> reisvraag(a)?.let { accuNu = maxOf(0.0, a - d / 1000 / it.kmPerProcent) } }
        stops.firstOrNull()?.let { s -> if (meters(p.latitude, p.longitude, s.lader.lat, s.lader.lon) < 90 && snel < 4) {
            bijStop = s; stops = stops.drop(1); accuNu = maxOf(accuNu ?: s.van, s.tot); g.zeggen.clear()
            zeg("Je bent bij de laadstop. Laad tot ${Math.ceil(s.tot).toInt()} procent. Dat duurt ongeveer ${Math.ceil(s.minuten).toInt()} minuten.") } }
        bijStop?.let { if (meters(p.latitude, p.longitude, it.lader.lat, it.lader.lon) > 250) bijStop = null else return }
        if (g.er) { fase = Fase.ER; klok?.cancel(); zeg(if (paal == null) "Je bent er." else "Je bent er. De laadpaal is vlakbij."); c.stopService(Intent(c, RitService::class.java)); return }
        g.zeggen.forEach(::zeg); g.zeggen.clear()
        if (g.ernaast >= 4 && nuSec() - laatsteZoek > 10) herbereken()
    }
    fun wisselStem() { stil = !stil; staat.opslag.zet("navi.stil", if (stil) 1 else 0); if (stil) stem.stop() }
    fun wisselOmrijden() { omrijden = !omrijden; staat.opslag.zet("navi.omrijden", if (omrijden) 1 else 0) }
    private fun zeg(t: String) { if (!stil) stem.zeg(t) }

    /** Voor tests en voorbeeldbeelden: een rit zonder gps en netwerk. */
    internal fun demo(a: NaviAntwoord, d: Plek, p: Paal?, op: Double, rijden: Boolean, kmu: Double = 96.0, x: Voorstel? = null, b: Map<Int, Bereik> = emptyMap(), s: List<Laadstop> = emptyList()) {
        doel = d; paal = p; routes = a.routes; verkeerIn = a.verkeerIn; keuze = 0; v = Voortgang(a.routes[0]); bereik.putAll(b); stops = s; voorstel = x; fase = if (rijden) Fase.RIJDEN else Fase.KIEZEN
        if (rijden) { val g = v!!; var m = 0.0; while (m < op) { m = minOf(op, m + 200); val q = g.spoor.plek(m); g.gps(q.lat, q.lon, kmu / 3.6, null, 5.0, false) } }
        tik++; lijn++
    }
}

/** Leest aanwijzingen voor en zet muziek even zachter. */
private class Stem(private val c: Context) : TextToSpeech.OnInitListener {
    private var t: TextToSpeech? = null; private var klaar = false; private var straks: String? = null
    private val am = c.getSystemService(AudioManager::class.java)
    private val soort = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ASSISTANCE_NAVIGATION_GUIDANCE).setContentType(AudioAttributes.CONTENT_TYPE_SPEECH).build()
    private val focus = AudioFocusRequest.Builder(AudioManager.AUDIOFOCUS_GAIN_TRANSIENT_MAY_DUCK).setAudioAttributes(soort).build()
    fun zeg(s: String) { val x = t; if (x == null) { straks = s; t = TextToSpeech(c, this); return }; if (!klaar) { straks = s; return }; am.requestAudioFocus(focus); x.speak(s, TextToSpeech.QUEUE_FLUSH, null, "navi") }
    override fun onInit(st: Int) {
        val x = t ?: return; if (st != TextToSpeech.SUCCESS) return
        x.language = Locale("nl", "NL"); x.setAudioAttributes(soort); klaar = true
        x.setOnUtteranceProgressListener(object : UtteranceProgressListener() { override fun onStart(i: String?) {}; override fun onDone(i: String?) { am.abandonAudioFocusRequest(focus) }; @Deprecated("") override fun onError(i: String?) { am.abandonAudioFocusRequest(focus) } })
        straks?.let { straks = null; zeg(it) }
    }
    fun stop() { t?.stop(); am.abandonAudioFocusRequest(focus) }
}

/** Houdt de navigatie aan als het scherm uitgaat. */
class RitService : Service() {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main)
    override fun onBind(i: Intent?) = null
    override fun onStartCommand(i: Intent?, vlaggen: Int, id: Int): Int {
        val rit = (application as LaadvrijApp).staat.rit
        if (i?.action == "stop" || !rit.bezig) { runCatching { ServiceCompat.startForeground(this, 3, melding(rit), soort) }; rit.stop(); stopSelf(); return START_NOT_STICKY }
        runCatching { ServiceCompat.startForeground(this, 3, melding(rit), soort) }.onFailure { stopSelf(); return START_NOT_STICKY }
        scope.coroutineContext.cancelChildren()
        scope.launch { while (isActive) { delay(5000); getSystemService(android.app.NotificationManager::class.java).notify(3, melding(rit)) } }
        return START_NOT_STICKY
    }
    private val soort = if (Build.VERSION.SDK_INT >= 29) ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION else 0
    private fun melding(r: Rit): Notification { val g = r.v; val t = g?.let { "${NaviTekst.afstand(it.totStap)}: ${it.huidig.kop}" } ?: "Laadvrij navigeert"
        return NotificationCompat.Builder(this, "navi").setSmallIcon(R.drawable.ic_melding).setColor(0xFF5B2CC9.toInt()).setContentTitle(t).setContentText(g?.huidig?.sub?.ifEmpty { null } ?: r.doel?.naam)
            .setCategory(NotificationCompat.CATEGORY_NAVIGATION).setOngoing(true).setOnlyAlertOnce(true).setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .setContentIntent(PendingIntent.getActivity(this, 5, Intent(this, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE))
            .addAction(0, "Stop", PendingIntent.getService(this, 6, Intent(this, RitService::class.java).setAction("stop"), PendingIntent.FLAG_IMMUTABLE)).build() }
    override fun onDestroy() { scope.cancel(); super.onDestroy() }
}
