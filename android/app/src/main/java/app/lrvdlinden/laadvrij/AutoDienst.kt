package app.lrvdlinden.laadvrij

import android.app.Presentation
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Canvas
import android.hardware.display.DisplayManager
import android.hardware.display.VirtualDisplay
import android.net.Uri
import androidx.car.app.AppManager
import androidx.car.app.CarAppService
import androidx.car.app.CarContext
import androidx.car.app.CarToast
import androidx.car.app.Screen
import androidx.car.app.Session
import androidx.car.app.SurfaceCallback
import androidx.car.app.SurfaceContainer
import androidx.car.app.model.*
import androidx.car.app.navigation.NavigationManager
import androidx.car.app.navigation.NavigationManagerCallback
import androidx.car.app.navigation.model.*
import androidx.car.app.validation.HostValidator
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.drawscope.CanvasDrawScope
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.LayoutDirection
import androidx.core.graphics.drawable.IconCompat
import androidx.lifecycle.DefaultLifecycleObserver
import androidx.lifecycle.LifecycleOwner
import androidx.lifecycle.lifecycleScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.util.TimeZone

/** Android Auto. Alleen te zien als de app uit Google Play komt, of met 'onbekende bronnen' aan bij de ontwikkelaarsinstellingen van Android Auto. */
class AutoDienst : CarAppService() {
    override fun createHostValidator(): HostValidator = if (applicationInfo.flags and android.content.pm.ApplicationInfo.FLAG_DEBUGGABLE != 0) HostValidator.ALLOW_ALL_HOSTS_VALIDATOR
        else HostValidator.Builder(applicationContext).addAllowedHosts(androidx.car.app.R.array.hosts_allowlist_sample).build()
    override fun onCreateSession(): Session = AutoSessie()
}

class AutoSessie : Session() {
    private var kaart: AutoKaart? = null
    override fun onCarConfigurationChanged(n: android.content.res.Configuration) { kaart?.opnieuw() }
    override fun onCreateScreen(i: Intent): Screen {
        val staat = (carContext.applicationContext as LaadvrijApp).staat; staat.ververs(); staat.locatie(false)
        kaart = AutoKaart(carContext, staat.rit, lifecycle); leesBestemming(i, staat); return AutoScherm(carContext, staat)
    }
    override fun onNewIntent(i: Intent) = leesBestemming(i, (carContext.applicationContext as LaadvrijApp).staat)
    /** "Navigeer naar ..." via de Assistent komt binnen als geo:0,0?q=lat,lon(naam). */
    private fun leesBestemming(i: Intent, staat: Staat) {
        if (i.action != CarContext.ACTION_NAVIGATE) return; val u: Uri = i.data ?: return; val t = Uri.decode(u.encodedSchemeSpecificPart.orEmpty())
        val m = Regex("""(-?\d+\.\d+),\s*(-?\d+\.\d+)(?:\(([^)]*)\))?""").findAll(t).firstOrNull { it.groupValues[1].toDouble() != 0.0 }
        if (m != null) staat.rit.begin(Plek("adres", m.groupValues[3].ifEmpty { "Bestemming" }, m.groupValues[1].toDouble(), m.groupValues[2].toDouble()))
        else Regex("""q=([^&]+)""").find(t)?.let { q -> lifecycleScope.launch { zoekOveral(carContext, q.groupValues[1].replace('+', ' ')).firstOrNull()?.let { staat.rit.begin(Plek("adres", it.naam, it.lat, it.lon)) } } }
    }
}

/** Tekent dezelfde kaart als op de telefoon op een los tekenvlak. */
class KaartOpVlak(private val c: android.content.Context, private val rit: Rit, private val scope: kotlinx.coroutines.CoroutineScope) {
    private var scherm: VirtualDisplay? = null; private var laag: Presentation? = null; private var taak: kotlinx.coroutines.Job? = null; private var maat = 0 to 0
    var kaart: RitKaart? = null; private set
    fun open(vlak: android.view.Surface, w: Int, h: Int, dpi: Int, donker: Boolean) {
        dicht(); if (w <= 0 || h <= 0) return; maat = w to h
        val d = c.getSystemService(DisplayManager::class.java).createVirtualDisplay("laadvrij", w, h, dpi, vlak, DisplayManager.VIRTUAL_DISPLAY_FLAG_OWN_CONTENT_ONLY or DisplayManager.VIRTUAL_DISPLAY_FLAG_PRESENTATION) ?: return; scherm = d
        val p = Presentation(c, d.display); laag = p; val k = RitKaart(p.context, rit, donker, dpi / 160f); kaart = k; k.rand = intArrayOf(w * 2 / 5, 40, 60, 60); p.setContentView(k.view); p.show(); k.start()
        taak = scope.launch { snapshotFlow { listOf(rit.tik, rit.lijn, rit.keuze, rit.fase, rit.overzicht) }.collect { k.werkBij() } }
    }
    fun vrijVlak(r: android.graphics.Rect) { val (w, h) = maat; if (w > 0 && !r.isEmpty) kaart?.rand = intArrayOf(r.left + 20, r.top + 20, w - r.right + 20, h - r.bottom + 20) }
    fun dicht() { taak?.cancel(); taak = null; kaart?.stop(); kaart = null; laag?.dismiss(); laag = null; scherm?.release(); scherm = null }
}

/** De kaart achter de panelen van Android Auto. */
private class AutoKaart(private val c: CarContext, private val rit: Rit, l: androidx.lifecycle.Lifecycle) : SurfaceCallback, DefaultLifecycleObserver {
    private var k: KaartOpVlak? = null; private var vlak: SurfaceContainer? = null; private var vrij: android.graphics.Rect? = null
    init { l.addObserver(this) }
    override fun onCreate(owner: LifecycleOwner) { k = KaartOpVlak(c, rit, owner.lifecycleScope); c.getCarService(AppManager::class.java).setSurfaceCallback(this) }
    override fun onDestroy(owner: LifecycleOwner) { k?.dicht() }
    override fun onSurfaceAvailable(s: SurfaceContainer) { vlak = s; s.surface?.let { k?.open(it, s.width, s.height, s.dpi, c.isDarkMode) }; vrij?.let { k?.vrijVlak(it) } }
    override fun onStableAreaChanged(r: android.graphics.Rect) { vrij = r; k?.vrijVlak(r) }
    /** Dag en nacht wisselen. */
    fun opnieuw() { vlak?.let(::onSurfaceAvailable) }
    override fun onScroll(x: Float, y: Float) { if (rit.fase == Fase.RIJDEN) k?.kaart?.los = true }
    override fun onSurfaceDestroyed(s: SurfaceContainer) { vlak = null; k?.dicht() }
}

private fun meet(m: Double): Distance = if (m >= 950) Distance.create(if (m >= 9950) Math.round(m / 1000).toDouble() else Math.round(m / 100) / 10.0, if (m >= 9950) Distance.UNIT_KILOMETERS else Distance.UNIT_KILOMETERS_P1) else Distance.create(Math.round(m / 10) * 10.0, Distance.UNIT_METERS)
private fun beeld(b: Bitmap) = CarIcon.Builder(IconCompat.createWithBitmap(b)).build()
private fun teken(w: Int, h: Int, f: androidx.compose.ui.graphics.drawscope.DrawScope.() -> Unit): Bitmap { val b = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888); CanvasDrawScope().draw(Density(1f), LayoutDirection.Ltr, androidx.compose.ui.graphics.Canvas(b.asImageBitmap()), androidx.compose.ui.geometry.Size(w.toFloat(), h.toFloat()), f); return b }

private class AutoScherm(c: CarContext, private val staat: Staat) : Screen(c), DefaultLifecycleObserver {
    private val rit = staat.rit; private val nav = c.getCarService(NavigationManager::class.java); private var laatste = 0L; private var gemeld: Voorstel? = null; private var bezig = false; private var stappen: Pair<Voortgang, Int>? = null; private var stapBeeld: Step? = null
    private var vrij: List<Paal> = emptyList()
    init { lifecycle.addObserver(this) }
    override fun onCreate(owner: LifecycleOwner) {
        nav.setNavigationManagerCallback(object : NavigationManagerCallback { override fun onStopNavigation() { rit.stop() } })
        lifecycleScope.launch { snapshotFlow { listOf(rit.fase, rit.keuze, rit.voorstel, rit.stil, rit.zoekt, rit.v?.stap, rit.v?.straks?.id, rit.bereik.toMap(), rit.stops.size, rit.bijStop, rit.overzicht) }.collect { meldStand(); invalidate() } }
        lifecycleScope.launch { snapshotFlow { rit.tik }.collect { if (rit.fase == Fase.RIJDEN && System.currentTimeMillis() - laatste > 1500) { laatste = System.currentTimeMillis(); reisstand(); invalidate() } } }
        lifecycleScope.launch { while (true) { staat.hier?.let { (la, lo) -> runCatching { Net.rond(la, lo, 4000.0) }.onSuccess { l -> vrij = l.filter { it.isVrij && staat.filter.past(it) }.take(6); invalidate() } }; delay(if (staat.hier == null) 3000 else 60_000) } }
    }
    override fun onDestroy(owner: LifecycleOwner) { if (bezig) runCatching { nav.navigationEnded() } }
    private fun meldStand() {
        val nu = rit.fase == Fase.RIJDEN; if (nu != bezig) { bezig = nu; runCatching { if (nu) nav.navigationStarted() else nav.navigationEnded() } }
        val x = rit.voorstel; if (x != null && x !== gemeld) { gemeld = x
            val a = Alert.Builder(x.hashCode(), CarText.create(x.kop), 20_000).setSubtitle(CarText.create(x.tekst)).setIcon(beeld(teken(96, 96) { DrawScopeStap(NaviStap("laadstop", "recht", "", "", "", "", null, 0, null, 0, 0, 0), this, Color.White, Limoen) }))
                .addAction(Action.Builder().setTitle(x.ja).setFlags(Action.FLAG_PRIMARY).setOnClickListener { rit.neemVoorstel() }.build()).addAction(Action.Builder().setTitle("Blijf").setOnClickListener { rit.wijsAf() }.build()).build()
            runCatching { carContext.getCarService(AppManager::class.java).showAlert(a) } }
    }
    private fun duurNaar(s: Int, m: Double) = TravelEstimate.Builder(meet(m), DateTimeWithZone.create(System.currentTimeMillis() + s * 1000L, TimeZone.getDefault())).setRemainingTimeSeconds(s.toLong()).setRemainingTimeColor(if (rit.v?.komend?.any { it.soort == "file" } == true) CarColor.YELLOW else CarColor.GREEN).build()
    private fun reisstand() { val g = rit.v ?: return; runCatching { nav.updateTrip(Trip.Builder().addStep(stap(g), duurNaar((g.totStap / maxOf(3.0, g.kmu / 3.6)).toInt(), g.totStap)).addDestination(Destination.Builder().setName(rit.doel?.naam ?: "Bestemming").build(), duurNaar(rit.restSeconden, g.restMeters)).build()) } }

    override fun onGetTemplate(): Template = when (rit.fase) { Fase.UIT -> kies(); Fase.KIEZEN -> routes(); Fase.RIJDEN -> rijden(); Fase.ZOEKEN -> bericht(null); Fase.FOUT -> bericht(rit.fout); Fase.ER -> bericht("Je bent er") }

    private fun balk(vararg a: Action) = ActionStrip.Builder().apply { a.forEach(::addAction) }.build()
    private fun knop(t: String, f: () -> Unit) = Action.Builder().setTitle(t).setOnClickListener { f() }.build()
    /** Zonder kaart erbij: een vaste paal of een vrije paal in de buurt. */
    private fun kies(): Template {
        val s = staat.opslag.stand.value; val l = ItemList.Builder().setNoItemsMessage("Laadpalen zoeken"); val bak = SpannableHier()
        val vast = s.favorieten.take(3).map { f -> Triple(f, staat.status[f.id]?.let { standTekst(it.vrij, it.totaal) } ?: "Vaste paal", f.lat to f.lon) }
        (vast + vrij.filter { v -> vast.none { it.first.id == v.id } }.map { Triple(it.plek(), "${standTekst(it.vrij, it.totaal)}, ${it.maxKw} kW", it.lat to it.lon) }).take(6).forEach { (p, t, q) ->
            val m = staat.hier?.let { meters(it.first, it.second, q.first, q.second) }
            l.addItem(Row.Builder().setTitle(if (m != null) bak.met(p.naam, m) else p.naam).addText(t).setOnClickListener { rit.begin(p) }.build()) }
        return PlaceListNavigationTemplate.Builder().setTitle("Laadpalen").setHeaderAction(Action.APP_ICON).setItemList(l.build()).setActionStrip(balk(knop("Zoeken") { screenManager.push(AutoZoek(carContext, staat)) })).build()
    }
    private class SpannableHier { fun met(t: String, m: Double): CharSequence = android.text.SpannableString("$t \u00b7  ").apply { setSpan(DistanceSpan.create(meet(m)), length - 1, length, android.text.Spanned.SPAN_INCLUSIVE_INCLUSIVE) } }
    private fun routes(): Template {
        val l = ItemList.Builder().setSelectedIndex(rit.keuze).setOnSelectedListener { rit.kies(it) }.setOnItemsVisibilityChangedListener { _, _ -> }
        rit.routes.forEachIndexed { i, r -> val b = rit.bereik[i]; val p = (b as? Bereik.Stops)?.plan; val s = r.totaal + (p?.let { (it.laden * 60).toInt() + it.stops.size * 300 } ?: 0)
            val t = android.text.SpannableString("  \u00b7 ${if (r.via.isEmpty()) "Route ${i + 1}" else "Via ${r.via}"}").apply { setSpan(DurationSpan.create(s.toLong()), 0, 1, android.text.Spanned.SPAN_INCLUSIVE_INCLUSIVE) }
            l.addItem(Row.Builder().setTitle(t).addText(if (p != null) "${p.stops.size} ${if (p.stops.size == 1) "laadstop" else "laadstops"}, ${Math.ceil(p.laden).toInt()} min laden" else if (r.vertraging >= 60) "${r.vertraging / 60} min file" else "Geen files").build()) }
        return RoutePreviewNavigationTemplate.Builder().setTitle(rit.doel?.naam ?: "Route").setHeaderAction(Action.BACK).setItemList(l.build()).setNavigateAction(knop("Start") { rit.start() }).build()
    }
    private fun bericht(t: String?): Template = NavigationTemplate.Builder().setActionStrip(balk(knop("Sluit") { rit.stop() })).apply { if (t == null) setNavigationInfo(RoutingInfo.Builder().setLoading(true).build()) else setNavigationInfo(MessageInfo.Builder(t).build()) }.build()

    private fun stap(g: Voortgang): Step {
        stapBeeld?.takeIf { stappen?.first === g && stappen?.second == g.stap }?.let { return it }
        val s = g.huidig; val b = Step.Builder(if (s.sub.isEmpty()) s.kop else "${s.kop}, ${s.sub}").setManeuver(Maneuver.Builder(manoeuvre(s)).apply { if (s.soort == "rotonde") setRoundaboutExitNumber(maxOf(1, s.rotonde)) }.setIcon(beeld(teken(128, 128) { DrawScopeStap(s, this, Color.White, Limoen) })).build())
        s.stroken?.let { l ->
            l.forEach { x -> b.addLane(Lane.Builder().apply { x.p.forEach { p -> addDirection(LaneDirection.create(richting(p), x.g && (x.p.size == 1 || (x.k ?: x.p.first()) == p))) } }.build()) }
            b.setLanesImage(beeld(teken(l.size * 74, 74) { l.forEachIndexed { i, x -> val deze = this; with(deze.drawContext.canvas) { save(); translate(i * 74f + 13, 13f) }; x.p.forEach { p -> drawPath(pijlPad(p, 48f), if (x.g) Limoen else Color(0x80FFFFFF), style = androidx.compose.ui.graphics.drawscope.Stroke(6.5f, cap = androidx.compose.ui.graphics.StrokeCap.Round, join = androidx.compose.ui.graphics.StrokeJoin.Round)) }; drawContext.canvas.restore() } }))
        }
        return b.build().also { stapBeeld = it; stappen = g to g.stap }
    }
    private fun richting(p: String) = when (p) { "licht_rechts" -> LaneDirection.SHAPE_SLIGHT_RIGHT; "rechts" -> LaneDirection.SHAPE_NORMAL_RIGHT; "scherp_rechts" -> LaneDirection.SHAPE_SHARP_RIGHT; "licht_links" -> LaneDirection.SHAPE_SLIGHT_LEFT; "links" -> LaneDirection.SHAPE_NORMAL_LEFT; "scherp_links" -> LaneDirection.SHAPE_SHARP_LEFT; "keer" -> LaneDirection.SHAPE_U_TURN_LEFT; else -> LaneDirection.SHAPE_STRAIGHT }
    private fun manoeuvre(s: NaviStap): Int { val r = "rechts" in s.pijl; val l = "links" in s.pijl
        return when (s.soort) { "rotonde" -> Maneuver.TYPE_ROUNDABOUT_ENTER_AND_EXIT_CCW; "aankomst", "laadstop" -> Maneuver.TYPE_DESTINATION; "vertrek" -> Maneuver.TYPE_DEPART; "afrit" -> if (l) Maneuver.TYPE_OFF_RAMP_SLIGHT_LEFT else Maneuver.TYPE_OFF_RAMP_SLIGHT_RIGHT; "oprit" -> if (l) Maneuver.TYPE_ON_RAMP_SLIGHT_LEFT else Maneuver.TYPE_ON_RAMP_SLIGHT_RIGHT
            "aanhouden" -> if (l) Maneuver.TYPE_KEEP_LEFT else if (r) Maneuver.TYPE_KEEP_RIGHT else Maneuver.TYPE_STRAIGHT; "invoegen" -> Maneuver.TYPE_MERGE_SIDE_UNSPECIFIED
            else -> when (s.pijl) { "licht_rechts" -> Maneuver.TYPE_TURN_SLIGHT_RIGHT; "rechts" -> Maneuver.TYPE_TURN_NORMAL_RIGHT; "scherp_rechts" -> Maneuver.TYPE_TURN_SHARP_RIGHT; "licht_links" -> Maneuver.TYPE_TURN_SLIGHT_LEFT; "links" -> Maneuver.TYPE_TURN_NORMAL_LEFT; "scherp_links" -> Maneuver.TYPE_TURN_SHARP_LEFT; "keer" -> Maneuver.TYPE_U_TURN_LEFT; else -> Maneuver.TYPE_STRAIGHT } } }
    private fun rijden(): Template {
        val g = rit.v ?: return bericht(null); val info = if (rit.zoekt) RoutingInfo.Builder().setLoading(true).build() else RoutingInfo.Builder().setCurrentStep(stap(g), meet(g.totStap)).build()
        val b = rit.bijStop
        return NavigationTemplate.Builder().setNavigationInfo(if (b != null) MessageInfo.Builder("Laad tot ${Math.ceil(b.tot).toInt()}%").setText("Ongeveer ${Math.ceil(b.minuten).toInt()} minuten").build() else info).setDestinationTravelEstimate(duurNaar(rit.restSeconden, g.restMeters)).setBackgroundColor(CarColor.createCustom(0xFF44209A.toInt(), 0xFF44209A.toInt()))
            .setActionStrip(balk(knop(if (rit.stil) "Stem aan" else "Stem uit") { rit.wisselStem() }, knop(if (rit.overzicht) "Rit" else "Overzicht") { rit.overzicht = !rit.overzicht }, knop("Stop") { rit.stop() })).build()
    }
}

private class AutoZoek(c: CarContext, private val staat: Staat) : Screen(c) {
    private var l: List<Adres>? = null; private var taak: kotlinx.coroutines.Job? = null
    private fun zoek(t: String) { taak?.cancel(); if (t.length < 3) { l = null; invalidate(); return }; taak = lifecycleScope.launch { delay(400); l = zoekOveral(carContext, t); invalidate() } }
    override fun onGetTemplate(): Template = SearchTemplate.Builder(object : SearchTemplate.SearchCallback { override fun onSearchTextChanged(t: String) = zoek(t); override fun onSearchSubmitted(t: String) = zoek(t) }).setHeaderAction(Action.BACK).setSearchHint("Adres of plaats").setShowKeyboardByDefault(true)
        .setItemList(ItemList.Builder().setNoItemsMessage(if (l == null) "Zoek waar je heen wilt" else "Niets gevonden").apply { l.orEmpty().take(6).forEach { a -> addItem(Row.Builder().setTitle(a.naam).setOnClickListener { screenManager.pop(); staat.rit.begin(Plek("adres", a.naam, a.lat, a.lon)) }.build()) } }.build()).build()
}
