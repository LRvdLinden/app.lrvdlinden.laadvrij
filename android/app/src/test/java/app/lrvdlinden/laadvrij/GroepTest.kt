package app.lrvdlinden.laadvrij

import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config

@RunWith(RobolectricTestRunner::class) @Config(sdk = [34], application = LaadvrijApp::class)
class GroepTest {
    private fun p(id: String, vrij: Int) = Paal(id, "Straat $id", 52.0, 5.0, "", listOf(Aansluiting("IEC_62196_T2", false, 11000.0, vrij, 2, emptyList())), 100)
    private val g = Groep("g", "Mijn straat", listOf("a", "b", "c").map { Plek(it, "Straat $it", 52.0, 5.0) })
    @Test fun samen() {
        val s = mapOf("a" to p("a", 0), "b" to p("b", 1)); val x = g.samen(s)!!
        assertEquals(1, x.vrij); assertEquals(4, x.totaal); assertEquals("groep:g", x.id); assertNull(g.samen(emptyMap()))
        assertEquals(listOf("b", "a", "c"), g.opVrij(s).map { it.id })
    }
    @Test fun bewaren() {
        val c = org.robolectric.RuntimeEnvironment.getApplication(); Opslag(c).wijzig { it.copy(groepen = listOf(g), wacht = Wacht(g.plek, 7, g)) }
        val n = Opslag(c).stand.value; assertEquals(listOf(g), n.groepen); assertEquals(g, n.wacht!!.groep); assertEquals(emptyList<Groep>(), leesGroepen("kapot"))
    }
    @Test fun widget() {
        val f = Plek("x", "Vast", 52.0, 5.0); val s = Stand(favorieten = listOf(f), groepen = listOf(g))
        assertEquals("groep:g", PaalWidget.toont(s, "groep:g").first?.id); assertEquals(3, PaalWidget.toont(s, "groep:g").second.size)
        assertEquals(f, PaalWidget.toont(s, null).first); assertEquals(f, PaalWidget.toont(s, "weg").first)
        assertEquals("groep:g", PaalWidget.toont(Stand(groepen = listOf(g)), null).first?.id); assertNull(PaalWidget.toont(Stand(), null).first)
    }
    @Test fun prijsmoment() {
        val d = (0..23).map { if (it < 7) .31 else if (it < 17) .49 else if (it < 21) .59 else .36 }
        assertEquals("Goedkoper vanaf 21:00", prijsmoment(d, 10)!!.first); assertEquals("Nu het goedkoopst", prijsmoment(d, 2)!!.first)
        assertTrue(prijsmoment(d, 2)!!.second.contains("Tot 7:00")); assertEquals("€\u00A00,36 per kWh", prijsmoment(d, 22)!!.first); assertNull(prijsmoment(List(24) { null }, 3))
        assertEquals("€\u00A00,05", euroMinuut(.05)); assertEquals("€\u00A00,028", euroMinuut(.028))
    }
}
