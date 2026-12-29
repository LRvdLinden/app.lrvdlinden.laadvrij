package app.lrvdlinden.laadvrij

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.ui.unit.dp
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode
import java.io.File

/** Maakt schermafbeeldingen met voorbeeldgegevens (map uit de omgeving: LV_BEELD). Zonder die map slaat hij over. */
@RunWith(RobolectricTestRunner::class) @GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [34], application = LaadvrijApp::class, qualifiers = "w400dp-h866dp-xhdpi")
class BeeldTest {
    @org.junit.Before fun strak() { org.junit.Assume.assumeTrue(System.getenv("LV_BEELD") != null) }
    @get:Rule val r = createAndroidComposeRule<androidx.activity.ComponentActivity>()
    private val nu = System.currentTimeMillis() / 1000
    private fun p(id: String, naam: String, lat: Double, lon: Double, vrij: Int, tot: Int, kw: Double = 11.0, wie: String = "Vattenfall") = Paal(id, naam, lat, lon, wie, listOf(Aansluiting("IEC_62196_T2", false, kw * 1000, vrij, tot, listOf("t$id"))), nu - 1500)
    private fun beeld(naam: String, tab: Int, vrij: Int, weergave: String = "light", doe: (Staat) -> Unit = {}, na: () -> Unit = {}) {
        val map = System.getenv("LV_BEELD") ?: return
        val a = r.activity.application as LaadvrijApp; val s = a.staat; val f = Plek("1", "Lindelaan 12", 52.2150, 5.9530)
        a.opslag.wijzig { Stand(favorieten = listOf(f), recent = listOf(f, Plek("9", "Stationsplein", 52.21, 5.96)), welkomKlaar = tab >= 0, weergave = weergave, voorkeuren = Voorkeuren(vrij = true, vol = true, dagen = "1111100", van = 1020, tot = 1320)) }
        s.tab = maxOf(tab, 0); s.hier = 52.2136 to 5.9545; s.status["1"] = p("1", "Lindelaan 12", 52.2150, 5.9530, vrij, 2)
        s.palen = listOf(s.status["1"]!!, p("2", "Beukstraat 3", 52.2130, 5.9570, 2, 2), p("3", "Esdoornplein", 52.2118, 5.9522, 1, 2), p("4", "Parkweg 40", 52.2162, 5.9576, 0, 2), p("5", "Marktstraat 8", 52.2108, 5.9561, 2, 4, 22.0, "Allego"))
        s.nabij = s.palen; listOf("1" to .37, "2" to .42, "3" to .35, "4" to .59, "5" to .69).forEach { (i, x) -> s.tarief["t$i"] = Tarief(x, 0.0, i == "5", true) }
        s.drukte["1"] = Drukte(1, 9, uren); s.midden = 52.2140 to 5.9550; s.zoom = 16.0; doe(s)
        r.setContent { val st = androidx.compose.runtime.remember { a.opslag.stand.value }; LaadvrijThema(st.weergave) { Hoofd(s, st) { m -> androidx.compose.foundation.layout.Box(m) { val g = File(map, "ondergrond.png"); if (g.exists()) Image(BitmapFactory.decodeFile(g.path).asImageBitmap(), null, Modifier.fillMaxSize(), contentScale = ContentScale.Crop) else Canvas(Modifier.fillMaxSize()) { drawRect(androidx.compose.ui.graphics.Color(0xFFECEAF2)) }; KaartBeeld(s, Modifier.fillMaxSize(), kaal = true) } } } }
        r.waitForIdle(); na(); r.waitForIdle()
        r.runOnUiThread {
            val v = r.activity.window.decorView; val b = Bitmap.createBitmap(v.width, v.height, Bitmap.Config.ARGB_8888); v.draw(android.graphics.Canvas(b))
            File(map, "$naam.png").outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) }
        }
    }
    @Test fun bezet() = beeld("paal-bezet", 0, 0)
    @Test fun vrij() = beeld("paal-vrij", 0, 1)
    @Test fun donker() = beeld("paal-donker", 0, 0, "dark")
    @Test fun kaart() = beeld("kaart", 1, 1, doe = { it.gekozen = null })
    @Test fun kaartPaal() = beeld("kaart-paal", 1, 0, doe = { it.gekozen = it.palen[0] }, na = { r.onNodeWithContentDescription("Sluiten").assertExists() })
    @Test fun kaartPrijs() = beeld("kaart-prijs", 1, 1, doe = { it.gekozen = null; it.prijzen = true })
    @Test fun meldingen() = beeld("meldingen", 2, 1)
    private val uren = (0..6).map { d -> (0..23).map { u -> (if (u < 7) 78 - u * 3 else if (u < 16) 52 - (if (u in 10..12) 26 else 8) + d * 2 else 58 + (u - 15) * 6 - (if (u > 21) 12 else 0)).coerceIn(8, 96) } }
    private fun los(naam: String, donker: Boolean, inhoud: @androidx.compose.runtime.Composable () -> Unit) {
        r.setContent { LaadvrijThema(if (donker) "dark" else "light") { androidx.compose.foundation.layout.Column(Modifier.fillMaxSize().background(K.grond).padding(20.dp), androidx.compose.foundation.layout.Arrangement.spacedBy(16.dp)) { inhoud() } } }
        r.waitForIdle(); r.runOnUiThread { val v = r.activity.window.decorView; val b = Bitmap.createBitmap(v.width, v.height, Bitmap.Config.ARGB_8888); v.draw(android.graphics.Canvas(b)); File(System.getenv("LV_BEELD"), "$naam.png").outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) } }
    }
    private val passen = listOf(Pas("a", "ANWB", true, .36, 0.0), Pas("b", "Shell Recharge", false, .02, .35))
    private val nuVast = java.time.LocalDateTime.of(2026, 12, 29, 18, 30)
    private fun drukteBeeld(donker: Boolean) = los(if (donker) "z-drukte-donker" else "z-drukte", donker) {
        val x = p("1", "Lindelaan 12", 52.0, 5.0, 0, 2); DrukteKaart(Drukte(1, 9, uren), x, nuVast); Kosten(x, Tarief(.37, .10, false, true), passen); DrukteKaart(null, x, nuVast) }
    @Test fun drukte() = drukteBeeld(false)
    @Test fun drukteDonker() = drukteBeeld(true)
    @Test fun passenLijst() = los("z-passen", false) { PassenInhoud(passen) {} }
    @Test fun pasFormulier() = los("z-pas", false) { PassenInhoud(passen, passen[1]) {} }
    @Test fun instellingen() = beeld("instellingen", 3, 1, "dark")
    @Test fun welkom() = beeld("welkom", -1, 1)
}
