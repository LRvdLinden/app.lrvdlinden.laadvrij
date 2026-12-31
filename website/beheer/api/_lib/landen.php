<?php
/*
 * © 2026 PixelForges. Alle rechten voorbehouden.
 * Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
 * worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande
 * schriftelijke toestemming.
 * Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl
 *
 * © 2026 PixelForges. All rights reserved.
 * This code (in whole or in part) is the property of PixelForges and may not be
 * copied, reused, modified or distributed without prior written permission.
 * Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
 */
declare(strict_types=1);
/**
 * Wat Routevrij extra krijgt, met "v": 3 in de vraag. Laadvrij stuurt hooguit 2 en merkt hier niets van.
 *
 *   "taal": "nl"|"de"|"fr"|"en"   afslagen, stem en verkeer in die taal (zonder of onbekend: Nederlands)
 *   verkeerIn: "BE"               verkeer in België. Alleen Vlaanderen: Wallonië en Brussel geven geen open bestand dat we kunnen ophalen.
 *
 * Een toestelcode ("install") hoort alleen bij een melding of een stem. Bij een route sturen de apps hem niet mee en kijkt de server er niet naar.
 * Bron: Vlaams Verkeerscentrum, DATEX II v3, gratis hergebruik. De plekken staan in Lambert 72.
 */
const LV_VLAANDEREN = 'https://www.verkeerscentrum.be/uitwisseling/datex2v3';
const LV_TALEN = ['nl', 'de', 'fr', 'en'];

function lvV3(array $b): bool { return (int)(is_numeric($b['v'] ?? null) ? $b['v'] : 0) >= 3; }
function lvTaal(array $b): string { return lvV3($b) && in_array($b['taal'] ?? null, LV_TALEN, true) ? $b['taal'] : 'nl'; }

// ------------------------------------------------------------------ verkeer in Vlaanderen

/** Belgisch Lambert 72 (EPSG:31370) naar WGS 84, op een paar meter nauwkeurig. @return array{float,float} */
function lvLambert(float $x, float $y): array {
    $a = 6378388.0; $f = 1 / 297; $e2 = 2 * $f - $f * $f; $e = sqrt($e2); $rad = M_PI / 180;
    $p1 = 49.8333339 * $rad; $p2 = 51.16666723333333 * $rad; $l0 = 4.367486666666666 * $rad; $x0 = 150000.013; $y0 = 5400088.438;
    $m = fn(float $p) => cos($p) / sqrt(1 - $e2 * sin($p) ** 2); $t = fn(float $p) => tan(M_PI / 4 - $p / 2) / ((1 - $e * sin($p)) / (1 + $e * sin($p))) ** ($e / 2);
    $n = log($m($p1) / $m($p2)) / log($t($p1) / $t($p2)); $g = $m($p1) / ($n * $t($p1) ** $n);
    $dx = $x - $x0; $dy = $y0 - $y; $r = hypot($dx, $dy); $tt = ($r / ($a * $g)) ** (1 / $n); $lo = atan2($dx, $dy) / $n + $l0;
    $la = M_PI / 2 - 2 * atan($tt); for ($i = 0; $i < 6; $i++) $la = M_PI / 2 - 2 * atan($tt * ((1 - $e * sin($la)) / (1 + $e * sin($la))) ** ($e / 2));
    // van BD72 naar WGS 84 (EPSG 15929, zeven parameters)
    $v = $a / sqrt(1 - $e2 * sin($la) ** 2); $X = $v * cos($la) * cos($lo); $Y = $v * cos($la) * sin($lo); $Z = $v * (1 - $e2) * sin($la);
    $s = $rad / 3600; [$rx, $ry, $rz] = [.33657 * $s, -.456955 * $s, 1.84218 * $s]; $k = 1 - 1.2747e-6;
    $X2 = -106.8686 + $k * ($X - $rz * $Y + $ry * $Z); $Y2 = 52.2978 + $k * ($rz * $X + $Y - $rx * $Z); $Z2 = -103.7239 + $k * (-$ry * $X + $rx * $Y + $Z);
    $A = 6378137.0; $F = 1 / 298.257223563; $E2 = 2 * $F - $F * $F; $q = hypot($X2, $Y2); $b = atan2($Z2, $q * (1 - $E2));
    for ($i = 0; $i < 6; $i++) { $N = $A / sqrt(1 - $E2 * sin($b) ** 2); $b = atan2($Z2 + $E2 * $N * sin($b), $q); }
    return [$b / $rad, atan2($Y2, $X2) / $rad];
}
/** Files, ongevallen, pech, afsluitingen en werk. Null als het geen verkeersbestand is: een storingspagina is geen lege weg. */
function lvLeesVlaanderen(string $xml, int $nu): ?array {
    if (!str_contains($xml, 'publicationTime')) return null;
    if (($pub = strtotime((string)lvTag($xml, 'publicationTime')) ?: 0) < $nu - 3600) return null;   // de bron staat stil
    $uit = [];
    foreach (preg_split('#(?=<(?:\w+:)?situationRecord\s)#', $xml) ?: [] as $r) {
        if (!preg_match('#^<(?:\w+:)?situationRecord\s[^>]*?type="(?:\w+:)?(\w+)"[^>]*?\sid="([^"]+)"#', $r, $m) || !lvSituatieNu($r, $nu)) continue;
        [, $type, $id] = $m; $beheer = (string)lvTag($r, 'roadOrCarriagewayOrLaneManagementType'); $file = (string)lvTag($r, 'abnormalTrafficType');
        [$s, $t] = match (true) {
            $type === 'AbnormalTraffic' => ['file', in_array($file, ['stationaryTraffic', 'queuingTraffic'], true) ? 'Stilstaand verkeer' : 'Langzaam verkeer'],
            $type === 'Accident' => ['ongeval', 'Ongeval'],
            $type === 'VehicleObstruction' => ['pech', 'Stilstaand voertuig'],
            in_array($type, ['GeneralObstruction', 'AnimalPresenceObstruction', 'EnvironmentalObstruction'], true) => ['obstakel', 'Voorwerp op de weg'],
            in_array($beheer, ['roadClosed', 'carriagewayClosures'], true) => ['dicht', 'Weg dicht'],
            $type === 'MaintenanceWorks' && lvTag($r, 'roadMaintenanceType') !== 'roadsideWork' || in_array($beheer, ['laneClosures', 'newRoadworksLayout', 'narrowLanes'], true) => ['werk', 'Wegwerkzaamheden'],
            str_starts_with($type, 'WeatherRelatedRoadCondition') => ['glad', 'Gladde weg'],
            default => [null, null] };
        if (!$s || !preg_match('#<(?:\w+:)?posList[^>]*>([\d.\s-]+)<#', $r, $c)) continue;
        $q = array_map('floatval', preg_split('/\s+/', trim($c[1])) ?: []); $n = intdiv(count($q), 2); if ($n < 1 || $s === 'dicht' && $n < 2) continue;
        $p = lvLambert($q[0], $q[1]); $e = lvLambert($q[2 * $n - 2], $q[2 * $n - 1]); if ($p[0] < 49.4 || $p[0] > 51.6 || $p[1] < 2.4 || $p[1] > 6.5) continue;
        $lang = 0.0; for ($i = 1; $i < $n; $i++) $lang += hypot($q[2 * $i] - $q[2 * $i - 2], $q[2 * $i + 1] - $q[2 * $i - 1]);
        // de rijrichting over de eerste 50 meter: de eerste twee punten liggen soms op elkaar
        $k = null; for ($i = 1; $i < $n; $i++) if (hypot($q[2 * $i] - $q[0], $q[2 * $i + 1] - $q[1]) >= 50 || $i === $n - 1) { $z = lvLambert($q[2 * $i], $q[2 * $i + 1]); $k = (int)lvKoers(...$p, ...$z); break; }
        $w = (float)lvTag($r, 'delayTimeValue'); $x = ['id' => substr(md5($id), 0, 10), 'soort' => $s, 'tekst' => $t, 'lat' => round($p[0], 5), 'lon' => round($p[1], 5)] + ($k !== null ? ['koers' => $k] : []);
        if ($s === 'dicht' || $s === 'file' && $n > 1) $x['eind'] = [round($e[0], 5), round($e[1], 5)];
        // geen vertraging in het bestand: geschat op 15 km/u in een stilstaande en 35 km/u in een langzame file, tegen 100 km/u vrij rijden
        if ($s === 'file' && $lang > 0) $x += ['lengte' => (int)$lang, 'vertraging' => (int)($w ?: round($lang / (($t === 'Stilstaand verkeer' ? 15 : 35) / 3.6) - $lang / 27.8))];
        $uit[] = $x;
    }
    return $uit;
}
/** Hooguit elke twee minuten opgehaald. Valt de bron weg, dan geldt de vorige stand nog tien minuten; daarna null. */
function lvVerkeerBe(): ?array {
    if (!lvAan('verkeer')) return null;
    $k = 'verkeer_be'; $oud = kvJson($k); $at = $oud ? (int)($oud['at'] ?? 0) : 0; $nu = lvNow();
    if (lvNow() - kvAt($k) >= 120) {
        $r = lvHttpSamen([$k => LV_VLAANDEREN], 8)[$k]; $l = $r['status'] === 200 ? lvLeesVlaanderen($r['body'], $nu) : null;
        lvMeet('vlaanderen', $l !== null, (float)($r['ms'] ?? 0), $l === null ? lvMeetFout($r) : '');
        $oud = $l !== null ? ['at' => $at = $nu, 'l' => $l] : ($oud ?: ['at' => 0, 'l' => []]); kvSet($k, lvJson($oud));   // ook na een fout: niet bij elke vraag opnieuw proberen
    }
    return $at >= $nu - 600 ? $oud['l'] : null;
}

// ------------------------------------------------------------------ afslagen en verkeer in andere talen

const LV_WOORD = [
    'Ongeval' => ['Unfall', 'Accident', 'Accident'], 'Pechgeval' => ['Pannenfahrzeug', 'Véhicule en panne', 'Broken-down vehicle'], 'Stilstaand voertuig' => ['Stehendes Fahrzeug', "Véhicule à l'arrêt", 'Stopped vehicle'],
    'Pechgeval op de vluchtstrook' => ['Pannenfahrzeug auf dem Seitenstreifen', "Véhicule en panne sur la bande d'arrêt d'urgence", 'Broken-down vehicle on the hard shoulder'],
    'Stilstaand voertuig op de vluchtstrook' => ['Stehendes Fahrzeug auf dem Seitenstreifen', "Véhicule à l'arrêt sur la bande d'arrêt d'urgence", 'Stopped vehicle on the hard shoulder'],
    'Voorwerp op de weg' => ['Gegenstand auf der Fahrbahn', 'Objet sur la route', 'Object on the road'], 'Weg dicht' => ['Straße gesperrt', 'Route fermée', 'Road closed'], 'Wegwerkzaamheden' => ['Baustelle', 'Travaux', 'Roadworks'],
    'Gladde weg' => ['Glatte Fahrbahn', 'Route glissante', 'Slippery road'], 'Slecht zicht' => ['Schlechte Sicht', 'Mauvaise visibilité', 'Poor visibility'], 'Rijstrook dicht' => ['Fahrstreifen gesperrt', 'Voie fermée', 'Lane closed'],
    'Stilstaand verkeer' => ['Stehender Verkehr', "Circulation à l'arrêt", 'Stationary traffic'], 'Langzaam verkeer' => ['Zähfließender Verkehr', 'Circulation ralentie', 'Slow traffic'], 'File' => ['Stau', 'Embouteillage', 'Traffic jam'],
    'Brug open' => ['Brücke offen', 'Pont ouvert', 'Bridge open'], 'Brug gaat zo open' => ['Brücke öffnet gleich', "Le pont va s'ouvrir", 'Bridge opening soon'], 'Snelheidscontrole' => ['Geschwindigkeitskontrolle', 'Contrôle de vitesse', 'Speed check'],
    'Openbaar toilet' => ['Öffentliche Toilette', 'Toilettes publiques', 'Public toilet']];
function lvWoord(string $s, string $taal): string {
    if ($taal === 'nl') return $s; $i = ['de' => 0, 'fr' => 1, 'en' => 2][$taal];
    if (preg_match('/^Maximaal (\d+)$/', $s, $m)) return ["Höchstens $m[1]", "Maximum $m[1]", "Maximum $m[1]"][$i];
    return LV_WOORD[$s][$i] ?? $s;
}
const LV_ZINNEN = [
    'de' => ['Du bist da', 'Losfahren', 'Nimm die %s Ausfahrt', 'Nimm den Kreisverkehr', 'Nimm die Ausfahrt %s', 'Nimm die Ausfahrt', 'Nimm die Auffahrt', 'Fädle dich ein', 'Halte dich %s', 'Fahr geradeaus', 'Bitte wenden', 'Bieg scharf %s ab', 'Bieg leicht %s ab', 'Bieg %s ab', 'Zwischenstopp', 'Du bist an deinem Zwischenstopp', 'Richtung', 'und', 'Im Kreisverkehr: ', ' auf: '],
    'fr' => ['Vous êtes arrivé', 'Départ', 'Prenez la %s sortie', 'Prenez le rond-point', 'Prenez la sortie %s', 'Prenez la sortie', "Prenez la bretelle d'accès", 'Insérez-vous', 'Serrez %s', 'Continuez tout droit', 'Faites demi-tour', 'Tournez franchement %s', 'Tournez légèrement %s', 'Tournez %s', 'Étape', 'Vous êtes arrivé à votre étape', 'direction', 'et', 'Au rond-point : ', ' : '],
    'en' => ['You have arrived', 'Set off', 'Take the %s exit', 'Take the roundabout', 'Take exit %s', 'Take the exit', 'Take the slip road', 'Merge', 'Keep %s', 'Go straight on', 'Make a U-turn', 'Turn sharp %s', 'Turn slightly %s', 'Turn %s', 'Stopover', 'You have reached your stopover', 'towards', 'and', 'At the roundabout: ', ' onto ']];
const LV_TELTAAL = ['de' => [1 => 'erste', 'zweite', 'dritte', 'vierte', 'fünfte', 'sechste', 'siebte', 'achte'], 'fr' => [1 => 'première', 'deuxième', 'troisième', 'quatrième', 'cinquième', 'sixième', 'septième', 'huitième'], 'en' => [1 => 'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth']];
const LV_KANT = ['de' => ['links', 'rechts'], 'fr' => ['à gauche', 'à droite'], 'en' => ['left', 'right']];

/** Eén afslag van lvAfslag in een andere taal, uit dezelfde gegevens: soort, pijl, rotonde, afrit en plaatsen. */
function lvStapIn(array $x, string $taal): array {
    if ($taal === 'nl') return $x;
    $z = LV_ZINNEN[$taal]; $p = $x['pijl']; $kant = str_contains($p, 'links') ? LV_KANT[$taal][0] : (str_contains($p, 'rechts') ? LV_KANT[$taal][1] : ''); $sub = (string)($x['sub'] ?? '');
    $n = LV_TELTAAL[$taal][$x['rotonde'] ?? 0] ?? null;
    $kop = match ($x['soort']) {
        'aankomst' => $z[0], 'vertrek' => $z[1], 'stop' => $z[14], 'laadstop' => $z[14], 'rotonde' => $n ? sprintf($z[2], $n) : $z[3], 'afrit' => !empty($x['afrit']) ? sprintf($z[4], $x['afrit']) : $z[5] . ($kant ? " $kant" : ''),
        'oprit' => $z[6] . ($kant ? " $kant" : ''), 'invoegen' => $z[7], 'aanhouden' => $kant ? sprintf($z[8], $kant) : $z[9], 'keren' => $z[10],
        default => !$kant ? $z[9] : sprintf($z[str_starts_with($p, 'scherp') ? 11 : (str_starts_with($p, 'licht') ? 12 : 13)], $kant) };
    if ($taal === 'en' && in_array($x['soort'], ['afrit', 'oprit'], true) && $kant && empty($x['afrit'])) $kop = preg_replace('/ (left|right)$/', ' on the $1', $kop);
    $r = str_contains((string)$x['zin'], ', richting ') ? explode(', ', $sub) : [];
    $zin = match (true) {
        in_array($x['soort'], ['stop', 'laadstop'], true) => $z[15],
        in_array($x['soort'], ['aankomst', 'vertrek'], true) => $kop,
        $x['soort'] === 'rotonde' => $z[18] . ($taal === 'de' ? lcfirst($kop) : mb_strtolower(mb_substr($kop, 0, 1)) . mb_substr($kop, 1)) . ($r ? ", $z[16] $r[0]" : ''),
        (bool)$r => "$kop, $z[16] " . implode(" $z[17] ", $r),
        $x['soort'] === 'afslaan' && $sub !== '' => $kop . $z[19] . $sub,
        $sub !== '' => "$kop, $sub",
        default => $kop };
    return ['kop' => $kop, 'zin' => $zin] + $x;
}
function lvVerkeerIn(array $l, string $taal): array { return array_map(fn($x) => isset($x['tekst']) ? ['tekst' => lvWoord($x['tekst'], $taal)] + $x : $x, $l); }
function lvRouteIn(array $r, string $taal): array {
    if ($taal === 'nl') return $r;
    $r['stappen'] = array_map(fn($x) => lvStapIn($x, $taal), $r['stappen']); $r['verkeer'] = lvVerkeerIn($r['verkeer'] ?? [], $taal); return $r;   // 'kenmerk' blijft een vaste code
}

/** Ruim om België en Duitsland heen. Een melding net over een andere grens kan geen kwaad: alleen wie er rijdt, krijgt hem. */
function lvMeldBuurland(float $la, float $lo): bool { return $la > 47.2 && $la < 55.1 && $lo > 2.5 && $lo < 15.1; }

// ------------------------------------------------------------------ adressen buiten Nederland

const LV_PHOTON = 'https://photon.komoot.io/api/';
const LV_ZOEK_DAG = 5000;
/**
 * POST /api/zoek {"q": "Domkloster 4, Köln", "taal": "de", "lat"?: 50.9, "lon"?: 6.9} → {"plekken": [{"naam","straat","nummer","plaats","land","lat","lon"}]}
 * OpenStreetMap via Photon. Wij vragen het, zodat Photon het toestel niet ziet. De plek is al afgerond op zo'n tien kilometer en we bewaren geen zoekvraag.
 */
function lvZoek(array $b): array {
    $q = lvStr($b['q'] ?? null, 200) ?? ''; if (mb_strlen($q) < 3) return ['plekken' => []];
    $dag = 'zoekdag:' . lvDay(); if ((int)kvGet($dag) >= LV_ZOEK_DAG) throw new HttpError(503, 'Zoeken is vandaag te druk. Probeer het later opnieuw.');
    lvKvTel($dag); $taal = in_array($b['taal'] ?? null, ['de', 'fr', 'en'], true) ? $b['taal'] : 'default';      // Photon kent geen Nederlands: dan de namen zoals ze daar zijn
    $v = ['q' => $q, 'limit' => 10, 'lang' => $taal]; if (is_numeric($b['lat'] ?? null) && is_numeric($b['lon'] ?? null) && abs((float)$b['lat']) <= 85 && abs((float)$b['lon']) <= 180) $v += ['lat' => round((float)$b['lat'], 1), 'lon' => round((float)$b['lon'], 1), 'zoom' => 8];
    $t = microtime(true); $r = lvHttp('GET', LV_PHOTON . '?' . http_build_query($v), [LV_UA], null, 8); $j = $r['status'] === 200 ? json_decode($r['body'], true)['features'] ?? null : null; lvMeetHttp('photon', $r, $t, is_array($j));
    if (!is_array($j)) throw new HttpError(502, 'Zoeken lukt nu niet');
    $uit = []; foreach ($j as $f) if ($x = lvLeesPhoton($f)) $uit[$x['naam']] ??= $x;
    return ['plekken' => array_slice(array_values($uit), 0, 8)];
}
/** Naam zoals je hem op een envelop schrijft: "Museum, Domkloster 4, 50667 Köln, Deutschland". */
function lvLeesPhoton(array $f): ?array {
    $p = $f['properties'] ?? []; $c = $f['geometry']['coordinates'] ?? []; if (!is_numeric($c[0] ?? null) || !is_numeric($c[1] ?? null)) return null;
    $s = fn(string $k) => lvStr($p[$k] ?? null, 80) ?? ''; $naam = $s('name'); $straat = $s('street'); $nr = $s('housenumber'); $stad = $s('city') ?: ($s('district') ?: $s('county'));
    if ($straat === '' && in_array($p['osm_key'] ?? '', ['highway'], true)) { $straat = $naam; $naam = ''; } if ($naam === $stad || $naam === $straat) $naam = in_array($p['osm_key'] ?? '', ['place', 'boundary'], true) ? $naam : ''; if ($naam === $stad) $stad = '';
    $heel = implode(', ', array_filter([$naam, trim("$straat $nr"), trim(($straat !== '' ? $s('postcode') . ' ' : '') . $stad), $s('country')], fn($x) => $x !== '')); if ($heel === '') return null;
    return ['naam' => $heel, 'straat' => $straat, 'nummer' => $nr, 'plaats' => $stad ?: $naam, 'land' => strtoupper($s('countrycode')), 'lat' => round((float)$c[1], 6), 'lon' => round((float)$c[0], 6)];
}
