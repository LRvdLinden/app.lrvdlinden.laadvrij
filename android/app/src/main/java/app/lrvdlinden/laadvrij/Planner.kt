package app.lrvdlinden.laadvrij

import org.json.JSONArray
import org.json.JSONObject
import kotlin.math.cos
import kotlin.math.max
import kotlin.math.min
import kotlin.math.sqrt

/** Een elektrische auto: uit de lijst (Open EV Data) of zelf ingevuld. Gelijk aan Auto in de iOS-app. */
data class Auto(val id: String, val merk: String, val naam: String, val jaar: Int, val kWh: Double, val verbruik: Double, val ac: Double, val dc: Double, val stekker: String, val curve: List<Pair<Double, Double>>) {
    val titel: String get() = if (merk.isNotEmpty() && naam.startsWith(merk, true)) naam else listOf(merk, naam).filter { it.isNotEmpty() }.joinToString(" ")
    /** Bereik in km met een volle accu. */
    val bereik: Double get() = kWh / max(verbruik, 5.0) * 100

    /** Vermogen dat de auto bij dit accupercentage aankan. */
    fun kan(p: Double): Double {
        if (curve.isEmpty()) return dc * (if (p < 60) 1.0 else if (p < 80) 0.7 else 0.35)
        if (p <= curve.first().first) return curve.first().second
        for (i in 1 until curve.size) { val a = curve[i - 1]; val b = curve[i]
            if (p <= b.first) return if (b.first == a.first) b.second else a.second + (b.second - a.second) * (p - a.first) / (b.first - a.first) }
        return curve.last().second
    }
    /** Minuten om van het ene naar het andere percentage te laden; 8% gaat verloren als warmte. */
    fun laadtijd(van: Double, tot: Double, kW: Double, snel: Boolean = true): Double {
        if (tot <= van || kW <= 0) return 0.0
        var m = 0.0; var p = van
        while (p < tot) { val d = min(1.0, tot - p); val v = max(1.0, min(kW, if (snel) kan(p + d / 2) else ac)); m += kWh * d / 100 / (v * 0.92) * 60; p += d }
        return m
    }
}

/** Een snellader uit de lijst van de server. */
data class Snellader(val id: String, val naam: String, val aanbieder: String, val lat: Double, val lon: Double, val ccs: Int, val chademo: Int, val totaal: Int, val vrij: Int) {
    fun kW(stekker: String) = if (stekker == "chademo") chademo else ccs
    fun plek() = Plek(id, naam, lat, lon)
}
data class Punt(val lat: Double, val lon: Double)
data class ReisVraag(val auto: Auto, val start: Double = 80.0, val aankomst: Double = 15.0, val minKW: Int = 50, val kou: Boolean = false, val aanbieders: Set<String> = emptySet()) {
    val verbruik: Double get() = auto.verbruik * (if (kou) 1.2 else 1.0)
    /** Kilometers per procent accu. */
    val kmPerProcent: Double get() = auto.kWh / 100 / verbruik * 100
}
data class Laadstop(val lader: Snellader, val km: Double, val van: Double, val tot: Double, val minuten: Double)
data class Langs(val lader: Snellader, val km: Double, val om: Double)
data class Reisplan(val stops: List<Laadstop>, val km: Double, val rijden: Double, val over: Double, val langs: List<Langs>) {
    val laden: Double get() = stops.sumOf { it.minuten }
    /** Rijden, laden en per stop 5 minuten om aan te sluiten. */
    val totaal: Double get() = rijden + laden + stops.size * 5
}

object Planner {
    private const val BUFFER = 10.0     // zoveel procent houden we over bij elke stop
    private const val NAAST = 3.0       // km van de route
    private const val VOL = 80.0

    fun langs(lijn: List<Punt>, totaal: Double, laders: List<Snellader>, q: ReisVraag): List<Langs> {
        if (lijn.size < 2) return emptyList()
        val s = DoubleArray(lijn.size)
        for (i in 1 until lijn.size) s[i] = s[i - 1] + meters(lijn[i - 1].lat, lijn[i - 1].lon, lijn[i].lat, lijn[i].lon) / 1000
        val schaal = if (s.last() > 0) totaal / s.last() else 1.0
        val n = lijn.maxOf { it.lat } + 0.03; val z = lijn.minOf { it.lat } - 0.03; val o = lijn.maxOf { it.lon } + 0.05; val w = lijn.minOf { it.lon } - 0.05
        return laders.filter { it.kW(q.auto.stekker) >= q.minKW && it.totaal > 0 && it.lat < n && it.lat > z && it.lon < o && it.lon > w && (q.aanbieders.isEmpty() || it.aanbieder in q.aanbieders) }.mapNotNull { l ->
            val kx = 111.32 * cos(Math.toRadians(l.lat)); val ky = 110.57
            var beste = Double.POSITIVE_INFINITY; var km = 0.0
            for (i in 1 until lijn.size) {
                val ax = (lijn[i - 1].lon - l.lon) * kx; val ay = (lijn[i - 1].lat - l.lat) * ky; val dx = (lijn[i].lon - l.lon) * kx - ax; val dy = (lijn[i].lat - l.lat) * ky - ay
                val len = dx * dx + dy * dy
                val t = if (len > 0) (-(ax * dx + ay * dy) / len).coerceIn(0.0, 1.0) else 0.0
                val d = sqrt((ax + t * dx) * (ax + t * dx) + (ay + t * dy) * (ay + t * dy))
                if (d < beste) { beste = d; km = s[i - 1] + (s[i] - s[i - 1]) * t }
            }
            if (beste <= NAAST) Langs(l, km * schaal, beste) else null
        }.sortedWith(compareBy({ it.km }, { it.lader.id }))
    }

    private class Stand(val kost: Double, val accu: Double, val vorige: Int)

    /** Snelste reeks laadstops, of null als er een stuk is dat de auto niet haalt. */
    fun plan(lijn: List<Punt>, km: Double, minuten: Double, laders: List<Snellader>, q: ReisVraag): Reisplan? {
        val l = langs(lijn, km, laders, q); val per = q.kmPerProcent
        val direct = q.start - km / per
        if (direct >= q.aankomst) return Reisplan(emptyList(), km, minuten, direct, l)
        val st = arrayOfNulls<Stand>(l.size); var einde: Triple<Double, Int, Double>? = null
        fun om(i: Int) = l[i].om * 1.3                                          // km heen naar de lader
        /** Vaste kosten van een stop in minuten: aansluiten, omrijden en de kans op wachten. */
        fun stop(i: Int): Double { val x = l[i].lader; return 5 + om(i) * 2 / 50 * 60 + (if (x.totaal == 1) 8 else if (x.totaal < 4) 3 else 0) + (if (x.vrij == 0) 8 else 0) }
        for (i in l.indices) { val a = q.start - (l[i].km + om(i)) / per; if (a >= BUFFER) st[i] = Stand(stop(i), a, -1) }
        for (i in l.indices) {
            val s = st[i] ?: continue; val kw = l[i].lader.kW(q.auto.stekker).toDouble()
            // in één keer door naar de bestemming
            val nodig = q.aankomst + (km - l[i].km + om(i)) / per
            if (nodig <= 100) { val tot = max(nodig, s.accu); val k = s.kost + q.auto.laadtijd(s.accu, tot, kw); val e = einde; if (e == null || k < e.first) einde = Triple(k, i, tot) }
            // of tot 80% en dan naar een volgende lader
            if (s.accu >= VOL) continue
            val k = s.kost + q.auto.laadtijd(s.accu, VOL, kw)
            for (j in i + 1 until l.size) {
                if (l[j].km <= l[i].km + 1) continue
                val a = VOL - (l[j].km - l[i].km + om(i) + om(j)) / per
                if (a < BUFFER) continue
                val nieuw = k + stop(j); val oud = st[j]
                if (oud == null || nieuw < oud.kost) st[j] = Stand(nieuw, a, i)
            }
        }
        val e = einde ?: return null
        val stops = ArrayDeque<Laadstop>(); var i = e.second; var tot = e.third
        while (i >= 0) { val s = st[i]!!; stops.addFirst(Laadstop(l[i].lader, l[i].km, s.accu, tot, q.auto.laadtijd(s.accu, tot, l[i].lader.kW(q.auto.stekker).toDouble()))); i = s.vorige; tot = VOL }
        return Reisplan(stops.toList(), km, minuten, q.aankomst, l)
    }
}

/** Lijn van de routeserver (polyline, vijf cijfers achter de komma). */
fun ontcijfer(s: String): List<Punt> {
    val u = ArrayList<Punt>(); var la = 0; var lo = 0; var i = 0
    fun volgende(): Int { var r = 0; var sh = 0; while (i < s.length) { val c = s[i++].code - 63; r = r or ((c and 31) shl sh); sh += 5; if (c < 32) break }; return if (r and 1 == 1) (r shr 1).inv() else r shr 1 }
    while (i < s.length) { la += volgende(); lo += volgende(); u += Punt(la / 1e5, lo / 1e5) }
    return u
}

fun leesAuto(o: JSONObject): Auto { val c = o.optJSONArray("c") ?: JSONArray()
    return Auto(o.getString("id"), o.optString("m"), o.getString("n"), o.optInt("j"), o.getDouble("k"), o.getDouble("v"), o.optDouble("ac", 11.0), o.optDouble("dc", 0.0), o.optString("s", "ccs"),
        (0 until c.length()).map { c.getJSONArray(it) }.map { it.getDouble(0) to it.getDouble(1) }) }
fun leesAutos(json: String): List<Auto> { val a = JSONArray(json); return (0 until a.length()).map { leesAuto(a.getJSONObject(it)) } }
fun Auto.json(): String = JSONObject().put("id", id).put("m", merk).put("n", naam).put("j", jaar).put("k", kWh).put("v", verbruik).put("ac", ac).put("dc", dc).put("s", stekker)
    .put("c", JSONArray(curve.map { JSONArray(listOf(it.first, it.second)) })).toString()

fun leesSnelladers(json: String): List<Snellader> { val a = JSONObject(json).getJSONArray("palen")
    return (0 until a.length()).mapNotNull { runCatching { val r = a.getJSONArray(it); val s = r.optJSONObject(6)
        Snellader(r.getString(0), r.getString(1), r.optString(2), r.getDouble(3), r.getDouble(4), s?.optInt("ccs") ?: 0, s?.optInt("chademo") ?: 0, r.optInt(7), r.optInt(8)) }.getOrNull() } }

data class Weg(val km: Double, val minuten: Double, val lijn: List<Punt>)
fun leesRoutes(json: String): List<Weg> { val a = JSONObject(json).getJSONArray("routes")
    return (0 until a.length()).map(a::getJSONObject).map { Weg(it.getDouble("m") / 1000, it.getDouble("s") / 60, ontcijfer(it.getString("lijn"))) } }

/** Kortste laadtijd bij deze paal van 20 naar 80%, of null als er geen passende stekker is. */
fun laadtijdBij(p: Paal, a: Auto): Double? = p.aansluitingen.mapNotNull { x -> when {
    x.kw <= 0 -> null
    x.stekker == Stekker.TYPE2 -> if (a.ac > 0) a.laadtijd(20.0, 80.0, x.watt / 1000, false) else null
    a.dc <= 0 -> null
    x.stekker == Stekker.CCS && a.stekker == "ccs" || x.stekker == Stekker.CHADEMO && a.stekker == "chademo" -> a.laadtijd(20.0, 80.0, x.watt / 1000)
    else -> null } }.minOrNull()

/** "35 min" of "2 uur 5 min". */
fun tijd(min: Double): String { val m = Math.round(min).toInt().coerceAtLeast(1); return if (m < 60) "$m min" else "${m / 60} uur" + if (m % 60 > 0) " ${m % 60} min" else "" }

data class Gevonden(val plek: Plek, val aanbieder: String)
data class Storing(val n: Int, val soort: String, val at: Long, val defect: Int)
fun leesStoring(o: JSONObject) = Storing(o.optInt("n"), o.optString("soort"), o.optLong("at"), o.optInt("defect"))
fun Storing.tekst(): String? = listOfNotNull(
    if (n > 0) (if (n == 1) "1 melding" else "$n meldingen") + ": " + (StoringSoort.entries.firstOrNull { it.code == soort }?.naam ?: "storing") else null,
    if (defect > 0) (if (defect == 1) "1 laadpunt is defect" else "$defect laadpunten zijn defect") + " volgens de aanbieder" else null).joinToString("\n").ifEmpty { null }

/** Wat je over een paal kunt melden. De server kent alleen deze codes. */
enum class StoringSoort(val code: String, val naam: String) {
    LAADT_NIET("laadt_niet", "De paal laadt niet"), SCHERM("scherm", "Scherm of lampje is stuk"), KABEL("kabel", "Kabel of stekker is stuk"),
    PAS("pas", "Mijn laadpas werkt niet"), GEBLOKKEERD("geblokkeerd", "De plek is geblokkeerd"), WERKT("werkt", "De paal werkt weer")
}
