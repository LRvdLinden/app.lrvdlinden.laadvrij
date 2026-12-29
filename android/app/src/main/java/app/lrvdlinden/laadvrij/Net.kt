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

data class Adres(val naam: String, val lat: Double, val lon: Double)
data class Versie(val naam: String, val code: Int)

object Net {
    private const val NDW = "https://dotnl.ndw.nu/api/rest/geojson/dynamic-road-status/charge-point-data/v1/features"
    const val SITE = "https://laadvrij.lrvdlinden.app"
    private const val API = "$SITE/beheer/api"
    private val tarieven = ConcurrentHashMap<String, Pair<Long, Tarief?>>()

    private fun vraag(url: String, body: String? = null): String {
        val c = URL(url).openConnection() as HttpURLConnection
        try {
            c.connectTimeout = 10_000; c.readTimeout = 15_000
            c.setRequestProperty("User-Agent", "Laadvrij/${BuildConfig.VERSION_NAME} (Android)")
            if (body != null) {
                c.requestMethod = "POST"; c.doOutput = true
                c.setRequestProperty("Content-Type", "application/json")
                c.outputStream.use { it.write(body.toByteArray()) }
            }
            if (c.responseCode !in 200..299) throw IOException("HTTP ${c.responseCode}")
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
                        val o = JSONObject(vraag("$API/tarieven?ids=" + URLEncoder.encode(deel.joinToString(","), "UTF-8"))).getJSONObject("tarieven")
                        deel.forEach { id ->
                            tarieven[id] = nu to o.optJSONObject(id)?.let { Tarief(it.getDouble("kwh"), it.optDouble("start", 0.0), it.optBoolean("tijdkosten"), it.optBoolean("btwBekend", true)) }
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
