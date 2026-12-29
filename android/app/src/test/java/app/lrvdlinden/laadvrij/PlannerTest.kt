package app.lrvdlinden.laadvrij

import org.json.JSONArray
import org.json.JSONObject
import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.annotation.Config

@RunWith(RobolectricTestRunner::class) @Config(sdk = [34], application = LaadvrijApp::class)
class PlannerTest {
    private val app get() = RuntimeEnvironment.getApplication() as LaadvrijApp
    private fun bron(n: String) = javaClass.classLoader!!.getResource(n)!!.readText()
    private val autos by lazy { app.staat.autos }
    private val alles by lazy { JSONObject(bron("reis.json")) }
    private val laders by lazy { leesSnelladers(alles.getJSONObject("laders").toString()) }
    private fun wegen(k: String) = leesRoutes(JSONObject().put("routes", alles.getJSONArray(k)).toString())
    private fun auto(m: String, n: String) = autos.first { it.merk == m && it.naam == n }

    /** verwacht.txt komt uit de Swift-planner van de iOS-app: beide apps moeten hetzelfde plan geven. */
    @Test fun gelijkAanIos() {
        assertTrue(autos.size > 700); assertTrue(laders.size > 1000); var n = 0
        val fouten = bron("verwacht.txt").trim().lines().mapNotNull { r ->
            val d = r.split("|"); val w = wegen(d[3]).first { Math.round(it.km * 1000) == d[4].toLong() }; n++
            val p = Planner.plan(w.lijn, w.km, w.minuten, laders, ReisVraag(auto(d[1], d[2]), 60.0, 15.0, 50, true))
            val u = p?.let { "%.4f|%.4f|".format(java.util.Locale.ROOT, it.totaal, it.over) + it.stops.joinToString(",") { s -> s.lader.id } } ?: "nil"
            if (u == d.drop(5).joinToString("|")) null else "$r <> $u" }
        assertEquals(emptyList<String>(), fouten); assertEquals(25, n)
    }
    @Test fun keuzes() { val a = auto("Tesla", "Model 3 RWD"); val w = wegen("z")[0]
        val p = Planner.plan(w.lijn, w.km, w.minuten, laders, ReisVraag(a, 60.0, 15.0, 150, true, setOf("Fastned")))!!
        assertTrue(p.stops.isNotEmpty() && p.stops.all { it.lader.aanbieder == "Fastned" && it.lader.ccs >= 150 && it.van >= 9.99 && it.tot <= 100 })
        assertNull(Planner.plan(w.lijn, w.km, w.minuten, emptyList(), ReisVraag(a, 60.0))) }
    @Test fun laadcurve() { val a = Auto("x", "", "x", 0, 60.0, 15.0, 11.0, 100.0, "ccs", listOf(0.0 to 100.0, 50.0 to 100.0, 100.0 to 0.0)); assertEquals(100.0, a.kan(20.0), 0.0); assertEquals(50.0, a.kan(75.0), .001); assertEquals(400.0, a.bereik, .001)
        assertEquals(60 * .5 / (50 * .92) * 60, a.laadtijd(0.0, 50.0, 50.0), .01); assertEquals(0.0, a.laadtijd(80.0, 20.0, 50.0), 0.0) }
    @Test fun lijn() = assertEquals(listOf(Punt(38.5, -120.2), Punt(40.7, -120.95), Punt(43.252, -126.453)), ontcijfer("_p~iF~ps|U_ulLnnqC_mqNvxq`@"))
    @Test fun laadtijdBijPaal() { val a = auto("Kia", "e-Niro 64 kWh"); fun p(t: String, kw: Double) = Paal("1", "x", 52.0, 5.0, "", listOf(Aansluiting(t, false, kw * 1000, 1, 1, emptyList())), 0)
        assertTrue(laadtijdBij(p("IEC_62196_T2", 11.0), a)!! > laadtijdBij(p("IEC_62196_T2_COMBO", 150.0), a)!! * 4); assertNull(laadtijdBij(p("CHADEMO", 50.0), a)); assertEquals("2 uur 5 min", tijd(125.2)); assertEquals("35 min", tijd(35.0)) }
    @Test fun autoBewaren() { val a = auto("Kia", "EV6 GT"); app.opslag.wijzig { it.copy(auto = a) }; assertEquals(a, Opslag(app).stand.value.auto); app.opslag.wijzig { it.copy(auto = null) }; assertNull(Opslag(app).stand.value.auto) }
    @Test fun autoZoeken() { assertTrue(zoekAutos(autos, "skoda enyaq").all { it.merk == "Škoda" }); assertTrue(zoekAutos(autos, "enyaq").isNotEmpty()); assertTrue(zoekAutos(autos, "model3").isNotEmpty()); assertTrue(zoekAutos(autos, "ioniq 5 long").isNotEmpty()); assertTrue(zoekAutos(autos, "xyzzy").isEmpty()) }
    @Test fun storing() { assertEquals("2 meldingen: Kabel of stekker is stuk", Storing(2, "kabel", 1, 0).tekst()); assertEquals("1 laadpunt is defect volgens de aanbieder", Storing(0, "", 0, 1).tekst()); assertNull(Storing(0, "", 0, 0).tekst()) }
    @Test fun aanbiederFilter() { fun p(w: String) = Paal("1", "x", 52.0, 5.0, w, listOf(Aansluiting("IEC_62196_T2", false, 11000.0, 1, 1, emptyList())), 0)
        val f = Filter(aanbieders = setOf("Allego")); assertTrue(f.past(p("Allego"))); assertFalse(f.past(p("Eneco"))); assertEquals(1, f.aantal) }
    @Test fun googleMaps() { val s = app.staat; val r = s.reis; r.naar = Adres("Groningen", 53.21, 6.56); r.van = Adres("Vlissingen", 51.44, 3.57); val w = wegen("z")[0]
        r.uitslag = listOf(ReisKeuze(w, Planner.plan(w.lijn, w.km, w.minuten, laders, ReisVraag(auto("Tesla", "Model 3 RWD"), 60.0, kou = true)))); val u = r.maps()
        assertEquals("53.21000,6.56000", u.getQueryParameter("destination")); assertEquals("51.44000,3.57000", u.getQueryParameter("origin")); assertTrue(u.getQueryParameter("waypoints")!!.matches(Regex("[\\d.]+,[\\d.]+"))); r.uitslag = null; r.naar = null; r.van = null }
}
