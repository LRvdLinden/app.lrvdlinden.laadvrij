package app.lrvdlinden.laadvrij

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.Path
import android.graphics.RectF
import org.maplibre.android.MapLibre
import org.maplibre.android.camera.CameraPosition
import org.maplibre.android.camera.CameraUpdateFactory
import org.maplibre.android.geometry.LatLng
import org.maplibre.android.geometry.LatLngBounds
import org.maplibre.android.maps.MapLibreMap
import org.maplibre.android.maps.MapLibreMapOptions
import org.maplibre.android.maps.MapView
import org.maplibre.android.maps.Style
import org.maplibre.android.style.expressions.Expression.*
import org.maplibre.android.style.layers.LineLayer
import org.maplibre.android.style.layers.PropertyFactory.*
import org.maplibre.android.style.layers.SymbolLayer
import org.maplibre.android.style.sources.GeoJsonSource
import org.maplibre.geojson.Feature
import org.maplibre.geojson.FeatureCollection
import org.maplibre.geojson.LineString
import org.maplibre.geojson.Point

/** Wereldkaart (OpenStreetMap via OpenFreeMap) schuin van achter de auto. Voor de telefoon en voor Android Auto. */
class RitKaart(private val c: Context, private val rit: Rit, private val donker: Boolean, private val dpi: Float) {
    init { MapLibre.getInstance(c.applicationContext) }
    val view: MapView = MapView(c, MapLibreMapOptions.createFromAttributes(c).textureMode(true).logoEnabled(false).attributionEnabled(true).compassEnabled(false).camera(CameraPosition.Builder().target(LatLng(52.13, 5.29)).zoom(7.0).build()))
    private var kaart: MapLibreMap? = null; private var stijl: Style? = null
    private var lijn = -1; private var stap = -1; private var heel = false
    /** Ruimte die panelen innemen, in pixels: links, boven, rechts, onder. */
    var rand = intArrayOf(60, 60, 60, 60); set(x) { if (!field.contentEquals(x)) { field = x; heel = false; werkBij() } }
    var los = false; set(x) { field = x; opLos?.invoke(x); if (!x) werkBij() }
    var opLos: ((Boolean) -> Unit)? = null

    fun start() { view.onCreate(null); view.onStart(); view.onResume()
        view.getMapAsync { m -> kaart = m; m.uiSettings.isTiltGesturesEnabled = false; m.uiSettings.setAttributionMargins((8 * dpi).toInt(), 0, 0, (8 * dpi).toInt())
            m.addOnCameraMoveStartedListener { if (it == MapLibreMap.OnCameraMoveStartedListener.REASON_API_GESTURE && rit.fase == Fase.RIJDEN) los = true }
            m.setStyle(if (donker) "https://tiles.openfreemap.org/styles/dark" else "https://tiles.openfreemap.org/styles/liberty") { s -> stijl = s; lagen(s); lijn = -1; stap = -1; heel = false; werkBij() } } }
    fun stop() { view.onPause(); view.onStop(); view.onDestroy(); kaart = null; stijl = null }

    private fun lagen(s: Style) {
        s.layers.filter { it.id.startsWith("poi") }.forEach { it.setProperties(visibility("none")) }      // winkels en prullenbakken leiden af tijdens het rijden
        listOf("anders", "route", "file", "bocht", "punten", "auto").forEach { s.addSource(GeoJsonSource(it)) }
        for (n in listOf("file", "ongeval", "pech", "obstakel", "werk", "dicht", "kruis")) c.resources.getIdentifier("verkeer_$n", "drawable", c.packageName).takeIf { it != 0 }?.let { s.addImage("v_$n", Bitmap.createScaledBitmap(BitmapFactory.decodeResource(c.resources, it, BitmapFactory.Options().apply { inScaled = false }), (40 * dpi).toInt(), (40 * dpi).toInt(), true)) }
        s.addImage("auto", autoBeeld((72 * dpi).toInt())); s.addImage("doel", doelBeeld((46 * dpi).toInt()))
        val rond = arrayOf(lineCap("round"), lineJoin("round"))
        val paars = if (donker) "#CDF24E" else "#5B2CC9"
        val boven = s.layers.let { l -> l.getOrNull(l.indexOfLast { it !is SymbolLayer } + 1)?.id }      // boven alle wegen, onder de plaatsnamen
        fun leg(l: LineLayer) = if (boven != null) s.addLayerBelow(l, boven) else s.addLayer(l)
        leg(LineLayer("l_anders", "anders").withProperties(lineColor(if (donker) "#7C6BB0" else "#A999D8"), lineWidth(7f), lineOpacity(.75f), *rond))
        leg(LineLayer("l_rand", "route").withProperties(lineColor(if (donker) "#1C1533" else "#FFFFFF"), lineWidth(breed(10f, 19f)), *rond))
        leg(LineLayer("l_route", "route").withProperties(lineColor(paars), lineWidth(breed(6.5f, 13f)), *rond))
        leg(LineLayer("l_file", "file").withProperties(lineColor(get("kleur")), lineWidth(breed(6.5f, 13f)), *rond))
        leg(LineLayer("l_bocht", "bocht").withProperties(lineColor(if (donker) "#5B2CC9" else "#CDF24E"), lineWidth(6f), *rond))
        s.addLayer(SymbolLayer("l_punten", "punten").withProperties(iconImage(get("beeld")), iconAllowOverlap(true), iconAnchor(match(get("beeld"), literal("center"), stop("doel", "bottom")))))
        s.addLayer(SymbolLayer("l_auto", "auto").withProperties(iconImage("auto"), iconAllowOverlap(true), iconIgnorePlacement(true), iconRotationAlignment("map"), iconPitchAlignment("map"), iconRotate(get("koers"))))
    }
    private fun breed(a: Float, b: Float) = interpolate(linear(), zoom(), stop(8, a), stop(16, b))
    private fun streep(p: List<Punt>) = LineString.fromLngLats(p.map { Point.fromLngLat(it.lon, it.lat) })
    private fun zet(n: String, f: List<Feature>) { stijl?.getSourceAs<GeoJsonSource>(n)?.setGeoJson(FeatureCollection.fromFeatures(f)) }

    fun werkBij() {
        val m = kaart ?: return; if (stijl == null) return; val g = rit.v
        if (g == null) { listOf("anders", "route", "file", "bocht", "punten").forEach { zet(it, emptyList()) }; return }
        if (lijn != rit.lijn) { lijn = rit.lijn; stap = -1; heel = false; teken(g) }
        if (rit.fase == Fase.RIJDEN && stap != g.stap) { stap = g.stap; val o = g.spoor.stapOp[stap]; zet("bocht", if (g.huidig.soort in listOf("aankomst", "laadstop")) emptyList() else listOf(Feature.fromGeometry(streep(g.spoor.stuk(maxOf(0.0, o - 45), minOf(g.spoor.lengte, o + 45)))))) }
        val p = g.plek
        if (p != null) zet("auto", listOf(Feature.fromGeometry(Point.fromLngLat(p.lon, p.lat)).apply { addNumberProperty("koers", g.koers) }))
        if (rit.fase != Fase.RIJDEN || rit.overzicht) {
            if (!heel) { heel = true; val l = if (rit.fase == Fase.RIJDEN) g.spoor.stuk(g.op, g.spoor.lengte) else g.spoor.punten
                if (l.size > 1) runCatching { m.cancelTransitions(); m.moveCamera(CameraUpdateFactory.newCameraPosition(CameraPosition.Builder(m.cameraPosition).tilt(0.0).bearing(0.0).padding(0.0, 0.0, 0.0, 0.0).build())); m.moveCamera(CameraUpdateFactory.newLatLngBounds(LatLngBounds.Builder().includes(l.map { LatLng(it.lat, it.lon) }).build(), rand[0], rand[1], rand[2], rand[3])) } }
            return
        }
        heel = false; if (los || p == null) return
        val z = when { g.kmu > 85 -> 15.6; g.kmu > 55 -> 16.1; g.totStap < 350 -> 17.2; else -> 16.7 }
        // de auto staat op ongeveer tweederde van de vrije hoogte: zo zie je meer van wat komt
        val vrij = view.height - rand[1] - rand[3]
        m.animateCamera(CameraUpdateFactory.newCameraPosition(CameraPosition.Builder().target(LatLng(p.lat, p.lon)).zoom(z).tilt(58.0).bearing(g.koers).padding(rand[0].toDouble(), rand[1] + vrij * .45, rand[2].toDouble(), rand[3].toDouble()).build()), 1100)
    }
    private fun teken(g: Voortgang) {
        zet("anders", if (rit.fase == Fase.KIEZEN) rit.routes.filterIndexed { i, _ -> i != rit.keuze }.map { Feature.fromGeometry(streep(ontcijfer(it.lijn))) } else emptyList())
        zet("route", listOf(Feature.fromGeometry(streep(g.spoor.punten))))
        zet("file", g.route.verkeer.filter { it.soort == "file" && it.lengte > 0 }.map { x -> Feature.fromGeometry(streep(g.spoor.stuk(x.op.toDouble(), (x.op + x.lengte).toDouble()))).apply { addStringProperty("kleur", if (x.kmu in 1..24) "#C3261C" else "#FF9A4D") } })
        val stops = if (rit.fase == Fase.KIEZEN) (rit.bereik[rit.keuze] as? Bereik.Stops)?.plan?.stops.orEmpty() else rit.stops
        zet("punten", g.route.verkeer.filter { it.soort != "snelheid" }.map { x -> val q = if (x.soort == "file") g.spoor.plek(x.op.toDouble()) else Punt(x.lat, x.lon); punt(q.lat, q.lon, "v_${x.soort}") } + stops.map { punt(it.lader.lat, it.lader.lon, "doel") } + listOfNotNull(rit.doel?.let { punt(it.lat, it.lon, "doel") }))
    }
    private fun punt(la: Double, lo: Double, b: String) = Feature.fromGeometry(Point.fromLngLat(lo, la)).apply { addStringProperty("beeld", b) }

    /** De pijl die jou voorstelt: inktblauw met een limoen hart. */
    private fun autoBeeld(n: Int): Bitmap { val b = Bitmap.createBitmap(n, n, Bitmap.Config.ARGB_8888); val k = Canvas(b); val w = n.toFloat(); val p = Paint(Paint.ANTI_ALIAS_FLAG)
        fun pijl(i: Float) = Path().apply { moveTo(w / 2, w * .08f + i); lineTo(w * .86f - i, w * .88f - i * .6f); lineTo(w / 2, w * .7f - i * .3f); lineTo(w * .14f + i, w * .88f - i * .6f); close() }
        p.color = 0xFFFFFFFF.toInt(); p.strokeWidth = w * .1f; p.strokeJoin = Paint.Join.ROUND; p.style = Paint.Style.FILL_AND_STROKE; p.setShadowLayer(w * .06f, 0f, w * .03f, 0x66000000); k.drawPath(pijl(w * .06f), p); p.clearShadowLayer()
        p.style = Paint.Style.FILL; p.color = 0xFF1C1533.toInt(); k.drawPath(pijl(w * .08f), p); p.color = 0xFFCDF24E.toInt(); k.drawPath(Path().apply { moveTo(w / 2, w * .35f); lineTo(w * .61f, w * .62f); lineTo(w / 2, w * .565f); lineTo(w * .39f, w * .62f); close() }, p); return b }
    private fun doelBeeld(n: Int): Bitmap { val b = Bitmap.createBitmap(n, n, Bitmap.Config.ARGB_8888); val k = Canvas(b); val w = n / 100f; val p = Paint(Paint.ANTI_ALIAS_FLAG); k.scale(w, w)
        p.color = 0xFF1C1533.toInt(); k.drawPath(Path().apply { moveTo(50f, 98f); cubicTo(24f, 66f, 14f, 54f, 14f, 38f); arcTo(RectF(14f, 2f, 86f, 74f), 180f, 180f); cubicTo(86f, 54f, 76f, 66f, 50f, 98f); close() }, p)
        p.color = 0xFFCDF24E.toInt(); k.drawPath(Path().apply { moveTo(55f, 14f); lineTo(33f, 42f); lineTo(47f, 42f); lineTo(44f, 62f); lineTo(67f, 33f); lineTo(52f, 33f); close() }, p); return b }
}
