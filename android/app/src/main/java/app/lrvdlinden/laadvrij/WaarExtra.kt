package app.lrvdlinden.laadvrij

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Bolt
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

/** Bij pech met een lege accu: de dichtstbijzijnde vrije laadpaal. */
@Composable fun WaarExtra(staat: Staat, plek: Punt) { var p by remember { mutableStateOf<Paal?>(null) }; val rit = staat.rit
    LaunchedEffect((plek.lat * 500).toInt(), (plek.lon * 300).toInt()) { for (straal in listOf(3000.0, 10_000.0)) { p = runCatching { Net.rond(plek.lat, plek.lon, straal) }.getOrNull().orEmpty().filter { it.isVrij && staat.filter.past(it) }.minByOrNull { meters(plek.lat, plek.lon, it.lat, it.lon) } ?: continue; break } }
    p?.let { x -> Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(Limoen).clickable(role = Role.Button) { rit.waar = false; if (rit.fase == Fase.RIJDEN) rit.voegToe(x.plek()) else { staat.naviZoek = false; rit.begin(x.plek()) } }.padding(16.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
        Icon(Icons.Rounded.Bolt, null, tint = Inkt); Column { Text("Vrije laadpaal op ${NaviTekst.afstand(meters(plek.lat, plek.lon, x.lat, x.lon))}", color = Inkt, fontWeight = FontWeight.Bold, fontSize = 17.sp); Text(x.naam, color = Inkt, fontSize = 15.sp, maxLines = 2) } } } }
