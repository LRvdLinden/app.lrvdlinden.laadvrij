package app.lrvdlinden.laadvrij

import org.json.JSONArray
import org.json.JSONObject
import java.util.Locale
import kotlin.math.*

// Antwoord van de navigatieserver (website/beheer/api/_lib/navi.php) en de rekenregels, zonder scherm of Android. Zelfde regels als ios/App/Kern/Navi.swift.

data class NaviStrook(val p: List<String>, val g: Boolean, val k: String?)
data class NaviStap(val soort: String, val pijl: String, val kop: String, val sub: String, val zin: String, val weg: String, val bord: String?, val rotonde: Int, val stroken: List<NaviStrook>?, val i: Int, val m: Int, val s: Int)
data class NaviMelding(val id: String, val soort: String, val tekst: String, val lat: Double, val lon: Double, val op: Int, val lengte: Int, val vertraging: Int, val kmu: Int, val stroken: List<String>?, val limiet: Int?)
data class NaviRoute(val m: Int, val s: Int, val lijn: String, val stappen: List<NaviStap>, val limiet: List<Pair<Int, Int>>, val wegen: List<String>, val landen: List<String>, val via: String, val verkeer: List<NaviMelding>, val vertraging: Int) {
    val totaal get() = s + vertraging
}
data class NaviAntwoord(val routes: List<NaviRoute>, val verkeerIn: List<String>)

private fun <T> JSONArray?.lijst(f: (JSONObject) -> T): List<T> = if (this == null) emptyList() else (0 until length()).map { f(getJSONObject(it)) }
private fun JSONArray?.teksten(): List<String> = if (this == null) emptyList() else (0 until length()).map { getString(it) }
private fun JSONObject.tekst(k: String) = if (isNull(k)) null else optString(k).ifEmpty { null }
fun leesMeldingen(a: JSONArray?, bij: Int = 0) = a.lijst { NaviMelding(it.getString("id"), it.getString("soort"), it.getString("tekst"), it.getDouble("lat"), it.getDouble("lon"), it.getInt("op") + bij, it.optInt("lengte"), it.optInt("vertraging"), it.optInt("kmu"),
    it.optJSONArray("stroken")?.teksten(), it.optInt("limiet").takeIf { x -> x > 0 }) }
fun leesNavi(j: String): NaviAntwoord { val o = JSONObject(j)
    return NaviAntwoord(o.getJSONArray("routes").lijst { r -> NaviRoute(r.getInt("m"), r.getInt("s"), r.getString("lijn"),
        r.getJSONArray("stappen").lijst { s -> NaviStap(s.getString("soort"), s.getString("pijl"), s.getString("kop"), s.getString("sub"), s.getString("zin"), s.getString("weg"), s.tekst("bord"), s.optInt("rotonde"),
            s.optJSONArray("stroken")?.lijst { l -> NaviStrook(l.getJSONArray("p").teksten(), l.getBoolean("g"), l.tekst("k")) }, s.getInt("i"), s.getInt("m"), s.getInt("s")) },
        r.getJSONArray("limiet").let { a -> (0 until a.length()).map { a.getJSONArray(it).getInt(0) to a.getJSONArray(it).getInt(1) } }, r.getJSONArray("wegen").teksten(), r.getJSONArray("landen").teksten(), r.getString("via"), leesMeldingen(r.optJSONArray("verkeer")), r.optInt("vertraging")) },
        o.optJSONArray("verkeerIn").teksten()) }

/** Polyline met vijf cijfers achter de komma. */
fun vercijfer(p: List<Punt>): String { val s = StringBuilder(); var a = 0; var b = 0
    for (c in p) { val x = Math.round(c.lat * 1e5).toInt(); val y = Math.round(c.lon * 1e5).toInt()
        for (d in intArrayOf(x - a, y - b)) { var v = if (d < 0) (d shl 1).inv() else d shl 1; while (v >= 32) { s.append(((32 or (v and 31)) + 63).toChar()); v = v shr 5 }; s.append((v + 63).toChar()) }
        a = x; b = y }
    return s.toString() }
fun koersVan(a: Punt, b: Punt): Double { val k = Math.toDegrees(atan2((b.lon - a.lon) * cos(Math.toRadians((a.lat + b.lat) / 2)), b.lat - a.lat)); return if (k < 0) k + 360 else k }
fun hoek(a: Double, b: Double): Double { val d = abs(a - b) % 360; return if (d > 180) 360 - d else d }
/** Een punt per 250 meter is genoeg om laders te zoeken, ook op een rit van 1500 km. */
fun uitgedund(p: List<Punt>): List<Punt> { if (p.size < 3) return p; val u = arrayListOf(p.first()); for (x in p) if (meters(u.last().lat, u.last().lon, x.lat, x.lon) > 250) u += x; if (u.last() != p.last()) u += p.last(); return u }

/** Een route met afstanden per punt: waar ben je, wat komt eraan. */
class Spoor(r: NaviRoute) {
    val punten = ontcijfer(r.lijn)
    val af = DoubleArray(punten.size).also { for (i in 1 until punten.size) it[i] = it[i - 1] + meters(punten[i - 1].lat, punten[i - 1].lon, punten[i].lat, punten[i].lon) }
    val lengte get() = af.lastOrNull() ?: 0.0
    val stapOp = r.stappen.map { af[it.i.coerceIn(0, max(0, af.size - 1))] }
    class Raak(val op: Double, val naast: Double, val punt: Punt, val koers: Double)

    /** Zoekt vlak voor en na de vorige plek, zodat een lus of parallelweg je niet laat verspringen. */
    fun raak(c: Punt, koers: Double?, vanaf: Double, venster: Double = 2000.0): Raak? {
        var beste: Raak? = null; val k = cos(Math.toRadians(c.lat)); var i = max(1, index(vanaf - 120))
        while (i < punten.size && af[i - 1] <= vanaf + venster) {
            val a = punten[i - 1]; val b = punten[i]; val dx = (b.lon - a.lon) * k; val dy = b.lat - a.lat; val l = dx * dx + dy * dy
            if (l > 0) {
                val t = (((c.lon - a.lon) * k * dx + (c.lat - a.lat) * dy) / l).coerceIn(0.0, 1.0); val p = Punt(a.lat + t * dy, a.lon + t * (b.lon - a.lon)); val r = koersVan(a, b)
                val s = meters(c.lat, c.lon, p.lat, p.lon) + (if (koers != null && hoek(koers, r) > 70) 60 else 0)
                if (s < (beste?.naast ?: Double.MAX_VALUE)) beste = Raak(af[i - 1] + t * (af[i] - af[i - 1]), s, p, r)
            }
            i++
        }
        return beste
    }
    /** Eerste punt op of na deze afstand. */
    fun index(m: Double): Int { var a = 0; var b = max(0, af.size - 1); while (a < b) { val k = (a + b) / 2; if (af[k] < m) a = k + 1 else b = k }; return a }
    fun plek(m: Double): Punt { if (punten.size < 2) return punten.firstOrNull() ?: Punt(0.0, 0.0)
        val i = max(1, index(m)); val d = af[i] - af[i - 1]; val t = if (d > 0) ((m - af[i - 1]) / d).coerceIn(0.0, 1.0) else 0.0; val a = punten[i - 1]; val b = punten[i]
        return Punt(a.lat + t * (b.lat - a.lat), a.lon + t * (b.lon - a.lon)) }
    fun stuk(van: Double, tot: Double): List<Punt> { if (tot <= van || punten.size < 2) return emptyList(); val i = index(van); val j = index(tot); return listOf(plek(van)) + (if (i < j) punten.subList(i, j) else emptyList()) + plek(tot) }
}

object NaviTekst {
    /** Op het scherm: 12 km, 1,2 km, 800 m, 40 m. */
    fun afstand(m: Double): String = when { m >= 9950 -> "${Math.round(m / 1000)} km"; m >= 950 -> String.format(Locale("nl"), "%.1f km", m / 1000); m >= 250 -> "${Math.round(m / 50) * 50} m"; else -> "${max(0, Math.round(m / 10) * 10)} m" }
    /** Voor de stem: "2 kilometer", "800 meter". */
    fun gesproken(m: Double): String = when { m >= 1750 -> "${Math.round(m / 1000)} kilometer"; m >= 1250 -> "anderhalve kilometer"; m >= 950 -> "1 kilometer"; m >= 250 -> "${Math.round(m / 100) * 100} meter"; else -> "${max(10, Math.round(m / 10) * 10)} meter" }
    /** "Kies een van de twee rechter rijstroken", alleen als de goede stroken aaneengesloten aan een kant liggen. */
    fun stroken(l: List<NaviStrook>): String? {
        val g = l.map { it.g }; val n = g.count { it }; if (n == 0 || n == g.size) return null
        for ((kant, reeks) in listOf("rechter" to g.reversed(), "linker" to g)) if (reeks.take(n).all { it }) return if (n == 1) "Houd de ${kant}rijstrook aan" else "Kies een van de ${listOf("", "", "twee ", "drie ", "vier ").getOrElse(n) { "" }}$kant rijstroken"
        return if (n == 1) "Kies de ${listOf("eerste", "tweede", "derde", "vierde", "vijfde", "zesde")[min(5, g.indexOf(true))]} rijstrook van links" else null
    }
    fun kruis(l: List<String>): String { val x = l.indices.filter { l[it] == "x" }
        return when { x.size == l.size -> "Alle rijstroken dicht"; x == listOf(l.size - 1) -> "Rechterrijstrook dicht"; x == listOf(0) -> "Linkerrijstrook dicht"; x.size == 1 -> "Rijstrook ${x[0] + 1} dicht"; else -> "${x.size} rijstroken dicht" } }
    fun melding(m: NaviMelding): String = if (m.soort == "kruis" && m.stroken != null) kruis(m.stroken) else if (m.soort == "file" && m.lengte > 0) "${m.tekst} over ${afstand(m.lengte.toDouble())}" else m.tekst
    /** Wanneer de stem iets zegt: hoe harder je rijdt, hoe eerder. */
    fun momenten(kmu: Double) = if (kmu >= 80) listOf(2000.0, 800.0, 250.0) else if (kmu >= 45) listOf(800.0, 300.0, 80.0) else listOf(250.0, 90.0, 25.0)
    fun duur(s: Int): String { val m = max(1, Math.round(s / 60.0).toInt()); return if (m < 60) "$m min" else if (m % 60 == 0) "${m / 60} uur" else "${m / 60} u ${m % 60} min" }
}
fun String.klein() = replaceFirstChar { it.lowercase() }

/** Volgt één route: waar ben je, wat komt eraan, wat moet de stem zeggen. Zonder klok, scherm of netwerk, zodat een hele rit te testen is. */
class Voortgang(var route: NaviRoute, private val gezegd: MutableSet<String> = HashSet()) {
    val spoor = Spoor(route)
    var op = 0.0; private set
    var stap = min(1, route.stappen.size - 1); private set
    var totStap = 0.0; private set
    var restMeters = spoor.lengte; private set
    var restSeconden = route.totaal; private set
    var limiet: Int? = null; private set
    var straks: NaviMelding? = null; private set
    var plek: Punt? = null; private set
    var koers = 0.0; private set
    var kmu = 0.0; private set
    var ernaast = 0; private set
    var er = false; private set
    val zeggen = ArrayList<String>()
    private var vorigTot = Double.MAX_VALUE
    init { gezegd.removeAll { it.startsWith("s") }; reken() }

    val huidig get() = route.stappen.getOrNull(stap) ?: route.stappen.last()
    val daarna get() = route.stappen.getOrNull(stap + 1)
    val komend get() = route.verkeer.filter { it.op + it.lengte > op }

    /** Nieuwe plek van de gps. Snelheid in m/s, koers alleen als je rijdt. Geeft terug hoeveel meter je op de route bent opgeschoten. */
    fun gps(lat: Double, lon: Double, snelheid: Double, richting: Double?, nauwkeurig: Double, spreek: Boolean): Double {
        kmu = max(0.0, snelheid) * 3.6; val k = richting?.takeIf { snelheid > 3 }
        val r = spoor.raak(Punt(lat, lon), k, op, if (op == 0.0) 5000.0 else 2000.0) ?: return 0.0; val oud = op
        if (r.naast <= (nauwkeurig * 1.3).coerceIn(40.0, 90.0)) { ernaast = 0; op = max(r.op, op - 60); plek = r.punt; koers = r.koers }
        else { plek = Punt(lat, lon); if (k != null) { koers = k; ernaast++ } }
        reken(); if (spreek) spreek(); return (op - oud).takeIf { it in 0.0..3000.0 } ?: 0.0
    }
    fun verkeer(l: List<NaviMelding>, vertraging: Int) { route = route.copy(verkeer = l, vertraging = vertraging); reken() }

    private fun reken() {
        val oud = stap; while (stap < route.stappen.size - 1 && spoor.stapOp[stap] < op + 8) stap++
        if (stap != oud) vorigTot = Double.MAX_VALUE
        totStap = max(0.0, spoor.stapOp[stap] - op); restMeters = max(0.0, spoor.lengte - op)
        val hier = route.stappen[max(0, stap - 1)]; val deel = if (hier.m > 0) min(1.0, totStap / hier.m) else 0.0
        val files = route.verkeer.sumOf { if (it.vertraging > 0 && it.lengte > 0) it.vertraging * ((it.op + it.lengte - op) / it.lengte).coerceIn(0.0, 1.0) else 0.0 }
        restSeconden = (hier.s * deel + route.stappen.drop(stap).sumOf { it.s } + files).toInt()
        val i = max(0, spoor.index(op) - 1); val l = route.limiet.lastOrNull { it.first <= i }?.second ?: 0
        // een matrixbord van de laatste 1500 meter gaat voor het vaste bord
        limiet = route.verkeer.lastOrNull { it.limiet != null && it.op <= op && op - it.op < 1500 }?.limiet ?: l.takeIf { it > 0 }
        straks = komend.firstOrNull { it.soort != "snelheid" && it.op - op < 5000 }
        er = restMeters < 35 || stap == route.stappen.size - 1 && restMeters < 60 && kmu < 12
    }
    private fun spreek() {
        val s = huidig; val mom = NaviTekst.momenten(kmu)
        for ((n, m) in mom.withIndex()) if (vorigTot > m && totStap <= m) {
            if (!gezegd.add("s$stap.$n")) continue
            if (n == mom.size - 1) { zeggen += s.zin + "."; break }
            if (totStap > mom[n + 1] * (if (vorigTot == Double.MAX_VALUE) 1.9 else 1.15)) zeggen += "Over ${NaviTekst.gesproken(totStap)}, ${s.zin.klein()}." + (if (n == 1) s.stroken?.let(NaviTekst::stroken)?.let { " $it." }.orEmpty() else "")
            break
        }
        vorigTot = totStap
        for (x in komend) if (x.soort in LET_OP) {
            val d = x.op - op; if (d > max(600.0, kmu * 15)) break
            if (d <= 100 || !gezegd.add("v" + x.id)) continue
            zeggen += "Let op. Over ${NaviTekst.gesproken(d)}, ${NaviTekst.melding(x).klein()}."; break
        }
    }
    companion object { private val LET_OP = setOf("file", "ongeval", "pech", "obstakel", "kruis", "dicht") }
}
