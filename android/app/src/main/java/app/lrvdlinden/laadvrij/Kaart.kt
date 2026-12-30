package app.lrvdlinden.laadvrij

import android.Manifest
import android.annotation.SuppressLint
import android.graphics.Canvas
import android.graphics.ColorMatrixColorFilter
import android.graphics.Paint
import android.graphics.Point
import android.graphics.RectF
import android.view.MotionEvent
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.*
import androidx.compose.foundation.*
import androidx.compose.foundation.gestures.detectVerticalDragGestures
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Favorite
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.res.ResourcesCompat
import kotlinx.coroutines.delay
import org.osmdroid.config.Configuration
import org.osmdroid.events.DelayedMapListener
import org.osmdroid.events.MapListener
import org.osmdroid.events.ScrollEvent
import org.osmdroid.events.ZoomEvent
import org.osmdroid.tileprovider.tilesource.OnlineTileSourceBase
import org.osmdroid.util.GeoPoint
import org.osmdroid.util.MapTileIndex
import org.osmdroid.views.CustomZoomButtonsController
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.Overlay

private object Pdok : OnlineTileSourceBase("pdok-grijs", 6, 19, 256, ".png", arrayOf("https://service.pdok.nl/brt/achtergrondkaart/wmts/v2_0/standaard/EPSG:3857/"), "Kaart: PDOK, Kadaster") {
    override fun getTileURLString(i: Long) = baseUrl + MapTileIndex.getZoom(i) + "/" + MapTileIndex.getX(i) + "/" + MapTileIndex.getY(i) + ".png"
}

/** Tekent alle palen in één laag: snel, ook met honderden pinnen. */
private class PaalLaag(c: android.content.Context, val tik: (Paal?) -> Unit, val zoomIn: (Double, Double) -> Unit) : Overlay() {
    class Pin(val p: Paal, val prijs: String?, val klasse: Prijsklasse?, val beste: Boolean)
    var pinnen = emptyList<Pin>(); var gekozen: String? = null; var hier: Pair<Double, Double>? = null
    private val d = c.resources.displayMetrics.density; private val punt = Point()
    private val verf = Paint(Paint.ANTI_ALIAS_FLAG)
    private val tekst = Paint(Paint.ANTI_ALIAS_FLAG).apply { textAlign = Paint.Align.CENTER; typeface = ResourcesCompat.getFont(c, R.font.figtree_bold) }
    private fun groepen(m: MapView): List<List<Pin>> {
        if (m.zoomLevelDouble >= 15.0) return pinnen.map { listOf(it) }
        val cel = 58 * d
        return pinnen.groupBy { m.projection.toPixels(GeoPoint(it.p.lat, it.p.lon), punt); Math.floorDiv(punt.x - m.projection.toPixels(GeoPoint(53.0, 5.0), Point()).x, cel.toInt()) to Math.floorDiv(punt.y - m.projection.toPixels(GeoPoint(53.0, 5.0), Point()).y, cel.toInt()) }.values.toList()
    }
    private fun plek(m: MapView, g: List<Pin>): Point { m.projection.toPixels(GeoPoint(g.map { it.p.lat }.average(), g.map { it.p.lon }.average()), punt); return punt }
    override fun draw(c: Canvas, m: MapView, schaduw: Boolean) {
        if (schaduw) return
        hier?.let { m.projection.toPixels(GeoPoint(it.first, it.second), punt); verf.style = Paint.Style.FILL; verf.color = 0x332A6FDB; c.drawCircle(punt.x.toFloat(), punt.y.toFloat(), 22 * d, verf); verf.color = -1; c.drawCircle(punt.x.toFloat(), punt.y.toFloat(), 10 * d, verf); verf.color = 0xFF2A6FDB.toInt(); c.drawCircle(punt.x.toFloat(), punt.y.toFloat(), 7 * d, verf) }
        val gr = groepen(m).sortedBy { g -> if (g.any { it.p.id == gekozen }) 2 else if (g.any { it.beste }) 1 else 0 }
        for (g in gr) {
            plek(m, g); val x = punt.x.toFloat(); val y = punt.y.toFloat()
            if (x < -60 * d || y < -60 * d || x > m.width + 60 * d || y > m.height + 80 * d) continue
            val pin = g.singleOrNull(); val vrij = g.count { it.p.isVrij } > 0; val kies = pin?.p?.id == gekozen
            var vlak = if (vrij) Paars.toArgb() else 0xFFFFE6D1.toInt(); var voor = if (vrij) -1 else Bruin.toArgb(); var rand = if (vrij) -1 else Bruin.toArgb()
            val t = if (pin == null) "${g.sumOf { it.p.vrij }}" else pin.prijs ?: "${pin.p.vrij}"
            if (pin?.prijs != null) { val k = when (pin.klasse) { Prijsklasse.LAAG -> Limoen.toArgb() to 0xFF1C1533.toInt(); Prijsklasse.HOOG -> Oranje.toArgb() to 0xFF1C1533.toInt(); else -> 0xFFC9BAF3.toInt() to 0xFF1C1533.toInt() }; vlak = k.first; voor = k.second; rand = -1 }
            if (kies) { vlak = 0xFF1C1533.toInt(); voor = Limoen.toArgb(); rand = Limoen.toArgb() }
            tekst.textSize = (if (pin?.prijs != null) 13.5f else 16f) * d; tekst.color = voor
            val r = (if (pin == null) 21 else 17) * d; val b = maxOf(r, tekst.measureText(t) / 2 + 9 * d); val cy = if (pin == null) y else y - r - 8 * d
            verf.style = Paint.Style.FILL; verf.color = rand
            if (pin != null) { val pad = android.graphics.Path().apply { moveTo(x, y); lineTo(x - 7 * d, cy + r - 3 * d); lineTo(x + 7 * d, cy + r - 3 * d); close() }; c.drawPath(pad, verf) }
            c.drawRoundRect(RectF(x - b - 2.5f * d, cy - r - 2.5f * d, x + b + 2.5f * d, cy + r + 2.5f * d), r + 3 * d, r + 3 * d, verf)
            verf.color = vlak; c.drawRoundRect(RectF(x - b, cy - r, x + b, cy + r), r, r, verf)
            c.drawText(t, x, cy - (tekst.descent() + tekst.ascent()) / 2, tekst)
            if (pin?.beste == true && !kies) { verf.color = 0xFF1C1533.toInt(); tekst.textSize = 10.5f * d; tekst.color = Limoen.toArgb(); val w = tekst.measureText("Goedkoopst") / 2 + 7 * d; c.drawRoundRect(RectF(x - w, cy - r - 19 * d, x + w, cy - r - 2 * d), 9 * d, 9 * d, verf); c.drawText("Goedkoopst", x, cy - r - 7 * d, tekst) }
        }
    }
    override fun onSingleTapConfirmed(e: MotionEvent, m: MapView): Boolean {
        val g = groepen(m).map { it to plek(m, it).let { p -> val dy = p.y - (if (it.size == 1) 24 * d else 0f) - e.y; val dx = p.x - e.x; Math.hypot(dx.toDouble(), dy.toDouble()) } }.minByOrNull { it.second }
        if (g == null || g.second > 34 * d) { tik(null); return false }
        if (g.first.size == 1) tik(g.first[0].p) else zoomIn(g.first.map { it.p.lat }.average(), g.first.map { it.p.lon }.average())
        return true
    }
}

val KAART_DONKER = floatArrayOf(-.62f, 0f, 0f, 0f, 190f, 0f, -.64f, 0f, 0f, 186f, 0f, 0f, -.56f, 0f, 205f, 0f, 0f, 0f, 1f, 0f)
fun osmKaart(c: android.content.Context): MapView {
    Configuration.getInstance().apply { userAgentValue = "Laadvrij/${BuildConfig.VERSION_NAME}"; osmdroidBasePath = c.filesDir; osmdroidTileCache = c.cacheDir.resolve("kaart") }
    return MapView(c).apply { setTileSource(Pdok); isTilesScaledToDpi = true; setMultiTouchControls(true); zoomController.setVisibility(CustomZoomButtonsController.Visibility.NEVER); minZoomLevel = 7.0; maxZoomLevel = 19.5
        setScrollableAreaLimitDouble(org.osmdroid.util.BoundingBox(54.2, 8.2, 50.2, 2.4)) }
}

@SuppressLint("ClickableViewAccessibility")
@Composable fun KaartBeeld(staat: Staat, m: Modifier, kaal: Boolean = false) {
    val c = LocalContext.current; val donker = K.donker
    val kaart = remember { osmKaart(c).apply { controller.setZoom(staat.zoom); controller.setCenter(GeoPoint(staat.midden.first, staat.midden.second)) } }
    val laag = remember { PaalLaag(c, { if (it == null) staat.gekozen = null else { staat.kies(it); staat.naarPaal(it, staat.zoom) } }, { la, lo -> staat.doel = Triple(la, lo, kaart.zoomLevelDouble + 2) }) }
    DisposableEffect(Unit) {
        fun melden() { if (kaal || kaart.width == 0) return; staat.midden = kaart.mapCenter.latitude to kaart.mapCenter.longitude; staat.zoom = kaart.zoomLevelDouble; val b = kaart.boundingBox; staat.kaartBewogen(Kaartvak(b.lonWest, b.latSouth, b.lonEast, b.latNorth)) }
        kaart.overlays.add(laag)
        kaart.addMapListener(DelayedMapListener(object : MapListener { override fun onScroll(e: ScrollEvent?): Boolean { melden(); return false }; override fun onZoom(e: ZoomEvent?): Boolean { melden(); return false } }, 200))
        kaart.addOnFirstLayoutListener { _, _, _, _, _ -> melden() }
        kaart.onResume(); onDispose { kaart.onPause(); kaart.onDetach() }
    }
    LaunchedEffect(staat.doel) { staat.doel?.let { (la, lo, z) -> kaart.controller.animateTo(GeoPoint(la, lo), z.coerceAtMost(18.5), 700L); staat.doel = null } }
    val pinnen = pinnen(staat)
    AndroidView({ kaart }, m) { v ->
        v.overlayManager.tilesOverlay.setColorFilter(if (donker) ColorMatrixColorFilter(KAART_DONKER) else null)
        v.overlayManager.tilesOverlay.loadingBackgroundColor = if (donker) 0xFF201838.toInt() else 0xFFECEAF2.toInt()
        if (kaal) { v.overlayManager.tilesOverlay.isEnabled = false; v.setBackgroundColor(0) }
        laag.pinnen = pinnen.map { PaalLaag.Pin(it.p, it.prijs, it.klasse, it.beste) }; laag.gekozen = staat.gekozen?.id; laag.hier = staat.hier; v.invalidate()
    }
}

class PinData(val p: Paal, val prijs: String?, val klasse: Prijsklasse?, val beste: Boolean)
@Composable fun pinnen(staat: Staat): List<PinData> {
    val zicht = staat.palen.filter { it.totaal > 0 && staat.filter.past(it) }
    if (!staat.prijzen) return zicht.map { PinData(it, null, null, false) }
    val prijs = zicht.mapNotNull { p -> staat.perKwh(p)?.let { p.id to it } }.toMap(); val klas = prijsklassen(prijs)
    val laagst = prijs.values.minOrNull(); val beste = zicht.firstOrNull { it.isVrij && prijs[it.id] == laagst }?.id
    return zicht.map { PinData(it, prijs[it.id]?.let(::euro) ?: "?", klas[it.id], it.id == beste && klas[it.id] == Prijsklasse.LAAG) }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun KaartScherm(staat: Staat, s: Stand, kaart: @Composable (Modifier) -> Unit) {
    var q by remember { mutableStateOf("") }; var adressen by remember { mutableStateOf<List<Adres>?>(null) }; var zoekt by remember { mutableStateOf(false) }; var filters by remember { mutableStateOf(false) }; var lijst by remember { mutableStateOf(false) }; var code by remember { mutableStateOf(false) }
    val focus = LocalFocusManager.current
    val vraag = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { staat.locatie(true) }
    LaunchedEffect(q) { if (q.length < 3) adressen = null else { delay(300); adressen = runCatching { Net.zoek(q) }.getOrElse { if (it is kotlinx.coroutines.CancellationException) throw it; emptyList() } } }
    fun ga(a: Adres) { staat.gekozen = null; staat.doel = Triple(a.lat, a.lon, 16.0); q = ""; focus.clearFocus() }
    Box(Modifier.fillMaxSize()) {
        kaart(Modifier.fillMaxSize())
        Column(Modifier.statusBarsPadding().padding(14.dp, 10.dp).widthIn(max = 560.dp), Arrangement.spacedBy(10.dp)) {
            Column(Modifier.fillMaxWidth().glas(K, RoundedCornerShape(24.dp))) {
                Row(Modifier.heightIn(min = 54.dp).padding(start = 16.dp, end = 4.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) {
                    Icon(Icons.Outlined.Search, null, tint = K.accent)
                    BasicTextField(q, { q = it }, Modifier.weight(1f), singleLine = true, textStyle = TextStyle(fontFamily = Figtree, fontSize = 17.sp, color = K.tekst), cursorBrush = SolidColor(K.accent),
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search), keyboardActions = KeyboardActions { adressen?.firstOrNull()?.let(::ga) },
                        decorationBox = { if (q.isEmpty()) Text("Zoek een straat of plaats", color = K.grijs, fontSize = 17.sp); it() })
                    if (q.isNotEmpty()) IconButton({ q = "" }) { Icon(Icons.Outlined.Close, "Wis de zoekopdracht", tint = K.grijs) } else if (staat.laden) CircularProgressIndicator(Modifier.padding(end = 14.dp).size(18.dp), K.accent, 2.dp)
                    if (q.isEmpty()) IconButton({ code = true }) { Icon(Icons.Outlined.QrCodeScanner, "Paal zoeken met een QR-code of paalnummer", tint = K.accent) }
                }
                adressen?.let { l -> if (l.isEmpty()) Klein("Niets gevonden. Probeer straat en plaats.", Modifier.padding(16.dp, 0.dp, 16.dp, 16.dp)) else l.take(5).forEach { a -> Text(a.naam, Modifier.fillMaxWidth().clickable { ga(a) }.padding(16.dp, 12.dp)) } }
            }
            Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp), Alignment.Top) {
                Row(Modifier.glas(K, RoundedCornerShape(24.dp)).padding(4.dp)) { listOf(false to "Plekken", true to "Prijzen").forEach { (w, t) -> val aan = staat.prijzen == w
                    Text(t, Modifier.clip(CircleShape).background(if (aan) (if (K.donker) Limoen else Paars) else androidx.compose.ui.graphics.Color.Transparent).clickable(role = Role.Tab) { staat.toonPrijzen(w) }.padding(15.dp, 9.dp), if (aan) (if (K.donker) Inkt else androidx.compose.ui.graphics.Color.White) else K.tekst, fontWeight = FontWeight.Bold, fontSize = 15.sp) } }
                Spacer(Modifier.weight(1f))
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    GlasKnop(Icons.Outlined.AssistantDirection, "Navigeren naar een adres") { zoekt = true }
                    GlasKnop(Icons.Outlined.Tune, "Filters", actief = staat.filter.aantal > 0) { filters = true }
                    GlasKnop(Icons.Outlined.Check, "Alleen palen met een vrije plek", actief = staat.filter.alleenVrij) { staat.filter = staat.filter.copy(alleenVrij = !staat.filter.alleenVrij) }
                    GlasKnop(Icons.Outlined.NearMe, "Naar mijn locatie") { if (staat.magLocatie()) staat.locatie(true) else vraag.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) }
                }
            }
        }
        Column(Modifier.align(Alignment.BottomCenter).navigationBarsPadding().padding(14.dp, 0.dp, 14.dp, BALK_HOOGTE - 2.dp).widthIn(max = 560.dp), Arrangement.spacedBy(8.dp)) {
            Text("PDOK, Kadaster", Modifier.clip(RoundedCornerShape(6.dp)).background(K.glas).padding(6.dp, 1.dp), K.grijs, fontSize = 11.sp, lineHeight = 15.sp)
            staat.fout?.let { f -> Row(Modifier.fillMaxWidth().glas(K, RoundedCornerShape(18.dp)).clickable { staat.fout = null; staat.herlaadKaart() }.padding(16.dp)) { Text("$f Tik om opnieuw te proberen.") } }
            val g = staat.gekozen
            AnimatedContent(g?.id, transitionSpec = { (slideInVertically { it / 2 } + fadeIn()) togetherWith (slideOutVertically { it / 2 } + fadeOut()) }, label = "kaart") { id ->
                val p = staat.gekozen?.takeIf { it.id == id }
                if (id != null && p != null) PaalKaart(staat, s, p) else if (id == null) {
                    val z = pinnen(staat)
                    Row(Modifier.fillMaxWidth().glas(K, RoundedCornerShape(24.dp)).clickable(!staat.teVer, role = Role.Button) { lijst = true }.padding(18.dp, 15.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
                        Box(Modifier.size(12.dp).clip(CircleShape).background(if (K.donker) Limoen else Paars))
                        Text(when { staat.teVer -> "Zoom in om laadpalen te zien"; z.isEmpty() && staat.laden -> "Palen zoeken"; z.isEmpty() -> "Geen palen in dit gebied"; else -> "${z.count { it.p.isVrij }} van ${z.size} palen vrij" }, Modifier.weight(1f), fontWeight = FontWeight.Bold)
                        if (!staat.teVer) Icon(Icons.Outlined.KeyboardArrowUp, "Toon de lijst", tint = K.grijs)
                    }
                }
            }
        }
    }
    if (zoekt) NaviZoek(staat) { zoekt = false }
    if (filters) ModalBottomSheet({ filters = false }, sheetState = rememberModalBottomSheetState(true), containerColor = K.grond) { Filters(staat) { filters = false } }
    if (code) CodeBlad(staat) { code = false }
    if (lijst) ModalBottomSheet({ lijst = false }, containerColor = K.grond) {
        val van = staat.hier?.takeIf { h -> staat.vak?.let { h.first in it.zuid..it.noord && h.second in it.west..it.oost } == true } ?: staat.midden
        val rijen = pinnen(staat).map { it.p to meters(van.first, van.second, it.p.lat, it.p.lon) }.sortedWith(compareBy({ if (staat.prijzen) staat.perKwh(it.first) ?: 99.0 else 0.0 }, { it.second }))
        Groot(if (staat.prijzen) "Goedkoopste eerst" else "In de buurt", Modifier.padding(20.dp, 0.dp, 20.dp, 6.dp), maat = 28)
        LazyColumn(contentPadding = PaddingValues(20.dp, 0.dp, 20.dp, 30.dp)) { items(rijen, { it.first.id }) { (p, m) -> PaalRij(p, listOf(standTekst(p.vrij, p.totaal), afstand(m)).joinToString(", "), staat.perKwh(p)?.let(::euro)) { lijst = false; staat.kies(p); staat.naarPaal(p, maxOf(staat.zoom, 16.0)) } } }
    }
}

@Composable fun PaalKaart(staat: Staat, s: Stand, p: Paal) {
    val c = LocalContext.current; val vraag = metMeldingen(); var open by remember(p.id) { mutableStateOf(false) }; val fav = s.favorieten.any { it.id == p.id }; val wacht = s.wacht?.plek?.id == p.id
    Column(Modifier.fillMaxWidth().glas(K.copy(glas = K.grond), RoundedCornerShape(28.dp)).heightIn(max = 520.dp).verticalScroll(rememberScrollState(), open).padding(16.dp, 0.dp, 16.dp, 16.dp), Arrangement.spacedBy(12.dp)) {
        Box(Modifier.fillMaxWidth().height(26.dp).pointerInput(p.id) { detectVerticalDragGestures { _, dy -> if (dy < -6) open = true else if (dy > 10) { if (open) open = false else staat.gekozen = null } } }.clickable(onClickLabel = if (open) "Inklappen" else "Meer tonen") { open = !open }, Alignment.Center) { Box(Modifier.size(38.dp, 5.dp).clip(CircleShape).background(K.lijn)) }
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) { Groot(p.naam, maat = 25, regels = 2); Klein(listOfNotNull(p.aanbieder.ifEmpty { null }, staat.hier?.let { afstand(meters(it.first, it.second, p.lat, p.lon)) }).joinToString(", ")) }
            IconButton({ staat.opslag.favoriet(p.plek()); staat.ververs() }) { Icon(if (fav) Icons.Filled.Favorite else Icons.Outlined.FavoriteBorder, if (fav) "Geen vaste paal meer" else "Maak dit mijn vaste paal", tint = K.accent) }
            IconButton({ staat.gekozen = null }) { Icon(Icons.Outlined.Close, "Sluiten", tint = K.grijs) }
        }
        Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(if (p.isVrij) K.vrijVlak else K.bezetVlak).padding(14.dp, 11.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) {
            Text(if (p.isVrij) "Vrij" else "Bezet", color = if (p.isVrij) K.vrijTekst else K.bezetTekst, fontFamily = Bricolage, fontWeight = FontWeight.Bold, fontSize = 22.sp)
            Text(geleden(p.gewijzigd), Modifier.weight(1f), if (p.isVrij) K.tekst else K.bezetKlein, fontSize = 15.sp, textAlign = androidx.compose.ui.text.style.TextAlign.End)
        }
        StoringRegel(staat.storing[p.id])
        Cijfers(p, staat.perKwh(p))
        Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(10.dp)) {
            Knop("Navigeren", Modifier.weight(1f), Icons.Outlined.Navigation, stil = !p.isVrij) { staat.rijd(p.plek()) }
            if (wacht) Knop("Stop", Modifier.weight(1f), Icons.Outlined.NotificationsActive, stil = true) { WachtService.stop(c) }
            else if (!p.isVrij) Knop("Waarschuw mij", Modifier.weight(1.25f), Icons.Outlined.Notifications) { vraag { WachtService.start(c, p.plek()) } }
        }
        if (open) {
            Vlak { p.aansluitingen.forEach { a -> Row(Modifier.padding(vertical = 5.dp)) { Column(Modifier.weight(1f)) { Text("${a.stekker.naam}, ${a.kw} kW", fontWeight = FontWeight.Bold); Klein(if (a.kabel) "Kabel zit aan de paal" else "Eigen kabel nodig") }; Text("${a.vrij} van ${a.totaal} vrij", fontWeight = FontWeight.SemiBold) } } }
            PrijsKaart(staat.prijs(p))
            DrukteKaart(staat.drukte[p.id], p)
            LaadtijdKaart(staat, s, p)
            Kosten(p, staat.prijs(p), s.passen)
            Vlak(ruimte = 6.dp) { Regel(Icons.Outlined.Route, "Plan een route hierheen", "Met laadstops onderweg") { staat.planNaar(p) }; MeldRegel(staat, p) }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable fun Filters(staat: Staat, klaar: () -> Unit) = Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(20.dp, 0.dp, 20.dp, 28.dp), Arrangement.spacedBy(14.dp)) {
    val f = staat.filter
    Groot("Filters", maat = 28)
    Vlak { Schakel("Alleen vrije palen", "Verberg palen waar alles bezet is", f.alleenVrij) { staat.filter = f.copy(alleenVrij = it) } }
    Text("Stekker", fontWeight = FontWeight.Bold)
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf(Stekker.TYPE2, Stekker.CCS, Stekker.CHADEMO).forEach { x -> Pil(x.naam, x in f.stekkers) { staat.filter = f.copy(stekkers = if (x in f.stekkers) f.stekkers - x else f.stekkers + x) } } }
    Text("Minimaal vermogen", fontWeight = FontWeight.Bold)
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) { listOf(0, 11, 22, 50, 150, 300).forEach { w -> Pil(if (w == 0) "Alles" else "$w kW", f.minKw == w) { staat.filter = f.copy(minKw = w) } } }
    val namen = remember(staat.palen) { staat.palen.filter { it.aanbieder.isNotEmpty() }.groupingBy { it.aanbieder }.eachCount() }
    if (namen.isNotEmpty() || f.aanbieders.isNotEmpty()) { Text("Aanbieder", fontWeight = FontWeight.Bold); AanbiederKeuze(namen, f.aanbieders) { staat.filter = f.copy(aanbieders = it) } }
    Row(Modifier.padding(top = 6.dp), Arrangement.spacedBy(10.dp)) { Knop("Wissen", Modifier.weight(1f), stil = true) { staat.filter = Filter() }; Knop("Klaar", Modifier.weight(1f), klik = klaar) }
}
