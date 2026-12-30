package app.lrvdlinden.laadvrij

import org.json.JSONArray
import org.json.JSONObject
import java.time.Instant
import java.time.ZoneId
import java.util.Locale
import kotlin.math.cos
import kotlin.math.roundToInt
import kotlin.math.sqrt

data class Aansluiting(val type: String, val kabel: Boolean, val watt: Double, val vrij: Int, val totaal: Int, val tarieven: List<String>) {
    val stekker: Stekker get() = Stekker.van(type)
    val kw: Int get() = (watt / 1000).roundToInt()
}

enum class Stekker(val naam: String) {
    TYPE2("Type 2"), CCS("CCS"), CHADEMO("CHAdeMO"), ANDERS("Anders");
    companion object {
        fun van(t: String) = when {
            t.startsWith("IEC_62196_T2_COMBO") -> CCS
            t.startsWith("IEC_62196_T2") -> TYPE2
            t.startsWith("CHADEMO") -> CHADEMO
            else -> ANDERS
        }
    }
}

data class Paal(
    val id: String, val naam: String, val lat: Double, val lon: Double, val aanbieder: String,
    val aansluitingen: List<Aansluiting>, val gewijzigd: Long,
) {
    val vrij: Int get() = aansluitingen.sumOf { it.vrij }
    val totaal: Int get() = aansluitingen.sumOf { it.totaal }
    val maxKw: Int get() = aansluitingen.maxOfOrNull { it.kw } ?: 0
    val tarieven: List<String> get() = aansluitingen.flatMap { it.tarieven }.distinct()
    val isVrij: Boolean get() = vrij > 0
}

/** Een gekozen paal; de status wordt er steeds vers bij opgehaald. */
data class Plek(val id: String, val naam: String, val lat: Double, val lon: Double)

fun Paal.plek() = Plek(id, naam, lat, lon)

data class Tarief(val kwh: Double, val start: Double, val tijdkosten: Boolean, val btwBekend: Boolean, val minuut: Double = 0.0, val dag: List<Double?>? = null) {
    fun kosten(kWh: Int) = start + kwh * kWh
}

data class Filter(val alleenVrij: Boolean = false, val stekkers: Set<Stekker> = emptySet(), val minKw: Int = 0, val aanbieders: Set<String> = emptySet()) {
    fun past(p: Paal) = (aanbieders.isEmpty() || p.aanbieder in aanbieders) && p.aansluitingen.any {
        (!alleenVrij || it.vrij > 0) && (stekkers.isEmpty() || it.stekker in stekkers) && it.kw >= minKw
    }
    val aantal: Int get() = (if (stekkers.isEmpty()) 0 else 1) + (if (minKw > 0) 1 else 0) + (if (aanbieders.isEmpty()) 0 else 1)
}

enum class Prijsklasse { LAAG, MIDDEN, HOOG }

/** Verdeelt de prijzen in beeld in drie groepen; bij (bijna) gelijke prijzen is alles 'midden'. */
fun prijsklassen(prijzen: Map<String, Double>): Map<String, Prijsklasse> {
    val lo = prijzen.values.minOrNull() ?: return emptyMap()
    val span = prijzen.values.max() - lo
    if (span < 0.02) return prijzen.mapValues { Prijsklasse.MIDDEN }
    return prijzen.mapValues { (_, p) ->
        when { p <= lo + span / 3 -> Prijsklasse.LAAG; p <= lo + span * 2 / 3 -> Prijsklasse.MIDDEN; else -> Prijsklasse.HOOG }
    }
}

data class Voorkeuren(val vrij: Boolean = false, val vol: Boolean = false, val tip: Boolean = true, val dagen: String = "1111111", val van: Int = 0, val tot: Int = 1440) {
    fun nu(epoch: Long = System.currentTimeMillis() / 1000): Boolean {
        val d = Instant.ofEpochSecond(epoch).atZone(ZoneId.of("Europe/Amsterdam"))
        val m = d.hour * 60 + d.minute
        val dag = d.dayOfWeek.value - 1
        return when {
            van == tot -> dagen[dag] == '1'
            van < tot -> dagen[dag] == '1' && m in van until tot
            m >= van -> dagen[dag] == '1'
            m < tot -> dagen[(dag + 6) % 7] == '1' // over middernacht hoort bij de vorige dag
            else -> false
        }
    }
}

fun meters(a: Double, b: Double, c: Double, d: Double): Double {
    val x = Math.toRadians(d - b) * cos(Math.toRadians((a + c) / 2)); val y = Math.toRadians(c - a)
    return 6371000 * sqrt(x * x + y * y)
}

fun afstand(m: Double): String = if (m < 1000) "${(m / 10).roundToInt().coerceAtLeast(1) * 10} m" else String.format(NL, "%.1f km", m / 1000)
fun euro(v: Double): String = "€\u00A0" + String.format(NL, "%.2f", v)
val NL: Locale = Locale.forLanguageTag("nl-NL")

fun geleden(epoch: Long, nu: Long = System.currentTimeMillis() / 1000): String {
    if (epoch <= 0) return "onbekend"
    val m = (nu - epoch) / 60
    return when {
        m < 2 -> "net gewijzigd"
        m < 60 -> "$m min geleden gewijzigd"
        m < 48 * 60 -> "${m / 60} uur geleden gewijzigd"
        else -> "${m / 1440} dagen geleden gewijzigd"
    }
}

fun standTekst(vrij: Int, totaal: Int) = when {
    totaal == 0 -> "Status onbekend"
    vrij == 0 && totaal == 1 -> "De plek is niet vrij"
    vrij == 0 -> "Geen van de $totaal plekken is vrij"
    else -> "$vrij van $totaal ${if (totaal == 1) "plek" else "plekken"} vrij"
}

fun leesPalen(json: String): List<Paal> {
    val f = JSONObject(json).getJSONArray("features")
    return (0 until f.length()).mapNotNull { i ->
        runCatching {
            val o = f.getJSONObject(i); val p = o.getJSONObject("properties"); val c = o.getJSONObject("geometry").getJSONArray("coordinates")
            val a = p.optJSONArray("availabilities") ?: JSONArray()
            fun tekst(k: String) = if (p.isNull(k)) "" else p.optString(k).trim()
            Paal(o.getString("id"), tekst("address").ifEmpty { "Laadpaal" }, c.getDouble(1), c.getDouble(0),
                tekst("operator_name").ifEmpty { tekst("owner_name") },
                (0 until a.length()).map { j ->
                    val x = a.getJSONObject(j); val t = x.optJSONArray("tariff_ids") ?: JSONArray()
                    Aansluiting(x.optString("connector_type"), x.optString("connector_format") == "CABLE", x.optDouble("power_max", 0.0).takeIf { !it.isNaN() } ?: 0.0,
                        x.optInt("available"), x.optInt("total"), (0 until t.length()).map(t::getString))
                },
                runCatching { Instant.parse(tekst("last_updated")).epochSecond }.getOrDefault(0))
        }.getOrNull()
    }
}
