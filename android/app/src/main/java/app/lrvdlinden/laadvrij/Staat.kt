package app.lrvdlinden.laadvrij

import android.Manifest
import android.annotation.SuppressLint
import android.app.Application
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.location.LocationManager
import android.net.Uri
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.core.content.ContextCompat
import androidx.core.location.LocationManagerCompat
import androidx.core.os.CancellationSignal
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

class LaadvrijApp : Application() {
    lateinit var opslag: Opslag; private set
    val staat by lazy { Staat(this, opslag) }
    override fun onCreate() { super.onCreate(); opslag = Opslag(this); Meldingen.kanalen(this) }
}

data class Kaartvak(val west: Double, val zuid: Double, val oost: Double, val noord: Double) {
    val vlak get() = (oost - west) * (noord - zuid)
}

/** De gedeelde schermstaat van de app (één proces, één venster). */
class Staat(private val c: Context, val opslag: Opslag) {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)
    var tab by mutableStateOf(0)
    /** Wat er op Mijn paal openstaat: het id van een vaste paal of van een groep. */
    var mijn by mutableStateOf<String?>(null)
    val status = mutableStateMapOf<String, Paal>()       // vaste palen en alles wat net bekeken is
    val tarief = mutableStateMapOf<String, Tarief>()
    var nabij by mutableStateOf<List<Paal>>(emptyList()) // palen rond de eerste favoriet, voor de tip
    var fout by mutableStateOf<String?>(null)
    var laden by mutableStateOf(false)
    var hier by mutableStateOf<Pair<Double, Double>?>(null)

    var palen by mutableStateOf<List<Paal>>(emptyList())
    var teVer by mutableStateOf(false)
    var gekozen by mutableStateOf<Paal?>(null)
    var prijzen by mutableStateOf(false)
    var filter by mutableStateOf(Filter())
    var doel by mutableStateOf<Triple<Double, Double, Double>?>(null) // lat, lon, zoom: hierheen moet de kaart
    var midden = 52.1326 to 5.2913; var zoom = 8.0; var vak: Kaartvak? = null
    private var kaartTaak: Job? = null

    val drukte = mutableStateMapOf<String, Drukte>()
    private val drukteOp = HashMap<String, Long>()
    /** Hooguit één keer per half uur per paal; zonder antwoord blijft de uitleg staan. */
    fun laadDrukte(id: String) {
        if (nuSec() - (drukteOp[id] ?: 0) < 1800) return
        drukteOp[id] = nuSec()
        scope.launch { runCatching { Net.drukte(id) }.onSuccess { drukte[id] = it }.onFailure { drukteOp.remove(id) } }
    }
    val storing = mutableStateMapOf<String, Storing>()
    private val storingOp = HashMap<String, Long>()
    fun laadStoring(id: String) {
        if (nuSec() - (storingOp[id] ?: 0) < 300) return
        storingOp[id] = nuSec()
        scope.launch { runCatching { Net.storing(id) }.onSuccess { if (it == null) storing.remove(id) else storing[id] = it }.onFailure { storingOp.remove(id) } }
    }

    val reis = ReisStaat(this, scope)
    val navi = NaviOpslag(c, opslag)
    val rit by lazy { Rit(c, this, scope) }
    /** Instellingen > Navigatie, bestemming kiezen en melden kunnen vanaf elk scherm open. */
    var naviPagina by mutableStateOf(false); var naviZoek by mutableStateOf(false); var meldt by mutableStateOf(false)
    /** "Thuis" of "Werk" als het formulier daarvoor open is. */
    var eigen by mutableStateOf<String?>(null)
    /** Een link of tegel terwijl je al rijdt: eerst vragen. */
    var wacht by mutableStateOf<Opdracht?>(null)
    fun doe(o: Opdracht) { if (o == Opdracht.Melden) meldt = true else if (rit.fase == Fase.RIJDEN) wacht = o else voer(o) }
    fun voer(o: Opdracht) { wacht = null; naviPagina = false; naviZoek = false; meldt = false
        when (o) {
            Opdracht.Huis, Opdracht.Werk -> { val p = if (o == Opdracht.Huis) navi.thuis else navi.werk; if (p != null) rit.begin(p) else eigen = if (o == Opdracht.Huis) "Thuis" else "Werk" }
            Opdracht.Meerijden -> rit.meerijden()
            Opdracht.Auto -> if (navi.auto != null) rit.loopNaarAuto() else { naviZoek = true; rit.zegBericht("Je hebt nog geen parkeerplek bewaard") }
            Opdracht.Gepland -> navi.gepland?.let { rit.begin(it.doel, it.tussen, it.modus) }
            Opdracht.Laadpaal -> scope.launch { if (!magLocatie()) { tab = 1; rit.zegBericht("Laadvrij heeft je locatie nodig om een vrije paal te zoeken") } else if (!vrijePaal()) rit.zegBericht("Geen vrije laadpaal in de buurt gevonden") }
            is Opdracht.Naar -> rit.begin(o.plek, modus = o.modus, vermijd = o.vermijd)
            is Opdracht.Zoek -> scope.launch { val a = zoekOveral(c, o.tekst).firstOrNull(); if (a != null) rit.begin(Plek("adres", a.naam, a.lat, a.lon), modus = o.modus, vermijd = o.vermijd) else rit.zegBericht("We kunnen dit adres niet vinden") }
            Opdracht.Melden -> meldt = true
        }
    }
    /** De dichtstbijzijnde vrije laadpaal die bij je filter past; toont de route, rijden begint pas na een tik. */
    suspend fun vrijePaal(): Boolean {
        if (!magLocatie()) return false; locatie(false); var n = 0; while (hier == null && n++ < 25) delay(200); val (la, lo) = hier ?: return false
        val p = runCatching { Net.rond(la, lo, 4000.0) }.getOrNull()?.firstOrNull { it.isVrij && filter.past(it) } ?: return false
        status[p.id] = p; rit.begin(p.plek()); return true
    }
    /** Navigeren gaat altijd in Laadvrij zelf. */
    fun rijd(p: Plek) { gekozen = null; rit.begin(p) }
    val autos by lazy { runCatching { leesAutos(c.assets.open("autos.json").bufferedReader().use { it.readText() }) }.getOrDefault(emptyList()) }
    /** Opent de routeplanner met deze paal als bestemming. */
    fun planNaar(p: Paal) { reis.naar = Adres(p.naam, p.lat, p.lon); reis.uitslag = null; tab = TAB_REIS }

    /** Prijs per kWh, met de goedkoopste eigen laadpas als die er is. */
    fun perKwh(p: Paal): Double? = prijsPerKwh(p, prijs(p), opslag.stand.value.passen)
    fun prijs(p: Paal): Tarief? = p.tarieven.mapNotNull { tarief[it] }.minByOrNull { it.kwh }

    fun ververs() = scope.launch {
        val s = opslag.stand.value; if (s.favorieten.isEmpty() && s.groepen.isEmpty()) return@launch
        laden = true; fout = null
        s.groepen.forEach { g -> runCatching { Net.stand(g.palen) }.onSuccess { status.putAll(it); tarieven(it.values.flatMap { p -> p.tarieven }) }
            .onFailure { if (s.favorieten.isEmpty()) fout = "Geen verbinding met de laadpaaldata. Trek omlaag om het opnieuw te proberen." } }
        s.favorieten.forEachIndexed { i, f ->
            runCatching { Net.rond(f.lat, f.lon, if (i == 0) 600.0 else 60.0) }
                .onSuccess { l -> l.firstOrNull { it.id == f.id }?.let { status[f.id] = it }; if (i == 0) { nabij = l; tarieven(l.firstOrNull { it.id == f.id }?.tarieven.orEmpty()) } }
                .onFailure { if (i == 0) fout = "Geen verbinding met de laadpaaldata. Trek omlaag om het opnieuw te proberen." }
        }
        laden = false
    }

    fun bewaar(g: Groep) {
        opslag.wijzig { s -> s.copy(groepen = if (s.groepen.any { it.id == g.id }) s.groepen.map { if (it.id == g.id) g else it } else (s.groepen + g).take(10), wacht = s.wacht?.let { if (it.groep?.id == g.id) it.copy(plek = g.plek, groep = g) else it }) }
        mijn = g.plek.id; if (opslag.stand.value.wacht?.groep?.id == g.id) WachtService.hervat(c); ververs()
    }
    fun wisGroep(id: String) { if (opslag.stand.value.wacht?.groep?.id == id) WachtService.stop(c); opslag.wijzig { s -> s.copy(groepen = s.groepen.filter { it.id != id }) } }

    fun kaartBewogen(v: Kaartvak) {
        vak = v; kaartTaak?.cancel()
        teVer = v.vlak > 0.02
        if (teVer) { palen = emptyList(); return }
        kaartTaak = scope.launch {
            delay(350); laden = true
            runCatching { Net.palen(v.west, v.zuid, v.oost, v.noord) }.onSuccess { palen = it; fout = null; gekozen?.let { g -> it.firstOrNull { p -> p.id == g.id }?.let { n -> gekozen = n } } }
                .onFailure { if (it !is kotlinx.coroutines.CancellationException) fout = "Geen verbinding met de laadpaaldata." }
            laden = false
            if (prijzen) tarieven(palen.flatMap { it.tarieven })
        }
    }
    fun herlaadKaart() { vak?.let(::kaartBewogen) }
    suspend fun tarieven(ids: List<String>) { tarief.putAll(Net.tarieven(ids)) }
    fun toonPrijzen(aan: Boolean) { prijzen = aan; if (aan) scope.launch { tarieven(palen.flatMap { it.tarieven }) } }

    fun kies(p: Paal) { gekozen = p; status[p.id] = p; opslag.bekeken(p.plek()); laadDrukte(p.id); laadStoring(p.id); scope.launch { tarieven(p.tarieven) } }
    /** Zet de paal in de bovenste helft, zodat de kaart eronder hem niet bedekt. */
    fun naarPaal(p: Paal, z: Double) { doel = Triple(p.lat - 150 * 156543.0 * Math.cos(Math.toRadians(p.lat)) / Math.pow(2.0, z) / 111_320, p.lon, z) }
    fun open(x: Plek) {
        tab = 1; doel = Triple(x.lat, x.lon, 16.5)
        scope.launch {
            runCatching { Net.rond(x.lat, x.lon, 60.0).firstOrNull { it.id == x.id } }.onSuccess { if (it != null) { kies(it); naarPaal(it, 16.5) } else fout = "Deze paal geeft op dit moment geen status door." }
                .onFailure { fout = "Geen verbinding met de laadpaaldata." }
        }
    }
    fun openUri(u: Uri?) {
        Links.lees(u?.toString())?.let { doe(it); return }
        if (u?.scheme != "laadvrij" || u.isOpaque) return      // van "laadvrij:iets" zijn geen velden te lezen
        if (u.host == "update") { naar(c, Uri.parse("${Net.SITE}/android/")); return }
        val lat = u.getQueryParameter("lat")?.toDoubleOrNull(); val lon = u.getQueryParameter("lon")?.toDoubleOrNull(); val id = u.getQueryParameter("id")
        if (u.host == "paal" && id?.startsWith(GROEP) == true) { mijn = id; tab = 0; return }
        if (u.host == "paal" && lat != null && lon != null && Links.geldig(lat, lon) && id != null) open(Plek(id, Links.schoon(u.getQueryParameter("naam") ?: "Laadpaal", 80), lat, lon))
    }

    fun magLocatie() = listOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION).any { ContextCompat.checkSelfPermission(c, it) == PackageManager.PERMISSION_GRANTED }
    @SuppressLint("MissingPermission") fun locatie(ga: Boolean) {
        if (!magLocatie()) return
        val m = c.getSystemService(LocationManager::class.java)
        if (!LocationManagerCompat.isLocationEnabled(m)) { if (ga) fout = "Je locatie staat uit. Zet hem aan in de instellingen van je telefoon."; return }
        val bronnen = m.getProviders(true)
        fun zet(l: android.location.Location) { hier = l.latitude to l.longitude; if (ga) doel = Triple(l.latitude, l.longitude, 15.5) }
        bronnen.mapNotNull { runCatching { m.getLastKnownLocation(it) }.getOrNull() }.maxByOrNull { it.time }?.let(::zet)
        val bron = listOf("fused", LocationManager.NETWORK_PROVIDER, LocationManager.GPS_PROVIDER).firstOrNull { it in bronnen } ?: return
        runCatching { LocationManagerCompat.getCurrentLocation(m, bron, null as CancellationSignal?, ContextCompat.getMainExecutor(c)) { l -> if (l != null && (hier == null || !ga)) zet(l) else if (l != null) hier = l.latitude to l.longitude } }
    }

    companion object {
        fun naar(c: Context, u: Uri): Boolean = runCatching { c.startActivity(Intent(Intent.ACTION_VIEW, u).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)) }.isSuccess
    }
}
