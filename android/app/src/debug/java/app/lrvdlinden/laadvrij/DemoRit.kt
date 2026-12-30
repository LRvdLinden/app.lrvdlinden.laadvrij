package app.lrvdlinden.laadvrij

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.lifecycle.lifecycleScope

/** Voorbeeldrit van Apeldoorn naar Amersfoort voor schermafbeeldingen en tests. Echte route, verzonnen verkeer. Zit niet in de uitgave. */
object DemoRit {
    private fun p(id: String, naam: String, lat: Double, lon: Double, vrij: Int, tot: Int) = Paal(id, naam, lat, lon, "Allego", listOf(Aansluiting("IEC_62196_T2", false, 11000.0, vrij, tot, emptyList())), System.currentTimeMillis() / 1000 - 600)
    val kia = Auto("k", "Kia", "e-Niro 64 kWh", 2020, 64.0, 17.3, 11.0, 77.0, "ccs", listOf(0.0 to 77.0, 50.0 to 77.0, 80.0 to 45.0, 100.0 to 7.0))
    val namen = listOf("keuze", "laden", "stad", "navi", "kruis", "file", "rijstrook", "afslag", "rotonde", "vol", "heel")
    fun zet(app: LaadvrijApp, s: String) {
        val a = leesNavi(app.assets.open("navi-demo.json").bufferedReader().readText()); val kamp = p("9", "Kamp", 52.1561, 5.3878, if (s == "vol") 0 else 4, 6); val rit = app.staat.rit
        val op = mapOf("stad" to 5250, "navi" to 11300, "kruis" to 17500, "file" to 29000, "rijstrook" to 38700, "afslag" to 42700, "rotonde" to 44640, "vol" to 43300)[s] ?: 0
        val x = when (s) { "file" -> a.routes.last().let { Voorstel(Voorstel.SNELLER, "6 minuten sneller", "Via ${it.via}. We rijden zo om, tenzij je blijft.", "Rijd om", "Blijf op deze route", route = it, tot = System.currentTimeMillis() + 600_000) }
            "vol" -> Voorstel(Voorstel.VOL, "Kamp is nu vol", "Stadsring heeft 3 van 4 plekken vrij, 650 m verderop.", "Rijd erheen", "Blijf bij Kamp", paal = p("8", "Stadsring", 52.155, 5.38, 3, 4)); else -> null }
        app.opslag.wijzig { it.copy(auto = if (s == "keuze") null else kia, welkomKlaar = true) }
        val q = Spoor(a.routes[0]).plek(21000.0); val l = Snellader("d1", "Palmpol A1", "Fastned", q.lat, q.lon, 300, 0, 8, 6)
        val b: Map<Int, Bereik> = if (s != "laden") emptyMap() else mapOf(0 to Bereik.Stops(Reisplan(listOf(Laadstop(l, 21.0, 9.0, 24.0, 9.0)), 45.7, 44.0, 15.0, emptyList())), 1 to Bereik.Niet)
        rit.demo(a, kamp.plek(), kamp, op.toDouble(), s != "keuze" && s != "laden", mapOf("stad" to 48.0, "rotonde" to 28.0, "vol" to 47.0, "file" to 62.0)[s] ?: 96.0, x, b)
        rit.overzicht = s == "heel"
    }
}

/** adb shell am start -n app.lrvdlinden.laadvrij/.DemoRitActivity --es scherm navi --ez donker true */
class DemoRitActivity : ComponentActivity() {
    override fun onCreate(b: Bundle?) { super.onCreate(b); enableEdgeToEdge(); val app = application as LaadvrijApp; DemoRit.zet(app, intent.getStringExtra("scherm") ?: "navi")
        if (intent.getBooleanExtra("auto", false)) { val v = android.view.SurfaceView(this); val k = KaartOpVlak(this, app.staat.rit, lifecycleScope); v.holder.addCallback(object : android.view.SurfaceHolder.Callback { override fun surfaceCreated(h: android.view.SurfaceHolder) {}; override fun surfaceDestroyed(h: android.view.SurfaceHolder) = k.dicht(); override fun surfaceChanged(h: android.view.SurfaceHolder, f: Int, w: Int, ho: Int) = k.open(h.surface, w, ho, 240, false) }); setContentView(v); return }
        setContent { LaadvrijThema(if (intent.getBooleanExtra("donker", false)) "dark" else "light") { RitScherm(app.staat, app.opslag.stand.value) } } }
}
