package app.lrvdlinden.laadvrij

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.height
import androidx.compose.ui.unit.dp
import androidx.lifecycle.lifecycleScope

/** Voorbeeldrit van Apeldoorn naar Amersfoort voor schermafbeeldingen en tests. Echte route, verzonnen verkeer. Zit niet in de uitgave. */
object DemoRit {
    private fun p(id: String, naam: String, lat: Double, lon: Double, vrij: Int, tot: Int) = Paal(id, naam, lat, lon, "Allego", listOf(Aansluiting("IEC_62196_T2", false, 11000.0, vrij, tot, emptyList())), System.currentTimeMillis() / 1000 - 600)
    val kia = Auto("k", "Kia", "e-Niro 64 kWh", 2020, 64.0, 17.3, 11.0, 77.0, "ccs", listOf(0.0 to 77.0, 50.0 to 77.0, 80.0 to 45.0, 100.0 to 7.0))
    val namen = listOf("keuze", "laden", "stad", "navi", "kruis", "file", "rijstrook", "afslag", "rotonde", "vol", "heel", "drie", "stops", "bevestig", "traject", "tehard", "flitspaal", "mee", "pauze", "er", "erpaal", "lopen", "licht", "hulpdienst")
    /** Zelfde route met wat een nieuwe server erbij geeft: flitsers, lichten, een brug, meldingen van gebruikers en tussenstops. */
    private fun rijk(r: NaviRoute, stops: Boolean): NaviRoute { val s = Spoor(r); fun m(id: String, soort: String, op: Int, n: Int = 0, eigen: Boolean = false) = s.plek(op.toDouble()).let { NaviMelding(id, soort, NaviTekst.standaard(soort), it.lat, it.lon, op, 0, 0, 0, null, null, n, eigen, if (n > 0) id else null) }
        val stap = if (stops) r.stappen.toMutableList().apply { val i = indexOfFirst { it.soort == "aanhouden" }; val x = get(i - 1); val h = x.m / 2; val punt = s.index(s.stapOp[i - 1] + h); set(i - 1, x.copy(m = h)); add(i, x.copy(soort = "stop", pijl = "recht", kop = "Tussenstop", sub = "Bakker Bart, Barneveld", zin = "Je bent bij je tussenstop", bord = null, stroken = null, i = punt, m = x.m - h, s = x.s / 2)) } else r.stappen
        return r.copy(stappen = stap, verkeer = (r.verkeer + m("m1", "pech", 21500, 3, true) + m("b1", "brug", 43000) + m("h1", "hulpdienst", 35500)).sortedBy { it.op }, lichten = s.stapOp.filter { it < 6500 || it > 42600 }.map { it.toInt() } + listOf(900, 1800, 3300), kenmerk = "", snelweg = true,
            flits = listOf(NaviFlits("f1", "flitspaal", 3000, 0, 50), NaviFlits("t1", "traject", 6500, 4200, 100), NaviFlits("m2", "flitser", 26000, 0, 100, 4), NaviFlits("r1", "roodlicht", 43900))) }
    fun zet(app: LaadvrijApp, s: String) {
        var a = leesNavi(app.assets.open("navi-demo.json").bufferedReader().readText()); val kamp = p("9", "Kamp", 52.1561, 5.3878, if (s == "vol") 0 else 4, 6); val rit = app.staat.rit; val navi = app.staat.navi
        val nieuw = s in namen.drop(namen.indexOf("drie")); navi.zet(NaviKeuzes(flits = nieuw, teHard = nieuw, tol = s == "drie", icoon = mapOf("traject" to "auto", "flitspaal" to "bliksem", "mee" to "stip", "stops" to "auto")[s] ?: "pijl", stil = true)); navi.parkeer(null)
        if (nieuw) a = NaviAntwoord(listOf(rijk(a.routes[0], s == "stops")) + a.routes.drop(1).map { it.copy(kenmerk = "zonder snelweg", veer = true) } + a.routes[0].copy(kenmerk = "kortste", via = "N344, A1", tol = true, vertraging = 0, s = a.routes[0].s + 700), a.verkeerIn)
        if (s == "mee") { val sp = Spoor(a.routes[0]); val q = sp.plek(12000.0); val r = sp.plek(12025.0); val g = sp.plek(12620.0); val h = sp.plek(12480.0); val k = koersVan(q, r); rit.demoMee(Mee { navi.keuzes }.apply { nieuw(Rondom(true, listOf(NaviMelding("m5", "pech", "Stilstaand voertuig", g.lat, g.lon, 0, 0, 0, 0, null, null, 2, true, "m5"), NaviMelding("b5", "brug", "Brug gaat zo open", g.lat + .004, g.lon + .004, 0, 0, 0, 0, null, null)), listOf(NaviFlits("f5", "flitspaal", limiet = 100, lat = h.lat, lon = h.lon)))); gps(q.lat, q.lon, 27.0, k) }); return }
        val op = mapOf("stad" to 5250, "navi" to 11300, "kruis" to 17500, "file" to 29000, "rijstrook" to 38700, "afslag" to 42700, "rotonde" to 44640, "vol" to 43300, "stops" to 12500, "bevestig" to 21700, "traject" to 8900, "tehard" to 9400, "flitspaal" to 2550, "pauze" to 11300, "lopen" to 400, "licht" to 480, "hulpdienst" to 33000)[s] ?: 0
        val x = when (s) { "file" -> a.routes.last().let { Voorstel(Voorstel.SNELLER, "6 minuten sneller", "Via ${it.via}. We rijden zo om, tenzij je blijft.", "Rijd om", "Blijf op deze route", route = it, tot = System.currentTimeMillis() + 600_000) }
            "vol" -> Voorstel(Voorstel.VOL, "Kamp is nu vol", "Stadsring heeft 3 van 4 plekken vrij, 650 m verderop.", "Rijd erheen", "Blijf bij Kamp", paal = p("8", "Stadsring", 52.155, 5.38, 3, 4)); else -> null }
        app.opslag.wijzig { it.copy(auto = if (s == "keuze" || s == "drie") null else kia, welkomKlaar = true) }
        val q = Spoor(a.routes[0]).plek(21000.0); val l = Snellader("d1", "Palmpol A1", "Fastned", q.lat, q.lon, 300, 0, 8, 6)
        val b: Map<Int, Bereik> = if (s != "laden") emptyMap() else mapOf(0 to Bereik.Stops(Reisplan(listOf(Laadstop(l, 21.0, 9.0, 24.0, 9.0)), 45.7, 44.0, 15.0, emptyList())), 1 to Bereik.Niet)
        val bak = Spoor(a.routes[0]).plek(23300.0); val via = if (s == "stops" || s == "drie") listOf(Via("Bakker Bart, Barneveld", bak.lat, bak.lon)) else emptyList()
        val doel = if (s in listOf("er", "pauze", "drie", "stops")) Plek("adres", "Kamp 12, Amersfoort", kamp.lat, kamp.lon) else kamp.plek()
        rit.demo(a, doel, if (doel.id == "adres" || s == "lopen") null else kamp, op.toDouble(), s !in listOf("keuze", "laden", "drie"), mapOf("stad" to 48.0, "rotonde" to 28.0, "vol" to 47.0, "file" to 62.0, "flitspaal" to 47.0, "lopen" to 4.8, "licht" to 38.0, "tehard" to 109.0, "traject" to 97.0)[s] ?: 96.0, x, b, via, if (s == "lopen") "lopen" else "auto")
        rit.overzicht = s == "heel"
        when (s) { "bevestig" -> rit.demoVraag(Vraag("m1", "pech", "Stilstaande auto"), 600_000); "pauze" -> rit.pauzeer()
            "er", "erpaal" -> rit.demoEr(Aankomst(2460, 45700.0), Punt(kamp.lat + .0021, kamp.lon + .001), listOf(Garage("x", "Garage Stadhuisplein", 0.0, 0.0, 320, 400, 120, true), Garage("y", "P+R Amersfoort", 0.0, 0.0, 640, 200, null, null))) }
    }
}

/** adb shell am start -n app.lrvdlinden.laadvrij/.DemoRitActivity --es scherm navi --ez donker true */
class DemoRitActivity : ComponentActivity() {
    override fun onCreate(b: Bundle?) { super.onCreate(b); enableEdgeToEdge(); val app = application as LaadvrijApp; val sc = intent.getStringExtra("scherm") ?: "navi"; if (sc.startsWith("bord") || sc == "waar") DemoBorden.zet(app, sc == "bordtijd") else DemoRit.zet(app, sc); if (sc == "waar") app.staat.rit.waar = true
        if (intent.getBooleanExtra("auto", false)) { val v = android.view.SurfaceView(this); val k = KaartOpVlak(this, app.staat.rit, lifecycleScope); v.holder.addCallback(object : android.view.SurfaceHolder.Callback { override fun surfaceCreated(h: android.view.SurfaceHolder) {}; override fun surfaceDestroyed(h: android.view.SurfaceHolder) = k.dicht(); override fun surfaceChanged(h: android.view.SurfaceHolder, f: Int, w: Int, ho: Int) = k.open(h.surface, w, ho, 240, false) }); setContentView(v); return }
        if (intent.getBooleanExtra("dienst", false)) androidx.core.content.ContextCompat.startForegroundService(this, android.content.Intent(this, RitService::class.java))
        if (intent.getBooleanExtra("thuis", false)) { val t = Treffer("Marktplein", "1", "Apeldoorn", "Marktplein 1, 7311LG Apeldoorn", 52.21575578, 5.96394117)
            setContent { LaadvrijThema(if (intent.getBooleanExtra("donker", false)) "dark" else "light") { androidx.compose.material3.Surface(color = K.grond) { androidx.compose.foundation.layout.Column { androidx.compose.foundation.layout.Spacer(androidx.compose.ui.Modifier.height(50.dp)); BladInhoud { EigenPlekInhoud("Thuis", EigenAdres("Marktplein", "1", "Apeldoorn"), true, null, false, { _, _ -> }, {}, AdresUitslag.Gevonden(listOf(t))) } } } } }; return }
        setContent { LaadvrijThema(if (intent.getBooleanExtra("donker", false)) "dark" else "light") { androidx.compose.foundation.layout.Box { if (app.staat.rit.bezig) RitScherm(app.staat, app.opslag.stand.value); if (intent.getBooleanExtra("instellingen", false)) androidx.compose.runtime.SideEffect { app.staat.naviPagina = true }; if (intent.getBooleanExtra("melden", false)) androidx.compose.runtime.LaunchedEffect(Unit) { app.staat.meldt = true }; NaviLagen(app.staat) } } } }
}
