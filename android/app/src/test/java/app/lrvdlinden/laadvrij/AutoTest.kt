package app.lrvdlinden.laadvrij

import android.content.Intent
import androidx.car.app.model.*
import androidx.car.app.navigation.model.*
import androidx.car.app.testing.SessionController
import androidx.car.app.testing.TestCarContext
import androidx.car.app.testing.TestScreenManager
import androidx.car.app.ScreenManager
import androidx.lifecycle.Lifecycle
import org.junit.Assert.*
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.RuntimeEnvironment
import org.robolectric.annotation.Config
import org.robolectric.shadows.ShadowLooper

/** Alle schermen van Android Auto: de bibliotheek keurt een ongeldig sjabloon af met een fout. */
@RunWith(RobolectricTestRunner::class) @Config(sdk = [34], application = LaadvrijApp::class)
class AutoTest {
    private val app get() = RuntimeEnvironment.getApplication() as LaadvrijApp
    private fun scherm(doe: (androidx.car.app.Screen) -> Unit) {
        val c = TestCarContext.createCarContext(app); val s = SessionController(AutoSessie(), c, Intent().setComponent(android.content.ComponentName(app, AutoDienst::class.java)))
        s.moveToState(Lifecycle.State.RESUMED); ShadowLooper.idleMainLooper(); val m = c.getCarService(ScreenManager::class.java) as TestScreenManager; doe(m.top); s.moveToState(Lifecycle.State.DESTROYED)
    }
    private fun sjabloon(naam: String): Template { DemoRit.zet(app, naam); var t: Template? = null; scherm { t = it.onGetTemplate() }; return t!! }
    @Test fun lijst() { app.staat.rit.stop(); app.opslag.wijzig { it.copy(favorieten = listOf(Plek("1", "Lindelaan 12", 52.2150, 5.9530))) }; app.staat.hier = 52.2136 to 5.9545
        scherm { val t = it.onGetTemplate() as PlaceListNavigationTemplate; assertEquals(1, t.itemList!!.items.size) } }
    @Test fun keuze() { val t = sjabloon("laden") as RoutePreviewNavigationTemplate; assertEquals(2, t.itemList!!.items.size); assertEquals("1 laadstop, 9 min laden", (t.itemList!!.items[0] as Row).texts[0].toString()) }
    @Test fun rijden() = listOf("stad", "navi", "kruis", "file", "rijstrook", "afslag", "rotonde", "vol", "heel").forEach { n ->
        val t = sjabloon(n) as NavigationTemplate; val i = t.navigationInfo as RoutingInfo; assertNotNull(n, i.currentStep!!.maneuver); assertNotNull(t.destinationTravelEstimate)
        if (n == "rijstrook") { assertTrue(i.currentStep!!.lanes.isNotEmpty()); assertNotNull(i.currentStep!!.lanesImage) }
        if (n == "rotonde") assertTrue(i.currentStep!!.maneuver!!.roundaboutExitNumber >= 1) }
}
