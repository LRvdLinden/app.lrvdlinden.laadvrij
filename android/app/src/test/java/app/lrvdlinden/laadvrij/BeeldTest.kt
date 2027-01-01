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
    @org.junit.Before fun strak() { org.junit.Assume.assumeTrue(System.getenv("LV_BEELD") != null); android.provider.Settings.Global.putFloat(org.robolectric.RuntimeEnvironment.getApplication().contentResolver, android.provider.Settings.Global.ANIMATOR_DURATION_SCALE, 0f) }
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
        r.setContent { val st = androidx.compose.runtime.remember { a.opslag.stand.value }; LaadvrijThema(st.weergave) { Hoofd(s, st, { m -> androidx.compose.foundation.layout.Box(m.background(androidx.compose.ui.graphics.Color(if (weergave == "dark") 0xFF201838 else 0xFFECEAF2))) { RouteKaart(s.reis, Modifier.fillMaxSize(), kaal = true) } }) { m -> androidx.compose.foundation.layout.Box(m) { val g = File(map, "ondergrond.png"); if (g.exists()) Image(BitmapFactory.decodeFile(g.path).asImageBitmap(), null, Modifier.fillMaxSize(), contentScale = ContentScale.Crop) else Canvas(Modifier.fillMaxSize()) { drawRect(androidx.compose.ui.graphics.Color(0xFFECEAF2)) }; KaartBeeld(s, Modifier.fillMaxSize(), kaal = true) } } } }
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
    @Test fun meldingen() = beeld("meldingen", 3, 1)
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
    @Test fun instellingen() = beeld("instellingen", 4, 1, "dark")
    @Test fun welkom() = beeld("welkom", -1, 1)

    // ---- 1.0.1
    private fun metGroep(s: Staat, vrij: Boolean) { val g = Groep("g", "Mijn straat", s.palen.take(4).map { it.plek() }); if (!vrij) s.palen.take(4).forEach { s.status[it.id] = p(it.id, it.naam, it.lat, it.lon, 0, 2) } else s.palen.forEach { s.status[it.id] = it }
        s.opslag.wijzig { it.copy(groepen = listOf(g)) }; s.mijn = g.plek.id }
    private val dagprijs = (0..23).map { u -> if (u < 7) .31 else if (u < 17) .49 else if (u < 21) .59 else .36 }
    @Test fun groepVrij() = beeld("g-vrij", 0, 0, doe = { metGroep(it, true) })
    @Test fun groepVol() = beeld("g-vol", 0, 0, "dark", doe = { metGroep(it, false) }, na = { r.onNodeWithText("Beukstraat 3").performScrollTo() })
    @Test fun groepMaken() = los("g-maken", false) { val l = listOf(p("1", "Lindelaan 12", 52.2150, 5.9530, 0, 2), p("2", "Beukstraat 3", 52.2140, 5.9545, 2, 2), p("3", "Esdoornplein", 52.2138, 5.9522, 1, 2, wie = "Allego"))
        GroepInhoudBlad(Groep("g", "Mijn straat", l.take(2).map { it.plek() }), listOf(Plek("7", "Stationsplein", 52.1, 5.9)), l, false, l[0].plek(), true, {}, {}) {} }
    private fun prijs(donker: Boolean) = los(if (donker) "g-prijs-donker" else "g-prijs", donker) { val t = Tarief(.49, .35, true, true, .02, dagprijs); PrijsKaart(t, nuVast.withHour(10)); Kosten(p("1", "Lindelaan 12", 52.0, 5.0, 1, 2), t, emptyList()); PrijsKaart(t, nuVast.withHour(2)) }
    @Test fun prijsLicht() = prijs(false)
    @Test fun prijsDonker() = prijs(true)
    @Test fun widgetKeuze() = los("g-widget", false) { WidgetKeuzeInhoud(Stand(favorieten = listOf(Plek("1", "Lindelaan 12", 52.0, 5.0)), groepen = listOf(Groep("g", "Mijn straat", List(4) { Plek("$it", "x", 52.0, 5.0) }))), "groep:g") {} }

    // ---- build 3
    private val kia = Auto("k", "Kia", "e-Niro 64 kWh", 2020, 64.0, 17.3, 11.0, 77.0, "ccs", listOf(0.0 to 77.0, 50.0 to 77.0, 80.0 to 45.0, 100.0 to 7.0))
    private fun metAuto(s: Staat) = s.opslag.wijzig { it.copy(auto = kia) }
    private fun reis(naam: String, w: String = "light", start: Float = 60f, na: () -> Unit = {}, extra: (Staat) -> Unit = {}) = beeld(naam, 2, 1, w, doe = { s -> metAuto(s); val j = org.json.JSONObject(javaClass.classLoader!!.getResource("reis.json")!!.readText())
        val l = leesSnelladers(j.getJSONObject("laders").toString()); s.reis.van = Adres("Vlissingen", 51.44, 3.57); s.reis.naar = Adres("Groningen, Groningen", 53.21, 6.56); s.reis.start = start; s.reis.laders = l
        s.reis.uitslag = leesRoutes(org.json.JSONObject().put("routes", j.getJSONArray("z")).toString()).map { ReisKeuze(it, Planner.plan(it.lijn, it.km, it.minuten, l, ReisVraag(kia, start.toDouble(), 15.0, 50, true))) }; extra(s) }, na = na)
    @Test fun reisVragen() = beeld("r-vragen", 2, 1, doe = { metAuto(it); it.reis.uitslag = null; it.reis.naar = Adres("Groningen, Groningen", 53.21, 6.56) })
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun reisVragenKlein() = beeld("r-vragen-klein", 2, 1, doe = { metAuto(it); it.reis.uitslag = null; it.reis.naar = Adres("Groningen, Groningen", 53.21, 6.56) })
    @Test fun reisUitslag() = reis("r-uitslag")
    @Test fun reisDonker() = reis("r-uitslag-donker", "dark", na = { r.onNodeWithText("Navigeren").performScrollTo() })
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun reisKlein() = reis("r-uitslag-klein")
    @Test fun reisLuktNiet() = reis("r-luktniet", start = 10f)
    @Test fun paalOpen() = beeld("k-paal-open", 1, 0, doe = { metAuto(it); it.storing["1"] = Storing(2, "kabel", nu, 0); it.gekozen = it.palen[0] }, na = { r.onNodeWithContentDescription("Sluiten").performClick(); r.runOnUiThread { (r.activity.application as LaadvrijApp).staat.let { it.gekozen = it.palen[0] } }; r.waitForIdle()
        r.onNode(SemanticsMatcher("inklapper") { n -> n.config.firstOrNull { it.key == androidx.compose.ui.semantics.SemanticsActions.OnClick }?.let { (it.value as androidx.compose.ui.semantics.AccessibilityAction<*>).label } == "Meer tonen" }).performClick(); r.waitForIdle(); r.onNodeWithText("Meld een storing").performScrollTo() })
    @Test fun paalStoring() = beeld("k-paal-storing", 1, 0, "dark", doe = { it.storing["1"] = Storing(2, "kabel", nu, 1); it.gekozen = it.palen[0] })
    @Test fun autoLijst() = los("z-auto", false) { AutoInhoud((r.activity.application as LaadvrijApp).staat.autos.drop(330), kia) {} }
    @Test fun autoEigen() = los("z-auto-eigen", true) { AutoInhoud(emptyList(), kia, true) {} }
    @Test fun storingBlad() = los("z-storing", false) { StoringInhoud("Lindelaan 12", StoringSoort.KABEL) {} }
    @Test fun codeBlad() = los("z-code", false) { CodeInhoud({}, {}) }
    @Test fun filterBlad() = los("z-filter", false) { val s = (r.activity.application as LaadvrijApp).staat; s.palen = listOf("Vattenfall", "Vattenfall", "Allego", "Shell Recharge", "Eneco", "Essent | E.ON Drive Public", "TotalEnergies", "E-Flux by Road", "Fastned", "Laadnet").mapIndexed { i, w -> p("$i", "x", 52.0, 5.0, 1, 2, wie = w) }; s.filter = Filter(aanbieders = setOf("Allego")); Filters(s) {}; androidx.compose.runtime.DisposableEffect(Unit) { onDispose { s.filter = Filter() } } }

    // ---- navigatie
    private fun rit(naam: String, scherm: String, donker: Boolean = false, na: () -> Unit = {}) {
        val a = r.activity.application as LaadvrijApp; if (scherm.startsWith("bord")) DemoBorden.zet(a, scherm == "bordtijd") else DemoRit.zet(a, scherm)
        r.setContent { LaadvrijThema(if (donker) "dark" else "light") { RitScherm(a.staat, a.opslag.stand.value) { m, _, _, _ -> androidx.compose.foundation.layout.Box(m.background(androidx.compose.ui.graphics.Color(if (donker) 0xFF201838 else 0xFFDFE6D8))) } } }
        r.mainClock.autoAdvance = false; r.mainClock.advanceTimeBy(1200); na(); r.runOnUiThread { val v = r.activity.window.decorView; val b = Bitmap.createBitmap(v.width, v.height, Bitmap.Config.ARGB_8888); v.draw(android.graphics.Canvas(b)); File(System.getenv("LV_BEELD"), "$naam.png").outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) } } }
    @Test fun navi1() = rit("n-keuze", "keuze")
    @Test fun navi2() = rit("n-laden", "laden")
    @Test fun navi3() = rit("n-navi", "navi")
    @Test fun navi4() = rit("n-kruis", "kruis", true)
    @Test fun navi5() = rit("n-file", "file")
    @Test fun navi6() = rit("n-rijstrook", "rijstrook")
    @Test fun navi7() = rit("n-afslag", "afslag", true)
    @Test fun navi8() = rit("n-rotonde", "rotonde")
    // ---- build 7: per scherm licht en donker, klein met grote letters, en liggend
    @Test fun b7Licht1() = rit("b-drie", "drie"); @Test fun b7Licht2() = rit("b-stops", "stops"); @Test fun b7Licht3() = rit("b-bevestig", "bevestig"); @Test fun b7Licht4() = rit("b-traject", "traject"); @Test fun b7Licht5() = rit("b-flitspaal", "flitspaal")
    @Test fun b7Licht6() = rit("b-mee", "mee"); @Test fun b7Licht7() = rit("b-pauze", "pauze"); @Test fun b7Licht8() = rit("b-er", "er"); @Test fun b7Licht9() = rit("b-lopen", "lopen")
    @Test fun b7Donker1() = rit("b-drie-donker", "drie", true); @Test fun b7Donker2() = rit("b-tehard-donker", "tehard", true); @Test fun b7Donker3() = rit("b-er-donker", "erpaal", true); @Test fun b7Donker4() = rit("b-mee-donker", "mee", true); @Test fun b7Donker5() = rit("b-hulpdienst-donker", "hulpdienst", true)
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun b7Klein1() = rit("b-klein-traject", "traject")
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun b7Klein2() = rit("b-klein-er", "er")
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun b7Klein3() = rit("b-klein-bevestig", "bevestig")
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun b7Klein4() = rit("b-klein-drie", "drie")
    @Test @Config(sdk = [34], qualifiers = "w891dp-h411dp-land-xhdpi") fun b7Liggend1() = rit("b-liggend-traject", "tehard")
    @Test @Config(sdk = [34], qualifiers = "w891dp-h411dp-land-xhdpi") fun b7Liggend2() = rit("b-liggend-er", "er")
    @Test @Config(sdk = [34], qualifiers = "w891dp-h411dp-land-xhdpi") fun b7Liggend3() = rit("b-liggend-bevestig", "bevestig")
    private fun blad(naam: String, donker: Boolean = false, inhoud: @androidx.compose.runtime.Composable androidx.compose.foundation.layout.ColumnScope.(Staat) -> Unit) { val s = (r.activity.application as LaadvrijApp).staat; los(naam, donker) { androidx.compose.foundation.layout.Column(verticalArrangement = androidx.compose.foundation.layout.Arrangement.spacedBy(12.dp)) { inhoud(s) } } }
    private fun plekken(s: Staat) { val n = s.navi; n.zetThuis(Plek("thuis", "Thuis", 52.21, 5.95)); n.bezocht(Plek("adres", "Markt 12, Deventer", 52.25, 6.16)); n.bezocht(Plek("adres", "Stationsplein 4, Zwolle", 52.50, 6.09)); n.favoriet(Plek("adres", "Strandweg 1, Scheveningen", 52.11, 4.28)); n.parkeer(Parkeerplek(52.215, 5.958, System.currentTimeMillis() - 5_400_000)); n.bewaarRoute("Naar oma", Plek("adres", "Dorpsstraat 3, Ede", 52.04, 5.66), listOf(Via("Bakker", 52.1, 5.7)), "auto"); s.hier = 52.2136 to 5.9545 }
    @Test fun bestemming() = blad("b-bestemming") { s -> androidx.compose.runtime.remember { plekken(s) }; BestemmingInhoud(s, false, {}) {} }
    @Test fun bestemmingDonker() = blad("b-bestemming-donker", true) { s -> androidx.compose.runtime.remember { plekken(s) }; BestemmingInhoud(s, false, {}) {} }
    private val markt = Treffer("Marktplein", "1", "Apeldoorn", "Marktplein 1, 7311LG Apeldoorn", 52.2157, 5.9639)
    private fun eigen(naam: String, wat: String, a: EigenAdres?, u: AdresUitslag?, donker: Boolean = false) = blad(naam, donker) { EigenPlekInhoud(wat, a, a != null, Punt(52.2, 5.9), false, { _, _ -> }, {}, u) { _, m -> androidx.compose.foundation.layout.Box(m.background(androidx.compose.ui.graphics.Color(0xFFDFE6D8))) } }
    @Test fun thuisLeeg() = eigen("b-thuis-leeg", "Thuis", null, null)
    @Test fun thuisNummer() = eigen("b-thuis-nummer", "Thuis", EigenAdres("Marktplein", "9999", "Apeldoorn"), AdresUitslag.GeenNummer(markt))
    @Test fun thuisKaart() = eigen("b-thuis-kaart", "Thuis", EigenAdres("Marktplein", "1", "Apeldoorn"), AdresUitslag.Gevonden(listOf(markt)))
    @Test fun werkLijst() = eigen("b-werk-lijst", "Werk", EigenAdres("Marktplein", "9", "Apeldoorn"), AdresUitslag.Gevonden(listOf(markt.copy(naam = "Marktplein 9A, 7311LJ Apeldoorn"), markt.copy(naam = "Marktplein 9B, 7311LJ Apeldoorn"))), true)
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun thuisKlein() = eigen("b-thuis-klein", "Thuis", EigenAdres("Marktplein", "99", "Apeldoorn"), AdresUitslag.Niet)
    @Test fun bestemmingLeeg() = blad("b-bestemming-leeg") { s -> BestemmingInhoud(s, false, {}) {} }
    private val drieStops = listOf(Via("Bakker Bart, Barneveld", 52.1, 5.5), Via("Station Ede-Wageningen", 52.0, 5.6), Via("Sportpark De Heuvel, een lange naam die over twee regels gaat", 52.05, 5.6))
    @Test fun stopsBlad() = blad("b-stopsblad") { StopsInhoud(drieStops, listOf(Laadstop(Snellader("d", "Palmpol", "Fastned", 52.0, 5.0, 300, 0, 8, 6), 21.0, 9.0, 24.0, 9.0)), "Amersfoort", false, {}, {}) {} }
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun stopsKlein() = blad("b-stopsblad-klein") { StopsInhoud(drieStops, emptyList(), "Amersfoort", false, {}, {}) {} }
    @Test fun meldBlad() = blad("b-melden") { MeldInhoud {} }
    @Test fun meldDonker() = blad("b-melden-donker", true) { MeldInhoud {} }
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun meldKlein() = blad("b-melden-klein") { MeldInhoud {} }
    @Test fun vertrekBlad() = blad("b-vertrek") { VertrekInhoud(Vertrek(true, Vertrek.straks(9 * 60)), 3000, "Amersfoort", {}, {}) }
    @Test fun langsBlad() = blad("b-langs") { LangsLijst(listOf(LangsPlek("Koffiehuis De Halte", 52.1, 5.3, 4200, 180), LangsPlek("Bakker Bart", 52.1, 5.3, 12600, 20))) {} }
    private fun pagina(naam: String, donker: Boolean, naar: String? = null) { val s = (r.activity.application as LaadvrijApp).staat; s.navi.zet(NaviKeuzes(tol = true)); s.navi.zetThuis(Plek("thuis", "Thuis", 52.21, 5.95)); r.setContent { LaadvrijThema(if (donker) "dark" else "light") { NaviPagina(s) {} } }; r.waitForIdle(); naar?.let { r.onNodeWithText(it).performScrollTo() }; r.waitForIdle()
        r.runOnUiThread { val v = r.activity.window.decorView; val b = Bitmap.createBitmap(v.width, v.height, Bitmap.Config.ARGB_8888); v.draw(android.graphics.Canvas(b)); File(System.getenv("LV_BEELD"), "$naam.png").outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) } } }
    @Test fun naviPagina() = pagina("b-instellingen", false)
    @Test fun naviPagina2() = pagina("b-instellingen-onder", false, "Thuis en Werk")
    @Test fun naviPaginaDonker() = pagina("b-instellingen-donker", true, "Snelheid te hoog")
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun naviPaginaKlein() = pagina("b-instellingen-klein", false)
    /** De tekeningen voor de kaart, die in de andere beelden ontbreekt. */
    @Test fun tekeningen() { val b = Bitmap.createBitmap(1700, 240, Bitmap.Config.ARGB_8888); val k = android.graphics.Canvas(b); k.drawColor(0xFFDFE6D8.toInt()); var x = 10f; (NaviKeuzes.ICONEN.map { RitBeeld.icoon(it.first, 220) } + RitBeeld.vlag(220) + RitBeeld.stop(2, 160) + RitBeeld.laadstop(160) + RitBeeld.licht(200)).forEach { k.drawBitmap(it, x, 10f, null); x += it.width + 15 }; File(System.getenv("LV_BEELD"), "b-tekeningen.png").outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) } }
    @Test @Config(sdk = [34], qualifiers = "w891dp-h411dp-land-xhdpi") fun navi9() = rit("n-liggend", "rijstrook")
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun naviKlein() = rit("n-klein", "laden")

    // ---- borden en hectometerpalen
    @Test fun bord1() = rit("h-bord", "bord"); @Test fun bord2() = rit("h-bordtijd", "bordtijd", true)
    @Test @Config(sdk = [34], qualifiers = "w320dp-h600dp-xhdpi", fontScale = 1.5f) fun bordKlein() = rit("h-bord-klein", "bord")
    @Test @Config(sdk = [34], qualifiers = "w891dp-h411dp-land-xhdpi") fun bordLiggend() = rit("h-bord-liggend", "bord")
    private fun waar(naam: String, donker: Boolean, p: Boolean) { val w = if (p) Punt(51.37414, 5.52009) to 329.0 else Punt(51.05, 3.72) to 10.0; Palen.lees(r.activity.resources.openRawResource(R.raw.palen)); los(naam, donker) { androidx.compose.foundation.layout.Column(androidx.compose.ui.Modifier, androidx.compose.foundation.layout.Arrangement.spacedBy(androidx.compose.ui.unit.Dp(12f))) { WaarBenIk((r.activity.application as LaadvrijApp).staat, w) } } }
    @Test fun waar1() = waar("h-waar", false, true); @Test fun waar2() = waar("h-waar-donker", true, true); @Test fun waar3() = waar("h-waar-buitenland", false, false)
    @Test @Config(sdk = [34], qualifiers = "w320dp-h1500dp-xhdpi", fontScale = 1.5f) fun waarKlein() = waar("h-waar-klein", false, true)
    @Test fun palen() { Palen.lees(r.activity.resources.openRawResource(R.raw.palen)); los("h-palen", false) { androidx.compose.foundation.layout.Column(androidx.compose.ui.Modifier, androidx.compose.foundation.layout.Arrangement.spacedBy(androidx.compose.ui.unit.Dp(12f))) { Vlak { (Palen.zoek("A2 173,5") + Palen.zoek("N311 5")).forEach { PaalRegel(it) {} } } } } }
}
