package app.lrvdlinden.laadvrij

import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.annotation.Config
import java.time.LocalDateTime

@RunWith(RobolectricTestRunner::class) @Config(sdk = [34], application = LaadvrijApp::class)
class PassenDrukteTest {
    private val paal = Paal("1", "Straat 1", 52.0, 5.0, "Vattenfall InCharge", emptyList(), 0)
    private val t = Tarief(.40, .50, false, true)
    private val vast = Pas("a", "Vast", true, .35, 0.0); private val opslag = Pas("b", "Opslag", false, .02, .30); private val elders = Pas("c", "Elders", true, .10, 0.0, "Allego")

    @Test fun rekent() {
        val l = opties(paal, t, listOf(opslag, vast, elders), 30)
        assertEquals(listOf("Vast", null, "Opslag"), l.map { it.pas?.naam })
        assertEquals(10.5, l[0].kosten, 1e-9); assertEquals(12.5, l[1].kosten, 1e-9); assertEquals(13.4, l[2].kosten, 1e-9)
    }
    @Test fun hoeveelheidBepaaltDeBeste() { val start = Pas("d", "Start", true, .30, 2.0); assertEquals("Vast", opties(paal, null, listOf(vast, start), 10)[0].pas!!.naam); assertEquals("Start", opties(paal, null, listOf(vast, start), 60)[0].pas!!.naam) }
    @Test fun zonderTarief() { assertEquals(listOf("Vast"), opties(paal, null, listOf(opslag, vast)).map { it.pas!!.naam }); assertTrue(opties(paal, null, emptyList()).isEmpty()) }
    @Test fun perKwh() { assertEquals(.40, prijsPerKwh(paal, t, emptyList())!!, 1e-9); assertEquals(.35, prijsPerKwh(paal, t, listOf(vast))!!, 1e-9); assertEquals(12.5 / 30, prijsPerKwh(paal, t, listOf(elders))!!, 1e-9); assertNull(prijsPerKwh(paal, null, listOf(opslag))) }
    @Test fun aanbieder() { assertTrue(vast.copy(aanbieder = " vattenfall ").geldt(paal)); assertFalse(elders.geldt(paal)) }
    @Test fun bedragen() { assertEquals(.59, leesBedrag("0,59")!!, 1e-9); assertEquals(.59, leesBedrag("€\u00A00.59")!!, 1e-9); assertEquals(0.0, leesBedrag("")!!, 0.0); assertNull(leesBedrag("a")); assertNull(leesBedrag("-1")); assertEquals("0,0125", bedragTekst(.0125)); assertEquals("Paaltarief plus €\u00A00,0125 per kWh, €\u00A00,35 per laadbeurt", Pas("x", "x", false, .0125, .35).uitleg()) }
    @Test fun bewaart() { val c = RuntimeEnvironment.getApplication(); Opslag(c).wijzig { it.copy(passen = listOf(vast, elders)) }; assertEquals(listOf(vast, elders), Opslag(c).stand.value.passen); assertTrue(leesPassen("kapot").isEmpty()) }

    private fun d(vararg uren: Pair<Int, List<Int?>>) = Drukte(1, 9, (0..6).map { i -> uren.firstOrNull { it.first == i }?.second ?: List(24) { null } })
    private val di = (0..23).map { if (it in 10..11) 20 else if (it in 17..21) 90 else 60 }
    private val dinsdag = LocalDateTime.of(2026, 12, 29, 18, 30)
    @Test fun leestDrukte() {
        val x = leesDrukte("""{"sinds":100,"dagen":3,"uren":[[null,50,140],[],[1]]}"""); assertEquals(100L, x.sinds); assertEquals(7, x.uren.size); assertTrue(x.uren.all { it.size == 24 })
        assertNull(x.uren[0][0]); assertEquals(50, x.uren[0][1]); assertEquals(100, x.uren[0][2]); assertFalse(x.leeg); assertTrue(leesDrukte("""{"sinds":null,"dagen":0,"uren":[]}""").leeg)
    }
    @Test fun inzichten() {
        assertEquals("Nu meestal druk" to "Vandaag het rustigst tussen 10:00 en 12:00", inzicht(d(1 to di), 1, dinsdag, 100))
        assertEquals("Nu rustiger dan normaal", inzicht(d(1 to di), 1, dinsdag, 50).first); assertEquals("Nu drukker dan normaal", inzicht(d(1 to di), 1, dinsdag.withHour(10), 50).first)
        assertEquals("Het rustigst tussen 10:00 en 12:00" to null, inzicht(d(2 to di), 2, dinsdag, 100)); assertEquals("Woensdag is nog niet gemeten", inzicht(d(1 to di), 2, dinsdag, 0).first)
        assertEquals("De hele dag ongeveer even druk", inzicht(d(3 to List(24) { 50 }), 3, dinsdag, null).first)
    }
    @Test fun grenzen() { assertEquals(listOf("rustig", "gemiddeld", "gemiddeld", "druk"), listOf(39, 40, 74, 75).map(::drukteLabel)); assertNull(bezetting(paal)) }
}
