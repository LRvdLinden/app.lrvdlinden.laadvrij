package app.lrvdlinden.laadvrij

import android.content.Context
import android.content.SharedPreferences
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import org.json.JSONArray
import org.json.JSONObject
import java.util.UUID

data class Wacht(val plek: Plek, val begonnen: Long, val groep: Groep? = null)
data class Stand(
    val favorieten: List<Plek> = emptyList(), val recent: List<Plek> = emptyList(), val wacht: Wacht? = null,
    val voorkeuren: Voorkeuren = Voorkeuren(), val weergave: String = "system", val welkomKlaar: Boolean = false,
    val nieuweVersie: String? = null, val passen: List<Pas> = emptyList(), val auto: Auto? = null,
    val groepen: List<Groep> = emptyList(),
)

/** Alles op het toestel zelf, in SharedPreferences. */
class Opslag(ctx: Context) {
    private val p: SharedPreferences = ctx.getSharedPreferences("laadvrij", Context.MODE_PRIVATE)
    private val _stand = MutableStateFlow(lees())
    val stand: StateFlow<Stand> = _stand

    @Synchronized fun wijzig(f: (Stand) -> Stand) {
        val n = f(_stand.value)
        p.edit().putString("fav", json(n.favorieten)).putString("recent", json(n.recent))
            .putString("wacht", n.wacht?.let { json(listOf(it.plek)) }).putLong("wacht.van", n.wacht?.begonnen ?: 0)
            .putBoolean("m.vrij", n.voorkeuren.vrij).putBoolean("m.vol", n.voorkeuren.vol).putBoolean("m.tip", n.voorkeuren.tip)
            .putString("m.dagen", n.voorkeuren.dagen).putInt("m.van", n.voorkeuren.van).putInt("m.tot", n.voorkeuren.tot)
            .putString("weergave", n.weergave).putBoolean("welkom", n.welkomKlaar).putString("nieuw", n.nieuweVersie).putString("passen", passenJson(n.passen)).putString("auto", n.auto?.json())
            .putString("groepen", groepenJson(n.groepen)).putString("wacht.groep", n.wacht?.groep?.let { groepenJson(listOf(it)) }).apply()
        _stand.value = n
    }

    fun favoriet(x: Plek) = wijzig { s -> if (s.favorieten.any { it.id == x.id }) s.copy(favorieten = s.favorieten.filter { it.id != x.id }) else s.copy(favorieten = (s.favorieten + x).take(20)) }
    fun bekeken(x: Plek) = wijzig { s -> s.copy(recent = (listOf(x) + s.recent.filter { it.id != x.id }).take(10)) }

    val installatie: String get() = p.getString("install", null) ?: UUID.randomUUID().toString().also { p.edit().putString("install", it).apply() }
    /** Eigen nummer voor storingsmeldingen, los van het installatienummer. */
    val melder: String get() = p.getString("melder", null) ?: UUID.randomUUID().toString().also { p.edit().putString("melder", it).apply() }
    fun getal(k: String, std: Long = 0) = p.getLong("g.$k", std)
    fun zet(k: String, v: Long) = p.edit().putLong("g.$k", v).apply()

    /** Gekozen paal of groep per widget; null = de bovenste vaste paal. */
    fun widget(id: Int): String? = p.getString("widget.$id", null)
    fun zetWidget(id: Int, k: String?) = p.edit().putString("widget.$id", k).apply()

    private fun lees() = Stand(plekken("fav"), plekken("recent"), plekken("wacht").firstOrNull()?.let { Wacht(it, p.getLong("wacht.van", 0), leesGroepen(p.getString("wacht.groep", null)).firstOrNull()) },
        Voorkeuren(p.getBoolean("m.vrij", false), p.getBoolean("m.vol", false), p.getBoolean("m.tip", true),
            p.getString("m.dagen", null)?.takeIf { it.length == 7 } ?: "1111111", p.getInt("m.van", 0), p.getInt("m.tot", 1440)),
        p.getString("weergave", null) ?: "system", p.getBoolean("welkom", false), p.getString("nieuw", null), leesPassen(p.getString("passen", null)),
        p.getString("auto", null)?.let { j -> runCatching { leesAuto(JSONObject(j)) }.getOrNull() }, leesGroepen(p.getString("groepen", null)))

    private fun json(l: List<Plek>) = JSONArray(l.map { JSONObject().put("id", it.id).put("naam", it.naam).put("lat", it.lat).put("lon", it.lon) }).toString()
    private fun plekken(k: String): List<Plek> = runCatching {
        val a = JSONArray(p.getString(k, null) ?: "[]")
        (0 until a.length()).map { a.getJSONObject(it) }.map { Plek(it.getString("id"), it.getString("naam"), it.getDouble("lat"), it.getDouble("lon")) }
    }.getOrDefault(emptyList())
}
