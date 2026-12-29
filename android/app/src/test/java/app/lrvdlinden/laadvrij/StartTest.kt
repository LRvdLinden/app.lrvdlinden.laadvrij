package app.lrvdlinden.laadvrij

import android.content.Intent
import androidx.test.core.app.ActivityScenario
import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.Robolectric
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.Shadows
import org.robolectric.annotation.Config

@RunWith(RobolectricTestRunner::class) @Config(sdk = [26, 34], application = LaadvrijApp::class)
class StartTest {
    @org.junit.Before fun werk() { runCatching { androidx.work.WorkManager.initialize(RuntimeEnvironment.getApplication(), androidx.work.Configuration.Builder().build()) } }
    @Test fun appStart() { ActivityScenario.launch(MainActivity::class.java).use { s -> s.onActivity { assertFalse(it.isFinishing) } } }
    @Test fun wachtServiceZonderWachtStopt() { val c = Robolectric.buildService(WachtService::class.java, Intent()).create(); val s = c.get(); s.onStartCommand(Intent(), 0, 1); assertTrue(Shadows.shadowOf(s).isStoppedBySelf); c.destroy() }
    @Test fun wachtServiceToontMelding() {
        val a = RuntimeEnvironment.getApplication() as LaadvrijApp; a.opslag.wijzig { it.copy(wacht = Wacht(Plek("x", "Straat 1", 52.0, 5.0), nuSec())) }
        val c = Robolectric.buildService(WachtService::class.java, Intent()).create(); c.get().onStartCommand(Intent(), 0, 1)
        val m = Shadows.shadowOf(c.get()).lastForegroundNotification; assertNotNull(m); assertEquals("Wachten op Straat 1", m.extras.getString("android.title"))
        c.get().onStartCommand(Intent().setAction("stop"), 0, 2); assertNull(a.opslag.stand.value.wacht); c.destroy()
    }
    @Test fun link() { val a = RuntimeEnvironment.getApplication() as LaadvrijApp; val p = Plek("NL-ALL*1", "Straat 1 & 2", 52.1, 5.2); a.staat.openUri(p.uri()); assertEquals(1, a.staat.tab); assertEquals(52.1, a.staat.doel!!.first, 0.0) }
}
