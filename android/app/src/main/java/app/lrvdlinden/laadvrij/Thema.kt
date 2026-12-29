package app.lrvdlinden.laadvrij

import androidx.compose.animation.core.animateFloatAsState
import androidx.compose.animation.core.spring
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.scale
import androidx.compose.ui.graphics.drawscope.translate
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

val Paars = Color(0xFF5B2CC9); val Limoen = Color(0xFFCDF24E); val Inkt = Color(0xFF1C1533)
val Oranje = Color(0xFFFF9A4D); val Bruin = Color(0xFF9A3F00)
val Bricolage = FontFamily(Font(R.font.bricolage_bold, FontWeight.Bold))
val Figtree = FontFamily(Font(R.font.figtree_regular), Font(R.font.figtree_semibold, FontWeight.SemiBold), Font(R.font.figtree_bold, FontWeight.Bold))

@Immutable data class Kleuren(val donker: Boolean, val grond: Color, val vlak: Color, val tekst: Color, val grijs: Color, val lijn: Color, val accent: Color,
    val vrijVlak: Color, val vrijGrond: Color, val vrijTekst: Color, val bezetVlak: Color, val bezetGrond: Color, val bezetTekst: Color, val bezetKlein: Color, val glas: Color)
private val Licht = Kleuren(false, Color(0xFFF6F4FB), Color.White, Inkt, Color(0xFF5C5670), Color(0xFFE3DEEF), Paars, Color(0xFFE2D8FB), Color(0xFFC9BAF3), Paars, Color(0xFFFFE6D1), Color(0xFFF7CDAA), Bruin, Color(0xFF5C3413), Color(0xEBFFFFFF))
private val Donker = Kleuren(true, Color(0xFF120C24), Color(0xFF201838), Color(0xFFF3F0FB), Color(0xFFB4ACC9), Color(0xFF352B52), Color(0xFFB79CF7), Color(0xFF3A2280), Color(0xFF2A1863), Limoen, Color(0xFF4A2A12), Color(0xFF351C0A), Color(0xFFFFB27A), Color(0xFFE9C6A9), Color(0xE6261D42))
val LocalKleuren = staticCompositionLocalOf { Licht }
val K: Kleuren @Composable get() = LocalKleuren.current

@Composable fun LaadvrijThema(weergave: String = "system", inhoud: @Composable () -> Unit) {
    val d = when (weergave) { "light" -> false; "dark" -> true; else -> isSystemInDarkTheme() }
    val k = if (d) Donker else Licht
    val schema = (if (d) darkColorScheme() else lightColorScheme()).copy(primary = k.accent, onPrimary = if (d) Inkt else Color.White, background = k.grond, onBackground = k.tekst,
        surface = k.vlak, onSurface = k.tekst, onSurfaceVariant = k.grijs, surfaceContainerLow = k.grond, outline = k.lijn, surfaceVariant = k.lijn, surfaceContainerHighest = k.lijn)
    CompositionLocalProvider(LocalKleuren provides k) {
        val b = Typography(); val t = b.copy(bodyLarge = b.bodyLarge.copy(fontFamily = Figtree, letterSpacing = 0.sp), bodyMedium = b.bodyMedium.copy(fontFamily = Figtree, letterSpacing = 0.sp), bodySmall = b.bodySmall.copy(fontFamily = Figtree, letterSpacing = 0.sp), labelLarge = b.labelLarge.copy(fontFamily = Figtree, letterSpacing = 0.sp))
        MaterialTheme(schema, typography = t) { CompositionLocalProvider(LocalTextStyle provides TextStyle(fontFamily = Figtree, fontSize = 16.sp, lineHeight = 22.sp, color = k.tekst), content = inhoud) }
    }
}

@Composable fun Groot(t: String, m: Modifier = Modifier, maat: Int = 30, kleur: Color = K.tekst, regels: Int = 3) =
    Text(t, m, kleur, fontSize = maat.sp, lineHeight = (maat * 1.1f).sp, fontFamily = Bricolage, fontWeight = FontWeight.Bold, letterSpacing = (-0.02f * maat).sp, maxLines = regels)
@Composable fun Klein(t: String, m: Modifier = Modifier, kleur: Color = K.grijs, uitlijnen: TextAlign? = null) = Text(t, m, kleur, fontSize = 15.sp, lineHeight = 21.sp, textAlign = uitlijnen)

@Composable fun Knop(t: String, m: Modifier = Modifier, icoon: ImageVector? = null, stil: Boolean = false, aan: Boolean = true, klik: () -> Unit) {
    val vlak = if (stil) K.vrijVlak else if (K.donker) Limoen else Paars
    val voor = if (stil) (if (K.donker) Color.White else Color(0xFF44209A)) else if (K.donker) Inkt else Color.White
    Row(m.heightIn(min = 54.dp).clip(RoundedCornerShape(18.dp)).background(if (aan) vlak else K.lijn).clickable(aan, role = Role.Button, onClick = klik).padding(horizontal = 10.dp, vertical = 12.dp),
        Arrangement.spacedBy(7.dp, Alignment.CenterHorizontally), Alignment.CenterVertically) {
        icoon?.let { Icon(it, null, Modifier.size(22.dp), voor) }
        Text(t, color = if (aan) voor else K.grijs, fontWeight = FontWeight.Bold, fontSize = 16.5.sp, maxLines = 2, textAlign = TextAlign.Center)
    }
}
fun Modifier.glas(k: Kleuren, vorm: Shape) = shadow(14.dp, vorm, ambientColor = Color(0x551C1533), spotColor = Color(0x551C1533)).clip(vorm).background(k.glas).border(1.dp, if (k.donker) Color(0x33FFFFFF) else Color(0xB3FFFFFF), vorm)
fun Modifier.glasRand(k: Kleuren, vorm: Shape) = shadow(16.dp, vorm, ambientColor = Color(0x551C1533), spotColor = Color(0x551C1533)).clip(vorm).border(1.dp, if (k.donker) Color(0x33FFFFFF) else Color(0xCCFFFFFF), vorm)
@Composable fun GlasKnop(icoon: ImageVector, uitleg: String, m: Modifier = Modifier, actief: Boolean = false, klik: () -> Unit) =
    Box(m.size(48.dp).glas(K, CircleShape).then(if (actief) Modifier.background(if (K.donker) Limoen else Paars) else Modifier).clickable(role = Role.Button, onClick = klik), Alignment.Center) {
        Icon(icoon, uitleg, Modifier.size(22.dp), if (actief) (if (K.donker) Inkt else Color.White) else K.tekst)
    }
@Composable fun Pil(t: String, gekozen: Boolean, m: Modifier = Modifier, klik: () -> Unit) = Box(m.heightIn(min = 44.dp).clip(RoundedCornerShape(14.dp)).background(if (gekozen) (if (K.donker) Limoen else Paars) else K.vlak)
    .border(1.dp, if (gekozen) Color.Transparent else K.lijn, RoundedCornerShape(14.dp)).clickable(role = Role.Checkbox, onClick = klik).semantics { this.contentDescription = t + if (gekozen) ", gekozen" else "" }.padding(horizontal = 10.dp, vertical = 10.dp), Alignment.Center) {
    Text(t, maxLines = 1, softWrap = false, color = if (gekozen) (if (K.donker) Inkt else Color.White) else K.tekst, fontWeight = FontWeight.SemiBold, fontSize = 15.sp)
}
@Composable fun Vlak(m: Modifier = Modifier, ruimte: Dp = 16.dp, inhoud: @Composable ColumnScope.() -> Unit) = Column(m.fillMaxWidth().clip(RoundedCornerShape(22.dp)).background(K.vlak).padding(ruimte), content = inhoud)

/** Het bolletje op kaart en in lijsten: het aantal vrije plekken. */
@Composable fun Bol(vrij: Int, m: Modifier = Modifier) = Box(m.size(40.dp).clip(CircleShape).background(if (vrij > 0) Paars else K.bezetVlak).border(3.dp, if (vrij > 0) Paars else K.bezetTekst, CircleShape), Alignment.Center) {
    Text("$vrij", color = if (vrij > 0) Color.White else K.bezetTekst, fontWeight = FontWeight.Bold, fontSize = 17.sp)
}

/** De paal uit het ontwerp: kabels schieten los en het lampje wordt limoen als er een plek vrij is. */
@Composable fun PaalBeeld(vrij: Int, totaal: Int, m: Modifier = Modifier) {
    val vast = (totaal - vrij).coerceAtLeast(0); val twee = totaal != 1
    val a by animateFloatAsState(if (twee && vast >= 1 || !twee && vast == 1) 1f else 0f, spring(0.7f, 120f), label = "links")
    val b by animateFloatAsState(if (twee && vrij == 0 && vast > 1) 1f else 0f, spring(0.7f, 120f), label = "rechts")
    val kast = if (K.donker) Color(0xFF0D0819) else Inkt; val kabel = if (K.donker) Color(0xFFD9732B) else Bruin
    Canvas(m.semantics { contentDescription = standTekst(vrij, totaal) }) {
        val s = size.height / 392f
        translate(size.width - 220 * s, 0f) { scale(s, Offset.Zero) {
            drawRoundRect(kast, Offset(64f, 64f), Size(112f, 296f), CornerRadius(24f))
            drawRoundRect(if (vrij > 0) Limoen else Oranje, Offset(80f, 82f), Size(80f, 12f), CornerRadius(6f))
            fun plug(x: Float, vol: Float, pad: Path) {
                if (vol > 0.02f) { val meet = PathMeasure().apply { setPath(pad, false) }; val deel = Path(); meet.getSegment(meet.length * (1 - vol).coerceIn(0f, 1f), meet.length, deel, true); drawPath(deel, kabel, style = Stroke(11f, cap = StrokeCap.Round)) }
                drawCircle(if (vol > 0.5f) Oranje else Limoen, 21f, Offset(x, 158f))
                if (vol > 0.5f) drawRoundRect(kabel, Offset(x - 9, 150f), Size(18f, 30f), CornerRadius(8f))
                else { drawCircle(kast, 14f, Offset(x, 158f)); for ((dx, dy) in listOf(-4f to -6.5f, 4f to -6.5f, -8f to 0f, 0f to 0f, 8f to 0f, -4f to 6.5f, 4f to 6.5f)) drawCircle(Limoen, 2.2f, Offset(x + dx, 158 + dy)) }
            }
            if (twee) {
                plug(94f, a, Path().apply { moveTo(94f, 172f); cubicTo(60f, 190f, 30f, 230f, 34f, 300f); cubicTo(36f, 340f, 20f, 356f, 0f, 358f) })
                plug(146f, b, Path().apply { moveTo(146f, 172f); cubicTo(190f, 190f, 204f, 236f, 198f, 296f); cubicTo(195f, 334f, 206f, 354f, 220f, 358f) })
            } else plug(120f, a, Path().apply { moveTo(120f, 172f); cubicTo(60f, 190f, 30f, 230f, 34f, 300f); cubicTo(36f, 340f, 20f, 356f, 0f, 358f) })
        } }
    }
}
