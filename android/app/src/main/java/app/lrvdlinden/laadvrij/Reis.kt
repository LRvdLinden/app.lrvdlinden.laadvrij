package app.lrvdlinden.laadvrij

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Canvas
import android.graphics.ColorMatrixColorFilter
import android.graphics.Paint
import android.graphics.Path
import android.graphics.Point
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowBack
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.clipToBounds
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.res.ResourcesCompat
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import org.osmdroid.util.BoundingBox
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.Overlay
import java.util.Locale

/** Eén route met zijn plan; plan == null als de auto het niet haalt. */
data class ReisKeuze(val weg: Weg, val plan: Reisplan?)

class ReisStaat(private val staat: Staat, private val scope: CoroutineScope) {
    var van by mutableStateOf<Adres?>(null)          // null = mijn locatie
    var naar by mutableStateOf<Adres?>(null)
    var start by mutableFloatStateOf(80f)
    var aankomst by mutableFloatStateOf(15f)
    var minKW by mutableIntStateOf(50)
    var kou by mutableStateOf(java.time.LocalDate.now().monthValue.let { it >= 11 || it <= 3 })
    var aanbieders by mutableStateOf<Set<String>>(emptySet())
    var bezig by mutableStateOf(false)
    var fout by mutableStateOf<String?>(null)
    var uitslag by mutableStateOf<List<ReisKeuze>?>(null)
    var nr by mutableIntStateOf(0)
    var laders by mutableStateOf<List<Snellader>>(emptyList())
    private var ladersOp = 0L
    val live = mutableStateMapOf<String, Pair<Int, Int>>()     // vrij en totaal, vers opgehaald
    private var taak: Job? = null

    suspend fun haalLaders() { if (laders.isEmpty() || nuSec() - ladersOp > 600) { val l = Net.snelladers(); if (l.isNotEmpty()) { laders = l; ladersOp = nuSec() } } }

    fun bereken(auto: Auto) {
        val b = naar ?: return; val a = van ?: staat.hier?.let { Adres("Mijn locatie", it.first, it.second) }
        if (a == null) { fout = "We weten nog niet waar je bent. Zet je locatie aan of kies een vertrekpunt."; return }
        if (meters(a.lat, a.lon, b.lat, b.lon) < 500) { fout = "Vertrek en bestemming liggen op dezelfde plek."; return }
        taak?.cancel(); bezig = true; fout = null
        taak = scope.launch {
            try {
                haalLaders()
                if (laders.isEmpty()) fout = "De lijst met snelladers wordt nog gemaakt. Probeer het over een paar minuten opnieuw."
                else {
                    val wegen = Net.routes(a, b)
                    val q = ReisVraag(auto, start.toDouble(), aankomst.toDouble(), minKW, kou, aanbieders)
                    val l = withContext(Dispatchers.Default) { wegen.map { ReisKeuze(it, Planner.plan(it.lijn, it.km, it.minuten, laders, q)) }.sortedBy { it.plan?.totaal ?: (1e6 + it.weg.minuten) } }
                    live.clear(); nr = 0; uitslag = l; ververs(auto)
                }
            } catch (e: kotlinx.coroutines.CancellationException) { throw e }
            catch (e: ServerFout) { fout = e.tekst ?: "De routeplanner werkt nu even niet. Probeer het zo opnieuw." }
            catch (e: Exception) { fout = "Geen internetverbinding. Probeer het zo opnieuw." }
            bezig = false
        }
    }
    /** Verse stand van de gekozen laadstops. */
    private fun ververs(auto: Auto) = scope.launch {
        uitslag.orEmpty().flatMap { it.plan?.stops.orEmpty() }.map { it.lader }.distinctBy { it.id }.forEach { x ->
            runCatching { Net.rond(x.lat, x.lon, 60.0).firstOrNull { it.id == x.id } }.getOrNull()?.let { p ->
                val a = p.aansluitingen.filter { it.kw >= 50 && it.stekker == (if (auto.stekker == "chademo") Stekker.CHADEMO else Stekker.CCS) }
                if (a.isNotEmpty()) live[x.id] = a.sumOf { it.vrij } to a.sumOf { it.totaal }
            }
        }
    }
    /** Google Maps met alle stops; zonder vertrekpunt begint hij waar je bent. */
    fun maps(): Uri { val b = naar!!; fun p(la: Double, lo: Double) = String.format(Locale.ROOT, "%.5f,%.5f", la, lo)
        val u = Uri.parse("https://www.google.com/maps/dir/").buildUpon().appendQueryParameter("api", "1").appendQueryParameter("destination", p(b.lat, b.lon)).appendQueryParameter("travelmode", "driving")
        van?.let { u.appendQueryParameter("origin", p(it.lat, it.lon)) }
        uitslag?.getOrNull(nr)?.plan?.stops?.take(9)?.takeIf { it.isNotEmpty() }?.let { l -> u.appendQueryParameter("waypoints", l.joinToString("|") { p(it.lader.lat, it.lader.lon) }) }
        return u.build() }
}

@Composable fun ReisScherm(staat: Staat, s: Stand, kaart: @Composable (Modifier) -> Unit) { if (staat.reis.uitslag == null) ReisVragen(staat, s) else ReisUitslag(staat, kaart) }

@Composable private fun PlekVeld(label: String, waarde: String?, hier: Boolean, kies: (Adres?) -> Unit) {
    var q by remember(waarde) { mutableStateOf<String?>(null) }; var l by remember { mutableStateOf<List<Adres>?>(null) }; val focus = LocalFocusManager.current
    LaunchedEffect(q) { val t = q; if (t == null || t.length < 3) l = null else { delay(300); l = runCatching { Net.zoek(t) }.getOrElse { if (it is kotlinx.coroutines.CancellationException) throw it; emptyList() } } }
    fun klaar(a: Adres?) { q = null; l = null; focus.clearFocus(); kies(a) }
    Column {
        OutlinedTextField(q ?: waarde.orEmpty(), { q = it }, Modifier.fillMaxWidth(), label = { Text(label) }, placeholder = { Text("Straat en plaats") }, singleLine = true, shape = RoundedCornerShape(16.dp), colors = velden(),
            keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search), keyboardActions = KeyboardActions { l?.firstOrNull()?.let(::klaar) },
            trailingIcon = if ((q ?: waarde.orEmpty()).isNotEmpty()) ({ IconButton({ q = ""; l = null }) { Icon(Icons.Outlined.Close, "Wis $label", tint = K.grijs) } }) else null)
        if (q != null) Vlak(Modifier.padding(top = 6.dp), 6.dp) {
            if (hier) Regel(Icons.Outlined.NearMe, "Mijn locatie") { klaar(null) }
            l?.let { if (it.isEmpty()) Klein("Niets gevonden. Probeer straat en plaats.", Modifier.padding(12.dp)) else it.take(5).forEach { a -> Regel(Icons.Outlined.Place, a.naam) { klaar(a) } } }
            if (l == null && !hier) Klein("Typ minstens drie letters.", Modifier.padding(12.dp))
        }
    }
}

@Composable private fun Schuif(t: String, w: Float, bereik: ClosedFloatingPointRange<Float>, zet: (Float) -> Unit) = Column {
    Row { Text(t, Modifier.weight(1f), fontWeight = FontWeight.Bold); Text("${w.toInt()}%", fontWeight = FontWeight.Bold) }
    Slider(w, { zet(Math.round(it / 5) * 5f) }, Modifier.semantics { contentDescription = t; stateDescription = "${w.toInt()} procent" }, valueRange = bereik, colors = SliderDefaults.colors(thumbColor = K.accent, activeTrackColor = K.accent, inactiveTrackColor = K.lijn))
}

@Composable private fun ReisVragen(staat: Staat, s: Stand) {
    val r = staat.reis; var kiesAuto by remember { mutableStateOf(false) }; var wie by remember { mutableStateOf(r.aanbieders.isNotEmpty()) }
    val vraag = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { staat.locatie(false) }
    fun hier() { if (staat.magLocatie()) staat.locatie(false) else vraag.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) }
    LaunchedEffect(Unit) { runCatching { r.haalLaders() } }
    Pagina(Modifier.imePadding()) {
        Groot("Reis met laadstops", maat = 34)
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            PlekVeld("Van", r.van?.naam ?: if (staat.hier != null || staat.magLocatie()) "Mijn locatie" else "", true) { r.van = it; if (it == null) hier() }
            PlekVeld("Naar", r.naar?.naam, false) { r.naar = it }
        }
        Vlak(ruimte = 6.dp) { val a = s.auto; Regel(Icons.Outlined.DirectionsCar, a?.titel ?: "Kies je auto", a?.let { "Ongeveer ${(it.bereik / if (r.kou) 1.2 else 1.0).toInt()} km met een volle accu" } ?: "We rekenen met jouw accu en laadsnelheid") { kiesAuto = true } }
        Vlak {
            Schuif("Accu bij vertrek", r.start, 10f..100f) { r.start = it }
            Schuif("Minimaal over bij aankomst", r.aankomst, 5f..50f) { r.aankomst = it }
            Schakel("Koud weer", "Rekent met 20% meer verbruik", r.kou) { r.kou = it }
        }
        Text("Laders vanaf", fontWeight = FontWeight.Bold)
        Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) { listOf(50, 100, 150).forEach { w -> Pil("$w kW", r.minKW == w, Modifier.weight(1f)) { r.minKW = w } } }
        if (!wie) Vlak(ruimte = 6.dp) { Regel(Icons.Outlined.EvStation, "Alle aanbieders", "Kies bij welke je wilt laden") { wie = true } }
        else { Text("Aanbieders", fontWeight = FontWeight.Bold); AanbiederKeuze(remember(r.laders) { r.laders.filter { it.aanbieder.isNotEmpty() }.groupingBy { it.aanbieder }.eachCount() }, r.aanbieders) { r.aanbieders = it } }
        r.fout?.let { Text(it, color = K.bezetTekst, fontWeight = FontWeight.SemiBold) }
        val a = s.auto
        if (a != null && a.dc <= 0) Klein("Je auto kan volgens de gegevens niet snelladen. Pas dat aan bij je auto als het niet klopt.")
        Knop(if (r.bezig) "Route berekenen" else "Plan mijn route", Modifier.fillMaxWidth(), Icons.Outlined.Route, aan = !r.bezig && r.naar != null && (a == null || a.dc > 0)) { if (a == null) kiesAuto = true else r.bereken(a) }
        if (r.naar == null) Klein("Kies eerst waar je heen gaat.") else if (a == null) Klein("Kies eerst je auto.")
        Bron()
    }
    if (kiesAuto) AutoBlad(staat, s) { kiesAuto = false }
}

@Composable private fun Bron() { val c = LocalContext.current
    Column { Klein("Routes: © OpenStreetMap-bijdragers, via FOSSGIS. Tijden zonder verkeer en met de verwachting dat je bij elke stop een plek vindt.")
        Text("Fout op de kaart melden", Modifier.clip(RoundedCornerShape(10.dp)).clickable(role = Role.Button) { Staat.naar(c, Uri.parse("https://www.openstreetmap.org/fixthemap")) }.heightIn(min = 48.dp).wrapContentHeight(), K.accent, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, textDecoration = TextDecoration.Underline) } }

@Composable private fun ReisUitslag(staat: Staat, kaart: @Composable (Modifier) -> Unit) {
    val r = staat.reis; val c = LocalContext.current; val l = r.uitslag ?: return; val k = l.getOrNull(r.nr) ?: return; var meer by remember(r.nr) { mutableStateOf(false) }
    val hoog = (LocalConfiguration.current.screenHeightDp * .34f).dp
    Column(Modifier.fillMaxSize()) {
        Box(Modifier.fillMaxWidth().height(hoog).clipToBounds()) { kaart(Modifier.fillMaxSize())
            GlasKnop(Icons.AutoMirrored.Outlined.ArrowBack, "Terug naar de keuzes", Modifier.statusBarsPadding().padding(14.dp, 8.dp)) { r.uitslag = null }
            Text("PDOK, Kadaster", Modifier.align(Alignment.BottomEnd).padding(8.dp).clip(RoundedCornerShape(6.dp)).background(K.glas).padding(6.dp, 1.dp), K.grijs, fontSize = 11.sp, lineHeight = 15.sp) }
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).widthIn(max = 620.dp).align(Alignment.CenterHorizontally).padding(20.dp, 16.dp, 20.dp, 0.dp), Arrangement.spacedBy(14.dp)) {
            Column { Groot("Naar ${r.naar?.naam?.substringBefore(',')}", maat = 26, regels = 2); Klein("Vanaf ${r.van?.naam ?: "je locatie"}") }
            if (l.size > 1) Row(Modifier.horizontalScroll(rememberScrollState()), Arrangement.spacedBy(10.dp)) { l.forEachIndexed { i, x -> RouteTegel(x, i == r.nr, i == 0 && x.plan != null) { r.nr = i } } }
            val p = k.plan
            if (p == null) Vlak {
                Groot("Deze route lukt niet", maat = 21)
                Klein("Langs een deel van deze route staan te weinig laders voor jouw keuzes. Je auto haalt de volgende niet.", Modifier.padding(top = 4.dp))
                listOfNotNull(if (r.start < 100) "Vertrek met een vollere accu" else null, if (r.minKW > 50) "Sta ook langzamere laders toe" else null, if (r.aanbieders.isNotEmpty()) "Kies meer aanbieders" else null, if (r.aankomst > 10) "Kom aan met minder over" else null)
                    .forEach { Row(Modifier.padding(top = 8.dp), Arrangement.spacedBy(8.dp)) { Icon(Icons.Outlined.Check, null, Modifier.size(20.dp), K.accent); Text(it) } }
                Knop("Keuzes aanpassen", Modifier.fillMaxWidth().padding(top = 14.dp)) { r.uitslag = null }
            } else {
                Vlak { listOfNotNull("Rijden" to tijd(p.rijden), if (p.stops.isEmpty()) null else "Laden" to tijd(p.laden), if (p.stops.isEmpty()) null else "Aansluiten" to tijd(p.stops.size * 5.0), "In totaal" to tijd(p.totaal)).forEachIndexed { i, (t, w) ->
                    val laatst = t == "In totaal"; Row(Modifier.fillMaxWidth().padding(top = if (i == 0) 0.dp else 6.dp)) { Text(t, Modifier.weight(1f), if (laatst) K.tekst else K.grijs, fontWeight = if (laatst) FontWeight.Bold else FontWeight.Normal); Text(w, fontWeight = if (laatst) FontWeight.Bold else FontWeight.SemiBold) } } }
                if (p.stops.isEmpty()) Klein("Je haalt het zonder te laden. Je komt aan met ongeveer ${p.over.toInt()}%.")
                p.stops.forEachIndexed { i, x -> StopKaart(i + 1, x, r.live[x.lader.id]) { staat.open(x.lader.plek()) } }
                if (p.stops.isNotEmpty()) Klein("Je komt aan met ongeveer ${p.over.toInt()}%.")
                Knop("Open in Google Maps", Modifier.fillMaxWidth(), Icons.Outlined.Navigation) { Staat.naar(c, r.maps()) }
                val anders = p.langs.filter { x -> p.stops.none { it.lader.id == x.lader.id } }
                if (anders.isNotEmpty()) { if (!meer) Knop("Andere snelladers langs de route (${anders.size})", Modifier.fillMaxWidth(), stil = true) { meer = true }
                    else { Text("Andere snelladers langs de route", fontWeight = FontWeight.Bold); Vlak(ruimte = 6.dp) { anders.take(150).forEach { x -> Regel(Icons.Outlined.EvStation, x.lader.naam, "Na ${x.km.toInt()} km, ${x.lader.aanbieder.ifEmpty { "onbekende aanbieder" }}, ${maxOf(x.lader.ccs, x.lader.chademo)} kW") { staat.open(x.lader.plek()) } } } } }
            }
            Bron(); Spacer(Modifier.navigationBarsPadding().height(BALK_HOOGTE))
        }
    }
}

@Composable private fun RouteTegel(x: ReisKeuze, aan: Boolean, snelst: Boolean, klik: () -> Unit) { val v = RoundedCornerShape(18.dp); val p = x.plan
    val voor = if (aan) (if (K.donker) Inkt else Color.White) else K.tekst; val zacht = if (aan) voor.copy(alpha = .85f) else K.grijs
    Column(Modifier.widthIn(min = 138.dp).clip(v).background(if (aan) (if (K.donker) Limoen else Paars) else K.vlak).border(1.dp, if (aan) Color.Transparent else K.lijn, v).clickable(role = Role.RadioButton, onClick = klik).semantics { selected = aan }.padding(14.dp, 11.dp)) {
        Text(if (p == null) "Lukt niet" else tijd(p.totaal), color = voor, fontFamily = Bricolage, fontWeight = FontWeight.Bold, fontSize = 20.sp, lineHeight = 25.sp)
        Text("${x.weg.km.toInt()} km" + (p?.stops?.size?.let { if (it == 0) ", geen stop" else if (it == 1) ", 1 stop" else ", $it stops" } ?: ""), color = zacht, fontSize = 15.sp)
        Text(if (snelst) "Snelste" else if (p == null) "Te weinig laders" else if (p.stops.isNotEmpty()) "${tijd(p.laden)} laden" else "Andere weg", color = zacht, fontSize = 15.sp)
    }
}

@Composable private fun StopKaart(nr: Int, x: Laadstop, live: Pair<Int, Int>?, klik: () -> Unit) { val (vrij, tot) = live ?: (x.lader.vrij to x.lader.totaal)
    Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(22.dp)).background(K.vlak).clickable(role = Role.Button, onClickLabel = "Bekijk deze paal", onClick = klik).padding(16.dp), Arrangement.spacedBy(10.dp)) {
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
            Box(Modifier.size(34.dp).clip(CircleShape).background(if (K.donker) Limoen else Paars), Alignment.Center) { Text("$nr", color = if (K.donker) Inkt else Color.White, fontWeight = FontWeight.Bold) }
            Column(Modifier.weight(1f)) { Text(x.lader.naam, fontWeight = FontWeight.Bold); Klein(listOf(x.lader.aanbieder, "${maxOf(x.lader.ccs, x.lader.chademo)} kW", "na ${x.km.toInt()} km").filter { it.isNotEmpty() }.joinToString(", ")) }
        }
        AccuBalk(x.van.toFloat(), x.tot.toFloat())
        Row { Text("${x.van.toInt()} naar ${x.tot.toInt()}% in ${tijd(x.minuten)}", Modifier.weight(1f), fontWeight = FontWeight.SemiBold); Text("$vrij van $tot vrij", color = if (vrij > 0) K.vrijTekst else K.bezetTekst, fontWeight = FontWeight.Bold) }
    }
}
@Composable private fun AccuBalk(van: Float, tot: Float) = Box(Modifier.fillMaxWidth().height(12.dp).clip(CircleShape).background(K.lijn)) {
    Box(Modifier.fillMaxHeight().fillMaxWidth(tot / 100).clip(CircleShape).background(if (K.donker) Limoen else Paars)); Box(Modifier.fillMaxHeight().fillMaxWidth(van / 100).clip(CircleShape).background(Oranje))
}

// ------------------------------------------------------------------ kaart met de route

private class RouteLaag(c: Context) : Overlay() {
    var routes = emptyList<List<Punt>>(); var gekozen = 0; var stops = emptyList<Laadstop>(); var donker = false
    private val d = c.resources.displayMetrics.density; private val punt = Point(); private val pad = Path()
    private val lijn = Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.STROKE; strokeCap = Paint.Cap.ROUND; strokeJoin = Paint.Join.ROUND }
    private val verf = Paint(Paint.ANTI_ALIAS_FLAG); private val tekst = Paint(Paint.ANTI_ALIAS_FLAG).apply { textAlign = Paint.Align.CENTER; typeface = ResourcesCompat.getFont(c, R.font.figtree_bold); textSize = 15 * d }
    private fun plek(m: MapView, la: Double, lo: Double) = m.projection.toPixels(GeoPoint(la, lo), punt)
    private fun teken(c: Canvas, m: MapView, l: List<Punt>, kleur: Int, dik: Float) {
        pad.rewind(); var ox = 0f; var oy = 0f
        l.forEachIndexed { i, p -> val q = plek(m, p.lat, p.lon); val x = q.x.toFloat(); val y = q.y.toFloat()
            if (i == 0) { pad.moveTo(x, y); ox = x; oy = y } else if (i == l.size - 1 || Math.abs(x - ox) + Math.abs(y - oy) > 3 * d) { pad.lineTo(x, y); ox = x; oy = y } }
        lijn.color = kleur; lijn.strokeWidth = dik * d; c.drawPath(pad, lijn)
    }
    override fun draw(c: Canvas, m: MapView, schaduw: Boolean) {
        if (schaduw) return
        routes.forEachIndexed { i, l -> if (i != gekozen) teken(c, m, l, 0xFF9C93B5.toInt(), 4f) }
        val l = routes.getOrNull(gekozen) ?: return; if (l.isEmpty()) return
        teken(c, m, l, -1, 9f); teken(c, m, l, if (donker) 0xFF8A5CF5.toInt() else Paars.toArgb(), 6f)
        fun bol(la: Double, lo: Double, r: Float, rand: Int, vlak: Int) { val q = plek(m, la, lo); verf.color = rand; c.drawCircle(q.x.toFloat(), q.y.toFloat(), r * d, verf); verf.color = vlak; c.drawCircle(q.x.toFloat(), q.y.toFloat(), (r - 3) * d, verf) }
        bol(l.first().lat, l.first().lon, 9f, -1, 0xFF2A6FDB.toInt()); bol(l.last().lat, l.last().lon, 11f, -1, Inkt.toArgb())
        stops.forEachIndexed { i, s -> bol(s.lader.lat, s.lader.lon, 16f, Inkt.toArgb(), Limoen.toArgb()); tekst.color = Inkt.toArgb(); c.drawText("${i + 1}", punt.x.toFloat(), punt.y - (tekst.descent() + tekst.ascent()) / 2, tekst) }
    }
}

@SuppressLint("ClickableViewAccessibility")
@Composable fun RouteKaart(r: ReisStaat, m: Modifier, kaal: Boolean = false) {
    val c = LocalContext.current; val donker = K.donker
    val kaart = remember { osmKaart(c).apply { minZoomLevel = 5.0; resetScrollableAreaLimitLatitude(); resetScrollableAreaLimitLongitude() } }; val laag = remember { RouteLaag(c) }
    fun pas() { val p = r.uitslag?.getOrNull(r.nr)?.weg?.lijn.orEmpty(); if (p.isEmpty() || kaart.width == 0) return
        val h = (p.maxOf { it.lat } - p.minOf { it.lat }).coerceAtLeast(.01) * .12; val b = (p.maxOf { it.lon } - p.minOf { it.lon }).coerceAtLeast(.01) * .1
        kaart.zoomToBoundingBox(BoundingBox(p.maxOf { it.lat } + h * 1.5, p.maxOf { it.lon } + b, p.minOf { it.lat } - h * 1.3, p.minOf { it.lon } - b), false) }
    DisposableEffect(Unit) { kaart.overlays.add(laag); kaart.addOnFirstLayoutListener { _, _, _, _, _ -> pas() }; kaart.onResume(); onDispose { kaart.onPause(); kaart.onDetach() } }
    LaunchedEffect(r.nr, r.uitslag) { pas() }
    AndroidView({ kaart }, m.semantics { contentDescription = "Kaart met de route en de laadstops" }) { v ->
        v.overlayManager.tilesOverlay.setColorFilter(if (donker) ColorMatrixColorFilter(KAART_DONKER) else null)
        v.overlayManager.tilesOverlay.loadingBackgroundColor = if (donker) 0xFF201838.toInt() else 0xFFECEAF2.toInt()
        if (kaal) { v.overlayManager.tilesOverlay.isEnabled = false; v.setBackgroundColor(0) }
        laag.routes = r.uitslag.orEmpty().map { it.weg.lijn }; laag.gekozen = r.nr; laag.stops = r.uitslag?.getOrNull(r.nr)?.plan?.stops.orEmpty(); laag.donker = donker; v.invalidate()
    }
}
