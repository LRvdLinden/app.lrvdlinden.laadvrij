package app.lrvdlinden.laadvrij

import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config
import java.time.ZoneId
import java.time.ZonedDateTime

@RunWith(RobolectricTestRunner::class) @Config(sdk = [34], application = LaadvrijApp::class)
class ModelTest {
    private val json = """{"type":"FeatureCollection","features":[{"type":"Feature","id":"NL-1","geometry":{"type":"Point","coordinates":[5.95,52.21]},"properties":{"address":"Klompstraat 44","last_updated":"2026-12-29T18:50:06Z","operator_name":"Allego","availabilities":[{"available":1,"connector_format":"SOCKET","connector_type":"IEC_62196_T2","power_max":11040.0,"total":2,"tariff_ids":["a"]},{"available":0,"connector_format":"CABLE","connector_type":"IEC_62196_T2_COMBO","power_max":150000.0,"total":1,"tariff_ids":[]}]}},{"id":"kapot"}]}"""
    private fun t(d: Int, u: Int) = ZonedDateTime.of(2026, 12, d, u, 0, 0, 0, ZoneId.of("Europe/Amsterdam")).toEpochSecond()

    @Test fun leest() { val l = leesPalen(json); assertEquals(1, l.size); val p = l[0]; assertEquals(1, p.vrij); assertEquals(3, p.totaal); assertEquals(150, p.maxKw); assertEquals(52.21, p.lat, 0.0); assertTrue(p.gewijzigd > 1_700_000_000) }
    @Test fun filtert() { val p = leesPalen(json)[0]
        assertTrue(Filter(minKw = 150).past(p)); assertFalse("vrij én snel moet dezelfde aansluiting zijn", Filter(alleenVrij = true, minKw = 50).past(p)); assertTrue(Filter(alleenVrij = true, stekkers = setOf(Stekker.TYPE2)).past(p)) }
    @Test fun venster() { // 28 december 2026 is een maandag
        val v = Voorkeuren(dagen = "1000000", van = 22 * 60, tot = 6 * 60)
        assertTrue(v.nu(t(28, 23))); assertTrue(v.nu(t(29, 5))); assertFalse(v.nu(t(29, 23))); assertFalse(v.nu(t(28, 5))) }
    @Test fun klassen() { val k = prijsklassen(mapOf("a" to .30, "b" to .45, "c" to .80)); assertEquals(Prijsklasse.LAAG, k["a"]); assertEquals(Prijsklasse.HOOG, k["c"]); assertEquals(Prijsklasse.MIDDEN, prijsklassen(mapOf("a" to .37, "b" to .37))["a"]) }
    @Test fun teksten() { assertEquals("€\u00A011,45", euro(Tarief(.36, .65, false, true).kosten(30))); assertEquals("2 uur en 45 minuten", duur(30 / 11.0)); assertEquals("410 m", afstand(412.0)); assertEquals("1,2 km", afstand(1234.0)); assertEquals("Geen van de 2 plekken is vrij", standTekst(0, 2)) }
    @Test fun opslag() { val c = org.robolectric.RuntimeEnvironment.getApplication(); val o = Opslag(c); val p = Plek("x", "Straat 1", 52.0, 5.0); o.favoriet(p); o.wijzig { it.copy(wacht = Wacht(p, 5)) }
        val n = Opslag(c).stand.value; assertEquals(listOf(p), n.favorieten); assertEquals(5L, n.wacht!!.begonnen); o.favoriet(p); assertTrue(Opslag(c).stand.value.favorieten.isEmpty()) }
}
