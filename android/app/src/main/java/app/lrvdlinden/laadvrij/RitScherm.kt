package app.lrvdlinden.laadvrij

import android.Manifest
import android.view.WindowManager
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.VolumeOff
import androidx.compose.material.icons.automirrored.outlined.VolumeUp
import androidx.compose.material.icons.outlined.*
import androidx.compose.material.icons.rounded.Bolt
import androidx.compose.material.icons.rounded.Close
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Rect
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.semantics.*
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import kotlinx.coroutines.async
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale
import kotlin.math.cos
import kotlin.math.sin

private val DiepPaars = Color(0xFF44209A)
fun beeldVan(soort: String) = when (soort) { "file" -> R.drawable.verkeer_file; "ongeval" -> R.drawable.verkeer_ongeval; "pech" -> R.drawable.verkeer_pech; "werk" -> R.drawable.verkeer_werk; "dicht" -> R.drawable.verkeer_dicht; "kruis" -> R.drawable.verkeer_kruis; else -> R.drawable.verkeer_obstakel }

/** Navigeren in Laadvrij: route kiezen, rijden, aankomen. */
@Composable fun RitScherm(staat: Staat, s: Stand, kaart: @Composable (Modifier, IntArray, Int, (Boolean) -> Unit) -> Unit = { m, r, t, l -> RitKaartBeeld(staat.rit, m, r, t, l) }) {
    val rit = staat.rit; val breed = LocalConfiguration.current.screenWidthDp > 600; val d = LocalDensity.current
    var boven by remember { mutableIntStateOf(0) }; var onder by remember { mutableIntStateOf(0) }; var los by remember { mutableStateOf(false) }; var terug by remember { mutableIntStateOf(0) }
    BackHandler { if (rit.fase == Fase.RIJDEN) { if (los || rit.overzicht) { rit.overzicht = false; terug++ } } else rit.stop() }
    (LocalContext.current as? android.app.Activity)?.window?.let { w -> DisposableEffect(rit.fase) { if (rit.fase == Fase.RIJDEN) w.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON); onDispose { w.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON) } } }
    val marge = with(d) { 40.dp.roundToPx() }
    Box(Modifier.fillMaxSize().background(K.grond)) {
        kaart(Modifier.fillMaxSize(), if (breed) intArrayOf(with(d) { 440.dp.roundToPx() }, marge, marge, marge) else intArrayOf(marge, boven + marge, marge, onder + marge), terug) { los = it }
        Column(Modifier.fillMaxHeight().then(if (breed) Modifier.width(420.dp).padding(horizontal = 14.dp) else Modifier.fillMaxWidth()).statusBarsPadding(), Arrangement.spacedBy(10.dp)) {
            Box(Modifier.onSizeChanged { boven = it.height }.padding(horizontal = if (breed) 0.dp else 12.dp).padding(top = 8.dp)) { if (rit.fase == Fase.RIJDEN) Kop(rit) else if (rit.fase == Fase.ER) Aangekomen(rit) }
            Spacer(Modifier.weight(1f))
            if (rit.fase == Fase.RIJDEN && !breed) RijKnoppen(rit, los) { rit.overzicht = false; terug++ }
            Column(Modifier.onSizeChanged { onder = it.height }.shadow(18.dp, RoundedCornerShape(topStart = 30.dp, topEnd = 30.dp)).background(K.vlak, RoundedCornerShape(topStart = 30.dp, topEnd = 30.dp)).navigationBarsPadding().padding(18.dp), Arrangement.spacedBy(13.dp)) { Onderkant(staat, s, rit) }
        }
        if (rit.fase == Fase.RIJDEN && breed) Box(Modifier.align(Alignment.BottomEnd).navigationBarsPadding().padding(start = 436.dp, bottom = 16.dp)) { RijKnoppen(rit, los) { rit.overzicht = false; terug++ } }
    }
}

@Composable private fun Kaartje(inhoud: @Composable ColumnScope.() -> Unit) = Column(Modifier.fillMaxWidth().shadow(16.dp, RoundedCornerShape(28.dp)).background(DiepPaars, RoundedCornerShape(28.dp)).padding(18.dp), Arrangement.spacedBy(14.dp), content = inhoud)
@Composable private fun Wit(t: String, maat: Int, zwaar: FontWeight = FontWeight.SemiBold, m: Modifier = Modifier) = Text(t, m, Color.White, fontSize = maat.sp, lineHeight = (maat * 1.25f).sp, fontWeight = zwaar)

@Composable private fun Kop(rit: Rit) {
    val g = rit.v ?: return; rit.tik       // opnieuw tekenen bij elke gps-plek
    val x = g.straks; val kruis = x?.takeIf { it.soort == "kruis" && it.stroken != null && it.op - g.op < minOf(1500.0, g.totStap) }
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        if (rit.zoekt) Kaartje { Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(14.dp)) { CircularProgressIndicator(Modifier.size(26.dp), Color.White, 3.dp); Wit("Nieuwe route zoeken", 20) } }
        else if (kruis != null) Kaartje {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) { Image(painterResource(R.drawable.verkeer_kruis), null, Modifier.size(60.dp)); Column { Groot(NaviTekst.afstand(kruis.op - g.op), maat = 36, kleur = Color.White); Wit(NaviTekst.kruis(kruis.stroken!!), 20) } }
            KruisBalk(kruis.stroken!!)
        } else { val s = g.huidig
            Kaartje {
                Row(Modifier.semantics(mergeDescendants = true) {}, verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) {
                    StapPijl(s, Modifier.size(60.dp))
                    Column(verticalArrangement = Arrangement.spacedBy(3.dp)) {
                        Groot(NaviTekst.afstand(g.totStap), maat = 36, kleur = Color.White); Wit(if (g.totStap > 4000 && s.soort != "aankomst") "Blijf op deze weg" else s.kop, 20)
                        if (s.sub.isNotEmpty() || s.bord != null) Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) { (s.bord ?: s.weg.takeIf { it.isNotEmpty() && it != s.sub })?.let { Schild(it) }; Wit(s.sub, 17) }
                    }
                }
                s.stroken?.takeIf { g.totStap < 2500 }?.let { StrokenBalk(it) }
            }
        }
        val na = g.daarna
        if (na != null && g.totStap < 600 && g.huidig.m < 400 && na.soort != "aankomst") Hap { Text("Daarna", color = K.grijs, fontWeight = FontWeight.SemiBold, fontSize = 15.sp); StapPijl(na, Modifier.size(24.dp), K.tekst, K.accent); Text(na.kop, fontWeight = FontWeight.SemiBold, fontSize = 15.sp, maxLines = 1) }
        else if (x != null && kruis == null) Hap { Image(painterResource(beeldVan(x.soort)), null, Modifier.size(30.dp)); Text(NaviTekst.melding(x) + if (x.op > g.op) ", over ${NaviTekst.afstand(x.op - g.op)}" else "", fontWeight = FontWeight.SemiBold, fontSize = 15.sp, maxLines = 2) }
    }
}
@Composable private fun Hap(inhoud: @Composable RowScope.() -> Unit) = Row(Modifier.shadow(8.dp, RoundedCornerShape(22.dp)).background(K.vlak, RoundedCornerShape(22.dp)).padding(start = 8.dp, end = 14.dp, top = 6.dp, bottom = 6.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically, content = inhoud)
@Composable private fun Aangekomen(rit: Rit) = Kaartje { Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) { Box(Modifier.size(60.dp).background(Limoen, RoundedCornerShape(20.dp)), Alignment.Center) { Icon(Icons.Rounded.Bolt, null, Modifier.size(38.dp), Inkt) }; Column { Groot("Je bent er", maat = 33, kleur = Color.White); Wit(rit.doel?.naam.orEmpty(), 19) } } }

@Composable fun Schild(weg: String) { val k = weg.uppercase(); val geel = k.startsWith("N"); Text(weg, Modifier.background(if (k.startsWith("E")) Color(0xFF1E7A46) else if (geel) Color(0xFFFFD43B) else Color(0xFFC8202B), RoundedCornerShape(6.dp)).padding(horizontal = 7.dp, vertical = 1.dp), if (geel) Color.Black else Color.White, fontSize = 15.sp, fontWeight = FontWeight.Bold, maxLines = 1) }

/** Pijl voor een afslag of rijstrook, op een vlak van 1 bij 1. */
fun pijlPad(soort: String, w: Float): Path { val sp = "links" in soort; fun x(v: Float) = (if (sp) 1 - v else v) * w
    fun y(v: Float) = v * w
    return Path().apply { fun m(a: Float, b: Float) = moveTo(x(a), y(b))
        fun l(a: Float, b: Float) = lineTo(x(a), y(b))
        when (soort) {
            "licht_rechts", "licht_links" -> { m(.34f, .9f); l(.34f, .58f); l(.72f, .2f); m(.4f, .17f); l(.75f, .17f); l(.75f, .52f) }
            "rechts", "links" -> { m(.24f, .9f); l(.24f, .52f); quadraticTo(x(.24f), y(.38f), x(.38f), y(.38f)); l(.82f, .38f); m(.6f, .14f); l(.84f, .38f); l(.6f, .62f) }
            "scherp_rechts", "scherp_links" -> { m(.28f, .9f); l(.28f, .22f); l(.72f, .72f); m(.74f, .4f); l(.74f, .75f); l(.39f, .75f) }
            "keer" -> { m(.74f, .9f); l(.74f, .38f); arcTo(Rect(Offset(.52f * w, .38f * w), .22f * w), 0f, -180f, false); l(.3f, .68f); m(.12f, .5f); l(.3f, .7f); l(.48f, .5f) }
            else -> { m(.5f, .9f); l(.5f, .14f); m(.22f, .42f); l(.5f, .13f); l(.78f, .42f) } } } }
/** Rotonde van bovenaf, tegen de klok in, tot de afslag die je neemt. */
fun rotondePad(soort: String, w: Float): Path { val h = mapOf("rechts" to 0f, "licht_rechts" to -45f, "scherp_rechts" to 40f, "recht" to -90f, "licht_links" to -135f, "links" to -180f, "scherp_links" to -220f, "keer" to -255f)[soort] ?: -90f; val e = Math.toRadians(h.toDouble()); val c = Offset(.5f * w, .46f * w); val r = .21f * w
    return Path().apply { moveTo(c.x, .96f * w); lineTo(c.x, c.y + r); arcTo(Rect(c, r), 90f, h - 90f, false); val t = Offset(c.x + .46f * w * cos(e).toFloat(), c.y + .46f * w * sin(e).toFloat()); lineTo(t.x, t.y)
        moveTo(t.x + .17f * w * cos(e + 2.4).toFloat(), t.y + .17f * w * sin(e + 2.4).toFloat()); lineTo(t.x, t.y); lineTo(t.x + .17f * w * cos(e - 2.4).toFloat(), t.y + .17f * w * sin(e - 2.4).toFloat()) } }
fun DrawScopeStap(s: NaviStap, c: androidx.compose.ui.graphics.drawscope.DrawScope, kleur: Color, accent: Color) = with(c) { val w = size.minDimension; val dik = Stroke(w * .115f, cap = StrokeCap.Round, join = StrokeJoin.Round)
    when (s.soort) {
        "rotonde" -> { drawCircle(kleur.copy(alpha = .35f), w * .21f, Offset(w * .5f, w * .46f), style = Stroke(w * .115f)); drawPath(rotondePad(s.pijl, w), accent, style = dik) }
        "aankomst", "laadstop" -> drawPath(Path().apply { moveTo(w * .58f, w * .08f); lineTo(w * .2f, w * .56f); lineTo(w * .45f, w * .56f); lineTo(w * .4f, w * .92f); lineTo(w * .8f, w * .4f); lineTo(w * .53f, w * .4f); close() }, accent)
        "afrit" -> { val x = w * (if ("links" in s.pijl) .66f else .34f); drawLine(kleur.copy(alpha = .4f), Offset(x, w * .12f), Offset(x, w * .88f), w * .115f, StrokeCap.Round); drawPath(pijlPad(s.pijl, w), accent, style = dik) }
        else -> drawPath(pijlPad(s.pijl, w), kleur, style = dik) } }
@Composable fun StapPijl(s: NaviStap, m: Modifier, kleur: Color = Color.White, accent: Color = Limoen) = androidx.compose.foundation.Canvas(m) { DrawScopeStap(s, this, kleur, accent) }

@Composable fun StrokenBalk(l: List<NaviStrook>) = Row(Modifier.clearAndSetSemantics { contentDescription = NaviTekst.stroken(l) ?: "Alle rijstroken goed" }, Arrangement.spacedBy(6.dp)) {
    l.forEach { x -> Box(Modifier.weight(1f, false).widthIn(max = 96.dp).fillMaxWidth().height(50.dp).background(if (x.g) Limoen else Color(0x24FFFFFF), RoundedCornerShape(12.dp)), Alignment.Center) {
        androidx.compose.foundation.Canvas(Modifier.size(31.dp)) { x.p.forEach { p -> val deze = x.p.size == 1 || (x.k ?: x.p.first()) == p; drawPath(pijlPad(p, size.minDimension), if (x.g) Inkt.copy(alpha = if (deze) 1f else .28f) else Color(0xB3FFFFFF), style = Stroke(3.8.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round)) } } } } }
@Composable private fun KruisBalk(l: List<String>) = Row(Modifier.clearAndSetSemantics {}, Arrangement.spacedBy(6.dp)) {
    l.forEach { x -> Box(Modifier.weight(1f, false).widthIn(max = 96.dp).fillMaxWidth().height(50.dp).background(if (x == "x") Color(0xFFFFE1DD) else Limoen, RoundedCornerShape(12.dp)), Alignment.Center) {
        if (x == "x") Icon(Icons.Rounded.Close, null, Modifier.size(34.dp), Color(0xFFC3261C)) else if (x.isNotEmpty()) Text(x, color = Inkt, fontSize = 21.sp, fontWeight = FontWeight.Bold) else androidx.compose.foundation.Canvas(Modifier.size(30.dp)) { drawPath(pijlPad("recht", size.minDimension), Inkt, style = Stroke(3.8.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round)) } } } }

@Composable private fun RijKnoppen(rit: Rit, los: Boolean, terug: () -> Unit) {
    val g = rit.v ?: return; rit.tik; val l = g.limiet?.takeIf { it < 999 }
    Row(Modifier.fillMaxWidth().padding(horizontal = 14.dp), verticalAlignment = Alignment.Bottom) {
        Row(Modifier.shadow(10.dp, CircleShape).background(K.vlak, CircleShape).padding(5.dp).semantics(mergeDescendants = true) {}, verticalAlignment = Alignment.CenterVertically) {
            if (l != null) Box(Modifier.size(54.dp).background(Color.White, CircleShape).border(6.dp, Color(0xFFD3242C), CircleShape).semantics { contentDescription = "Maximumsnelheid $l" }, Alignment.Center) { Text("$l", Modifier.clearAndSetSemantics {}, Color.Black, fontSize = 19.sp, fontWeight = FontWeight.Bold) }
            Column(Modifier.padding(start = if (l != null) 10.dp else 16.dp, end = 14.dp, top = 4.dp, bottom = 4.dp)) { Groot("${Math.round(g.kmu)}", maat = 24, kleur = if (l != null && g.kmu > l + 4) K.bezetTekst else K.tekst); Text("km/u", color = K.grijs, fontSize = 13.sp, lineHeight = 15.sp, fontWeight = FontWeight.SemiBold) }
        }
        Spacer(Modifier.weight(1f))
        Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
            GlasKnop(if (rit.stil) Icons.AutoMirrored.Outlined.VolumeOff else Icons.AutoMirrored.Outlined.VolumeUp, if (rit.stil) "Stem aan" else "Stem uit") { rit.wisselStem() }
            if (los || rit.overzicht) GlasKnop(Icons.Outlined.Navigation, "Terug naar de rit", actief = true, klik = terug) else GlasKnop(Icons.Outlined.Map, "Hele route") { rit.overzicht = true }
        }
    }
}

@Composable private fun Onderkant(staat: Staat, s: Stand, rit: Rit) {
    val opnieuw = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { rit.doel?.let(rit::begin) }
    when (rit.fase) {
        Fase.ZOEKEN -> Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(14.dp)) { CircularProgressIndicator(Modifier.size(26.dp), K.accent, 3.dp); Text("Route zoeken", Modifier.weight(1f), fontWeight = FontWeight.Bold); Sluit(rit) }
        Fase.FOUT -> { Text(rit.fout, fontWeight = FontWeight.SemiBold); Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) { Knop("Opnieuw", Modifier.weight(1f)) { if (staat.magLocatie()) rit.doel?.let(rit::begin) else opnieuw.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) }; Knop("Sluit", Modifier.weight(1f), stil = true) { rit.stop() } } }
        Fase.KIEZEN -> Kiezen(staat, s, rit)
        Fase.RIJDEN -> { val x = rit.voorstel; if (x != null) {
                Column(verticalArrangement = Arrangement.spacedBy(3.dp)) { Groot(x.kop, maat = 26); Text(x.tekst, color = K.grijs) }
                var nog by remember(x) { mutableLongStateOf(x.tot - System.currentTimeMillis()) }; LaunchedEffect(x) { while (x.tot > 0) { nog = x.tot - System.currentTimeMillis(); delay(500) } }
                Knop(x.ja + if (x.tot > 0) "  ${maxOf(0, Math.round(nog / 1000.0))}" else "", Modifier.fillMaxWidth()) { rit.neemVoorstel() }; Knop(x.nee, Modifier.fillMaxWidth(), stil = true) { rit.wijsAf() }
            } else { rit.tik; val g = rit.v
                Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Groot(DateTimeFormatter.ofPattern("H:mm").format(Instant.ofEpochMilli(rit.aankomst).atZone(ZoneId.systemDefault())), maat = 30); Text("${NaviTekst.duur(rit.restSeconden)}, ${NaviTekst.afstand(g?.restMeters ?: 0.0)}", color = K.grijs, fontWeight = FontWeight.SemiBold) }
                    Text("Stop", Modifier.clip(RoundedCornerShape(18.dp)).background(K.bezetVlak).clickable(role = Role.Button) { rit.stop() }.padding(horizontal = 24.dp, vertical = 15.dp), K.bezetTekst, fontWeight = FontWeight.Bold, fontSize = 17.sp) }
                val b = rit.bijStop; val n = rit.stops.firstOrNull(); val a = rit.accuStraks; val p = rit.paal
                if (b != null) Strook("Laad tot ${Math.ceil(b.tot).toInt()}%, ongeveer ${Math.ceil(b.minuten).toInt()} min") else if (n != null) Strook("Laadstop: ${n.lader.naam}" + (a?.let { ", aankomst met ${maxOf(0, it.toInt())}%" } ?: ""))
                else if (p != null) Strook(standTekst(p.vrij, p.totaal), p.isVrij) else if (a != null) Strook("Nog ongeveer ${maxOf(0, a.toInt())}% bij aankomst")
            } }
        Fase.ER -> { val p = rit.paal; p?.let { StandRegel(it) }; if (p != null && !p.isVrij) { val c = LocalContext.current; Knop("Waarschuw mij", Modifier.fillMaxWidth(), Icons.Outlined.Notifications) { WachtService.start(c, p.plek()); rit.stop() } }; Knop("Klaar", Modifier.fillMaxWidth(), stil = p != null && !p.isVrij) { rit.stop() } }
        Fase.UIT -> {}
    }
}
@Composable private fun Strook(t: String, goed: Boolean = true) = Row(Modifier.fillMaxWidth().background(if (goed) K.vrijVlak else K.bezetVlak, RoundedCornerShape(16.dp)).padding(horizontal = 14.dp, vertical = 11.dp), Arrangement.spacedBy(9.dp), Alignment.CenterVertically) { val k = if (goed) K.vrijTekst else K.bezetTekst; Icon(Icons.Rounded.Bolt, null, Modifier.size(22.dp), k); Text(t, color = k, fontWeight = FontWeight.Bold) }
@Composable private fun StandRegel(p: Paal) = Text("${standTekst(p.vrij, p.totaal)}, ${p.maxKw} kW", color = if (p.isVrij) K.vrijTekst else K.bezetTekst, fontWeight = FontWeight.Bold)
@Composable private fun Sluit(rit: Rit) = Box(Modifier.size(46.dp).clip(CircleShape).background(K.grond).clickable(role = Role.Button) { rit.stop() }, Alignment.Center) { Icon(Icons.Rounded.Close, "Sluit", tint = K.tekst) }

@Composable private fun Kiezen(staat: Staat, s: Stand, rit: Rit) {
    var auto by remember { mutableStateOf(false) }; val hoog = LocalConfiguration.current.screenHeightDp * .62f
    Column(Modifier.heightIn(max = hoog.dp).verticalScroll(rememberScrollState()), Arrangement.spacedBy(12.dp)) {
        Row { Column(Modifier.weight(1f)) { Groot("Naar ${rit.doel?.naam.orEmpty()}", maat = 26); rit.paal?.let { StandRegel(it) } }; Sluit(rit) }
        rit.routes.forEachIndexed { i, r -> val aan = i == rit.keuze; val b = rit.bereik[i]; val plan = (b as? Bereik.Stops)?.plan
            Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(if (aan) K.vrijVlak else K.grond).clickable(role = Role.RadioButton) { rit.kies(i) }.semantics { selected = aan }.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                val zacht = if (aan && !K.donker) Color(0xFF3B2A6B) else K.grijs
                Column(Modifier.weight(1f)) { Text(if (r.via.isEmpty()) "Route ${i + 1}" else "Via ${r.via}", fontWeight = FontWeight.Bold, fontSize = 17.sp); Klein(onderschrift(r, i == 0, b), kleur = zacht) }
                Column(horizontalAlignment = Alignment.End) { Groot(NaviTekst.duur(r.totaal + (plan?.let { (it.laden * 60).toInt() + it.stops.size * 300 } ?: 0)), maat = 22, kleur = if (aan) K.vrijTekst else K.tekst); Klein(NaviTekst.afstand(r.m.toDouble()), kleur = zacht) } } }
        val a = s.auto
        if (a != null && a.kWh > 0) Column(Modifier.fillMaxWidth().background(K.grond, RoundedCornerShape(20.dp)).padding(14.dp), Arrangement.spacedBy(6.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) { Text("Accu nu", Modifier.weight(1f), fontWeight = FontWeight.Bold); Groot("${rit.accu}%", maat = 22) }
            Slider(rit.accu.toFloat(), { rit.zetAccu(Math.round(it / 5) * 5) }, Modifier.semantics { contentDescription = "Accu nu"; stateDescription = "${rit.accu} procent" }, valueRange = 5f..100f, colors = SliderDefaults.colors(thumbColor = K.accent, activeTrackColor = K.accent, inactiveTrackColor = K.lijn))
            Klein("${a.titel}, daarmee kom je ongeveer ${rit.kmBereik ?: 0} km ver", Modifier.clip(RoundedCornerShape(8.dp)).clickable(onClickLabel = "Kies een andere auto") { auto = true })
            when (val b = rit.bereik[rit.keuze]) {
                is Bereik.Stops -> b.plan.stops.forEach { x -> Row(Modifier.padding(top = 4.dp).semantics(mergeDescendants = true) {}, Arrangement.spacedBy(10.dp), Alignment.CenterVertically) { Box(Modifier.size(34.dp).background(Limoen, CircleShape), Alignment.Center) { Icon(Icons.Rounded.Bolt, null, tint = Inkt) }
                    Column(Modifier.weight(1f)) { Text(x.lader.naam, fontWeight = FontWeight.SemiBold, maxLines = 1); Klein("${if (x.lader.aanbieder.isEmpty()) "" else x.lader.aanbieder + ", "}na ${x.km.toInt()} km, van ${x.van.toInt()}% naar ${Math.ceil(x.tot).toInt()}%") }; Text("${Math.ceil(x.minuten).toInt()} min", fontWeight = FontWeight.Bold) } }
                Bereik.Niet -> Klein("Met deze accu is er geen reeks snelladers die uitkomt. Laad eerst bij en probeer het opnieuw.", kleur = K.bezetTekst)
                Bereik.GeenGegevens -> Klein("De snelladers zijn nu niet op te halen. Je kunt wel gewoon rijden.", kleur = K.bezetTekst)
                Bereik.Rekent -> Klein("Laadstops zoeken"); else -> {}
            }
        } else Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(K.grond).clickable(role = Role.Button) { auto = true }.padding(15.dp), Arrangement.spacedBy(10.dp)) { Icon(Icons.Outlined.DirectionsCar, null, tint = K.vrijTekst); Text("Kies je auto, dan plannen we laadstops", color = K.vrijTekst, fontWeight = FontWeight.SemiBold) }
        val zonder = rit.routes.getOrNull(rit.keuze)?.landen.orEmpty().filter { it !in rit.verkeerIn }.map { Locale("", it).getDisplayCountry(Locale("nl")) }
        if (zonder.isNotEmpty()) Klein("Live files en ongevallen hebben we niet voor ${zonder.joinToString(" en ")}.")
    }
    val vraag = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { rit.start() }; val c = LocalContext.current
    Knop("Start navigatie", Modifier.fillMaxWidth(), Icons.Outlined.Navigation) { if (android.os.Build.VERSION.SDK_INT >= 33 && !Meldingen.mag(c)) vraag.launch(Manifest.permission.POST_NOTIFICATIONS) else rit.start() }
    if (auto) AutoBlad(staat, s) { auto = false; rit.plan() }
}
private fun onderschrift(r: NaviRoute, eerste: Boolean, b: Bereik?): String = listOfNotNull(if (eerste) "snelste" else null, if (r.verkeer.any { it.soort == "dicht" }) "weg afgesloten" else null,
    if (r.vertraging >= 60) "${r.vertraging / 60} min file" else if (r.verkeer.none { it.soort == "file" }) "geen files" else null, if (r.verkeer.any { it.soort == "ongeval" }) "ongeval" else null,
    when (b) { is Bereik.Stops -> "${b.plan.stops.size} ${if (b.plan.stops.size == 1) "laadstop" else "laadstops"}, ${Math.ceil(b.plan.laden).toInt()} min laden"; is Bereik.Haalt -> "nog ${b.over.toInt()}% bij aankomst"; Bereik.Niet -> "niet haalbaar met deze accu"; else -> null }).joinToString(", ").replaceFirstChar { it.uppercase() }

@Composable fun RitKaartBeeld(rit: Rit, m: Modifier, rand: IntArray, terug: Int, los: (Boolean) -> Unit) {
    val c = LocalContext.current; val donker = K.donker; val dpi = LocalDensity.current.density
    val k = remember(donker) { RitKaart(c, rit, donker, dpi).apply { opLos = los; start() } }
    DisposableEffect(k) { onDispose { k.stop() } }
    AndroidView({ k.view }, m)
    LaunchedEffect(terug) { if (terug > 0) k.los = false }
    LaunchedEffect(rand.toList(), k) { k.rand = rand }
    LaunchedEffect(rit.tik, rit.lijn, rit.fase, rit.overzicht, rit.keuze, k) { k.werkBij() }
}

/** Navigeren naar een willekeurig adres, ook buiten Nederland. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable fun NaviZoek(staat: Staat, weg: () -> Unit) = ModalBottomSheet(weg, sheetState = rememberModalBottomSheetState(true), containerColor = K.grond) {
    var q by remember { mutableStateOf("") }; var l by remember { mutableStateOf<List<Adres>?>(null) }; val c = LocalContext.current; val focus = remember { androidx.compose.ui.focus.FocusRequester() }
    LaunchedEffect(q) { if (q.length < 3) l = null else { delay(400); l = zoekOveral(c, q) } }
    LaunchedEffect(Unit) { runCatching { focus.requestFocus() } }
    Column(Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 30.dp).heightIn(min = 420.dp), Arrangement.spacedBy(12.dp)) {
        Groot("Navigeren", maat = 30)
        OutlinedTextField(q, { q = it }, Modifier.fillMaxWidth().then(Modifier.focusRequester(focus)), placeholder = { Text("Adres, plaats of locatie") }, singleLine = true, shape = RoundedCornerShape(16.dp), leadingIcon = { Icon(Icons.Outlined.Search, null) })
        val x = l; if (x == null) Klein("Zoek waar je heen wilt, ook in het buitenland.") else if (x.isEmpty()) Klein("Niets gevonden. Probeer straat, plaats en land.") else Vlak(ruimte = 6.dp) { x.forEach { a -> Regel(Icons.Outlined.Place, a.naam) { weg(); staat.rijd(Plek("adres", a.naam, a.lat, a.lon)) } } }
    }
}

/** Nederlandse adressen uit PDOK, de rest van de wereld uit de adreszoeker van Android. */
suspend fun zoekOveral(c: android.content.Context, q: String): List<Adres> = kotlinx.coroutines.coroutineScope {
    val nl = async { runCatching { Net.zoek(q) }.getOrDefault(emptyList()) }
    val wereld = async(kotlinx.coroutines.Dispatchers.IO) { @Suppress("DEPRECATION") runCatching { if (!android.location.Geocoder.isPresent()) emptyList() else android.location.Geocoder(c, Locale("nl")).getFromLocationName(q, 5).orEmpty()
        .map { a -> Adres((0..a.maxAddressLineIndex).joinToString(", ") { a.getAddressLine(it) }, a.latitude, a.longitude) } }.getOrDefault(emptyList()) }
    val a = nl.await(); val b = wereld.await().filter { it.lat < 50.7 || it.lat > 53.6 || it.lon < 3.3 || it.lon > 7.25 || a.isEmpty() }
    // een plaats in het buitenland staat niet onder vijf Nederlandse straten met dezelfde naam
    (b.take(2) + a.take(5) + b.drop(2)).distinctBy { it.naam }.take(8)
}
