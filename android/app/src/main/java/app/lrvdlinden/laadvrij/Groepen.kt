package app.lrvdlinden.laadvrij

import android.app.Activity
import android.appwidget.AppWidgetManager
import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.detectHorizontalDragGestures
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject
import java.time.LocalDateTime
import java.time.ZoneId
import java.util.UUID
import kotlin.math.abs

const val GROEP = "groep:"
const val GROEP_MAX = 20

/** Een paar palen in dezelfde straat die samen als één plek tellen. */
data class Groep(val id: String, val naam: String, val palen: List<Plek>) {
    /** De groep als plek, zodat widget, meldingen en links er hetzelfde mee omgaan als met een paal. */
    val plek get() = Plek(GROEP + id, naam, palen.firstOrNull()?.lat ?: 0.0, palen.firstOrNull()?.lon ?: 0.0)
    /** Alle bekende palen opgeteld; null zolang er nog geen stand is. */
    fun samen(status: Map<String, Paal>): Paal? = palen.mapNotNull { status[it.id] }.takeIf { it.isNotEmpty() }?.let { l ->
        Paal(plek.id, naam, plek.lat, plek.lon, "", l.flatMap { it.aansluitingen }, l.maxOf { it.gewijzigd }) }
    fun opVrij(status: Map<String, Paal>): List<Plek> = palen.sortedBy { if (status[it.id]?.isVrij == true) 0 else 1 }
}
fun nieuweGroep(palen: List<Plek>) = Groep(UUID.randomUUID().toString(), "", palen)

fun groepenJson(l: List<Groep>) = JSONArray(l.map { g -> JSONObject().put("id", g.id).put("naam", g.naam).put("palen", JSONArray(g.palen.map { JSONObject().put("id", it.id).put("naam", it.naam).put("lat", it.lat).put("lon", it.lon) })) }).toString()
fun leesGroepen(json: String?): List<Groep> = runCatching {
    val a = JSONArray(json ?: "[]")
    (0 until a.length()).map(a::getJSONObject).map { g -> val p = g.getJSONArray("palen")
        Groep(g.getString("id"), g.getString("naam"), (0 until p.length()).map(p::getJSONObject).map { Plek(it.getString("id"), it.getString("naam"), it.getDouble("lat"), it.getDouble("lon")) }) }
}.getOrDefault(emptyList())

/** De stand van meerdere palen. Liggen ze bij elkaar, dan is één verzoek genoeg. */
suspend fun Net.stand(l: List<Plek>): Map<String, Paal> {
    if (l.isEmpty()) return emptyMap()
    val z = l.minOf { it.lat }; val n = l.maxOf { it.lat }; val w = l.minOf { it.lon }; val o = l.maxOf { it.lon }; val ids = l.map { it.id }.toSet()
    val palen = if ((n - z + .002) * (o - w + .002) < .0015) palen(w - .001, z - .001, o + .001, n + .001) else l.flatMap { rond(it.lat, it.lon, 60.0) }
    return palen.filter { it.id in ids }.associateBy { it.id }
}

/** Kop en uitleg bij een prijs die in de loop van de dag wisselt; null als er niets te vertellen valt. */
fun prijsmoment(dag: List<Double?>, uur: Int): Pair<String, String>? {
    val nu = dag.getOrNull(uur) ?: return null
    val rest = (uur until dag.size).mapNotNull { u -> dag[u]?.let { u to it } }; val beste = rest.minBy { it.second }
    val anders = rest.firstOrNull { abs(it.second - nu) > .0001 }
    return when {
        beste.second < nu - .0001 -> "Goedkoper vanaf ${beste.first}:00" to "Dan betaal je ${euro(beste.second)} in plaats van ${euro(nu)} per kWh."
        anders != null -> "Nu het goedkoopst" to "Tot ${anders.first}:00 betaal je ${euro(nu)} per kWh, daarna ${euro(anders.second)}."
        else -> "${euro(nu)} per kWh" to "Deze prijs geldt de rest van de dag."
    }
}
/** Bedragen per minuut zijn klein, dus met drie cijfers als dat nodig is. */
fun euroMinuut(v: Double): String = "€\u00A0" + String.format(NL, "%.3f", v).removeSuffix("0")

/** Prijs per uur van vandaag. Staat er alleen als de aanbieder overdag verschillende prijzen doorgeeft. */
@Composable fun PrijsKaart(t: Tarief?, nu: LocalDateTime = LocalDateTime.now(ZoneId.of("Europe/Amsterdam"))) {
    val dag = t?.dag ?: return; val (kop, onder) = prijsmoment(dag, nu.hour) ?: return
    var uur by remember(dag) { mutableStateOf<Int?>(null) }; val gekozen = uur
    val laag = dag.filterNotNull().min(); val hoog = dag.filterNotNull().max()
    Vlak {
        Row(Modifier.heightIn(min = 52.dp)) {
            Column(Modifier.weight(1f)) { Groot(if (gekozen == null) kop else "$gekozen:00 tot ${gekozen + 1}:00", maat = 21, regels = 2); Klein(if (gekozen == null) onder else "Paaltarief per kWh") }
            Spacer(Modifier.width(12.dp)); dag[gekozen ?: nu.hour]?.let { Groot(euro(it), maat = 26, kleur = K.accent, regels = 1) }
        }
        val sterk = K.accent; val stil = if (K.donker) Color(0xFF5A4391) else Color(0xFFC9BAF3); val lijn = K.lijn; val streep = K.tekst
        Canvas(Modifier.fillMaxWidth().padding(top = 12.dp).height(104.dp).semantics { contentDescription = "Prijs vandaag. $kop. $onder" }
            .pointerInput(dag) { detectTapGestures { o -> val u = (o.x / size.width * 24).toInt().coerceIn(0, 23); uur = if (uur == u) null else u } }
            .pointerInput(dag) { detectHorizontalDragGestures { c, _ -> uur = (c.position.x / size.width * 24).toInt().coerceIn(0, 23) } }) {
            val vak = size.width / 24; val b = vak * .78f
            dag.forEachIndexed { u, p -> if (p != null) { val h = (size.height * (p / hoog).toFloat()).coerceAtLeast(4.dp.toPx())
                drawRoundRect(if (p <= laag + .0001) sterk else stil, Offset(u * vak + (vak - b) / 2, size.height - h), Size(b, h), CornerRadius(minOf(b / 2, 5.dp.toPx())), alpha = if ((gekozen ?: nu.hour) == u) 1f else .6f) } }
            val x = ((gekozen ?: nu.hour) + .5f) * vak; drawLine(streep.copy(alpha = .35f), Offset(x, 0f), Offset(x, size.height), 1.dp.toPx())
            drawLine(lijn, Offset(0f, size.height), Offset(size.width, size.height), 1.dp.toPx())
        }
        Row(Modifier.fillMaxWidth().padding(top = 5.dp)) { listOf("0", "6", "12", "18").forEach { Text(it, Modifier.weight(1f), K.grijs, fontSize = 13.sp, lineHeight = 17.sp) } }
        Klein("Prijs vandaag volgens de aanbieder van de paal. Je laadpas kan een andere prijs rekenen.", Modifier.padding(top = 8.dp))
    }
}

/** Een groep palen op het scherm Mijn paal. */
@Composable fun ColumnScope.GroepInhoud(staat: Staat, s: Stand, g: Groep, wijzig: () -> Unit) {
    val c = LocalContext.current; val vraag = metMeldingen(); val som = g.samen(staat.status); val l = g.opVrij(staat.status); val vrij = l.filter { staat.status[it.id]?.isVrij == true }
    Row(verticalAlignment = Alignment.Top) {
        Column(Modifier.weight(1f), Arrangement.spacedBy(4.dp)) { Groot(g.naam); Klein(if (som == null) "${g.palen.size} laadpalen" else "${vrij.size} van ${g.palen.size} laadpalen vrij") }
        IconButton(wijzig) { Icon(Icons.Outlined.Edit, "Groep wijzigen", tint = K.accent) }
    }
    StandKaart(som, staat.fout)
    if (s.wacht?.groep?.id == g.id) {
        Knop("Stop met wachten", Modifier.fillMaxWidth(), Icons.Outlined.NotificationsActive, stil = true) { WachtService.stop(c) }
        Klein("Laadvrij kijkt elke minuut, tot er een plek vrij is of 8 uur voorbij zijn. Je ziet het in je meldingen.")
    } else if (vrij.isNotEmpty()) Knop("Navigeer naar ${vrij[0].naam}", Modifier.fillMaxWidth(), Icons.Outlined.Navigation) { Staat.route(c, vrij[0]) }
    else Knop("Waarschuw mij zodra er één vrij is", Modifier.fillMaxWidth(), Icons.Outlined.Notifications, aan = som != null) { vraag { WachtService.start(c, g.plek, g) } }
    Vlak { l.forEach { x -> val p = staat.status[x.id]
        if (p != null) PaalRij(p, listOfNotNull(standTekst(p.vrij, p.totaal), staat.perKwh(p)?.let { "${euro(it)} per kWh" }).joinToString(", ")) { staat.open(x) } else Regel(Icons.Outlined.EvStation, x.naam, "Geen stand") { staat.open(x) } } }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun GroepBlad(staat: Staat, s: Stand, g: Groep, rond: Plek?, weg: () -> Unit) = ModalBottomSheet(weg, sheetState = rememberModalBottomSheetState(true), containerColor = K.grond) {
    var buurt by remember { mutableStateOf<List<Paal>?>(null) }; var fout by remember { mutableStateOf(false) }; var poging by remember { mutableIntStateOf(0) }
    LaunchedEffect(poging) { fout = false; val p = rond ?: g.palen.firstOrNull(); if (p == null) buurt = emptyList() else runCatching { Net.rond(p.lat, p.lon) }.onSuccess { buurt = it.take(40) }.onFailure { fout = true } }
    GroepInhoudBlad(g, s.favorieten, buurt, fout, rond ?: g.palen.firstOrNull(), s.groepen.any { it.id == g.id }, { poging++ }, { staat.wisGroep(g.id); weg() }) { staat.bewaar(it); weg() }
}

/** Het formulier zelf, los van het blad zodat de beeldtest het kan tonen. */
@Composable fun GroepInhoudBlad(begin: Groep, vast: List<Plek>, buurt: List<Paal>?, fout: Boolean, rond: Plek?, bestaat: Boolean, opnieuw: () -> Unit, wis: () -> Unit, bewaar: (Groep) -> Unit) =
    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(20.dp, 0.dp, 20.dp, 28.dp), Arrangement.spacedBy(14.dp)) {
        var g by remember { mutableStateOf(begin) }; var zeker by remember { mutableStateOf(false) }
        @Composable fun rij(p: Plek, onder: String?) { val aan = g.palen.any { it.id == p.id }
            Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).clickable(role = Role.Checkbox) { g = if (aan) g.copy(palen = g.palen.filter { it.id != p.id }) else if (g.palen.size < GROEP_MAX) g.copy(palen = g.palen + p) else g }
                .semantics(mergeDescendants = true) { contentDescription = if (aan) "Gekozen" else "Niet gekozen" }.heightIn(min = 52.dp).padding(vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) { Text(p.naam, fontWeight = FontWeight.Bold, maxLines = 1); onder?.let { Klein(it) } }
                Icon(if (aan) Icons.Outlined.CheckCircle else Icons.Outlined.RadioButtonUnchecked, null, Modifier.size(28.dp), if (aan) K.accent else K.grijs) } }
        Groot(if (bestaat) "Groep wijzigen" else "Groep maken", maat = 28)
        OutlinedTextField(g.naam, { g = g.copy(naam = it.take(40)) }, Modifier.fillMaxWidth(), label = { Text("Naam") }, placeholder = { Text("Bijvoorbeeld Mijn straat") }, singleLine = true, shape = RoundedCornerShape(16.dp))
        val ver = (begin.palen + vast).distinctBy { it.id }.filter { v -> buurt.orEmpty().none { it.id == v.id } }
        if (ver.isNotEmpty()) { Text(if (buurt.isNullOrEmpty()) "Jouw palen" else "Andere palen van jou", fontWeight = FontWeight.Bold); Vlak { ver.forEach { rij(it, null) } } }
        Text("In de buurt", fontWeight = FontWeight.Bold)
        when { fout -> Knop("Geen verbinding. Probeer opnieuw", Modifier.fillMaxWidth(), Icons.Outlined.Refresh, stil = true, klik = opnieuw)
            buurt == null -> Klein("We zoeken palen in de buurt.")
            buurt.isEmpty() -> Klein("Er zijn geen andere palen binnen 600 meter.")
            else -> Vlak { buurt.forEach { p -> val m = rond?.let { meters(it.lat, it.lon, p.lat, p.lon) } ?: 0.0
                rij(p.plek(), if (m < 5) standTekst(p.vrij, p.totaal) else "Op ${afstand(m)}, ${p.aanbieder.ifEmpty { standTekst(p.vrij, p.totaal) }}") } } }
        Klein("Kies minstens 2 en hooguit $GROEP_MAX palen. Staat een paal er niet bij, maak hem dan eerst op de kaart een vaste paal.")
        Knop("Bewaar", Modifier.fillMaxWidth(), aan = g.naam.isNotBlank() && g.palen.size >= 2) { bewaar(g.copy(naam = g.naam.trim())) }
        if (bestaat) Knop(if (zeker) "Tik nog eens om te verwijderen" else "Groep verwijderen", Modifier.fillMaxWidth(), Icons.Outlined.Delete, stil = true) { if (zeker) wis() else zeker = true }
    }

/** Kiest welke paal of groep een widget toont; opent bij het plaatsen en via "Opnieuw configureren". */
class WidgetKeuze : ComponentActivity() {
    override fun onCreate(b: Bundle?) {
        super.onCreate(b); enableEdgeToEdge(); setResult(Activity.RESULT_CANCELED)
        val id = intent?.extras?.getInt(AppWidgetManager.EXTRA_APPWIDGET_ID, AppWidgetManager.INVALID_APPWIDGET_ID) ?: AppWidgetManager.INVALID_APPWIDGET_ID
        if (id == AppWidgetManager.INVALID_APPWIDGET_ID) { finish(); return }
        val o = app(this).opslag
        setContent { val s = o.stand.value; LaadvrijThema(s.weergave) { Box(Modifier.fillMaxSize().background(K.grond)) { WidgetKeuzeInhoud(s, o.widget(id)) { k ->
            o.zetWidget(id, k); setResult(Activity.RESULT_OK, Intent().putExtra(AppWidgetManager.EXTRA_APPWIDGET_ID, id))
            CoroutineScope(Dispatchers.IO).launch { PaalWidget.ververs(applicationContext) }; finish()
        } } } }
    }
}
@Composable fun WidgetKeuzeInhoud(s: Stand, nu: String?, kies: (String?) -> Unit) = Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).systemBarsPadding().padding(20.dp), Arrangement.spacedBy(16.dp)) {
    Groot("Wat toont de widget?", maat = 32)
    @Composable fun rij(id: String?, naam: String, onder: String) = Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).clickable(role = Role.RadioButton) { kies(id) }.heightIn(min = 56.dp).padding(12.dp, 8.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) { Text(naam, fontWeight = FontWeight.Bold); Klein(onder) }
        Icon(if (id == nu) Icons.Outlined.CheckCircle else Icons.Outlined.RadioButtonUnchecked, if (id == nu) "Gekozen" else null, Modifier.size(28.dp), if (id == nu) K.accent else K.grijs) }
    Vlak(ruimte = 6.dp) {
        rij(null, "Bovenste vaste paal", s.favorieten.firstOrNull()?.naam ?: "Je hebt nog geen vaste paal")
        s.groepen.forEach { rij(it.plek.id, it.naam, "Groep van ${it.palen.size} palen") }
        s.favorieten.forEach { rij(it.id, it.naam, "Vaste paal") }
    }
}
