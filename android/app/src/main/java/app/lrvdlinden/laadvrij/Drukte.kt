package app.lrvdlinden.laadvrij

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.detectHorizontalDragGestures
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.json.JSONObject
import java.time.LocalDateTime
import java.time.ZoneId

/** Gemeten bezetting: uren[dag 0..6 = ma..zo][uur 0..23] in procenten, null = nog niet gemeten. */
data class Drukte(val sinds: Long?, val dagen: Int, val uren: List<List<Int?>>) {
    val leeg get() = uren.all { d -> d.all { it == null } }
}

fun leesDrukte(json: String): Drukte {
    val o = JSONObject(json); val a = o.optJSONArray("uren")
    val uren = (0 until 7).map { d ->
        val r = a?.optJSONArray(d)
        (0 until 24).map { u -> if (r == null || u >= r.length() || r.isNull(u)) null else r.optDouble(u).takeIf { !it.isNaN() }?.toInt()?.coerceIn(0, 100) }
    }
    return Drukte(if (o.isNull("sinds")) null else o.optLong("sinds"), o.optInt("dagen"), uren)
}

val DAGEN = listOf("Maandag", "Dinsdag", "Woensdag", "Donderdag", "Vrijdag", "Zaterdag", "Zondag")
fun drukteLabel(p: Int) = if (p >= 75) "druk" else if (p >= 40) "gemiddeld" else "rustig"
fun bezetting(p: Paal?): Int? = p?.takeIf { it.totaal > 0 }?.let { ((it.totaal - it.vrij).coerceAtLeast(0) * 100) / it.totaal }

/** De twee rustigste uren na elkaar, tussen 7 en 23 uur; null als het de hele dag ongeveer gelijk is of er te weinig gemeten is. */
fun rustigst(dag: List<Int?>): Int? {
    val overdag = (7..22).mapNotNull { dag[it] }
    if (overdag.size < 6 || overdag.max() - overdag.min() < 15) return null
    return (7..21).filter { dag[it] != null && dag[it + 1] != null }.minByOrNull { dag[it]!! + dag[it + 1]!! }
}

/** Kop en toelichting boven de grafiek. */
fun inzicht(d: Drukte, dag: Int, nu: LocalDateTime, live: Int?): Pair<String, String?> {
    val rij = d.uren[dag]; val vandaag = nu.dayOfWeek.value - 1 == dag
    val beste = rustigst(rij)?.let { "%02d:00 en %02d:00".format(it, it + 2) }
    val normaal = if (vandaag) rij[nu.hour] else null
    if (rij.all { it == null }) return "${DAGEN[dag]} is nog niet gemeten" to null
    if (normaal != null) {
        val kop = when {
            live != null && live - normaal >= 30 -> "Nu drukker dan normaal"
            live != null && normaal - live >= 30 -> "Nu rustiger dan normaal"
            normaal >= 75 -> "Nu meestal druk"
            normaal >= 40 -> "Nu gemiddeld druk"
            else -> "Nu meestal rustig"
        }
        return kop to (beste?.let { "Vandaag het rustigst tussen $it" } ?: "Vandaag blijft het ongeveer even druk")
    }
    return if (beste != null) "Het rustigst tussen $beste" to null else "De hele dag ongeveer even druk" to null
}

@Composable fun DrukteKaart(d: Drukte?, p: Paal?, nu: LocalDateTime = LocalDateTime.now(ZoneId.of("Europe/Amsterdam"))) = Vlak {
    if (d == null || d.leeg) {
        Text("Hoe druk is het meestal?", fontWeight = FontWeight.Bold)
        Klein("We meten deze paal nog. Na een dag zie je hier hoe druk het meestal is.", Modifier.padding(top = 3.dp)); return@Vlak
    }
    val vandaag = nu.dayOfWeek.value - 1
    var dag by remember(vandaag) { mutableIntStateOf(vandaag) }; var uur by remember(dag) { mutableStateOf<Int?>(null) }
    val live = bezetting(p); val rij = d.uren[dag]; val isNu = dag == vandaag
    val (kop, onder) = inzicht(d, dag, nu, live); val gekozen = uur
    Column(Modifier.heightIn(min = 52.dp)) {
        if (gekozen == null) { Groot(kop, maat = 21, regels = 2); onder?.let { Klein(it) } }
        else { val w = rij[gekozen]
            Groot(if (w == null) "Nog niet gemeten" else "$w% bezet, ${drukteLabel(w)}", maat = 21, regels = 1); Klein("${DAGEN[dag]} van %02d:00 tot %02d:00".format(gekozen, (gekozen + 1) % 24)) }
    }
    Row(Modifier.fillMaxWidth().padding(vertical = 12.dp), Arrangement.spacedBy(5.dp)) { DAGEN.forEachIndexed { i, naam ->
        val aan = i == dag
        Box(Modifier.weight(1f).height(44.dp).clip(RoundedCornerShape(13.dp)).background(if (aan) (if (K.donker) Limoen else Paars) else K.grond).clickable(role = Role.Tab) { dag = i }.semantics { selected = aan; contentDescription = naam }, Alignment.Center) {
            Text(naam.take(2), color = if (aan) (if (K.donker) Inkt else Color.White) else K.grijs, fontWeight = FontWeight.Bold, fontSize = 14.sp) }
    } }
    val staaf = if (K.donker) Color(0xFF5A4391) else Color(0xFFC9BAF3); val sterk = if (K.donker) Color(0xFF8D6FDB) else Color(0xFF8E6BE0)
    val nuKleur = if (K.donker) Limoen else Paars; val lijn = K.lijn; val kies = K.tekst
    val piek = rij.withIndex().filter { it.value != null }.maxByOrNull { it.value!! }
    Canvas(Modifier.fillMaxWidth().height(116.dp)
        .semantics { contentDescription = "Drukte op ${DAGEN[dag].lowercase()}. $kop. ${onder ?: ""} " + (piek?.let { "Het drukst rond ${it.index} uur, dan is ${it.value} procent bezet." } ?: "") }
        .pointerInput(dag) { detectTapGestures { o -> val u = (o.x / size.width * 24).toInt().coerceIn(0, 23); uur = if (uur == u) null else u } }
        .pointerInput(dag) { detectHorizontalDragGestures { c, _ -> uur = (c.position.x / size.width * 24).toInt().coerceIn(0, 23) } }) {
        val vak = size.width / 24; val b = vak * .74f; val stippel = PathEffect.dashPathEffect(floatArrayOf(3.dp.toPx(), 4.dp.toPx()))
        for (h in listOf(0f, .5f)) drawLine(lijn, Offset(0f, size.height * h + 1), Offset(size.width, size.height * h + 1), 1.dp.toPx(), pathEffect = stippel)
        fun balk(u: Int, w: Int, breed: Float, kleur: Color) {
            val hoog = (size.height * w / 100f).coerceAtLeast(4.dp.toPx()); val r = minOf(breed / 2, 5.dp.toPx())
            drawRoundRect(kleur, Offset(u * vak + (vak - breed) / 2, size.height - hoog), Size(breed, hoog), CornerRadius(r))
        }
        rij.forEachIndexed { u, w -> if (w != null) balk(u, w, b, if (u == gekozen) sterk else staaf) }
        if (isNu && live != null) balk(nu.hour, live, b * .56f, nuKleur)
        gekozen?.let { drawLine(kies.copy(alpha = .35f), Offset((it + .5f) * vak, 0f), Offset((it + .5f) * vak, size.height), 1.dp.toPx()) }
        drawLine(lijn, Offset(0f, size.height), Offset(size.width, size.height), 1.dp.toPx())
    }
    Row(Modifier.fillMaxWidth().padding(top = 5.dp)) { listOf("0", "6", "12", "18").forEach { Text(it, Modifier.weight(1f), K.grijs, fontSize = 13.sp, lineHeight = 17.sp) } }
    if (isNu && live != null) Row(Modifier.padding(top = 9.dp), Arrangement.spacedBy(16.dp)) { listOf(staaf to "Meestal", nuKleur to "Nu, $live% bezet").forEach { (k, t) ->
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) { Box(Modifier.size(10.dp).clip(CircleShape).background(k)); Klein(t) } } }
    if (d.dagen < 28) Klein(if (d.dagen <= 1) "Gemeten over 1 dag, dus nog een eerste indruk." else "Gemeten over ${d.dagen} dagen.", Modifier.padding(top = 8.dp))
}

