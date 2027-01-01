package app.lrvdlinden.laadvrij

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.util.Locale
import java.util.concurrent.ConcurrentHashMap
import org.json.JSONArray

data class Adres(val naam: String, val lat: Double, val lon: Double)
data class Versie(val naam: String, val code: Int)

/** De server antwoordt, maar met een fout; tekst is de uitleg die hij meestuurt. */
class ServerFout(val code: Int, val tekst: String?) : IOException("HTTP $code")

object Net {
    private const val NDW = "https://dotnl.ndw.nu/api/rest/geojson/dynamic-road-status/charge-point-data/v1/features"
    const val SITE = "https://laadvrij.lrvdlinden.app"
    private const val API = "$SITE/beheer/api"
    private val tarieven = ConcurrentHashMap<String, Pair<Long, Tarief?>>()

    private fun vraag(url: String, body: String? = null, wacht: Int = 15_000): String {
        val c = URL(url).openConnection() as HttpURLConnection
        try {
            c.connectTimeout = 10_000; c.readTimeout = wacht
            c.setRequestProperty("User-Agent", "Laadvrij/${BuildConfig.VERSION_NAME} (Android)")
            if (body != null) {
                c.requestMethod = "POST"; c.doOutput = true
                c.setRequestProperty("Content-Type", "application/json")
                c.outputStream.use { it.write(body.toByteArray()) }
            }
            if (c.responseCode !in 200..299) throw ServerFout(c.responseCode, runCatching { JSONObject(c.errorStream.bufferedReader().use { it.readText() }).getString("error") }.getOrNull())
            return c.inputStream.bufferedReader().use { it.readText() }
        } finally { c.disconnect() }
    }

    suspend fun palen(west: Double, zuid: Double, oost: Double, noord: Double): List<Paal> = withContext(Dispatchers.IO) {
        leesPalen(vraag(NDW + String.format(Locale.ROOT, "?bbox=%.5f,%.5f,%.5f,%.5f", west, zuid, oost, noord)))
    }

    suspend fun rond(lat: Double, lon: Double, straal: Double = 600.0): List<Paal> {
        val dLat = straal / 111_320; val dLon = straal / 68_000
        return palen(lon - dLon, lat - dLat, lon + dLon, lat + dLat).sortedBy { meters(lat, lon, it.lat, it.lon) }
    }

    /** Prijzen per tarief-id, 30 minuten onthouden (een tarief kan per tijdstip verschillen). */
    suspend fun tarieven(ids: Collection<String>): Map<String, Tarief> {
        val nu = System.currentTimeMillis()
        val mist = ids.distinct().filter { (tarieven[it]?.first ?: 0) < nu - 30 * 60_000 }.take(300)
        coroutineScope {
            mist.chunked(50).map { deel ->
                async(Dispatchers.IO) {
                    runCatching {
                        val o = JSONObject(vraag("$API/tarieven?dag=1&ids=" + URLEncoder.encode(deel.joinToString(","), "UTF-8"))).getJSONObject("tarieven")
                        deel.forEach { id ->
                            tarieven[id] = nu to o.optJSONObject(id)?.let { Tarief(it.getDouble("kwh"), it.optDouble("start", 0.0), it.optBoolean("tijdkosten"), it.optBoolean("btwBekend", true), it.optDouble("minuut", 0.0),
                                it.optJSONArray("dag")?.takeIf { d -> d.length() == 24 }?.let { d -> (0 until 24).map { u -> if (d.isNull(u)) null else d.getDouble(u) } }) }
                        }
                    }
                }
            }.awaitAll()
        }
        return ids.mapNotNull { id -> tarieven[id]?.second?.let { id to it } }.toMap()
    }

    suspend fun drukte(id: String): Drukte = withContext(Dispatchers.IO) { leesDrukte(vraag("$API/drukte?id=" + URLEncoder.encode(id, "UTF-8"))) }

    suspend fun zoek(q: String): List<Adres> = withContext(Dispatchers.IO) {
        val docs = JSONObject(vraag("https://api.pdok.nl/bzk/locatieserver/search/v3_1/free?rows=8&fl=weergavenaam,centroide_ll&fq=type:(adres%20OR%20weg%20OR%20woonplaats%20OR%20postcode)&q=" + URLEncoder.encode(q, "UTF-8")))
            .getJSONObject("response").getJSONArray("docs")
        (0 until docs.length()).mapNotNull { i ->
            val d = docs.getJSONObject(i)
            val m = Regex("""POINT\(([\d.]+) ([\d.]+)\)""").find(d.optString("centroide_ll")) ?: return@mapNotNull null
            Adres(d.optString("weergavenaam"), m.groupValues[2].toDouble(), m.groupValues[1].toDouble())
        }
    }

    /** Zoekt straten (weg) of adressen bij PDOK. Filters gaan als losse voorwaarden mee; aanhalingstekens in een naam horen daar niet in. */
    suspend fun pdok(q: String, type: String, vararg filters: String): List<Treffer> = withContext(Dispatchers.IO) {
        val u = StringBuilder("https://api.pdok.nl/bzk/locatieserver/search/v3_1/free?rows=50&fl=weergavenaam,straatnaam,huis_nlt,woonplaatsnaam,centroide_ll"); (listOf("type:$type") + filters).forEach { u.append("&fq=").append(URLEncoder.encode(it, "UTF-8")) }
        leesTreffers(vraag(u.append("&q=").append(URLEncoder.encode(q, "UTF-8")).toString()))
    }
    fun leesTreffers(j: String): List<Treffer> { val l = JSONObject(j).getJSONObject("response").getJSONArray("docs")
        return (0 until l.length()).map(l::getJSONObject).mapNotNull { d -> val m = Regex("""POINT\(([\d.]+) ([\d.]+)\)""").find(d.optString("centroide_ll")) ?: return@mapNotNull null; Treffer(d.optString("straatnaam"), d.optString("huis_nlt"), d.optString("woonplaatsnaam"), d.optString("weergavenaam"), m.groupValues[2].toDouble(), m.groupValues[1].toDouble()) } }

    suspend fun snelladers(): List<Snellader> = withContext(Dispatchers.IO) { leesSnelladers(vraag("$API/snelladers")) }
    suspend fun routes(van: Adres, naar: Adres): List<Weg> = withContext(Dispatchers.IO) {
        fun p(a: Adres) = String.format(Locale.ROOT, "%.3f,%.3f", a.lat, a.lon)      // op 100 meter: genoeg voor de planner
        leesRoutes(vraag("$API/route?van=${p(van)}&naar=${p(naar)}"))
    }
    private fun plek(p: Punt) = JSONArray(listOf(p.lat, p.lon))
    /** Vraag aan de navigatieserver, versie 2. Een oudere server kent de velden niet en slaat ze over. */
    fun naviVraag(van: Punt, naar: Punt, koers: Int?, via: List<Via>, modus: String, k: NaviKeuzes, ook: Set<String>, install: String, oud: Boolean = false): JSONObject = JSONObject().put("v", 2).put("van", plek(van)).put("naar", plek(naar)).apply { if (koers != null) put("koers", koers) }
        .put("via", JSONArray(via.take(MAX_VIA).map { x -> plek(Punt(x.lat, x.lon)).let { p -> if (oud) p else JSONObject().put("p", p).put("soort", if (x.laad != null) "laad" else "stop").put("naam", x.naam.take(80)) } }))
        .put("vermijd", JSONArray((k.vermijd + ook).distinct())).put("modus", modus).put("rustig", k.rustig).put("flits", k.flits && modus == "auto").put("borden", k.borden != "uit" && modus == "auto").put("install", install)
    suspend fun navi(van: Punt, naar: Punt, koers: Int?, via: List<Via>, modus: String, k: NaviKeuzes, ook: Set<String>, install: String): NaviAntwoord = withContext(Dispatchers.IO) {
        fun haal(oud: Boolean) = leesNavi(vraag("$API/navi", naviVraag(van, naar, koers, via, modus, k, ook, install, oud).toString(), 40_000))
        // een oudere server wil tussenstops als kale coördinaten
        (try { haal(false) } catch (e: ServerFout) { if (via.isEmpty() || e.code != 400) throw e; haal(true) }).also { if (it.routes.isEmpty()) throw IOException("leeg") }
    }
    suspend fun naviVerkeer(lijn: List<Punt>, wegen: List<String>, landen: List<String>, bij: Int, flits: Boolean, borden: Boolean, install: String): NaviStand = withContext(Dispatchers.IO) {
        leesStand(vraag("$API/navi/verkeer", JSONObject().put("v", 2).put("lijn", vercijfer(lijn)).put("wegen", JSONArray(wegen)).put("landen", JSONArray(landen)).put("flits", flits).put("borden", borden).put("install", install).toString(), 30_000), bij)
    }
    suspend fun rond(p: Punt, koers: Int?, flits: Boolean, borden: Boolean, install: String): Rondom = withContext(Dispatchers.IO) { leesRond(vraag("$API/navi/rond", JSONObject().put("v", 2).put("lat", p.lat).put("lon", p.lon).put("straal", 15_000).put("flits", flits).put("borden", borden).put("install", install).apply { if (koers != null) put("koers", koers) }.toString(), 20_000)) }
    /** Geeft het nummer van de melding terug. Alleen soort, plek en richting gaan mee. */
    suspend fun melding(soort: String, p: Punt, koers: Int?, install: String): String = withContext(Dispatchers.IO) { JSONObject(vraag("$API/navi/melding", JSONObject().put("soort", soort).put("lat", p.lat).put("lon", p.lon).put("install", install).apply { if (koers != null) put("koers", koers) }.toString())).optString("mid") }
    suspend fun stem(mid: String, ja: Boolean, install: String) { withContext(Dispatchers.IO) { vraag("$API/navi/melding/stem", JSONObject().put("mid", mid).put("ja", ja).put("install", install).toString()) } }
    suspend fun garages(p: Punt): List<Garage> = withContext(Dispatchers.IO) { leesGarages(vraag("$API/parkeren", JSONObject().put("lat", p.lat).put("lon", p.lon).put("straal", 1500).toString())) }
    suspend fun langs(lijn: List<Punt>, soort: String): List<LangsPlek> = withContext(Dispatchers.IO) { leesLangs(vraag("$API/navi/langs", JSONObject().put("lijn", vercijfer(lijn)).put("soort", soort).toString(), 30_000)) }
    /** Snelladers langs een route, ook in het buitenland. Daar is de stand onbekend (vrij is -1). */
    suspend fun naviLaders(lijn: List<Punt>, stekker: String): List<Snellader> = withContext(Dispatchers.IO) { leesSnelladers(vraag("$API/navi/laders", JSONObject().put("lijn", vercijfer(lijn)).put("stekker", stekker).put("kw", 50).toString(), 30_000)) }
    /** Zoekt de paal bij een gescande QR-code of een getypt paalnummer. */
    suspend fun paal(code: String): List<Gevonden> = withContext(Dispatchers.IO) {
        val a = JSONObject(vraag("$API/paal?code=" + URLEncoder.encode(code.take(500), "UTF-8"))).getJSONArray("palen")
        (0 until a.length()).map(a::getJSONObject).map { Gevonden(Plek(it.getString("id"), it.getString("naam"), it.getDouble("lat"), it.getDouble("lon")), it.optString("aanbieder")) }
    }
    suspend fun storing(id: String): Storing? = withContext(Dispatchers.IO) { JSONObject(vraag("$API/storingen?ids=" + URLEncoder.encode(id, "UTF-8"))).optJSONObject("storingen")?.optJSONObject(id)?.let(::leesStoring) }
    suspend fun meld(p: Plek, soort: StoringSoort, install: String): Storing = withContext(Dispatchers.IO) {
        leesStoring(JSONObject(vraag("$API/storing", JSONObject().put("paal", p.id).put("naam", p.naam).put("lat", p.lat).put("lon", p.lon).put("soort", soort.code).put("install", install).toString())))
    }

    suspend fun laatste(): Versie? = withContext(Dispatchers.IO) {
        runCatching { JSONObject(vraag("$SITE/download/android.json")).let { Versie(it.optString("versionName"), it.optInt("versionCode")) } }.getOrNull()
    }

    suspend fun ping(install: String) = withContext(Dispatchers.IO) {
        runCatching {
            vraag("$API/ping", JSONObject().put("install", install).put("platform", "android").put("versionName", BuildConfig.VERSION_NAME)
                .put("versionCode", BuildConfig.VERSION_CODE).put("os", android.os.Build.VERSION.RELEASE).put("locale", Locale.getDefault().toLanguageTag()).toString())
        }.isSuccess
    }
}
