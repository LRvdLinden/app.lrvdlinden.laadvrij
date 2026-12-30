package app.lrvdlinden.laadvrij

import android.Manifest
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.animateColorAsState
import androidx.compose.foundation.*
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.*
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.scale
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import java.time.Year

@Composable fun Pagina(m: Modifier = Modifier, inhoud: @Composable ColumnScope.() -> Unit) = Box(Modifier.fillMaxSize().verticalScroll(rememberScrollState()), Alignment.TopCenter) {
    Column(m.widthIn(max = 620.dp).fillMaxWidth().statusBarsPadding().padding(20.dp, 20.dp, 20.dp, 0.dp), Arrangement.spacedBy(16.dp)) { inhoud(); Spacer(Modifier.navigationBarsPadding().height(BALK_HOOGTE + 6.dp)) }
}

/** Vraagt toestemming voor meldingen en doet dan iets; stuurt naar de instellingen als dat eerder geweigerd is. */
@Composable fun metMeldingen(): (() -> Unit) -> Unit {
    val c = LocalContext.current; var daarna by remember { mutableStateOf<(() -> Unit)?>(null) }
    val naarInstellingen = { runCatching { c.startActivity(Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, c.packageName)) }; Unit }
    val vraag = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { ja -> if (ja) daarna?.invoke() else naarInstellingen(); daarna = null }
    return { f -> when { Meldingen.mag(c) -> f(); Build.VERSION.SDK_INT >= 33 -> { daarna = f; vraag.launch(Manifest.permission.POST_NOTIFICATIONS) }; else -> naarInstellingen() } }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun MijnPaal(staat: Staat, s: Stand) {
    val c = LocalContext.current; val vraagMelding = metMeldingen()
    val groep = s.groepen.firstOrNull { it.plek.id == staat.mijn } ?: if (s.favorieten.isEmpty()) s.groepen.firstOrNull() else null
    val plek = s.favorieten.firstOrNull { it.id == staat.mijn } ?: s.favorieten.firstOrNull()
    var bewerk by remember { mutableStateOf<Groep?>(null) }
    bewerk?.let { g -> GroepBlad(staat, s, g, g.palen.firstOrNull() ?: plek) { bewerk = null } }
    PullToRefreshBox(staat.laden && staat.status.isNotEmpty(), { staat.ververs() }, Modifier.fillMaxSize()) {
        Pagina {
            if (groep != null || plek != null) Row(Modifier.horizontalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp)) {
                if (s.favorieten.size + s.groepen.size > 1) { s.groepen.forEach { Pil(it.naam, it.id == groep?.id) { staat.mijn = it.plek.id } }; s.favorieten.forEach { Pil(it.naam, groep == null && it.id == plek?.id) { staat.mijn = it.id } } }
                Pil("+ Groep maken", false) { bewerk = nieuweGroep(listOfNotNull(plek)) }
            }
            if (groep != null) { GroepInhoud(staat, s, groep) { bewerk = groep }; if (s.recent.isNotEmpty()) Lijst("Recent bekeken", s.recent.take(4), staat); return@Pagina }
            val f = plek
            if (f == null) {
                Spacer(Modifier.height(24.dp)); Groot("Kies je laadpaal", maat = 36)
                Text("Zoek je straat op de kaart, tik op de paal waar je meestal laadt en kies het hartje.", color = K.grijs, fontSize = 18.sp, lineHeight = 26.sp)
                Box(Modifier.fillMaxWidth().height(300.dp).clip(RoundedCornerShape(28.dp)).background(K.vrijVlak)) { Box(Modifier.align(Alignment.BottomCenter).fillMaxWidth().height(32.dp).background(K.vrijGrond)); PaalBeeld(2, 2, Modifier.align(Alignment.Center).fillMaxHeight().width(200.dp)) }
                Knop("Open de kaart", Modifier.fillMaxWidth(), Icons.Outlined.Map) { staat.tab = 1; if (staat.palen.isEmpty()) staat.locatie(true) }
                if (s.recent.isNotEmpty()) Lijst("Recent bekeken", s.recent, staat)
                return@Pagina
            }
            val p = staat.status[f.id]
            Row(verticalAlignment = Alignment.Top) {
                Column(Modifier.weight(1f), Arrangement.spacedBy(4.dp)) {
                    Groot(f.naam)
                    Klein(listOfNotNull(staat.hier?.let { afstand(meters(it.first, it.second, f.lat, f.lon)) + " hiervandaan" }, p?.aanbieder?.takeIf { it.isNotEmpty() }).joinToString(", ").ifEmpty { "Je vaste laadpaal" })
                }
                IconButton({ staat.open(f) }) { Icon(Icons.Outlined.Map, "Toon op de kaart", tint = K.accent) }
            }
            StandKaart(p, staat.fout)
            StoringRegel(staat.storing[f.id])
            val wacht = s.wacht?.plek?.id == f.id
            when {
                wacht -> Knop("Stop met wachten", Modifier.fillMaxWidth(), Icons.Outlined.NotificationsActive, stil = true) { WachtService.stop(c) }
                p?.isVrij == true -> Knop("Navigeren", Modifier.fillMaxWidth(), Icons.Outlined.Navigation) { staat.rijd(f) }
                else -> Knop("Waarschuw mij als hij vrijkomt", Modifier.fillMaxWidth(), Icons.Outlined.Notifications, aan = p != null) { vraagMelding { WachtService.start(c, f) } }
            }
            if (wacht) Klein("Laadvrij kijkt elke minuut, tot er een plek vrij is of 8 uur voorbij zijn. Je ziet het in je meldingen.")
            if (p != null && !p.isVrij) staat.nabij.takeIf { s.favorieten.first().id == f.id }?.filter { it.isVrij && it.id != f.id }?.minByOrNull { meters(f.lat, f.lon, it.lat, it.lon) }?.let { t ->
                Vlak { PaalRij(t, "Wel vrij, ${afstand(meters(f.lat, f.lon, t.lat, t.lon))} verderop") { staat.open(t.plek()) } }
            }
            LaunchedEffect(f.id) { staat.laadDrukte(f.id); staat.laadStoring(f.id) }
            if (p != null) { Cijfers(p, staat.perKwh(p)); PrijsKaart(staat.prijs(p)); DrukteKaart(staat.drukte[f.id], p); Kosten(p, staat.prijs(p), s.passen) }
            if (s.recent.any { it.id != f.id }) Lijst("Recent bekeken", s.recent.filter { it.id != f.id }.take(4), staat)
        }
    }
}

@Composable fun StandKaart(p: Paal?, fout: String?) {
    val vrij = p?.isVrij ?: true
    val vlak by animateColorAsState(if (vrij) K.vrijVlak else K.bezetVlak, label = "vlak"); val grond by animateColorAsState(if (vrij) K.vrijGrond else K.bezetGrond, label = "grond")
    val tekst = if (vrij) (if (K.donker) Color(0xFFE2D8FB) else Color(0xFF3B2A6B)) else K.bezetKlein
    Box(Modifier.fillMaxWidth().height(372.dp).clip(RoundedCornerShape(28.dp)).background(vlak)) {
        Box(Modifier.align(Alignment.BottomCenter).fillMaxWidth().height(40.dp).background(grond))
        if (p != null) PaalBeeld(p.vrij, p.totaal, Modifier.align(Alignment.CenterEnd).fillMaxHeight().width(212.dp))
        Column(Modifier.padding(22.dp).fillMaxHeight().width(if (p == null) 280.dp else 158.dp), Arrangement.spacedBy(10.dp)) {
            Groot(when { p == null && fout == null -> "Even kijken"; p == null -> "Geen stand"; p.totaal == 0 -> "Onbekend"; vrij -> "Vrij"; else -> "Bezet" }, maat = if (p == null || p.totaal == 0) 34 else 56, kleur = if (vrij) K.vrijTekst else K.bezetTekst)
            Text(if (p == null) fout ?: "We halen de stand op." else standTekst(p.vrij, p.totaal) + ".", color = tekst, fontSize = 16.sp, lineHeight = 23.sp)
            Spacer(Modifier.weight(1f))
            if (p != null) Text(geleden(p.gewijzigd).replaceFirstChar { it.uppercase() }, Modifier.padding(bottom = 34.dp), tekst, fontSize = 15.sp, lineHeight = 20.sp)
        }
    }
}

@Composable fun Cijfers(p: Paal, prijs: Double?) = Row(Modifier.fillMaxWidth().height(IntrinsicSize.Max), Arrangement.spacedBy(10.dp)) {
    @Composable fun vak(groot: String, klein: String) = Column(Modifier.weight(1f).fillMaxHeight().clip(RoundedCornerShape(18.dp)).background(K.vlak).padding(12.dp, 14.dp)) { Groot(groot, maat = 21, regels = 1); Klein(klein) }
    vak(if (p.maxKw > 0) "${p.maxKw} kW" else "Onbekend", "vermogen"); vak("${p.vrij} van ${p.totaal}", "vrij"); vak(prijs?.let(::euro) ?: "Onbekend", if (prijs == null) "prijs" else "per kWh")
}

@Composable fun Kosten(p: Paal, t: Tarief?, passen: List<Pas>) {
    var kwh by remember { mutableFloatStateOf(STANDAARD_KWH.toFloat()) }
    val l = opties(p, t, passen, kwh.toInt()); val beste = l.firstOrNull() ?: return
    Vlak {
        Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Text("Laadbeurt van ${kwh.toInt()} kWh", fontWeight = FontWeight.Bold); if (p.maxKw > 0) Klein("Minstens " + duur(kwh.toDouble() / p.maxKw)) }; Groot(euro(beste.kosten), maat = 26) }
        Slider(kwh, { kwh = it }, valueRange = 5f..80f, steps = 14, colors = SliderDefaults.colors(thumbColor = K.accent, activeTrackColor = K.accent, inactiveTrackColor = K.lijn, activeTickColor = Color.Transparent, inactiveTickColor = Color.Transparent))
        if (l.any { it.pas != null }) OptieLijst(l)
        Klein(listOfNotNull(if (t != null && t.start > 0) "Het tarief van de paal is inclusief ${euro(t.start)} starttarief." else null, if (t != null && t.minuut > 0) "Daar komt ${euroMinuut(t.minuut)} per minuut bij. Dat telt niet mee in het bedrag hierboven." else if (t?.tijdkosten == true) "Er kunnen kosten per minuut bij komen." else null, if (t?.btwBekend == false) "De aanbieder geeft niet aan of btw is inbegrepen." else null,
            if (passen.isEmpty()) "Je laadpas kan een andere prijs rekenen. Voeg je pas toe bij Instellingen." else if (t == null) "Het tarief van de paal zelf is niet bekend." else null).joinToString(" "))
    }
}
fun duur(uren: Double): String { val m = Math.ceil(uren * 60 / 5).toInt() * 5; return if (m < 60) "$m minuten" else "${m / 60} uur" + if (m % 60 > 0) " en ${m % 60} minuten" else "" }

@Composable fun PaalRij(p: Paal, onder: String, rechts: String? = null, klik: () -> Unit) = Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).clickable(role = Role.Button, onClick = klik).padding(vertical = 8.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
    Bol(p.vrij); Column(Modifier.weight(1f)) { Text(p.naam, fontWeight = FontWeight.Bold, maxLines = 1); Klein(onder) }
    if (rechts != null) Text(rechts, fontWeight = FontWeight.SemiBold) else Icon(Icons.AutoMirrored.Outlined.KeyboardArrowRight, null, tint = K.grijs)
}
@Composable fun Lijst(kop: String, l: List<Plek>, staat: Staat) { Groot(kop, Modifier.padding(top = 8.dp), maat = 22); Vlak(ruimte = 6.dp) { l.forEach { x -> Regel(Icons.Outlined.EvStation, x.naam) { staat.open(x) } } } }

@Composable fun Regel(icoon: ImageVector, t: String, onder: String? = null, klik: () -> Unit) = Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).clickable(role = Role.Button, onClick = klik).heightIn(min = 52.dp).padding(12.dp, 10.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
    Icon(icoon, null, tint = K.accent); Column(Modifier.weight(1f)) { Text(t, fontWeight = FontWeight.SemiBold); onder?.let { Klein(it) } }; Icon(Icons.AutoMirrored.Outlined.KeyboardArrowRight, null, tint = K.grijs)
}
@Composable fun Schakel(t: String, onder: String, aan: Boolean, actief: Boolean = true, zet: (Boolean) -> Unit) = Row(Modifier.fillMaxWidth().clickable(actief, role = Role.Switch) { zet(!aan) }.padding(vertical = 10.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
    Column(Modifier.weight(1f)) { Text(t, fontWeight = FontWeight.Bold, color = if (actief) K.tekst else K.grijs); Klein(onder) }
    Switch(aan, null, enabled = actief, colors = SwitchDefaults.colors(checkedTrackColor = if (K.donker) Limoen else Paars, checkedThumbColor = if (K.donker) Inkt else Color.White, uncheckedTrackColor = K.lijn, uncheckedBorderColor = K.lijn, uncheckedThumbColor = if (K.donker) K.grijs else Color.White))
}

@Composable fun MeldingenScherm(staat: Staat, s: Stand) = Pagina {
    val vraag = metMeldingen(); val v = s.voorkeuren; val c = LocalContext.current
    fun zet(n: Voorkeuren) { staat.opslag.wijzig { it.copy(voorkeuren = n) }; if (n.vrij && !v.vrij || n.vol && !v.vol) Werk.nu(c) }
    Groot("Meldingen", maat = 34); Klein(if (s.favorieten.isEmpty()) "Kies eerst een vaste paal op de kaart. Daarna kun je hier meldingen aanzetten." else if (s.favorieten.size == 1) "Voor je vaste paal bij ${s.favorieten[0].naam}." else "Voor je ${s.favorieten.size} vaste palen.")
    Vlak {
        Schakel("Plek komt vrij", "Als er weer een plek is", v.vrij, s.favorieten.isNotEmpty()) { aan -> if (aan) vraag { zet(v.copy(vrij = true)) } else zet(v.copy(vrij = false)) }
        Schakel("Laatste plek raakt bezet", "Dan weet je dat je niet hoeft te gaan", v.vol, s.favorieten.isNotEmpty()) { aan -> if (aan) vraag { zet(v.copy(vol = true)) } else zet(v.copy(vol = false)) }
        Schakel("Tip een andere paal", "De dichtstbijzijnde vrije paal binnen 500 meter", v.tip, v.vol) { zet(v.copy(tip = it)) }
    }
    Groot("Wanneer", Modifier.padding(top = 6.dp), maat = 22)
    Vlak {
        Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(6.dp)) { listOf("Ma", "Di", "Wo", "Do", "Vr", "Za", "Zo").forEachIndexed { i, d ->
            val aan = v.dagen[i] == '1'
            Box(Modifier.weight(1f).height(48.dp).clip(RoundedCornerShape(14.dp)).background(if (aan) (if (K.donker) Limoen else Paars) else K.grond).clickable(role = Role.Checkbox) { zet(v.copy(dagen = v.dagen.replaceRange(i, i + 1, if (aan) "0" else "1"))) }, Alignment.Center) {
                Text(d, color = if (aan) (if (K.donker) Inkt else Color.White) else K.grijs, fontWeight = FontWeight.Bold, fontSize = 15.sp) }
        } }
        Spacer(Modifier.height(14.dp))
        var kiest by remember { mutableStateOf<Boolean?>(null) }
        val hele = v.van == 0 && v.tot == 1440
        Schakel("De hele dag", if (hele) "Je krijgt altijd een melding" else "Alleen tussen de tijden hieronder", hele) { zet(if (it) v.copy(van = 0, tot = 1440) else v.copy(van = 17 * 60, tot = 22 * 60)) }
        if (!hele) Row(Modifier.fillMaxWidth().padding(top = 6.dp), Arrangement.spacedBy(10.dp)) { listOf(true to v.van, false to v.tot).forEach { (van, m) ->
            Column(Modifier.weight(1f).clip(RoundedCornerShape(16.dp)).background(K.grond).clickable(role = Role.Button) { kiest = van }.padding(14.dp, 10.dp)) { Klein(if (van) "Van" else "Tot"); Groot("%02d:%02d".format(m / 60 % 24, m % 60), maat = 24) } } }
        kiest?.let { van -> TijdKiezer(if (van) v.van else v.tot, { kiest = null }) { m -> zet(if (van) v.copy(van = m) else v.copy(tot = if (m == 0) 1440 else m)); kiest = null } }
    }
    Klein("Android controleert je vaste paal ongeveer elk kwartier. Wil je het sneller weten, tik dan bij Mijn paal op “Waarschuw mij als hij vrijkomt”. Dan kijkt Laadvrij elke minuut.")
    Vlak(ruimte = 6.dp) { Regel(Icons.Outlined.BatteryChargingFull, "Komen meldingen te laat?", "Zet accubesparing voor Laadvrij uit") { runCatching { c.startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:${c.packageName}"))) } } }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun TijdKiezer(m: Int, weg: () -> Unit, kies: (Int) -> Unit) {
    val t = rememberTimePickerState(m / 60 % 24, m % 60, true)
    AlertDialog(weg, { TextButton({ kies(t.hour * 60 + t.minute) }) { Text("Klaar", fontWeight = FontWeight.Bold) } }, dismissButton = { TextButton(weg) { Text("Annuleren") } }, text = { TimePicker(t) }, containerColor = K.vlak)
}

@Composable fun InstellingenScherm(staat: Staat, s: Stand) = Pagina {
    val c = LocalContext.current; var nieuw by remember { mutableStateOf(false) }
    fun web(u: String) = Staat.naar(c, Uri.parse(u))
    Groot("Instellingen", maat = 34)
    s.nieuweVersie?.let { Knop("Installeer versie $it", Modifier.fillMaxWidth(), Icons.Outlined.Download) { web("${Net.SITE}/android/") } }
    if (s.favorieten.isNotEmpty()) {
        Groot("Vaste palen", maat = 22)
        Vlak(ruimte = 6.dp) { s.favorieten.forEachIndexed { i, f -> Row(Modifier.fillMaxWidth().padding(start = 12.dp), verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) { Text(f.naam, fontWeight = FontWeight.SemiBold); if (i == 0) Klein("Staat bovenaan, ook in een widget zonder keuze") }
            if (i > 0) IconButton({ staat.opslag.wijzig { it.copy(favorieten = listOf(f) + it.favorieten.filter { x -> x.id != f.id }) }; staat.ververs() }) { Icon(Icons.Outlined.ArrowUpward, "Zet ${f.naam} bovenaan", tint = K.accent) }
            IconButton({ staat.opslag.favoriet(f) }) { Icon(Icons.Outlined.Delete, "Verwijder ${f.naam}", tint = K.grijs) }
        } } }
    }
    if (s.groepen.isNotEmpty()) {
        var bewerk by remember { mutableStateOf<Groep?>(null) }
        Groot("Groepen", maat = 22)
        Vlak(ruimte = 6.dp) { s.groepen.forEach { g -> Regel(Icons.Outlined.EvStation, g.naam, "${g.palen.size} palen") { bewerk = g } } }
        bewerk?.let { g -> GroepBlad(staat, s, g, g.palen.firstOrNull()) { bewerk = null } }
    }
    Groot("Laadpassen", maat = 22)
    var passen by remember { mutableStateOf(false) }
    Vlak(ruimte = 6.dp) { Regel(Icons.Outlined.CreditCard, if (s.passen.isEmpty()) "Voeg je laadpas toe" else s.passen.joinToString(", ") { it.naam }, if (s.passen.isEmpty()) "Zie per paal wat jij betaalt" else "De goedkoopste telt mee in de prijzen") { passen = true } }
    if (passen) PassenBlad(staat, s) { passen = false }
    Groot("Mijn auto", maat = 22)
    var auto by remember { mutableStateOf(false) }
    Vlak(ruimte = 6.dp) { Regel(Icons.Outlined.DirectionsCar, s.auto?.titel ?: "Kies je auto", s.auto?.let { "${getal(it.kWh)} kWh, ongeveer ${it.bereik.toInt()} km bereik" } ?: "Voor laadtijden en de routeplanner") { auto = true } }
    if (auto) AutoBlad(staat, s) { auto = false }
    Groot("Navigatie", maat = 22)
    Vlak(ruimte = 6.dp) { Regel(Icons.Outlined.Navigation, "Navigatie", "Jouw icoon, routes, stem en waarschuwingen") { staat.naviPagina = true } }
    Groot("Weergave", maat = 22)
    Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) { listOf("system" to "Automatisch", "light" to "Licht", "dark" to "Donker").forEach { (w, t) -> Pil(t, s.weergave == w, Modifier.weight(1f)) { staat.opslag.wijzig { it.copy(weergave = w) } } } }
    Groot("Over Laadvrij", maat = 22)
    Vlak(ruimte = 6.dp) {
        Regel(Icons.Outlined.PrivacyTip, "Privacyverklaring") { web("${Net.SITE}/privacy/") }
        Regel(Icons.AutoMirrored.Outlined.HelpOutline, "Support") { web("${Net.SITE}/support/") }
        Regel(Icons.Outlined.AutoAwesome, "Wat is nieuw") { nieuw = true }
        Regel(Icons.Outlined.DirectionsCar, "Autogegevens: Open EV Data", "github.com/KilowattApp/open-ev-data") { web("https://github.com/KilowattApp/open-ev-data") }
        Regel(Icons.Outlined.WavingHand, "Toon het welkomstscherm") { staat.opslag.wijzig { it.copy(welkomKlaar = false) } }
    }
    Klein("Status en tarieven komen uit de open data van het Nationaal Dataportaal Wegverkeer (NDW). Kaart: PDOK, Kadaster. Routes: © OpenStreetMap-bijdragers, via FOSSGIS.")
    Groot("Ontdekken", maat = 22); MeerApps { web("https://lrvdlinden.app") }
    Column(Modifier.fillMaxWidth().padding(vertical = 14.dp), Arrangement.spacedBy(5.dp), Alignment.CenterHorizontally) {
        Box(Modifier.size(64.dp).clip(RoundedCornerShape(15.dp)).background(Paars)) { Image(androidx.compose.ui.res.painterResource(R.drawable.ic_voor), null, Modifier.fillMaxSize().scale96()) }
        Spacer(Modifier.height(5.dp)); Klein("Versie: ${BuildConfig.VERSION_NAME} (${BuildConfig.VERSION_CODE})"); Klein("© ${Year.now().value} Laadvrij")
    }
    if (nieuw) AlertDialog({ nieuw = false }, { TextButton({ nieuw = false }) { Text("Sluiten") } }, title = { Groot("Wat is nieuw", maat = 26) }, containerColor = K.vlak, text = { Text("Navigeren kan nu veel meer. Kies uit drie routes, voeg stops toe, pauzeer je rit en stel je vertrek in. Vermijd tol, snelwegen of veerponten.\n\nMeld onderweg files, ongevallen en flitsers, en zie wat anderen melden. Meerijden waarschuwt je ook zonder route.\n\nKies je eigen icoon bij Instellingen, Navigatie. Bij aankomst onthouden we waar je auto staat.\n\nZet de palen in je straat samen in een groep. Je krijgt één melding zodra er ergens een plek vrijkomt.\n\nWisselt de prijs in de loop van de dag? Dan zie je per uur wat je betaalt en wanneer het goedkoper wordt.\n\nRekent de paal een prijs per minuut, dan staat het bedrag erbij.\n\nIn de widget kies je nu zelf welke paal of groep je ziet. Houd de widget ingedrukt en tik op het potlood of tandwiel.", Modifier.verticalScroll(rememberScrollState())) })
}
private fun Modifier.scale96() = this.then(androidx.compose.ui.Modifier.requiredSize(96.dp))

@Composable fun MeerApps(klik: () -> Unit) {
    val d = K.donker; val accent = if (d) Color(0xFF8A9DFF) else Color(0xFF2747E8); val v = RoundedCornerShape(22.dp)
    Row(Modifier.fillMaxWidth().clip(v).background(if (d) Color(0xFF161B27) else Color.White).border(1.dp, if (d) Color(0xFF262D3D) else Color(0xFFDDE2EC), v).clickable(role = Role.Button, onClick = klik).padding(16.dp), Arrangement.spacedBy(14.dp), Alignment.CenterVertically) {
        Canvas(Modifier.size(56.dp).clip(RoundedCornerShape(13.dp)).background(Color(0xFF121726))) { scale(size.width / 512, androidx.compose.ui.geometry.Offset.Zero) {
            drawPath(Path().apply { moveTo(132f, 146f); lineTo(132f, 370f); lineTo(232f, 370f); moveTo(292f, 370f); lineTo(292f, 146f); lineTo(340f, 146f); arcTo(androidx.compose.ui.geometry.Rect(278f, 146f, 402f, 270f), -90f, 180f, false); lineTo(292f, 270f); moveTo(338f, 270f); lineTo(390f, 370f) }, Color.White, style = Stroke(46f, cap = StrokeCap.Round, join = StrokeJoin.Round))
            drawCircle(Color(0xFF4C6BFF), 34f, androidx.compose.ui.geometry.Offset(404f, 126f)) } }
        Column(Modifier.weight(1f)) { Text("Meer apps van de ontwikkelaar", color = accent, fontWeight = FontWeight.Bold); Klein("Apps voor iPhone, iPad, Apple TV en Homey") }
        Text("Bekijk", Modifier.clip(CircleShape).background(accent).padding(14.dp, 7.dp), if (d) Color(0xFF0D1018) else Color.White, fontSize = 15.sp, fontWeight = FontWeight.Bold)
    }
}
