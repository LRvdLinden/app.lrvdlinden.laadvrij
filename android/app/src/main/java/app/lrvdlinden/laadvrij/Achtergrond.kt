package app.lrvdlinden.laadvrij

import android.Manifest
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.net.Uri
import android.os.Build
import android.os.PowerManager
import android.widget.RemoteViews
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.util.concurrent.TimeUnit

const val WACHT_MAX = 8 * 3600L

fun nuSec() = System.currentTimeMillis() / 1000
fun Plek.uri(): Uri = Uri.Builder().scheme("laadvrij").authority("paal").appendQueryParameter("id", id).appendQueryParameter("lat", "$lat")
    .appendQueryParameter("lon", "$lon").appendQueryParameter("naam", naam).build()

object Meldingen {
    fun kanalen(c: Context) {
        val m = c.getSystemService(NotificationManager::class.java)
        m.createNotificationChannels(listOf(
            NotificationChannel("vrij", "Plek komt vrij", NotificationManager.IMPORTANCE_HIGH),
            NotificationChannel("vol", "Paal raakt vol", NotificationManager.IMPORTANCE_DEFAULT),
            NotificationChannel("navi", "Navigatie", NotificationManager.IMPORTANCE_LOW),
            NotificationChannel("vertrek", "Herinnering vertrek", NotificationManager.IMPORTANCE_HIGH),
            NotificationChannel("wacht", "Wachten op een plek", NotificationManager.IMPORTANCE_LOW),
            NotificationChannel("update", "Nieuwe versie", NotificationManager.IMPORTANCE_LOW)))
    }
    fun mag(c: Context) = NotificationManagerCompat.from(c).areNotificationsEnabled() &&
        (Build.VERSION.SDK_INT < 33 || ContextCompat.checkSelfPermission(c, Manifest.permission.POST_NOTIFICATIONS) == PackageManager.PERMISSION_GRANTED)

    fun open(c: Context, uri: Uri): PendingIntent = PendingIntent.getActivity(c, uri.toString().hashCode(),
        Intent(Intent.ACTION_VIEW, uri, c, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)

    @Suppress("MissingPermission")
    fun toon(c: Context, kanaal: String, id: Int, titel: String, tekst: String, uri: Uri) {
        if (!mag(c)) return
        NotificationManagerCompat.from(c).notify(id, NotificationCompat.Builder(c, kanaal).setSmallIcon(R.drawable.ic_melding).setColor(0xFF5B2CC9.toInt())
            .setContentTitle(titel).setContentText(tekst).setStyle(NotificationCompat.BigTextStyle().bigText(tekst))
            .setPriority(if (kanaal == "vrij") NotificationCompat.PRIORITY_HIGH else NotificationCompat.PRIORITY_DEFAULT)
            .setContentIntent(open(c, uri)).setAutoCancel(true).build())
    }
    fun vrij(c: Context, p: Plek, n: Int) = toon(c, "vrij", p.id.hashCode(), "Je laadpaal is vrij", (if (n == 1) "Er is nu 1 plek vrij" else "Er zijn nu $n plekken vrij") + " bij ${p.naam}.", p.uri())
    fun vrijInGroep(c: Context, g: Groep, p: Paal) = toon(c, "vrij", g.id.hashCode(), "Er is een laadpaal vrij", (if (p.vrij == 1) "Er is nu 1 plek vrij" else "Er zijn nu ${p.vrij} plekken vrij") + " bij ${p.naam}.", p.plek().uri())
    fun vol(c: Context, p: Plek, tip: Pair<Paal, Double>?) = toon(c, "vol", p.id.hashCode(), "Je laadpaal is vol",
        "Alle plekken bij ${p.naam} zijn bezet." + (tip?.let { " Nog wel vrij: ${it.first.naam}, op ${afstand(it.second)}." } ?: ""), (tip?.first?.plek() ?: p).uri())
}

/** Controleert elke minuut één paal, tot er een plek vrij is, de gebruiker stopt of 8 uur voorbij zijn. */
class WachtService : Service() {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Default)
    private var taak: Job? = null
    private var slot: PowerManager.WakeLock? = null
    private val opslag get() = (application as LaadvrijApp).opslag

    override fun onBind(i: Intent?) = null
    override fun onStartCommand(i: Intent?, vlaggen: Int, startId: Int): Int {
        if (i?.action == "stop") { opslag.wijzig { it.copy(wacht = null) }; klaar(); return START_NOT_STICKY }
        val w = opslag.stand.value.wacht
        runCatching { ServiceCompat.startForeground(this, 1, melding(w?.plek, "Laadvrij kijkt elke minuut."), if (Build.VERSION.SDK_INT >= 34) ServiceInfo.FOREGROUND_SERVICE_TYPE_SPECIAL_USE else 0) }
            .onFailure { opslag.wijzig { it.copy(wacht = null) }; stopSelf(); return START_NOT_STICKY }
        if (w == null) { klaar(); return START_NOT_STICKY }
        if (slot == null) slot = getSystemService(PowerManager::class.java).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "laadvrij:wacht").apply { setReferenceCounted(false); acquire(WACHT_MAX * 1000) }
        taak?.cancel(); taak = scope.launch { wacht(w) }
        return START_STICKY
    }

    private suspend fun wacht(w: Wacht) {
        while (nuSec() - w.begonnen < WACHT_MAX) {
            val p = runCatching { Net.stand(w.groep?.palen ?: listOf(w.plek)).values.filter { it.isVrij }.maxByOrNull { it.vrij } }
            val paal = p.getOrNull()
            if (paal != null) { if (w.groep != null) Meldingen.vrijInGroep(this, w.groep, paal) else Meldingen.vrij(this, w.plek, paal.vrij); opslag.wijzig { it.copy(wacht = null) }; PaalWidget.ververs(this); klaar(); return }
            val t = java.time.LocalTime.now().let { "%02d:%02d".format(it.hour, it.minute) }
            getSystemService(NotificationManager::class.java).notify(1, melding(w.plek, if (p.isFailure) "Geen verbinding, we proberen het zo weer." else "Nog bezet. Laatst gekeken om $t."))
            delay(60_000)
        }
        Meldingen.toon(this, "vol", w.plek.id.hashCode(), "Er is geen plek vrijgekomen", "Na 8 uur stopt Laadvrij met kijken naar ${w.plek.naam}. Tik om opnieuw te starten.", w.plek.uri())
        opslag.wijzig { it.copy(wacht = null) }; klaar()
    }

    private fun melding(p: Plek?, tekst: String): Notification = NotificationCompat.Builder(this, "wacht").setSmallIcon(R.drawable.ic_melding).setColor(0xFF5B2CC9.toInt())
        .setContentTitle(p?.let { "Wachten op ${it.naam}" } ?: "Laadvrij").setContentText(tekst).setOngoing(true).setOnlyAlertOnce(true)
        .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
        .apply { p?.let { setContentIntent(Meldingen.open(this@WachtService, it.uri())) } }
        .addAction(0, "Stop", PendingIntent.getService(this, 2, Intent(this, WachtService::class.java).setAction("stop"), PendingIntent.FLAG_IMMUTABLE)).build()

    private fun klaar() { slot?.takeIf { it.isHeld }?.release(); slot = null; ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE); stopSelf() }
    override fun onDestroy() { scope.cancel(); slot?.takeIf { it.isHeld }?.release(); super.onDestroy() }

    companion object {
        fun start(c: Context, p: Plek, g: Groep? = null) { app(c).opslag.wijzig { it.copy(wacht = Wacht(p, nuSec(), g)) }; hervat(c) }
        fun hervat(c: Context) { ContextCompat.startForegroundService(c, Intent(c, WachtService::class.java)) }
        fun stop(c: Context) { app(c).opslag.wijzig { it.copy(wacht = null) }; c.stopService(Intent(c, WachtService::class.java)) }
    }
}

fun app(c: Context) = c.applicationContext as LaadvrijApp

/** Ongeveer elk kwartier: vaste palen, widget, en af en toe de versiecheck. */
class Werk(c: Context, p: WorkerParameters) : CoroutineWorker(c, p) {
    override suspend fun doWork(): Result {
        val o = app(applicationContext).opslag; val s = o.stand.value
        if (s.voorkeuren.vrij || s.voorkeuren.vol) for (f in s.favorieten) {
            val palen = runCatching { Net.rond(f.lat, f.lon, 500.0) }.getOrNull() ?: continue
            val nu = palen.firstOrNull { it.id == f.id } ?: continue
            val was = o.getal("vrij.${f.id}", -1); o.zet("vrij.${f.id}", nu.vrij.toLong())
            if (was < 0 || !s.voorkeuren.nu() || s.wacht?.plek?.id == f.id || s.wacht?.groep?.palen?.any { it.id == f.id } == true) continue
            if (was == 0L && nu.isVrij && s.voorkeuren.vrij) Meldingen.vrij(applicationContext, f, nu.vrij)
            if (was > 0L && !nu.isVrij && s.voorkeuren.vol) Meldingen.vol(applicationContext, f,
                if (s.voorkeuren.tip) palen.filter { it.isVrij }.map { it to meters(f.lat, f.lon, it.lat, it.lon) }.firstOrNull { it.second <= 500 } else null)
        }
        PaalWidget.ververs(applicationContext)
        onderhoud(applicationContext)
        return Result.success()
    }
    companion object {
        private val net = Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()
        fun plan(c: Context) = WorkManager.getInstance(c).enqueueUniquePeriodicWork("palen", ExistingPeriodicWorkPolicy.KEEP, PeriodicWorkRequestBuilder<Werk>(15, TimeUnit.MINUTES).setConstraints(net).build())
        fun nu(c: Context) = WorkManager.getInstance(c).enqueueUniqueWork("palen-nu", ExistingWorkPolicy.REPLACE, OneTimeWorkRequestBuilder<Werk>().setConstraints(net).build())
        suspend fun onderhoud(c: Context) {
            val o = app(c).opslag
            if (nuSec() - o.getal("ping") > 86_400 && Net.ping(o.installatie)) o.zet("ping", nuSec())
            if (nuSec() - o.getal("versie") > 6 * 3600) Net.laatste()?.let { v ->
                o.zet("versie", nuSec())
                val nieuw = v.code > BuildConfig.VERSION_CODE
                o.wijzig { it.copy(nieuweVersie = if (nieuw) v.naam else null) }
                if (nieuw && o.getal("gemeld") < v.code) { o.zet("gemeld", v.code.toLong()); Meldingen.toon(c, "update", 3, "Laadvrij ${v.naam} staat klaar", "Tik om de nieuwe versie te downloaden.", Uri.parse("laadvrij://update")) }
            }
        }
    }
}

class PaalWidget : AppWidgetProvider() {
    override fun onUpdate(c: Context, m: AppWidgetManager, ids: IntArray) {
        val wacht = goAsync()
        CoroutineScope(Dispatchers.IO).launch { try { ververs(c) } finally { wacht.finish() } }
    }
    override fun onDeleted(c: Context, ids: IntArray) { ids.forEach { app(c).opslag.zetWidget(it, null) } }
    companion object {
        suspend fun ververs(c: Context) {
            val m = AppWidgetManager.getInstance(c) ?: return; val naam = ComponentName(c, PaalWidget::class.java)
            val o = app(c).opslag; val gedaan = HashMap<String?, RemoteViews>()
            for (id in m.getAppWidgetIds(naam)) { val k = o.widget(id); m.updateAppWidget(id, gedaan.getOrPut(k) { beeld(c, k) }) }
        }
        /** Zonder keuze, of als de gekozen paal is verwijderd: de bovenste vaste paal, en anders de eerste groep. */
        fun toont(s: Stand, k: String?): Pair<Plek?, List<Plek>> {
            s.favorieten.firstOrNull { it.id == k }?.let { return it to listOf(it) }
            val g = s.groepen.firstOrNull { it.plek.id == k } ?: if (s.favorieten.isEmpty()) s.groepen.firstOrNull() else null
            return if (g != null) g.plek to g.palen else s.favorieten.firstOrNull().let { it to listOfNotNull(it) }
        }
        private suspend fun beeld(c: Context, k: String?): RemoteViews {
            val (f, palen) = toont(app(c).opslag.stand.value, k)
            val p = f?.let { x -> runCatching { Groep("", x.naam, palen).samen(Net.stand(palen)) }.getOrNull() }
            val v = RemoteViews(c.packageName, R.layout.widget); val vrij = p?.isVrij ?: true
            v.setInt(R.id.vak, "setBackgroundResource", if (vrij) R.drawable.widget_vrij else R.drawable.widget_bezet)
            v.setTextViewText(R.id.naam, f?.naam ?: "Laadvrij")
            v.setTextViewText(R.id.stand, when { f == null -> "Kies je paal"; p == null -> "Even geen stand"; vrij -> "${p.vrij} vrij"; else -> "Bezet" })
            v.setTextViewText(R.id.onder, when { f == null -> "Tik om te beginnen"; p == null -> "Tik om te openen"; else -> "van ${p.totaal}, om %02d:%02d".format(java.time.LocalTime.now().hour, java.time.LocalTime.now().minute) })
            v.setTextColor(R.id.naam, if (vrij) 0xFFE2D8FB.toInt() else 0xFF5C3413.toInt()); v.setTextColor(R.id.onder, if (vrij) 0xFFE2D8FB.toInt() else 0xFF5C3413.toInt())
            v.setTextColor(R.id.stand, if (vrij) 0xFFCDF24E.toInt() else 0xFF9A3F00.toInt())
            v.setOnClickPendingIntent(R.id.vak, Meldingen.open(c, f?.uri() ?: Uri.parse("laadvrij://open")))
            return v
        }
    }
}
