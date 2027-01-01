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
 * Navigatie: routes met rijstroken, afslagen en live verkeer.
 *
 *   POST /api/navi           {"van":[lat,lon],"naar":[lat,lon],"koers":0-359?}: tot 3 routes, snelste met het verkeer van nu voorop
 *                            "via":[[lat,lon],...] (hooguit 10): langs laadstops, dan één route
 *   POST /api/navi/laders    {"lijn":"<polyline5>","stekker":"ccs"|"chademo","kw":50}: snelladers langs de route, ook in het buitenland
 *   POST /api/navi/verkeer   {"lijn":"<polyline5>","wegen":["A3"],"landen":["DE"]}: verkeer op het stuk dat nog komt
 *
 * Met "v": 2 kan er meer: vermijden, fiets, tussenstops, flitspalen, bruggen en meldingen van gebruikers. Dat staat in weg.php.
 *
 * Routes: Valhalla op OpenStreetMap, hele wereld. Standaard de vrijwilligersserver van FOSSGIS; met VALHALLA_URL (en VALHALLA_KEY) in de config
 * schakel je zonder app-update over op een eigen of betaalde server.
 * Verkeer: Nederland uit de open data van NDW (files uit meetlussen, ongevallen, pech, afsluitingen, matrixborden), Duitsland uit de open
 * Autobahn-API. In andere landen is er wel een route, geen verkeer: 'verkeerIn' zegt eerlijk voor welke landen het klopt.
 */
require_once __DIR__ . '/reis.php';

const LV_VALHALLA = 'https://valhalla1.openstreetmap.de/route';
const LV_NAVI_DAG = 4000;
const LV_SOORT_V2 = ['brug', 'zicht', 'glad'];     // oudere apps kennen deze soorten niet
const LV_NDW_OPEN = 'https://opendata.ndw.nu/';
const LV_AUTOBAHN = 'https://verkehr.autobahn.de/o/autobahn/';
const LV_UA = 'user-agent: Laadvrij/1.0 (+https://laadvrij.lrvdlinden.app; https://lrvdlinden.app/contact)';

// ------------------------------------------------------------------ meetkunde

function lvAfstand(float $a, float $b, float $c, float $d): float {
    $x = ($d - $b) * cos(deg2rad(($a + $c) / 2)); return 111_194.9 * hypot($c - $a, $x);
}
function lvKoers(float $a, float $b, float $c, float $d): float {
    return fmod(rad2deg(atan2(($d - $b) * cos(deg2rad(($a + $c) / 2)), $c - $a)) + 360, 360);
}
function lvHoek(float $a, float $b): float { $d = fmod(abs($a - $b), 360); return $d > 180 ? 360 - $d : $d; }
/** @return array<array{float,float}> */
function lvLijnUit(string $s, float $f = 1e5): array {
    $uit = []; $i = 0; $n = strlen($s); $la = $lo = 0;
    while ($i < $n) {
        foreach ([0, 1] as $w) {
            $sh = $r = 0;
            do { if ($i >= $n) return $uit; $b = ord($s[$i++]) - 63; $r |= ($b & 31) << $sh; $sh += 5; } while ($b >= 32 && $sh < 60);
            $d = $r & 1 ? ~($r >> 1) : $r >> 1; if ($w) $lo += $d; else $la += $d;
        }
        $uit[] = [$la / $f, $lo / $f];
    }
    return $uit;
}
function lvLijnIn(array $p): string {
    $s = ''; $a = $b = 0;
    foreach ($p as [$la, $lo]) {
        $x = (int)round($la * 1e5); $y = (int)round($lo * 1e5);
        foreach ([$x - $a, $y - $b] as $d) { $v = $d < 0 ? ~($d << 1) : $d << 1; while ($v >= 32) { $s .= chr((32 | ($v & 31)) + 63); $v >>= 5; } $s .= chr($v + 63); }
        $a = $x; $b = $y;
    }
    return $s;
}

/** De lijn die een app meestuurt. Langer dan 10.000 km is geen rit: zonder grens zou een verzonnen zigzag de server minutenlang bezighouden. */
function lvLijnInvoer(array $b): array {
    $s = $b['lijn'] ?? null; if (!is_string($s) || strlen($s) < 4 || strlen($s) > 60000) throw new HttpError(400, 'Ongeldige route');
    $p = lvLijnUit($s); $m = 0.0; if (count($p) < 2) throw new HttpError(400, 'Ongeldige route');
    foreach ($p as $i => [$a, $o]) if (abs($a) > 85 || abs($o) > 180 || $i && ($m += lvAfstand($p[$i - 1][0], $p[$i - 1][1], $a, $o)) > 1e7) throw new HttpError(400, 'Ongeldige route');
    return $p;
}

/** Zoekt snel waar een punt op een route ligt. */
final class LvSpoor {
    public array $p; public array $af = [0.0]; private array $vak = [];
    public function __construct(array $p) {
        $this->p = $p;
        for ($i = 1, $n = count($p); $i < $n; $i++) {
            [$a, $b] = $p[$i - 1]; [$c, $d] = $p[$i]; $m = lvAfstand($a, $b, $c, $d); $this->af[$i] = $this->af[$i - 1] + $m;
            for ($k = 0, $s = max(1, (int)ceil($m / 300)); $k <= $s; $k++) $this->vak[self::cel($a + ($c - $a) * $k / $s, $b + ($d - $b) * $k / $s)][$i] = true;
        }
    }
    private static function cel(float $a, float $b): int { return (int)floor($a * 200) * 100_000 + (int)floor($b * 130); }
    /** Meters vanaf het begin, of null als het punt niet op de route ligt (of aan de andere kant van de vangrail). */
    public function op(float $la, float $lo, ?float $koers = null, float $marge = 35, ?float &$ernaast = null): ?float {
        $best = null; $bd = $marge; $c = self::cel($la, $lo); $gezien = [];
        foreach ([-100_000, 0, 100_000] as $y) foreach ([-1, 0, 1] as $x) foreach ($this->vak[$c + $y + $x] ?? [] as $i => $_) {
            if (isset($gezien[$i])) continue; $gezien[$i] = true;
            [$a, $b] = $this->p[$i - 1]; [$e, $f] = $this->p[$i]; $k = cos(deg2rad($la));
            $dx = ($f - $b) * $k; $dy = $e - $a; $l = $dx * $dx + $dy * $dy; if ($l <= 0) continue;
            $t = max(0, min(1, (($lo - $b) * $k * $dx + ($la - $a) * $dy) / $l));
            $d = 111_194.9 * hypot(($lo - $b) * $k - $t * $dx, $la - $a - $t * $dy);
            if ($d >= $bd || ($koers !== null && lvHoek($koers, lvKoers($a, $b, $e, $f)) > 60)) continue;
            $bd = $ernaast = $d; $best = $this->af[$i - 1] + $t * ($this->af[$i] - $this->af[$i - 1]);
        }
        return $best;
    }
}

// ------------------------------------------------------------------ hectometerpalen (NWB Wegen, Rijkswaterstaat)

/** 'A1|Re' → [hm => [lat, lon]], alleen de wegen die nodig zijn. Het bestand komt uit tools/palen_nl.py. */
function lvHecto(string $weg): array {
    static $regels = null, $uit = [];
    if ($regels === null) { $regels = []; foreach (explode("\n", (string)gzdecode((string)file_get_contents(__DIR__ . '/hecto.txt.gz'))) as $r) { $i = strpos($r, ' '); if ($i) $regels[substr($r, 0, $i)] = substr($r, $i + 1); } }
    if (isset($uit[$weg])) return $uit[$weg];
    if (!isset($regels[$weg]) && str_contains($weg, '|')) return $uit[$weg] = lvHecto(explode('|', $weg)[0]);   // N-weg met één rijbaan: palen zonder zijde
    $l = []; $h = $a = $b = 0;
    foreach (isset($regels[$weg]) ? explode(' ', $regels[$weg]) : [] as $s) { [$x, $y, $z] = explode(',', $s); $h += (int)$x; $a += (int)$y; $b += (int)$z; $l[$h] = [$a / 1e5, $b / 1e5]; }
    return $uit[$weg] = $l;
}
/** @return ?array{float,float,?float} plek en rijrichting: Re rijdt met de oplopende palen mee, Li ertegenin */
function lvHectoPlek(string $weg, string $zijde, int $hm): ?array {
    $l = lvHecto("$weg|$zijde"); $h = null;
    foreach ([0, -1, 1, -2, 2] as $d) if (isset($l[$hm + $d])) { $h = $hm + $d; break; }
    if ($h === null) return null;
    $a = $l[$h - 1] ?? $l[$h]; $b = $l[$h + 1] ?? $l[$h]; $k = null;
    if ($a !== $b && lvAfstand(...$a, ...$b) < 600) { $k = lvKoers(...$a, ...$b); if ($zijde === 'Li') $k = fmod($k + 180, 360); }
    return [$l[$h][0], $l[$h][1], $k];
}

// ------------------------------------------------------------------ verkeer in Nederland

function lvTag(string $x, string $t): ?string { return preg_match('#<(?:\w+:)?' . $t . '(?:\s[^>]*)?>([^<]*)<#', $x, $m) ? trim($m[1]) : null; }

/** Ongevallen, pech, obstakels, afsluitingen en werk uit het actuele beeld (DATEX II). */
function lvLeesBeeld(string $xml, int $nu): array {
    $uit = [];
    foreach (preg_split('#(?=<(?:\w+:)?situationRecord\s)#', $xml) ?: [] as $r) {
        if (!preg_match('#^<(?:\w+:)?situationRecord\s[^>]*xsi:type="(?:\w+:)?(\w+)"[^>]*id="([^"]+)"#', $r, $m)) continue;
        [, $type, $id] = $m; $soort = null; $tekst = null; $beheer = (string)lvTag($r, 'roadOrCarriagewayOrLaneManagementType');
        if ($type === 'Accident') { $soort = 'ongeval'; $tekst = 'Ongeval'; }
        elseif ($type === 'VehicleObstruction') { $soort = 'pech'; $tekst = lvTag($r, 'vehicleObstructionType') === 'brokenDownVehicle' ? 'Pechgeval' : 'Stilstaand voertuig'; }
        elseif (in_array($type, ['GeneralObstruction', 'AnimalPresenceObstruction', 'EnvironmentalObstruction'], true)) { $soort = 'obstakel'; $tekst = 'Voorwerp op de weg'; }
        elseif ($type === 'RoadOrCarriagewayOrLaneManagement' && in_array($beheer, ['roadClosed', 'carriagewayClosures'], true)) { $soort = 'dicht'; $tekst = 'Weg dicht'; }
        elseif ($type === 'MaintenanceWorks' || ($type === 'RoadOrCarriagewayOrLaneManagement' && $beheer === 'laneClosures')) { $soort = 'werk'; $tekst = 'Wegwerkzaamheden'; }
        elseif (str_starts_with($type, 'WeatherRelatedRoadCondition')) { $soort = 'glad'; $tekst = 'Gladde weg'; }
        elseif (str_starts_with($type, 'PoorEnvironment') && preg_match('#fog|smoke|visibility|snow|spray|heavyRain|sand#i', (string)lvTag($r, 'poorEnvironmentType'))) { $soort = 'zicht'; $tekst = 'Slecht zicht'; }
        if (!$soort || !lvSituatieNu($r, $nu)) continue;
        // bij een lijn het begin: een posList of het eerste punt
        $eind = null;
        if (preg_match('#<(?:\w+:)?posList[^>]*>([\d.\s]+)<#', $r, $c) && count($q = preg_split('/\s+/', trim($c[1])) ?: []) >= 4) { [$la, $lo] = [(float)$q[0], (float)$q[1]]; $eind = [round((float)$q[count($q) - 2], 5), round((float)$q[count($q) - 1], 5)]; }
        else { $la = (float)lvTag($r, 'latitude'); $lo = (float)lvTag($r, 'longitude'); }
        if ($la < 50 || $la > 54 || $lo < 3 || $lo > 8) continue;
        if ($soort === 'dicht' && !$eind) continue;   // zonder begin én eind weten we niet of het jouw rijbaan is
        $k = lvTag($r, 'bearing');
        if ($soort === 'pech' && preg_match('#>(hardShoulder|emergencyLane|layBy)<#', $r)) $tekst .= ' op de vluchtstrook';
        $uit[] = ['id' => substr(md5($id), 0, 10), 'soort' => $soort, 'tekst' => $tekst, 'lat' => round($la, 5), 'lon' => round($lo, 5)] + ($k !== null && is_numeric($k) ? ['koers' => (int)$k] : []) + ($soort === 'dicht' ? ['eind' => $eind] : []);
    }
    return $uit;
}
function lvSituatieNu(string $r, int $nu): bool {
    $t = fn(?string $s) => $s ? (strtotime($s) ?: null) : null;
    if (lvTag($r, 'validityStatus') === 'suspended') return false;
    if (($b = $t(lvTag($r, 'overallStartTime'))) && $b > $nu || ($e = $t(lvTag($r, 'overallEndTime'))) && $e < $nu) return false;
    if (!preg_match_all('#<(?:\w+:)?validPeriod>(.*?)</(?:\w+:)?validPeriod>#s', $r, $m)) return true;
    foreach ($m[1] as $p) { $b = $t(lvTag($p, 'startOfPeriod')); $e = $t(lvTag($p, 'endOfPeriod')); if ((!$b || $b <= $nu) && (!$e || $e >= $nu)) return true; }
    return false;
}

/** Matrixborden met een rood kruis of een lagere snelheid, per portaal: van links naar rechts, net als op de weg. */
function lvLeesMatrix(string $xml): array {
    $plek = []; $beeld = [];
    if (preg_match_all('#<event>.*?<uuid>([^<]+)</uuid></sign_id>(.*?)</event>#s', $xml, $m, PREG_SET_ORDER)) foreach ($m as [, $id, $r]) {
        if (str_contains($r, '<lanelocation>')) $plek[$id] = [lvTag($r, 'road'), lvTag($r, 'carriageway'), (int)lvTag($r, 'lane'), (int)round((float)lvTag($r, 'km') * 10)];
        elseif (str_contains($r, '<display>')) $beeld[$id] = str_contains($r, '<lane_closed ') ? 'x' : (preg_match('#<speedlimit[^>]*>(\d+)<#', $r, $s) ? $s[1] : '');
    }
    $por = [];
    foreach ($plek as $id => [$w, $z, $l, $hm]) if (($z === 'R' || $z === 'L') && $l > 0 && $l < 10) $por["$w|" . ($z === 'R' ? 'Re' : 'Li') . "|$hm"][$l] = $beeld[$id] ?? '';
    $uit = [];
    foreach ($por as $k => $l) {
        if (!array_filter($l, fn($x) => $x !== '')) continue;
        ksort($l); [$w, $z, $hm] = explode('|', $k); $p = lvHectoPlek($w, $z, (int)$hm); if (!$p) continue;
        $snel = array_filter($l, 'is_numeric'); $kruis = in_array('x', $l, true);
        $uit[] = ['id' => substr(md5($k), 0, 10), 'soort' => $kruis ? 'kruis' : 'snelheid', 'tekst' => $kruis ? 'Rijstrook dicht' : 'Maximaal ' . min($snel), 'lat' => $p[0], 'lon' => $p[1], 'stroken' => array_values($l)]
            + ($p[2] !== null ? ['koers' => (int)$p[2]] : []) + ($snel ? ['limiet' => (int)min($snel)] : []);
    }
    return $uit;
}

/** Files uit de meetlussen: twee of meer meetpunten achter elkaar onder 50 km/u. Leest in stukken: uitgepakt is het 70 MB. */
function lvLeesFiles(string $gz): array {
    $v = []; $buf = ''; $z = inflate_init(ZLIB_ENCODING_GZIP);
    $lees = function (string $d) use (&$v): void {
        if (!preg_match('#MONIBAS_(\d{3})\dhr([lr])(\d{4})#', $d, $m)) return;
        $som = $gew = 0.0; $flow = null;
        preg_match_all('#<(?:\w+:)?(?:vehicleFlowRate>(-?\d+)|speed>(-?[\d.]+))<#', $d, $w, PREG_SET_ORDER);
        foreach ($w as $x) {
            if (!isset($x[2])) { $flow = (int)$x[1]; continue; }
            $s = (float)$x[2]; if ($s > 0 && $flow !== 0) { $g = $flow > 0 ? $flow : 1; $som += $s * $g; $gew += $g; } $flow = null;
        }
        if (!$gew) return;
        $k = 'A' . (int)$m[1] . '|' . ($m[2] === 'r' ? 'Re' : 'Li'); $h = (int)$m[3];
        $v[$k][$h] = min($v[$k][$h] ?? 999, $som / $gew);
    };
    for ($i = 0, $n = strlen($gz); $i < $n; $i += 65536) {
        $buf .= inflate_add($z, substr($gz, $i, 65536), $i + 65536 >= $n ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
        $delen = preg_split('#</(?:\w+:)?siteMeasurements>#', $buf) ?: ['']; $buf = array_pop($delen);
        foreach ($delen as $d) $lees($d);
    }
    $uit = [];
    foreach ($v as $k => $l) {
        [$weg, $zij] = explode('|', $k); ksort($l); $run = [];
        $af = function () use (&$run, &$uit, $weg, $zij): void {
            $r = $run; $run = []; if (count($r) < 2) return;
            $h = array_keys($r); $van = $h[0] - 2; $tot = end($h) + 2; $m = ($tot - $van) * 100; $sn = array_sum($r) / count($r);
            [$b, $e] = $zij === 'Re' ? [$van, $tot] : [$tot, $van]; $p = lvHectoPlek($weg, $zij, $b) ?? lvHectoPlek($weg, $zij, $zij === 'Re' ? $h[0] : end($h)); $q = lvHectoPlek($weg, $zij, $e) ?? lvHectoPlek($weg, $zij, $zij === 'Re' ? end($h) : $h[0]);
            if (!$p || !$q) return;
            $uit[] = ['id' => substr(md5("$weg$zij" . intdiv($van, 20)), 0, 10), 'soort' => 'file', 'tekst' => $sn < 25 ? 'Stilstaand verkeer' : 'Langzaam verkeer', 'weg' => $weg, 'lat' => $p[0], 'lon' => $p[1], 'eind' => [$q[0], $q[1]],
                'lengte' => $m, 'kmu' => (int)round($sn), 'vertraging' => (int)max(0, round($m / max(1.4, $sn / 3.6) - $m / 27.8))] + ($p[2] !== null ? ['koers' => (int)$p[2]] : []);
        };
        $vorig = null;
        foreach ($l as $h => $s) { if ($vorig !== null && $h - $vorig > 15) $af(); if ($s < 50) $run[$h] = $s; else $af(); $vorig = $h; }
        $af();
    }
    return $uit;
}

/** Haalt het verkeer hooguit elke anderhalve minuut op, en alleen als er iemand rijdt. */
function lvVerkeerVers(int $maxOud = 90, int $sec = 25): void {
    if (!lvAan('verkeer') || lvNow() - (int)lvGidsMeta('verkeer')['at'] < $maxOud) return;
    $slot = fopen(sys_get_temp_dir() . '/laadvrij-verkeer-' . md5(__DIR__) . '.lock', 'c');
    if (!$slot || !flock($slot, LOCK_EX | LOCK_NB)) return;
    try {
        $oud = json_decode((string)lvGidsMeta('verkeer')['v'], true) ?: []; $nu = lvNow(); $l = []; $mis = []; $ms = 0.0;
        $bron = array_map(fn($f) => LV_NDW_OPEN . $f . '.xml.gz', ['beeld' => 'actueel_beeld', 'matrix' => 'Matrixsignaalinformatie', 'files' => 'snelheden_en_intensiteiten_meetgegevens', 'bruggen' => 'planningsfeed_brugopeningen']);
        foreach (lvHttpSamen($bron, $sec) as $k => $r) {
            // een storingspagina met status 200 is geen leeg verkeersbeeld
            $gz = $r['status'] === 200 && str_starts_with($r['body'], "\x1f\x8b") ? $r['body'] : ''; $d = null;
            if ($gz !== '') $d = $k === 'files' ? lvLeesFiles($gz) : match ($k) { 'beeld' => lvLeesBeeld((string)@gzdecode($gz), $nu), 'bruggen' => lvLeesBruggen((string)@gzdecode($gz), $nu), default => lvLeesMatrix((string)@gzdecode($gz)) };
            $ms = max($ms, $r['ms'] ?? 0); if ($gz === '') $mis[] = ['beeld' => 'Ongevallen en werk', 'matrix' => 'Matrixborden', 'files' => 'Files', 'bruggen' => 'Bruggen'][$k] . ': ' . lcfirst(lvMeetFout($r));
            // valt een bestand even weg, dan houden we het vorige hooguit 10 minuten vast
            if ($d === null && $nu - (int)($oud[$k . 'At'] ?? 0) < 600) { $l[$k] = $oud[$k] ?? []; $l[$k . 'At'] = $oud[$k . 'At']; } else { $l[$k] = $d ?? []; $l[$k . 'At'] = $d === null ? 0 : $nu; }
        }
        lvGidsZet('verkeer', lvJson($l)); lvMeet('ndw-verkeer', !$mis, $ms, str_replace('hTTP', 'HTTP', implode(', ', $mis)));
    } finally { flock($slot, LOCK_UN); fclose($slot); }
}
function lvVerkeerNl(): array {
    if (!lvAan('verkeer')) return [];
    $r = lvGidsMeta('verkeer'); if (lvNow() - (int)$r['at'] > 900) { lvVerkeerVers(90, 8); $r = lvGidsMeta('verkeer'); }
    if (lvNow() - (int)$r['at'] > 900) return [];
    $j = json_decode((string)$r['v'], true) ?: []; return array_merge($j['files'] ?? [], array_values(array_filter($j['beeld'] ?? [], fn($x) => !in_array($x['soort'], LV_SOORT_V2, true))), $j['matrix'] ?? []);
}

// ------------------------------------------------------------------ verkeer in Duitsland

function lvVerkeerDe(array $wegen): array {
    $uit = $vraag = $vers = [];
    foreach (array_slice($wegen, 0, 8) as $w) {
        $k = 'route_de:' . $w;
        if (lvNow() - kvAt($k) < 240 && ($j = kvJson($k)) !== null) { $uit = array_merge($uit, $j); continue; }
        $vers[$w] = []; foreach (['warning', 'closure'] as $dienst) $vraag["$w|$dienst"] = LV_AUTOBAHN . $w . '/services/' . $dienst;
    }
    // alles tegelijk: na elkaar liep dit bij een storing op tot ruim twee minuten
    $antw = $vraag ? lvHttpSamen($vraag, 6) : []; if ($antw) { $ok = array_filter($antw, fn($r) => in_array($r['status'], [200, 404], true)); lvMeet('autobahn', (bool)$ok, max(array_column($antw, 'ms')), lvMeetFout(reset($antw))); }
    foreach ($antw as $k => $r) {
        [$w, $dienst] = explode('|', $k); foreach (($r['status'] === 200 ? json_decode($r['body'], true) : [])[$dienst] ?? [] as $x) if ($v = lvLeesAutobahn($x, $w)) $vers[$w][] = $v;
    }
    foreach ($vers as $w => $l) { kvSet('route_de:' . $w, lvJson($l)); $uit = array_merge($uit, $l); }
    return $uit;
}
function lvLeesAutobahn(array $x, string $weg): ?array {
    if (!empty($x['future']) && $x['future'] !== 'false') return null;
    $la = (float)($x['coordinate']['lat'] ?? 0); $lo = (float)($x['coordinate']['long'] ?? 0); if (!$la || !$lo) return null;
    $t = mb_strtolower(($x['title'] ?? '') . ' ' . implode(' ', array_filter((array)($x['description'] ?? []), 'is_string')));
    $min = (int)($x['delayTimeValue'] ?? 0); $kmu = (int)($x['averageSpeed'] ?? 0);
    [$s, $n] = match (true) {
        ($x['isBlocked'] ?? '') === 'true' => ['dicht', 'Weg dicht'],
        isset($x['abnormalTrafficType']) || $min > 0 || str_contains($t, 'stau') => ['file', in_array($x['abnormalTrafficType'] ?? '', ['STATIONARY_TRAFFIC', 'QUEUING_TRAFFIC'], true) ? 'Stilstaand verkeer' : 'Langzaam verkeer'],
        str_contains($t, 'unfall') => ['ongeval', 'Ongeval'],
        str_contains($t, 'defekt') || str_contains($t, 'panne') => ['pech', 'Pechgeval'],
        str_contains($t, 'gegenstände') || str_contains($t, 'hindernis') => ['obstakel', 'Voorwerp op de weg'],
        str_contains($t, 'bauarbeiten') || str_contains($t, 'baustelle') => ['werk', 'Wegwerkzaamheden'],
        default => [null, null] };
    if (!$s) return null;
    $g = $x['geometry'] ?? null; if (is_string($g)) $g = json_decode(str_replace("'", '"', $g), true);
    $c = $g['coordinates'] ?? []; $eind = null; $koers = null;
    if (is_array($c) && count($c) > 1 && is_array($c[0]) && is_numeric($c[0][0] ?? null)) { $a = $c[0]; $b = $c[1]; $e = end($c); $koers = (int)lvKoers((float)$a[1], (float)$a[0], (float)$b[1], (float)$b[0]); $eind = [round((float)$e[1], 5), round((float)$e[0], 5)]; $la = (float)$a[1]; $lo = (float)$a[0]; }
    return ['id' => substr(md5((string)($x['identifier'] ?? $la . $lo)), 0, 10), 'soort' => $s, 'tekst' => $n, 'weg' => $weg, 'lat' => round($la, 5), 'lon' => round($lo, 5)]
        + ($koers !== null ? ['koers' => $koers] : []) + ($eind && $s === 'file' ? ['eind' => $eind] : []) + ($kmu ? ['kmu' => $kmu] : []) + ($min ? ['vertraging' => $min * 60] : []);
}

// ------------------------------------------------------------------ verkeer op de route

/** @return array{verkeer: array, vertraging: int} op volgorde van de route, met 'op' in meters vanaf het begin */
function lvOpRoute(LvSpoor $s, array $l): array {
    $uit = []; $v = 0; $eind = end($s->af);
    foreach ($l as $x) {
        $op = $s->op($x['lat'], $x['lon'], isset($x['koers']) ? (float)$x['koers'] : null);
        if (isset($x['eind'])) {
            $tot = $s->op($x['eind'][0], $x['eind'][1]);
            // halverwege de file de weg op of af: alleen het stuk dat je echt rijdt
            if ($op === null && $tot === null || $x['soort'] === 'dicht' && ($op === null || $tot === null)) continue;
            $m = $x['lengte'] ?? null; $op ??= $m ? max(0, $tot - $m) : $tot; $tot ??= $m ? min($eind, $op + $m) : $op;
            if ($tot <= $op) continue;
            if ($m && isset($x['vertraging'])) $x['vertraging'] = (int)round($x['vertraging'] * min(1, ($tot - $op) / $m));
            $x['lengte'] = (int)($tot - $op);
        } elseif ($op === null) continue;
        $v += $x['vertraging'] ?? 0; unset($x['eind'], $x['koers']); $uit[] = ['op' => (int)$op] + $x;
    }
    usort($uit, fn($a, $b) => $a['op'] <=> $b['op']);
    // borden met een snelheid staan elke 500 meter: alleen als er iets verandert
    $ls = null; $lw = -9999; $uit = array_values(array_filter($uit, function ($x) use (&$ls, &$lw) { if ($x['soort'] === 'werk') { $w = $x['op'] - $lw > 4000; $lw = $x['op']; return $w; } if ($x['soort'] !== 'snelheid') return true; $zelfde = $ls && $ls['limiet'] === $x['limiet'] && $x['op'] - $ls['op'] < 1500; $ls = $x; return !$zelfde; }));
    return ['verkeer' => array_slice($uit, 0, 150), 'vertraging' => $v];
}
function lvVerkeerVoor(array $landen, array $wegen): array {
    $l = []; $in = []; if (!lvAan('verkeer')) return [$l, $in];
    if (in_array('NL', $landen, true) && ($n = lvVerkeerNl())) { $l = $n; $in[] = 'NL'; }
    $de = array_values(array_unique(array_filter(array_map(fn($w) => str_replace(' ', '', (string)$w), $wegen), fn($w) => preg_match('/^A\d{1,3}$/', $w))));
    if (in_array('DE', $landen, true) && $de) { $l = array_merge($l, lvVerkeerDe($de)); $in[] = 'DE'; }
    return [$l, $in];
}
function lvNaviVerkeer(array $b): array {
    if (lvV2($b)) return lvNaviVerkeer2($b);
    $p = lvLijnInvoer($b); $lijn = fn($x) => array_values(array_filter(is_array($x) ? $x : [], 'is_string'));
    [$l, $in] = lvVerkeerVoor($lijn($b['landen'] ?? []), array_slice($lijn($b['wegen'] ?? []), 0, 40));
    return lvOpRoute(new LvSpoor($p), $l) + ['verkeerIn' => $in];
}

// ------------------------------------------------------------------ route

function lvNaviPunt(mixed $p): array {
    if (!is_array($p) || count($p) !== 2 || !is_numeric($p[0] ?? null) || !is_numeric($p[1] ?? null) || abs((float)$p[0]) > 85 || abs((float)$p[1]) > 180) throw new HttpError(400, 'Ongeldige plek');
    return [round((float)$p[0], 5), round((float)$p[1], 5)];
}
const LV_PIJL = ['straight' => 'recht', 'slight right' => 'licht_rechts', 'right' => 'rechts', 'sharp right' => 'scherp_rechts', 'slight left' => 'licht_links', 'left' => 'links', 'sharp left' => 'scherp_links', 'uturn' => 'keer'];
const LV_TELWOORD = [1 => 'eerste', 'tweede', 'derde', 'vierde', 'vijfde', 'zesde', 'zevende', 'achtste'];

/** Eén afslag in gewoon Nederlands: kop voor het scherm, zin voor de stem. */
function lvAfslag(array $st): array {
    $m = $st['maneuver']; $t = (string)$m['type']; $k = LV_PIJL[$m['modifier'] ?? ''] ?? 'recht';
    $rechts = str_contains($k, 'rechts'); $links = str_contains($k, 'links'); $kant = $rechts ? 'rechts' : ($links ? 'links' : '');
    $weg = preg_replace('/^A (\d)/', 'A$1', trim(explode(';', (string)($st['ref'] ?? ''))[0])); $naam = trim(explode(';', (string)($st['name'] ?? ''))[0]);
    if ($naam === '' || $naam === ($st['ref'] ?? '')) $naam = $weg;
    // "A28: Zwolle, Amersfoort, Utrecht" of "Messe / Deutz": hooguit twee plaatsen, dat lees je in één blik
    $d = (string)($st['destinations'] ?? ''); $r = []; if ($d !== '') { [$a, $b] = str_contains($d, ': ') ? explode(': ', $d, 2) : ['', $d]; $r = array_slice(array_values(array_filter(array_map('trim', explode(',', $b)))), 0, 2); $bord = preg_replace('/^A (\d)/', 'A$1', trim(explode(',', $a)[0])); }
    $afrit = trim((string)($st['exits'] ?? '')); $soort = 'afslaan';
    if ($t === 'arrive') { $soort = 'aankomst'; $kop = 'Je bent er'; }
    elseif ($t === 'depart') { $soort = 'vertrek'; $kop = 'Vertrek'; }
    elseif (str_starts_with($t, 'roundabout') || str_starts_with($t, 'rotary')) { $soort = 'rotonde'; $n = (int)($m['exit'] ?? 0); $kop = isset(LV_TELWOORD[$n]) ? 'Neem de ' . LV_TELWOORD[$n] . ' afslag' : 'Neem de rotonde'; }
    elseif ($t === 'off ramp') { $soort = 'afrit'; $kop = $afrit !== '' ? 'Neem afslag ' . $afrit : 'Neem de afslag' . ($kant ? ' ' . $kant : ''); }
    elseif ($t === 'on ramp') { $soort = 'oprit'; $kop = 'Neem de oprit' . ($kant ? ' ' . $kant : ''); }
    elseif ($t === 'merge') { $soort = 'invoegen'; $kop = 'Voeg in'; }
    elseif ($t === 'fork' || (($t === 'continue' || $t === 'new name') && str_starts_with($k, 'licht'))) { $soort = 'aanhouden'; $kop = $kant ? "Houd $kant aan" : 'Rijd rechtdoor'; }
    elseif ($k === 'keer') { $soort = 'keren'; $kop = 'Keer om'; }
    elseif (!$kant) $kop = 'Ga rechtdoor';
    elseif (str_starts_with($k, 'scherp')) $kop = "Sla scherp {$kant}af";
    elseif (str_starts_with($k, 'licht')) $kop = "Sla flauw {$kant}af";
    else $kop = "Sla {$kant}af";
    $sub = $soort === 'aankomst' ? '' : ($r ? implode(', ', $r) : $naam);
    $zin = $kop . ($soort === 'aankomst' ? '' : ($r ? ', richting ' . implode(' en ', $r) : ($naam !== '' && $soort !== 'vertrek' ? ', de ' . $naam : '')));
    if ($soort === 'afslaan' && !$r && $naam !== '') $zin = $kop . ' naar ' . $naam;
    if ($soort === 'rotonde') $zin = 'Op de rotonde: ' . lcfirst($kop) . ($r ? ', richting ' . $r[0] : '');
    return ['soort' => $soort, 'pijl' => $k, 'kop' => $kop, 'sub' => $sub, 'zin' => $zin, 'weg' => $weg] + (!empty($bord) ? ['bord' => $bord] : []) + ($afrit !== '' ? ['afrit' => $afrit] : []) + ($soort === 'rotonde' ? ['rotonde' => (int)($m['exit'] ?? 0)] : []);
}
function lvStrokenUit(array $lanes): array {
    return array_map(fn($l) => ['p' => array_values(array_unique(array_map(fn($x) => LV_PIJL[$x] ?? 'recht', $l['indications'] ?: ['straight']))), 'g' => !empty($l['valid'])] + (isset($l['valid_indication'], LV_PIJL[$l['valid_indication']]) ? ['k' => LV_PIJL[$l['valid_indication']]] : []), $lanes);
}
/** Maakt van een Valhalla-route (OSRM-vorm) het antwoord voor de apps. $via (alleen v2): de tussenstops, voor hun naam en soort. */
function lvNaviLees(array $r, ?array $via = null): array {
    $been = lvBenen($r['legs']); $p = lvLijnUit((string)$r['geometry'], 1e6); $stap = []; $wegen = []; $laatste = null;
    foreach ($been['steps'] as $st) {
        $t = (string)$st['maneuver']['type']; $mod = $st['maneuver']['modifier'] ?? ''; $kr = $st['intersections'] ?? [];
        foreach (explode(';', (string)($st['ref'] ?? '')) as $w) if (($w = trim($w)) !== '') $wegen[$w] = true;
        if ($t === 'depart' && $stap) { $v = &$stap[count($stap) - 1]; $v['m'] += $st['distance']; $v['s'] += $st['duration']; unset($v); continue; }   // verder na een laadstop
        $rust = in_array($t, ['new name', 'continue', 'notification'], true) && in_array($mod, ['straight', ''], true);
        if ($stap && ($rust || str_starts_with($t, 'exit '))) {                // geen handeling voor de bestuurder: hoort bij de vorige stap
            $v = &$stap[count($stap) - 1]; $v['m'] += $st['distance']; $v['s'] += $st['duration'];
            if (str_starts_with($t, 'exit ') && $v['sub'] === '') $v['sub'] = (string)($st['name'] ?? '');
            unset($v); if ($kr) $laatste = end($kr); continue;
        }
        $a = lvAfslag($st) + ['i' => (int)($kr[0]['geometry_index'] ?? 0), 'm' => $st['distance'], 's' => $st['duration']];
        $stop = !empty($st['tussen']) && $via !== null ? $via[$st['tussen'] - 1] ?? null : null;
        if ($stop) $a = ($stop['soort'] === 'stop' ? ['soort' => 'stop', 'kop' => 'Tussenstop', 'zin' => 'Je bent bij je tussenstop'] : ['soort' => 'laadstop', 'kop' => 'Laadstop', 'zin' => 'Je bent bij de laadstop']) + ($stop['naam'] !== '' ? ['sub' => $stop['naam']] : []) + $a;
        elseif (!empty($st['tussen'])) $a = ['soort' => 'laadstop', 'kop' => 'Laadstop', 'zin' => 'Je bent bij de laadstop'] + $a;
        $lanes = $kr[0]['lanes'] ?? null;
        if (!$lanes && !empty($laatste['lanes']) && lvAfstand($laatste['location'][1], $laatste['location'][0], $st['maneuver']['location'][1], $st['maneuver']['location'][0]) < 700) $lanes = $laatste['lanes'];
        if ($lanes && count($lanes) > 1 && count($lanes) < 9 && !in_array($a['soort'], ['vertrek', 'aankomst', 'laadstop', 'stop', 'rotonde'], true)) { $x = lvStrokenUit($lanes); if (array_filter($x, fn($l) => $l['g'])) $a['stroken'] = $x; }
        $stap[] = $a; if ($kr) $laatste = end($kr);
    }
    foreach ($stap as &$x) { $x['m'] = (int)round($x['m']); $x['s'] = (int)round($x['s']); } unset($x);
    // overdag (6 tot 19 uur) is het op Nederlandse snelwegen hooguit 100, ook waar 's avonds 130 mag
    $land = []; foreach ($been['steps'] as $st) foreach ($st['intersections'] ?? [] as $k) if (isset($k['geometry_index'], $k['admin_index'])) $land[(int)$k['geometry_index']] = $been['admins'][$k['admin_index']]['iso_3166_1'] ?? '';
    $uur = (int)(new DateTimeImmutable('@' . lvNow()))->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('G'); $dag = $uur >= 6 && $uur < 19; $hier = '';
    $lim = []; $vorig = null;
    foreach ($been['annotation']['maxspeed'] ?? [] as $i => $x) { $hier = $land[$i] ?? $hier; $v = !empty($x['none']) ? 999 : (int)round(($x['speed'] ?? 0) * (($x['unit'] ?? '') === 'mph' ? 1.609 : 1)); if ($v !== $vorig) { $lim[] = [$i, $v]; $vorig = $v; } }
    return ['m' => (int)round($r['distance']), 's' => (int)round($r['duration']), 'lijn' => lvLijnIn($p), 'stappen' => $stap, 'limiet' => $lim, 'wegen' => array_map('strval', array_keys($wegen)), 'landen' => array_values(array_unique(array_filter(array_map(fn($x) => (string)($x['iso_3166_1'] ?? ''), $been['admins'] ?? [])))),
        'via' => (string)($been['summary'] ?? ''), '_p' => $p] + ($via === null ? [] : lvNaviSoorten($been['steps'], $p));
}
/** Tol, veer en snelweg zoals ze echt in de route zitten (het kaartje voor de boot is geen tol, ook niet op de haven en op Texel); '_snel' = de stukken snelweg in meters. */
function lvNaviSoorten(array $steps, array $p): array {
    $punt = []; foreach ($steps as $st) foreach ($st['intersections'] ?? [] as $k) if (isset($k['geometry_index'])) $punt[(int)$k['geometry_index']] = $k['classes'] ?? [];
    ksort($punt); $af = [0.0]; for ($i = 1, $n = count($p); $i < $n; $i++) $af[$i] = $af[$i - 1] + lvAfstand(...$p[$i - 1], ...$p[$i]);
    $snel = []; $tol = $veer = false; $ks = array_keys($punt); $boot = array_map(fn($i) => $p[$i] ?? $p[0], array_keys(array_filter($punt, fn($c) => in_array('ferry', $c, true))));
    foreach ($ks as $j => $i) {
        $c = $punt[$i]; $tol = $tol || in_array('toll', $c, true) && !array_filter($boot, fn($q) => lvAfstand(...$q, ...($p[$i] ?? $p[0])) < 12000); $veer = $veer || in_array('ferry', $c, true); if (!in_array('motorway', $c, true)) continue;
        $a = $af[$i] ?? 0; $b = $af[$ks[$j + 1] ?? $n - 1] ?? end($af); if ($snel && $a - $snel[count($snel) - 1][1] < 1) $snel[count($snel) - 1][1] = $b; else $snel[] = [$a, $b];
    }
    return ['tol' => $tol, 'veer' => $veer, 'snelweg' => (bool)$snel, '_snel' => $snel];
}
/** Plakt de stukken tussen laadstops aan elkaar; nummers van punten en landen tellen per stuk. */
function lvBenen(array $l): array {
    if (count($l) === 1) return $l[0];
    $uit = ['steps' => [], 'annotation' => ['maxspeed' => []], 'admins' => [], 'summary' => '']; $n = count($l);
    foreach ($l as $k => $b) {
        $pi = count($uit['annotation']['maxspeed']); $ai = count($uit['admins']);
        foreach ($b['steps'] as $st) {
            foreach ($st['intersections'] ?? [] as $i => $x) { $st['intersections'][$i]['geometry_index'] = $pi + (int)($x['geometry_index'] ?? 0); if (isset($x['admin_index'])) $st['intersections'][$i]['admin_index'] = $ai + $x['admin_index']; }
            if ($k < $n - 1 && $st['maneuver']['type'] === 'arrive') $st['tussen'] = $k + 1;
            $uit['steps'][] = $st;
        }
        array_push($uit['annotation']['maxspeed'], ...($b['annotation']['maxspeed'] ?? [])); array_push($uit['admins'], ...($b['admins'] ?? []));
    }
    usort($l, fn($a, $b) => $b['distance'] <=> $a['distance']); $uit['summary'] = $l[0]['summary'] ?? '';
    return $uit;
}
/** De app wacht hooguit 40 seconden: na een trage fout proberen we het daarom niet nog eens. */
function lvValhalla(array $vraag, ?int &$status = null, int $sec = 20): array {
    $dag = 'routes_navi:' . lvDay(); if ((int)kvGet($dag) >= LV_NAVI_DAG) throw new HttpError(503, 'De navigatie is vandaag te druk. Probeer het later opnieuw.');
    $url = setting('VALHALLA_URL') ?: LV_VALHALLA; if (setting('VALHALLA_KEY') !== '') $url .= (str_contains($url, '?') ? '&' : '?') . 'api_key=' . rawurlencode(setting('VALHALLA_KEY'));
    // 400 is een antwoord: tussen deze punten is geen route. De server zelf doet het dan gewoon
    $doe = function () use ($url, $vraag, $sec, $dag): array { lvKvTel($dag); $t = microtime(true); $r = lvHttp('POST', $url, ['content-type: application/json', LV_UA], lvJson($vraag), $sec); lvMeetHttp('routes', $r, $t, $r['status'] === 400 || $r['status'] === 200 && str_starts_with(ltrim($r['body']), '{')); return $r; }; $t = microtime(true);
    $r = $doe(); if (($r['status'] === 0 || $r['status'] === 429 || $r['status'] >= 500) && microtime(true) - $t < 5) { usleep(1_100_000); $r = $doe(); }
    $GLOBALS['LV_ROUTE_STATUS'] = $status = $r['status']; $j = $r['status'] === 200 ? json_decode($r['body'], true) : null;
    return ($j['code'] ?? '') === 'Ok' ? array_slice($j['routes'], 0, 3) : [];
}
function lvNavi(array $b): array {
    if (lvV2($b)) return lvNavi2($b);
    $t = microtime(true); [$a, $c] = lvNaviPunt($b['van'] ?? null); [$d, $e] = lvNaviPunt($b['naar'] ?? null);
    $van = ['lat' => $a, 'lon' => $c]; if (is_numeric($b['koers'] ?? null)) $van += ['heading' => ((int)$b['koers'] % 360 + 360) % 360, 'heading_tolerance' => 50];
    $tus = array_map(function ($p) { [$x, $y] = lvNaviPunt($p); return ['lat' => $x, 'lon' => $y, 'type' => 'break', 'radius' => 60]; }, array_slice(array_values((array)($b['via'] ?? [])), 0, 10));
    $v = ['locations' => [$van, ...$tus, ['lat' => $d, 'lon' => $e]], 'costing' => 'auto', 'units' => 'kilometers', 'language' => 'nl-NL', 'format' => 'osrm', 'turn_lanes' => true, 'banner_instructions' => false, 'voice_instructions' => false,
        'filters' => ['attributes' => ['shape_attributes.speed_limit'], 'action' => 'include']];
    $ruw = lvValhalla($v + ($tus ? [] : ['alternates' => 2])); if (!$ruw) throw new HttpError(502, 'Geen route gevonden');
    $l = array_map('lvNaviLees', $ruw); $landen = array_values(array_unique(array_merge(...array_column($l, 'landen')))); $wegen = array_values(array_unique(array_merge(...array_column($l, 'wegen'))));
    [$vk, $in] = lvVerkeerVoor($landen, $wegen);
    $met = function (array $r) use ($vk): array { $s = new LvSpoor($r['_p']); $o = lvOpRoute($s, $vk); $r['_s'] = $s; $r += $o; $r['_t'] = $r['s'] + $r['vertraging'] + (array_filter($o['verkeer'], fn($x) => $x['soort'] === 'dicht') ? 3600 : 0); return $r; };
    $beter = fn($x, $y) => $x['_t'] <=> $y['_t'];
    $l = array_map($met, $l); usort($l, $beter);
    // staat ook de beste route vast? Dan nog één keer vragen, om de files en afsluitingen heen
    if ($l[0]['_t'] - $l[0]['s'] >= 240 && microtime(true) - $t < 10) {
        $om = [];
        foreach ($l[0]['verkeer'] as $x) if ($x['soort'] === 'dicht' || ($x['vertraging'] ?? 0) >= 120) {
            [$y, $z] = lvPlekOp($l[0], $x['op'] + ($x['lengte'] ?? 0) / 2); $om[] = [[$z - .0012, $y - .0007], [$z + .0012, $y - .0007], [$z + .0012, $y + .0007], [$z - .0012, $y + .0007], [$z - .0012, $y - .0007]]; if (count($om) >= 8) break;
        }
        foreach (lvValhalla($v + ['exclude_polygons' => $om], $st, 10) as $r) { $n = $met(lvNaviLees($r)); if ($n['_t'] < $l[0]['_t'] - 60) $l[] = $n; }
        usort($l, $beter);
    }
    return ['routes' => array_map(fn($r) => array_filter($r, fn($k) => $k[0] !== '_', ARRAY_FILTER_USE_KEY), array_slice($l, 0, 3)), 'verkeerIn' => $in];
}
function lvPlekOp(array $r, float $m): array {
    $af = $r['_s']->af; $lo = 0; $hi = count($af) - 1; while ($lo < $hi) { $k = intdiv($lo + $hi, 2); if ($af[$k] < $m) $lo = $k + 1; else $hi = $k; }
    return $r['_p'][$lo];
}

// ------------------------------------------------------------------ laadstops

/** Snelladers binnen 3 km van de route. Nederland met de stand van nu, andere landen uit openbare registers (tools/laders_eu.py): daar is 'vrij' -1, onbekend. */
function lvNaviLaders(array $b): array {
    $ruw = lvLijnInvoer($b);
    $st = ($b['stekker'] ?? '') === 'chademo' ? 'chademo' : 'ccs'; $kw = max(50, min(350, (int)($b['kw'] ?? 50)));
    // vakken van ongeveer 3 km langs de route: zo vallen bijna alle laders meteen af
    $vak = []; $cel = fn(float $a, float $o) => (int)floor($a * 36) * 100_000 + (int)floor($o * 22);
    foreach ($ruw as $i => [$a, $o]) { if (!$i) continue; [$x, $y] = $ruw[$i - 1]; $n = max(1, (int)ceil(lvAfstand($x, $y, $a, $o) / 1500)); for ($k = 0; $k <= $n; $k++) $vak[$cel($x + ($a - $x) * $k / $n, $y + ($o - $y) * $k / $n)] = true; }
    $dicht = function (float $a, float $o) use ($vak, $cel): bool { $c = $cel($a, $o); foreach ([-100_000, 0, 100_000] as $y) foreach ([-1, 0, 1] as $x) if (isset($vak[$c + $y + $x])) return true; return false; };
    $uit = []; $landen = [];
    foreach ((json_decode((string)lvGidsMeta('snelladers')['v'], true) ?: [])['palen'] ?? [] as $r) if (($r[6][$st] ?? 0) >= $kw && $dicht($r[3], $r[4])) { $uit[] = $r; $landen['NL'] = true; }
    if ($st === 'ccs') foreach (lvLadersEu() as $r) if ($r[5] >= $kw && $dicht($r[3], $r[4])) { $uit[] = [$r[0], $r[1], $r[2], $r[3], $r[4], $r[5], ['ccs' => $r[5]], $r[6], -1]; $landen[$r[7]] = true; }
    // op een lange rit zijn het er duizenden: per stuk van 10 km de beste twaalf
    if (count($uit) > 400) { $per = []; foreach ($uit as $r) $per[(int)floor($r[3] * 11) . ':' . (int)floor($r[4] * 7)][] = $r; $uit = []; foreach ($per as $g) { usort($g, fn($a, $b) => min($b[7], 8) * min($b[5], 300) <=> min($a[7], 8) * min($a[5], 300)); array_push($uit, ...array_slice($g, 0, 12)); } }
    return ['palen' => array_slice($uit, 0, 3000), 'landen' => array_keys($landen)];
}
function lvLadersEu(): array { $f = __DIR__ . '/laders_eu.json.gz'; return is_file($f) ? (json_decode((string)gzdecode((string)file_get_contents($f)), true) ?: [])['palen'] ?? [] : []; }
require_once __DIR__ . '/weg.php';
