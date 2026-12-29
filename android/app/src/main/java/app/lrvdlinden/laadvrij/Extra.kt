package app.lrvdlinden.laadvrij

import android.Manifest
import android.content.pm.PackageManager
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

fun getal(v: Double): String = bedragTekst(Math.round(v * 10) / 10.0)

@Composable fun velden() = OutlinedTextFieldDefaults.colors(focusedContainerColor = K.vlak, unfocusedContainerColor = K.vlak, errorContainerColor = K.vlak, unfocusedBorderColor = K.lijn, focusedBorderColor = K.accent, errorBorderColor = K.bezetTekst, errorLabelColor = K.bezetTekst)

// ------------------------------------------------------------------ aanbieders

/** Aanbieders als knoppen: de grootste eerst, gekozen altijd zichtbaar. */
@OptIn(ExperimentalLayoutApi::class)
@Composable fun AanbiederKeuze(namen: Map<String, Int>, gekozen: Set<String>, zet: (Set<String>) -> Unit) {
    var alles by remember { mutableStateOf(false) }
    val l = (namen.keys + gekozen).sortedWith(compareBy({ -(namen[it] ?: 0) }, { it.lowercase() }))
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        l.filterIndexed { i, x -> alles || i < 8 || x in gekozen }.forEach { x -> Pil(x + (namen[x]?.let { " ($it)" } ?: ""), x in gekozen) { zet(if (x in gekozen) gekozen - x else gekozen + x) } }
        if (!alles && l.size > 8) Pil("Meer aanbieders", false) { alles = true }
    }
    if (gekozen.isEmpty()) Klein("Zonder keuze zie je alle aanbieders.")
}

// ------------------------------------------------------------------ storing

@Composable fun StoringRegel(st: Storing?) { val t = st?.tekst() ?: return
    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(K.bezetVlak).padding(14.dp, 11.dp), Arrangement.spacedBy(10.dp), Alignment.CenterVertically) {
        Icon(Icons.Outlined.WarningAmber, null, Modifier.size(22.dp), K.bezetTekst); Text(t, color = K.bezetKlein, fontWeight = FontWeight.SemiBold, fontSize = 15.sp, lineHeight = 20.sp)
    }
}

private fun icoon(s: StoringSoort): ImageVector = when (s) { StoringSoort.LAADT_NIET -> Icons.Outlined.FlashOff; StoringSoort.SCHERM -> Icons.Outlined.Lightbulb; StoringSoort.KABEL -> Icons.Outlined.Power
    StoringSoort.PAS -> Icons.Outlined.CreditCardOff; StoringSoort.GEBLOKKEERD -> Icons.Outlined.Block; StoringSoort.WERKT -> Icons.Outlined.CheckCircle }

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun MeldRegel(staat: Staat, p: Paal) {
    var open by remember(p.id) { mutableStateOf(false) }; var klaar by remember(p.id) { mutableStateOf(false) }
    Regel(Icons.Outlined.ReportProblem, "Meld een storing", if (klaar) "Bedankt, je melding is verstuurd" else "Zichtbaar voor andere gebruikers") { open = true }
    if (open) ModalBottomSheet({ open = false }, sheetState = rememberModalBottomSheetState(true), containerColor = K.grond) {
        StoringInhoud(p.naam) { soort -> val st = Net.meld(p.plek(), soort, staat.opslag.melder); staat.storing[p.id] = st; klaar = true; open = false }
    }
}

@Composable fun StoringInhoud(naam: String, begin: StoringSoort? = null, stuur: suspend (StoringSoort) -> Unit) {
    var keuze by remember { mutableStateOf(begin) }; var bezig by remember { mutableStateOf(false) }; var fout by remember { mutableStateOf<String?>(null) }; val scope = rememberCoroutineScope()
    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(20.dp, 0.dp, 20.dp, 28.dp), Arrangement.spacedBy(14.dp)) {
        Groot("Meld een storing", maat = 28); Klein("Wat is er aan de hand bij $naam?")
        Vlak(ruimte = 6.dp) { StoringSoort.entries.forEach { x -> val aan = keuze == x
            Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(if (aan) K.vrijVlak else K.vlak).clickable(role = Role.RadioButton) { keuze = x }.semantics { selected = aan }.heightIn(min = 52.dp).padding(12.dp, 8.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
                Icon(icoon(x), null, tint = K.accent); Text(x.naam, Modifier.weight(1f), fontWeight = FontWeight.SemiBold); if (aan) Icon(Icons.Outlined.Check, null, tint = K.accent) }
        } }
        Klein("Je melding is zichtbaar voor andere gebruikers van Laadvrij. We geven hem niet door aan de aanbieder van de paal.")
        fout?.let { Text(it, color = K.bezetTekst, fontWeight = FontWeight.SemiBold) }
        Knop(if (bezig) "Versturen" else "Verstuur melding", Modifier.fillMaxWidth(), aan = keuze != null && !bezig) { val k = keuze ?: return@Knop; bezig = true; fout = null
            scope.launch { try { stuur(k) } catch (e: kotlinx.coroutines.CancellationException) { throw e } catch (e: Exception) { fout = (e as? ServerFout)?.tekst ?: "Versturen lukt niet. Controleer je internetverbinding." }; bezig = false } }
    }
}

// ------------------------------------------------------------------ QR-code en paalnummer

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun CodeBlad(staat: Staat, weg: () -> Unit) = ModalBottomSheet(weg, sheetState = rememberModalBottomSheetState(true), containerColor = K.grond) { CodeInhoud({ staat.openUri(it); weg() }, { staat.open(it); weg() }) }

@Composable fun CodeInhoud(link: (Uri) -> Unit, open: (Plek) -> Unit) {
    val c = LocalContext.current; val scope = rememberCoroutineScope()
    var nummer by remember { mutableStateOf("") }; var bezig by remember { mutableStateOf(false) }; var fout by remember { mutableStateOf<String?>(null) }; var keuze by remember { mutableStateOf<List<Gevonden>>(emptyList()) }
    fun zoek(t: String, gescand: Boolean) {
        val tekst = t.trim(); if (tekst.isEmpty() || bezig) return
        if (tekst.startsWith("laadvrij://", true)) { link(Uri.parse(tekst)); return }
        bezig = true; fout = null; keuze = emptyList()
        scope.launch {
            try { val l = Net.paal(tekst); when (l.size) { 0 -> fout = if (gescand) "We herkennen deze QR-code niet. Typ het nummer in dat op de paal staat." else "Geen paal gevonden met dit nummer. Kijk of je alles hebt overgenomen, ook de letters."; 1 -> open(l[0].plek); else -> keuze = l } }
            catch (e: kotlinx.coroutines.CancellationException) { throw e }
            catch (e: ServerFout) { fout = e.tekst ?: "Zoeken lukt nu niet. Probeer het zo opnieuw." }
            catch (e: Exception) { fout = "Geen internetverbinding. Probeer het zo opnieuw." }
            bezig = false
        }
    }
    val scan = rememberLauncherForActivityResult(ScanContract()) { r -> r.contents?.let { zoek(it, true) } }
    fun start() = scan.launch(ScanOptions().setDesiredBarcodeFormats(ScanOptions.QR_CODE, ScanOptions.DATA_MATRIX).setPrompt("Richt de camera op de QR-code van de laadpaal").setBeepEnabled(false).setOrientationLocked(false))
    val mag = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ja -> if (ja) start() else fout = "Laadvrij mag de camera niet gebruiken. Zet dat aan in de instellingen van je telefoon, of typ het nummer in." }
    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(20.dp, 0.dp, 20.dp, 28.dp), Arrangement.spacedBy(14.dp)) {
        Groot("Sta je bij een paal?", maat = 28); Klein("Scan de QR-code op de paal of typ het paalnummer. Je ziet dan meteen het tarief en de drukte.")
        if (c.packageManager.hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY)) Knop("Scan de QR-code", Modifier.fillMaxWidth(), Icons.Outlined.QrCodeScanner, aan = !bezig) { if (ContextCompat.checkSelfPermission(c, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) start() else mag.launch(Manifest.permission.CAMERA) }
        OutlinedTextField(nummer, { nummer = it.take(60); fout = null }, Modifier.fillMaxWidth(), label = { Text("Paalnummer") }, placeholder = { Text("Bijvoorbeeld LC7265") }, singleLine = true, shape = RoundedCornerShape(16.dp), colors = velden(),
            keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Characters, imeAction = ImeAction.Search), keyboardActions = KeyboardActions { zoek(nummer, false) })
        Knop(if (bezig) "Zoeken" else "Zoek paal", Modifier.fillMaxWidth(), Icons.Outlined.Search, stil = true, aan = nummer.trim().length >= 4 && !bezig) { zoek(nummer, false) }
        fout?.let { Text(it, color = K.bezetTekst, fontWeight = FontWeight.SemiBold) }
        if (keuze.isNotEmpty()) { Text("Welke paal bedoel je?", fontWeight = FontWeight.Bold); Vlak(ruimte = 6.dp) { keuze.forEach { g -> Regel(Icons.Outlined.EvStation, g.plek.naam, g.aanbieder.ifEmpty { null }) { open(g.plek) } } } }
    }
}

// ------------------------------------------------------------------ mijn auto

@Composable fun LaadtijdKaart(staat: Staat, s: Stand, p: Paal) {
    var kies by remember { mutableStateOf(false) }; val a = s.auto
    Vlak(ruimte = 6.dp) {
        if (a == null) Regel(Icons.Outlined.DirectionsCar, "Kies je auto", "Dan zie je hoe lang laden hier duurt") { kies = true }
        else { val m = laadtijdBij(p, a); Regel(Icons.Outlined.DirectionsCar, if (m == null) "Geen stekker voor je auto" else "Van 20 naar 80% in ${tijd(m)}", a.titel) { kies = true } }
    }
    if (kies) AutoBlad(staat, s) { kies = false }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun AutoBlad(staat: Staat, s: Stand, weg: () -> Unit) = ModalBottomSheet(weg, sheetState = rememberModalBottomSheetState(true), containerColor = K.grond) {
    var autos by remember { mutableStateOf<List<Auto>?>(null) }
    LaunchedEffect(Unit) { autos = withContext(Dispatchers.IO) { staat.autos } }
    AutoInhoud(autos, s.auto) { a -> staat.opslag.wijzig { it.copy(auto = a) }; weg() }
}

private fun kaal(s: String) = java.text.Normalizer.normalize(s.lowercase(), java.text.Normalizer.Form.NFD).replace(Regex("[^a-z0-9 ]"), "")
/** Alle woorden moeten voorkomen, in welke volgorde dan ook. */
fun zoekAutos(l: List<Auto>, q: String): List<Auto> {
    val w = kaal(q).split(' ').filter { it.isNotEmpty() }
    return if (w.isEmpty()) l else l.filter { a -> val t = kaal("${a.titel} ${a.jaar}").let { it + " " + it.replace(" ", "") }; w.all { it in t } }
}

@Composable fun AutoInhoud(autos: List<Auto>?, nu: Auto?, begin: Boolean = false, kies: (Auto?) -> Unit) {
    var q by remember { mutableStateOf("") }; var zelf by remember { mutableStateOf(begin) }
    if (zelf) { EigenAuto(nu, { zelf = false }, kies); return }
    val l = remember(autos, q) { zoekAutos(autos.orEmpty(), q) }
    LazyColumn(Modifier.fillMaxWidth().fillMaxHeight(.92f).imePadding(), contentPadding = PaddingValues(20.dp, 0.dp, 20.dp, 28.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item { Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Groot("Mijn auto", maat = 28)
            nu?.let { Vlak { Text(it.titel, fontWeight = FontWeight.Bold); Klein(it.uitleg()); Row { TextButton({ zelf = true }, contentPadding = PaddingValues(end = 16.dp)) { Text("Aanpassen", fontWeight = FontWeight.Bold) }; TextButton({ kies(null) }) { Text("Verwijderen", color = K.bezetTekst, fontWeight = FontWeight.Bold) } } } }
            OutlinedTextField(q, { q = it.take(40) }, Modifier.fillMaxWidth(), label = { Text("Zoek merk of model") }, singleLine = true, shape = RoundedCornerShape(16.dp), colors = velden(), leadingIcon = { Icon(Icons.Outlined.Search, null, tint = K.accent) })
            Vlak(ruimte = 6.dp) { Regel(Icons.Outlined.Edit, "Zelf invullen", "Staat je auto er niet bij?") { zelf = true } }
            if (autos != null && l.isEmpty()) Klein("Niets gevonden. Vul je auto zelf in.")
        } }
        items(l, { it.id }) { a -> Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(K.vlak).clickable(role = Role.Button) { kies(a) }.padding(16.dp, 11.dp)) { Text(a.titel + if (a.jaar > 0) " (${a.jaar})" else "", fontWeight = FontWeight.SemiBold); Klein(a.uitleg()) } }
    }
}
fun Auto.uitleg() = "${getal(kWh)} kWh, ${getal(verbruik)} kWh per 100 km" + if (dc > 0) ", snelladen tot ${dc.toInt()} kW" else ""

@Composable private fun EigenAuto(nu: Auto?, terug: () -> Unit, bewaar: (Auto) -> Unit) {
    var naam by remember { mutableStateOf(nu?.titel.orEmpty()) }; var accu by remember { mutableStateOf(nu?.let { getal(it.kWh) }.orEmpty()) }; var verbruik by remember { mutableStateOf(nu?.let { getal(it.verbruik) }.orEmpty()) }
    var dc by remember { mutableStateOf(nu?.let { getal(it.dc) }.orEmpty()) }; var stekker by remember { mutableStateOf(nu?.stekker ?: "ccs") }
    fun lees(s: String, r: ClosedFloatingPointRange<Double>) = s.trim().replace(',', '.').toDoubleOrNull()?.takeIf { it in r }
    val k = lees(accu, 5.0..250.0); val v = lees(verbruik, 5.0..60.0); val d = if (dc.isBlank()) 0.0 else lees(dc, 0.0..1000.0)
    @Composable fun veld(t: String, w: String, uitleg: String, fout: Boolean, cijfers: Boolean, zet: (String) -> Unit) = OutlinedTextField(w, zet, Modifier.fillMaxWidth(), label = { Text(t) }, singleLine = true, isError = fout, shape = RoundedCornerShape(16.dp), colors = velden(),
        supportingText = { Text(uitleg, color = if (fout) K.bezetTekst else K.grijs, fontSize = 14.sp) }, keyboardOptions = if (cijfers) KeyboardOptions(keyboardType = KeyboardType.Decimal) else KeyboardOptions(capitalization = KeyboardCapitalization.Words))
    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(20.dp, 0.dp, 20.dp, 28.dp), Arrangement.spacedBy(10.dp)) {
        Groot("Auto invullen", Modifier.padding(bottom = 4.dp), maat = 28)
        veld("Naam", naam, "Bijvoorbeeld merk en model", false, false) { naam = it.take(40) }
        veld("Bruikbare accu in kWh", accu, "Staat in het instructieboekje, bijvoorbeeld 64", accu.isNotBlank() && k == null, true) { accu = it.take(6) }
        veld("Verbruik in kWh per 100 km", verbruik, "Kijk op het dashboard, bijvoorbeeld 17,5", verbruik.isNotBlank() && v == null, true) { verbruik = it.take(5) }
        veld("Snelladen tot hoeveel kW", dc, "Leeg als je auto niet kan snelladen", d == null, true) { dc = it.take(5) }
        Text("Stekker voor snelladen", fontWeight = FontWeight.Bold)
        Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) { listOf("ccs" to "CCS", "chademo" to "CHAdeMO").forEach { (w, t) -> Pil(t, stekker == w, Modifier.weight(1f)) { stekker = w } } }
        Row(Modifier.fillMaxWidth().padding(top = 8.dp), Arrangement.spacedBy(10.dp)) {
            Knop("Terug", Modifier.weight(1f), stil = true, klik = terug)
            Knop("Bewaren", Modifier.weight(1f), aan = k != null && v != null && d != null) {
                val zelfde = nu != null && d == Math.round(nu.dc * 10) / 10.0 && stekker == nu.stekker       // zelfde snellaadvermogen: de laadcurve blijft gelden
                bewaar(Auto("eigen", "", naam.trim().ifEmpty { "Mijn auto" }, 0, k!!, v!!, nu?.ac ?: 11.0, d!!, stekker, if (zelfde) nu!!.curve else emptyList())) }
        }
    }
}
