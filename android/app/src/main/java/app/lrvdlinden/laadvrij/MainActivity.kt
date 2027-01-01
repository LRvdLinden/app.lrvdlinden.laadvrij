package app.lrvdlinden.laadvrij

import android.Manifest
import android.content.Intent
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.*
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import androidx.core.view.WindowCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.lifecycleScope
import androidx.lifecycle.repeatOnLifecycle
import dev.chrisbanes.haze.HazeState
import dev.chrisbanes.haze.HazeStyle
import dev.chrisbanes.haze.HazeTint
import dev.chrisbanes.haze.hazeChild
import dev.chrisbanes.haze.haze
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    override fun onCreate(b: Bundle?) {
        installSplashScreen(); super.onCreate(b); enableEdgeToEdge()
        val staat = (application as LaadvrijApp).staat
        if (b == null) staat.openUri(intent?.data)
        Werk.plan(this)
        lifecycleScope.launch { repeatOnLifecycle(Lifecycle.State.STARTED) {
            launch { Werk.onderhoud(this@MainActivity) }
            // de wacht-service kan door Android zijn gestopt; hervat hem zodra de app weer open is
            staat.opslag.stand.value.wacht?.let { w -> if (nuSec() - w.begonnen < WACHT_MAX) runCatching { androidx.core.content.ContextCompat.startForegroundService(this@MainActivity, Intent(this@MainActivity, WachtService::class.java)) } else WachtService.stop(this@MainActivity) }
            staat.locatie(false)
            while (true) { staat.ververs(); if (staat.tab == 1) staat.herlaadKaart(); delay(60_000) }
        } }
        setContent {
            val s by staat.opslag.stand.collectAsStateWithLifecycle()
            LaadvrijThema(s.weergave) {
                val donker = K.donker
                SideEffect { WindowCompat.getInsetsController(window, window.decorView).apply { isAppearanceLightStatusBars = !donker; isAppearanceLightNavigationBars = !donker } }
                Hoofd(staat, s)
            }
        }
    }
    override fun onNewIntent(i: Intent) { super.onNewIntent(i); setIntent(i); (application as LaadvrijApp).staat.openUri(i.data) }
}

@Composable fun Hoofd(staat: Staat, s: Stand, routeKaart: @Composable (Modifier) -> Unit = { RouteKaart(staat.reis, it) }, ritKaart: (@Composable (Modifier, IntArray, Int, (Boolean) -> Unit) -> Unit)? = null, kaart: @Composable (Modifier) -> Unit = { KaartBeeld(staat, it) }) {
    Box(Modifier.fillMaxSize().background(K.grond)) {
        if (!s.welkomKlaar) Welkom { staat.opslag.wijzig { it.copy(welkomKlaar = true) }; if (s.favorieten.isEmpty()) { staat.tab = 1; staat.locatie(true) } }
        else {
            BackHandler(staat.tab != 0) { if (staat.tab == 1 && staat.gekozen != null) staat.gekozen = null else if (staat.tab == TAB_REIS && staat.reis.uitslag != null) staat.reis.uitslag = null else staat.tab = 0 }
            val waas = remember { HazeState() }
            Box(Modifier.fillMaxSize().haze(waas).background(K.grond)) { when (staat.tab) { 0 -> MijnPaal(staat, s); 1 -> KaartScherm(staat, s, kaart); TAB_REIS -> ReisScherm(staat, s, routeKaart); 3 -> MeldingenScherm(staat, s); else -> InstellingenScherm(staat, s) } }
            Balk(staat.tab, waas, Modifier.align(Alignment.BottomCenter)) { staat.tab = it }
            if (staat.rit.bezig) { if (ritKaart != null) RitScherm(staat, s, ritKaart) else RitScherm(staat, s) }
            NaviLagen(staat)
        }
    }
}

/** Wat bij navigatie boven elk scherm kan komen: instellingen, bestemming kiezen, melden en vragen. */
@Composable fun BoxScope.NaviLagen(staat: Staat) { val rit = staat.rit; val navi = staat.navi
    if (staat.naviPagina) NaviPagina(staat) { staat.naviPagina = false }
    if (staat.naviZoek) NaviZoek(staat) { staat.naviZoek = false }
    if (rit.waar) Blad({ rit.waar = false }) { WaarBenIk(staat) }
    staat.eigen?.let { w -> EigenPlekBlad(staat, w) { staat.eigen = null } }
    if (staat.meldt) Blad({ staat.meldt = false }) { MeldInhoud { staat.meldt = false; rit.meld(it) } }
    if (!rit.bezig || staat.naviPagina) rit.bericht?.let { Bericht(it, Modifier.align(Alignment.BottomCenter).navigationBarsPadding().padding(20.dp, 0.dp, 20.dp, BALK_HOOGTE + 8.dp)) }
    staat.wacht?.let { o -> androidx.compose.material3.AlertDialog({ staat.wacht = null }, { androidx.compose.material3.TextButton({ staat.voer(o) }) { Text("Stop en ga verder", fontWeight = FontWeight.Bold) } }, dismissButton = { androidx.compose.material3.TextButton({ staat.wacht = null }) { Text("Blijf rijden") } },
        title = { Groot("Je bent al onderweg", maat = 24) }, text = { Text("Je rijdt naar ${rit.doel?.naam.orEmpty()}. Wil je die rit stoppen?") }, containerColor = K.vlak) }
    var bewaard by remember { mutableStateOf(navi.rit.takeIf { !rit.bezig }) }      // draait het scherm onderweg, dan is dit de rit van nu
    bewaard?.takeIf { !rit.bezig }?.let { b -> val weg = { bewaard = null; navi.bewaarRit(null) }
        if (!b.geldig(System.currentTimeMillis())) SideEffect { weg() }
        else androidx.compose.material3.AlertDialog(weg, { androidx.compose.material3.TextButton({ bewaard = null; rit.verder(b) }) { Text("Verder", fontWeight = FontWeight.Bold) } }, dismissButton = { androidx.compose.material3.TextButton(weg) { Text("Nee") } },
            title = { Groot("Verder met je rit naar ${b.doel.naam}?", maat = 24) }, text = if (b.via.isEmpty()) null else ({ Text("Met ${b.via.size} ${if (b.via.size == 1) "stop" else "stops"} onderweg.") }), containerColor = K.vlak) }
}

const val TAB_REIS = 2
val BALK_HOOGTE = 88.dp
/** De zwevende glazen icoonbalk. */
@Composable fun Balk(tab: Int, waas: HazeState, m: Modifier = Modifier, kies: (Int) -> Unit) {
    val items = listOf(Icons.Outlined.EvStation to "Mijn paal", Icons.Outlined.Map to "Kaart", Icons.Outlined.Route to "Reis", Icons.Outlined.Notifications to "Meldingen", Icons.Outlined.Settings to "Instellingen")
    val k = K; val vorm = RoundedCornerShape(32.dp); val smal = androidx.compose.ui.platform.LocalConfiguration.current.screenWidthDp < 380
    val schaal = androidx.compose.ui.platform.LocalDensity.current.fontScale; val maat = ((if (smal) 10f else 11.5f) * minOf(schaal, if (smal) 1f else 1.1f) / schaal).sp   // vijf namen moeten passen, ook met grote letters
    Row(m.navigationBarsPadding().padding(horizontal = if (smal) 8.dp else 14.dp, vertical = 10.dp).widthIn(max = 480.dp).fillMaxWidth().glasRand(k, vorm).hazeChild(waas, HazeStyle(backgroundColor = k.grond, tint = HazeTint(k.vlak.copy(alpha = if (k.donker) .62f else .68f)), blurRadius = 26.dp, noiseFactor = 0f, fallbackTint = HazeTint(k.glas.copy(alpha = .97f)))).padding(6.dp)) {
        items.forEachIndexed { i, (icoon, naam) ->
            val aan = i == tab; val kleur = if (aan) (if (K.donker) Limoen else Paars) else K.grijs
            Column(Modifier.weight(1f).clip(RoundedCornerShape(26.dp)).background(if (aan) K.vrijVlak.copy(alpha = .75f) else Color.Transparent).clickable(role = Role.Tab) { kies(i) }.semantics { selected = aan }.padding(vertical = 8.dp),
                horizontalAlignment = Alignment.CenterHorizontally) {
                Icon(icoon, null, Modifier.size(25.dp), kleur)
                Text(naam, color = kleur, fontSize = maat, lineHeight = maat * 1.4f, fontWeight = if (aan) FontWeight.Bold else FontWeight.SemiBold, maxLines = 1, softWrap = false)
            }
        }
    }
}

@Composable fun Welkom(klaar: () -> Unit) {
    val pager = rememberPagerState { 3 }; val scope = rememberCoroutineScope(); val c = LocalContext.current
    val vraag = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { klaar() }
    Column(Modifier.fillMaxSize().systemBarsPadding().padding(24.dp)) {
        HorizontalPager(pager, Modifier.weight(1f)) { i ->
            Column(Modifier.fillMaxSize(), Arrangement.spacedBy(18.dp, Alignment.CenterVertically)) {
                Box(Modifier.fillMaxWidth().weight(1f, false).heightIn(max = 360.dp).fillMaxHeight().clip(RoundedCornerShape(32.dp)).background(if (i == 1) K.bezetVlak else K.vrijVlak)) {
                    Box(Modifier.align(Alignment.BottomCenter).fillMaxWidth().height(34.dp).background(if (i == 1) K.bezetGrond else K.vrijGrond))
                    PaalBeeld(if (i == 1) 0 else if (i == 0) 1 else 2, 2, Modifier.align(Alignment.Center).fillMaxHeight().width(230.dp))
                }
                Groot(listOf("Is je laadpaal vrij?", "Bezet? Wij kijken mee", "Vind palen om je heen")[i], maat = 34)
                Text(listOf("Kies de openbare paal waar je meestal laadt. Je ziet in één oogopslag of er een plek vrij is.",
                    "Tik op “Waarschuw mij” en je krijgt een melding zodra er een plek vrijkomt.",
                    "Met je locatie zie je welke palen dichtbij zijn. Die blijft op je telefoon en je kunt ook zoeken zonder.")[i], color = K.grijs, fontSize = 18.sp, lineHeight = 26.sp)
            }
        }
        Row(Modifier.padding(vertical = 20.dp).align(Alignment.CenterHorizontally), Arrangement.spacedBy(8.dp)) { repeat(3) { Box(Modifier.size(if (it == pager.currentPage) 22.dp else 8.dp, 8.dp).clip(CircleShape).background(if (it == pager.currentPage) K.accent else K.lijn)) } }
        Knop(if (pager.currentPage < 2) "Verder" else "Gebruik mijn locatie", Modifier.fillMaxWidth()) {
            if (pager.currentPage < 2) scope.launch { pager.animateScrollToPage(pager.currentPage + 1) } else vraag.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION))
        }
        Text(if (pager.currentPage < 2) "Overslaan" else "Nu niet", Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).clickable(role = Role.Button, onClick = klaar).padding(14.dp), K.grijs, fontWeight = FontWeight.SemiBold, textAlign = TextAlign.Center)
    }
}
