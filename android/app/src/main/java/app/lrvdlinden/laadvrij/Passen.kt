package app.lrvdlinden.laadvrij

import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import org.json.JSONArray
import org.json.JSONObject
import java.util.UUID

/** Een eigen laadpas. vast = eigen prijs per kWh, anders is kwh een opslag bovenop het tarief van de paal. start = kosten per laadbeurt. */
data class Pas(val id: String, val naam: String, val vast: Boolean, val kwh: Double, val start: Double, val aanbieder: String = "") {
    fun geldt(p: Paal) = aanbieder.isBlank() || p.aanbieder.contains(aanbieder.trim(), ignoreCase = true)
}

const val STANDAARD_KWH = 30

/** Wat een laadbeurt kost; pas == null is betalen tegen het tarief van de paal zelf. */
data class Optie(val pas: Pas?, val kosten: Double)

/** Alle mogelijkheden bij deze paal, goedkoopste eerst. Zonder paaltarief blijven alleen passen met een vaste prijs over. */
fun opties(p: Paal, t: Tarief?, passen: List<Pas>, kWh: Int = STANDAARD_KWH): List<Optie> =
    (listOfNotNull(t?.let { Optie(null, it.kosten(kWh)) }) + passen.filter { it.geldt(p) }.mapNotNull { x ->
        if (x.vast) Optie(x, x.start + x.kwh * kWh) else t?.let { Optie(x, it.kosten(kWh) + x.start + x.kwh * kWh) }
    }).sortedBy { it.kosten }

/** Prijs per kWh voor op de kaart: zonder passen het kale tarief, met passen de goedkoopste optie bij 30 kWh inclusief startkosten. */
fun prijsPerKwh(p: Paal, t: Tarief?, passen: List<Pas>): Double? = if (passen.isEmpty()) t?.kwh else opties(p, t, passen).firstOrNull()?.let { it.kosten / STANDAARD_KWH }

/** "0,59", "€ 0.59" of leeg (= 0); null als het geen bruikbaar bedrag is. */
fun leesBedrag(s: String): Double? {
    val t = s.replace("€", "").replace(" ", "").replace("\u00A0", "").replace(',', '.')
    return if (t.isEmpty()) 0.0 else t.toDoubleOrNull()?.takeIf { it in 0.0..50.0 }
}
fun bedragTekst(v: Double): String = java.math.BigDecimal.valueOf(v).stripTrailingZeros().toPlainString().replace('.', ',')

fun passenJson(l: List<Pas>) = JSONArray(l.map { JSONObject().put("id", it.id).put("naam", it.naam).put("vast", it.vast).put("kwh", it.kwh).put("start", it.start).put("aanbieder", it.aanbieder) }).toString()
fun leesPassen(json: String?): List<Pas> = runCatching {
    val a = JSONArray(json ?: "[]")
    (0 until a.length()).map(a::getJSONObject).map { Pas(it.getString("id"), it.getString("naam"), it.optBoolean("vast", true), it.optDouble("kwh", 0.0), it.optDouble("start", 0.0), it.optString("aanbieder")) }
}.getOrDefault(emptyList())

fun Pas.uitleg() = (if (vast) "${euro3(kwh)} per kWh" else if (kwh > 0) "Paaltarief plus ${euro3(kwh)} per kWh" else "Paaltarief") +
    (if (start > 0) ", ${euro(start)} per laadbeurt" else "") + (if (aanbieder.isNotBlank()) ", alleen bij ${aanbieder.trim()}" else "")
/** Opslagen zijn vaak kleiner dan een cent: toon dan meer cijfers. */
private fun euro3(v: Double) = if (Math.abs(v * 100 - Math.round(v * 100)) < 1e-6) euro(v) else "€\u00A0" + bedragTekst(v)

@OptIn(ExperimentalMaterial3Api::class)
@Composable fun PassenBlad(staat: Staat, s: Stand, weg: () -> Unit) = ModalBottomSheet(weg, sheetState = rememberModalBottomSheetState(true), containerColor = K.grond) { PassenInhoud(s.passen) { n -> staat.opslag.wijzig { it.copy(passen = n) } } }

@Composable fun PassenInhoud(passen: List<Pas>, begin: Pas? = null, zet: (List<Pas>) -> Unit) {
    var bewerk by remember { mutableStateOf(begin) }
    Column(Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).imePadding().padding(20.dp, 0.dp, 20.dp, 28.dp), Arrangement.spacedBy(14.dp)) {
        val b = bewerk
        if (b != null) { PasFormulier(b, passen.any { it.id == b.id }, { bewerk = null }, { zet(passen.filter { it.id != b.id }); bewerk = null }) { n -> zet(if (passen.any { it.id == n.id }) passen.map { if (it.id == n.id) n else it } else passen + n); bewerk = null }; return@Column }
        Groot("Laadpassen", maat = 28)
        Klein("Vul de prijs van je eigen contract in. Laadvrij rekent dan per paal uit welke pas het goedkoopst is. Je passen blijven op je telefoon.")
        if (passen.isNotEmpty()) Vlak(ruimte = 6.dp) { passen.forEach { x -> Regel(Icons.Outlined.CreditCard, x.naam, x.uitleg()) { bewerk = x } } }
        Knop("Pas toevoegen", Modifier.fillMaxWidth(), Icons.Outlined.Add) { bewerk = Pas(UUID.randomUUID().toString(), "", true, 0.0, 0.0) }
    }
}

@Composable private fun Veld(t: String, w: String, uitleg: String? = null, geld: Boolean = false, fout: Boolean = false, zet: (String) -> Unit) = OutlinedTextField(w, zet, Modifier.fillMaxWidth(), label = { Text(t) }, singleLine = true, isError = fout,
    prefix = if (geld) ({ Text("€ ") }) else null, supportingText = uitleg?.let { { Text(it, color = if (fout) K.bezetTekst else K.grijs, fontSize = 14.sp) } }, shape = RoundedCornerShape(16.dp),
    keyboardOptions = if (geld) KeyboardOptions(keyboardType = KeyboardType.Decimal) else KeyboardOptions(capitalization = KeyboardCapitalization.Words),
    colors = OutlinedTextFieldDefaults.colors(focusedContainerColor = K.vlak, unfocusedContainerColor = K.vlak, errorContainerColor = K.vlak, unfocusedBorderColor = K.lijn, focusedBorderColor = K.accent, errorBorderColor = K.bezetTekst, errorLabelColor = K.bezetTekst))

@Composable fun PasFormulier(b: Pas, bestaat: Boolean, terug: () -> Unit, verwijder: () -> Unit, bewaar: (Pas) -> Unit) {
    val nieuw = b.naam.isEmpty()
    var naam by remember { mutableStateOf(b.naam) }; var vast by remember { mutableStateOf(b.vast) }; var aanbieder by remember { mutableStateOf(b.aanbieder) }
    var kwh by remember { mutableStateOf(if (nieuw) "" else bedragTekst(b.kwh)) }; var start by remember { mutableStateOf(if (nieuw || b.start == 0.0) "" else bedragTekst(b.start)) }
    val prijs = leesBedrag(kwh); val kosten = leesBedrag(start)
    val goed = naam.isNotBlank() && prijs != null && kosten != null && (!vast || prijs > 0) && prijs <= 5
    Groot(if (bestaat) "Pas wijzigen" else "Pas toevoegen", maat = 28)
    Veld("Naam van de pas", naam) { naam = it.take(40) }
    if (!bestaat) Row(Modifier.horizontalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp)) { listOf("ANWB", "Eneco", "Shell Recharge", "Vattenfall", "MKB Brandstof").forEach { Pil(it, naam == it) { naam = it } } }
    Text("Hoe reken je af?", fontWeight = FontWeight.Bold)
    Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp)) { Pil("Vaste prijs", vast, Modifier.weight(1f)) { vast = true }; Pil("Paaltarief plus opslag", !vast, Modifier.weight(1.5f)) { vast = false } }
    Veld(if (vast) "Prijs per kWh" else "Opslag per kWh", kwh, when { prijs == null -> "Vul een bedrag in, bijvoorbeeld 0,05"; prijs > 5 -> "Dit is een bedrag per kWh, dus meestal onder € 1"; vast -> "Inclusief btw, zoals in je contract"; else -> "Laat leeg als je pas geen opslag rekent" }, true, prijs == null || prijs > 5) { kwh = it.take(8) }
    Veld("Kosten per laadbeurt", start, if (kosten == null) "Vul een bedrag in, bijvoorbeeld 0,35" else "Laat leeg als die er niet zijn", true, kosten == null) { start = it.take(8) }
    Veld("Alleen bij deze aanbieder", aanbieder, "Laat leeg als de prijs bij alle palen geldt") { aanbieder = it.take(40) }
    Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(10.dp)) {
        Knop("Terug", Modifier.weight(1f), stil = true, klik = terug)
        Knop("Bewaren", Modifier.weight(1f), aan = goed) { bewaar(Pas(b.id, naam.trim(), vast, prijs ?: 0.0, kosten ?: 0.0, aanbieder.trim())) }
    }
    if (bestaat) TextButton(verwijder, Modifier.fillMaxWidth()) { Text("Verwijder deze pas", color = K.bezetTekst, fontWeight = FontWeight.SemiBold) }
}

/** De mogelijkheden onder elkaar, de goedkoopste gemarkeerd. */
@Composable fun OptieLijst(l: List<Optie>) = Column(Modifier.fillMaxWidth().padding(top = 4.dp, bottom = 8.dp), Arrangement.spacedBy(4.dp)) { l.forEachIndexed { i, o ->
    val beste = i == 0 && l.size > 1
    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(12.dp)).background(if (beste) K.vrijVlak else Color.Transparent).padding(12.dp, 9.dp), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) { Text(o.pas?.naam ?: "Zonder pas", fontWeight = FontWeight.SemiBold, maxLines = 1); if (beste) Text("Goedkoopst", color = if (K.donker) Limoen else Color(0xFF44209A), fontSize = 14.sp, lineHeight = 18.sp) }
        Text(euro(o.kosten), fontWeight = FontWeight.Bold)
    }
} }
