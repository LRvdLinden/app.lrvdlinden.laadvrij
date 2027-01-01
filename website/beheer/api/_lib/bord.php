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
 * Tekstborden boven en langs de weg (DRIP's) uit de open data van NDW: dynamische_route_informatie_paneel.xml.gz.
 *
 * De meeste borden komen als plaatje. Dat zijn losse pixels in een vast lettertype, dus we lezen ze precies: elk teken is een bitmap die in
 * bord_tekens.json staat. Kennen we een teken niet, dan zeggen we dat ('klopt' = false) en leest de app niets voor: het plaatje is dan genoeg.
 *
 * Een bord is  let op   (weg dicht, omleiding, werk of een verbod),
 *              tijd     (reistijden) of
 *              info     (al het andere, zoals drukte bij een evenement).
 * Leeg, een nieuwjaarswens of een kaartje van de ring geven we niet door: daar heb je onderweg niets aan.
 *
 * Apps krijgen borden alleen als ze "borden": true meesturen (Laadvrij vanaf build 11, Routevrij vanaf build 3).
 */
const LV_BORD_LETOP = '/\b(dicht|afgesloten|gesloten|omleiding|omgeleid|volg|werk|werkzaamheden|wegwerkzaamheden|ongeval|ongeluk|file|files|stremming|gestremd|versperd|versperring|spookrijder|gladheid|glad|mist|storm|windstoten|rijstrook|rijstroken|tunnel|verboden|let op|pas op|blokkade|brand|rook)\b/iu';
const LV_BORD_GROET = '/\b(wenst|wensen|nieuwjaar|kerst|feestdagen|gelukkig|fijne|prettige)\b/iu';
const LV_BORD_TEKEN = ['K' => 'knp', '<' => '', '>' => 'afrit ', 'O' => '↑', 'L' => '↖', 'R' => '↗', 'W' => '←', 'E' => '→', 'M' => '', 'D' => '', 'V' => '', 'T' => 'vrachtwagens', 'B' => 'bussen', 'U' => ''];

/** PNG van NDW naar pixels: 0 zwart, 1 licht, 2 rood. Zonder GD, want die zit niet op elke server. @return ?array{int,int,string} */
function lvBordPixels(string $png): ?array {
    if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) return null;
    $i = 8; $dat = $pal = ''; $w = $h = $d = $t = 0; $n = strlen($png);
    while ($i + 8 <= $n) {
        $l = unpack('N', $png, $i)[1]; $s = substr($png, $i + 4, 4); $b = substr($png, $i + 8, $l); $i += 12 + $l;
        if ($s === 'IHDR') { ['w' => $w, 'h' => $h, 'd' => $d, 't' => $t, 'l' => $vl] = unpack('Nw/Nh/Cd/Ct/Cc/Cf/Cl', $b); if ($vl || $w > 1024 || $h > 512 || !isset([0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$t]) || $d > 8 || $d < 8 && !in_array($t, [0, 3], true)) return null; }
        elseif ($s === 'PLTE') $pal = $b; elseif ($s === 'IDAT') $dat .= $b; elseif ($s === 'IEND') break;
    }
    $ruw = @gzuncompress($dat, 4_000_000); if (!$w || !$h || $ruw === false) return null;
    $kan = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$t]; $per = max(1, intdiv($kan * $d, 8)); $br = intdiv($w * $kan * $d + 7, 8); if (strlen($ruw) < ($br + 1) * $h) return null;
    $v = array_fill(0, $br, 0); $uit = '';
    for ($y = 0; $y < $h; $y++) {
        $f = ord($ruw[$y * ($br + 1)]); $r = array_values(unpack('C*', substr($ruw, $y * ($br + 1) + 1, $br)));
        if ($f) for ($x = 0; $x < $br; $x++) {
            $a = $x >= $per ? $r[$x - $per] : 0; $b = $v[$x]; $c = $x >= $per ? $v[$x - $per] : 0;
            if ($f === 1) $p = $a; elseif ($f === 2) $p = $b; elseif ($f === 3) $p = ($a + $b) >> 1; else { $q = $a + $b - $c; $pa = abs($q - $a); $pb = abs($q - $b); $pc = abs($q - $c); $p = $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c); }
            $r[$x] = ($r[$x] + $p) & 255;
        }
        $v = $r;
        for ($x = 0; $x < $w; $x++) {
            if ($t === 3 || $t === 0) { $k = $d === 8 ? $r[$x] : ($r[intdiv($x * $d, 8)] >> (8 - $d - $x * $d % 8)) & ((1 << $d) - 1); if ($t === 3) { $ro = ord($pal[$k * 3] ?? "\0"); $gr = ord($pal[$k * 3 + 1] ?? "\0"); $bl = ord($pal[$k * 3 + 2] ?? "\0"); } else $ro = $gr = $bl = $k * intdiv(255, (1 << $d) - 1); }
            elseif ($t === 4) $ro = $gr = $bl = $r[$x * 2]; else { $ro = $r[$x * $kan]; $gr = $r[$x * $kan + 1]; $bl = $r[$x * $kan + 2]; }
            $uit .= max($ro, $gr, $bl) < 90 ? '0' : ($ro > 150 && $gr < 90 && $bl < 90 ? '2' : '1');
        }
    }
    return [$w, $h, $uit];
}

/** Losse vlekken: pixels die elkaar raken, ook schuin. @return array<array{x0:int,x1:int,y0:int,y1:int,p:array<int,true>}> */
function lvBordVlekken(int $w, int $h, string $px): array {
    $uit = []; $zien = [];
    for ($s = 0, $n = $w * $h; $s < $n; $s++) {
        $s += strspn($px, '0', $s); if ($s >= $n) break; if (isset($zien[$s])) continue;
        $st = [$s]; $zien[$s] = true; $p = []; $x0 = $y0 = PHP_INT_MAX; $x1 = $y1 = 0;
        while ($st) {
            $q = array_pop($st); $p[$q] = true; $x = $q % $w; $y = intdiv($q, $w); $x0 = min($x0, $x); $x1 = max($x1, $x); $y0 = min($y0, $y); $y1 = max($y1, $y);
            for ($dy = -1; $dy < 2; $dy++) for ($dx = -1; $dx < 2; $dx++) { $a = $x + $dx; $b = $y + $dy; if ($a < 0 || $b < 0 || $a >= $w || $b >= $h) continue; $z = $b * $w + $a; if ($px[$z] !== '0' && !isset($zien[$z])) { $zien[$z] = true; $st[] = $z; } }
        }
        $uit[] = ['x0' => $x0, 'x1' => $x1, 'y0' => $y0, 'y1' => $y1, 'p' => $p];
    }
    return $uit;
}
function lvBordTeken(array $g, int $w): ?string {
    static $t = null; $t ??= json_decode((string)file_get_contents(__DIR__ . '/bord_tekens.json'), true) ?: [];
    $b = $g['x1'] - $g['x0'] + 1; $h = $g['y1'] - $g['y0'] + 1; $s = '1'; for ($y = $g['y0']; $y <= $g['y1']; $y++) for ($x = $g['x0']; $x <= $g['x1']; $x++) $s .= isset($g['p'][$y * $w + $x]) ? '1' : '0';
    $s = str_pad($s, (int)ceil(strlen($s) / 4) * 4, '0', STR_PAD_LEFT); $hex = ''; foreach (str_split($s, 4) as $q) $hex .= dechex((int)bindec($q));
    return $t[substr(md5("{$b}x{$h}:" . ltrim($hex, '0')), 0, 10)] ?? null;
}
/** Leest de regels van een bord. @return array{regels:array<string>,klopt:bool,verbod:bool,werk:bool,kaart:bool} */
function lvBordLees(int $w, int $h, string $px): array {
    $l = lvBordVlekken($w, $h, $px); $werk = false; $klopt = true; $kaart = 0;
    $verbod = false; $hoog = array_filter(array_map(fn($c) => $c['y1'] - $c['y0'] + 1, $l), fn($x) => $x >= 7); sort($hoog); $med = $hoog ? $hoog[intdiv(count($hoog), 2)] : 0; $klein = $weg = [];
    // lijstjes om wegnummers horen niet bij de tekst; een grote driehoek of een verbodsbord met alles wat erin staat ook niet
    foreach ($l as $i => $c) {
        $b = $c['x1'] - $c['x0'] + 1; $ho = $c['y1'] - $c['y0'] + 1; if ($b < 10 || $ho < 10) continue;
        $in = array_keys(array_filter($l, fn($d) => $d['x0'] >= $c['x0'] && $d['x1'] <= $c['x1'] && $d['y0'] >= $c['y0'] && $d['y1'] <= $c['y1'] && $d !== $c)); $groot = $med && $ho > 1.6 * $med;
        $isRood = $px[array_key_first($c['p'])] === '2';
        if ($isRood && $groot || $in && $med && $ho > 2.4 * $med && $b < 1.6 * $ho) {
            // een driehoek is bovenaan smal en onderaan breed, een rond bord is onderaan ook smal
            $br = 0; foreach ($c['p'] as $q => $_) if (intdiv($q, $w) >= $c['y1'] - 1) $br++;
            if ($isRood && $br < .6 * $b) $verbod = true; else $werk = true;
            $weg[$i] = true; foreach ($in as $j) $weg[$j] = true;
        } elseif ($in && count($c['p']) < 5.2 * ($b + $ho)) $weg[$i] = true;
    }
    foreach ($l as $i => $c) { if (isset($weg[$i])) continue; if ($med && $c['y1'] - $c['y0'] + 1 > 1.75 * $med) { $t = lvBordTeken($c, $w); if ($t === '~D') $werk = true; elseif ($t === '~U') $klopt = false; elseif ($t === '~M' || $t === null) $kaart++; } else $klein[] = $c; }
    usort($klein, fn($a, $b) => ($b['y1'] - $b['y0']) <=> ($a['y1'] - $a['y0'])); $r = [];
    foreach ($klein as $c) { $m = ($c['y0'] + $c['y1']) / 2; foreach ($r as &$x) if ($m >= $x['y0'] - 2 && $m <= $x['y1'] + 2) { $x['c'][] = $c; continue 2; } unset($x); $r[] = ['y0' => $c['y0'], 'y1' => $c['y1'], 'c' => [$c]]; }
    unset($x); usort($r, fn($a, $b) => $a['y0'] <=> $b['y0']); $uit = [];
    foreach ($r as $x) {
        $c = $x['c']; usort($c, fn($a, $b) => $a['x0'] <=> $b['x0'] ?: $a['y0'] <=> $b['y0']); $g = [];
        foreach ($c as $d) {
            $v = $g ? $g[count($g) - 1] : null; $over = $v ? min($d['x1'], $v['x1']) - $d['x0'] + 1 : 0;
            $raakt = $v && ($d['y0'] <= $v['y1'] && $d['y1'] >= $v['y0'] || min($d['y1'] - $d['y0'], $v['y1'] - $v['y0']) <= 5 && max($d['y0'], $v['y0']) - min($d['y1'], $v['y1']) <= 6);
            if ($raakt && $d['x0'] <= $v['x1'] && $over >= .5 * min($d['x1'] - $d['x0'] + 1, $v['x1'] - $v['x0'] + 1)) $g[count($g) - 1] = ['x0' => $v['x0'], 'x1' => max($v['x1'], $d['x1']), 'y0' => min($v['y0'], $d['y0']), 'y1' => max($v['y1'], $d['y1']), 'p' => $v['p'] + $d['p']];
            else $g[] = $d;
        }
        $ts = array_map(fn($d) => lvBordTeken($d, $w), $g); $ho = []; foreach ($g as $i => $d) if ($ts[$i] !== null && $ts[$i][0] !== '~' && $d['y1'] - $d['y0'] > 4) $ho[] = $d['y1'] - $d['y0'] + 1; sort($ho); $ho = $ho ? end($ho) : 12;
        $s = ''; $v = null;
        foreach ($g as $i => $d) {
            if ($v !== null && $d['x0'] - $v - 1 > max(3, .36 * $ho)) $s .= ' ';
            $t = $ts[$i]; $v = $d['x1']; if ($t === null) { $klopt = false; $s .= '?'; continue; }
            if ($t[0] === '~') { $werk = $werk || $t === '~D'; if ($t === '~M') $kaart++; $s .= ' ' . LV_BORD_TEKEN[$t[1]] . ($t === '~>' || $t === '~<' ? '' : ' '); } else $s .= $t;
        }
        if (($s = lvBordNet($s)) !== '') $uit[] = $s;
    }
    return ['regels' => $uit, 'klopt' => $klopt && (bool)$uit, 'verbod' => $verbod, 'werk' => $werk, 'kaart' => $kaart > 4];
}
/** In het kleine lettertype zien i en 1, en W en w, er hetzelfde uit: de buren zeggen welke het is. */
function lvBordNet(string $s): string {
    $s = (string)preg_replace(['/(?<=\p{L})1(?=\p{Ll})/u', '/\brl\b/u', '/(?<=^|\s)\.(?=\s|$)/u'], ['i', 'ri', ''], $s);
    $s = (string)preg_replace_callback('/(?<=\p{Ll})[WCVXZSKOUPMJ]/u', fn($m) => mb_strtolower($m[0]), $s);
    $s = (string)preg_replace('/^[.\x27\- ]+(?=\p{L})/u', '', $s); $s = (string)preg_replace('/(\d)min\b/u', '$1 min', $s); $s = (string)preg_replace('/(?<=min)(?=[↑↖↗←→])/u', ' ', $s);
    $s = trim((string)preg_replace('/\s+/u', ' ', $s)); return preg_match('/[\p{L}\d]/u', $s) ? $s : '';
}

/** Van regels naar wat de app ermee doet: soort, een zin in gewoon Nederlands en de reistijden. Null = niet doorgeven. */
function lvBordDuid(array $r, bool $klopt, bool $verbod, bool $werk, bool $kaart): ?array {
    $r = array_values(array_filter(array_map('trim', $r), fn($x) => $x !== '' && $x !== '.')); $al = implode(' ', $r); $min = preg_match('/\d ?min\b|geen info/u', $al) === 1;
    if (!$r || $kaart || mb_strlen((string)preg_replace('/[^\p{L}\d]/u', '', $al)) < 3 || preg_match(LV_BORD_GROET, $al)) return null;
    $let = !$verbod && ($werk || preg_match(LV_BORD_LETOP, $al) === 1 && !$min); if ($verbod) $klopt = false;   // alleen voor vrachtwagens en bussen
    $t = $let ? null : lvBordTijden($r);
    if (preg_match('/vaarweg/iu', $al)) return null;                                  // borden voor schippers
    return ['bord' => $let ? 'letop' : ($min ? 'tijd' : 'info'), 'regels' => $r, 'klopt' => $klopt] + ($klopt && !$min ? ['zin' => lvBordZin($r, $werk)] : []) + ($t && $klopt ? ['tijden' => $t] : []);
}
/** 'N3 dicht' / 'ri Dordrecht' / 'Dordrecht' / '↑ volg Breda' wordt 'N3 dicht richting Dordrecht. Dordrecht: volg Breda'. */
function lvBordZin(array $r, bool $werk = false): string {
    $s = ''; $kop = null;
    foreach ($r as $x) {
        $x = trim((string)preg_replace(['/[↑↖↗←→]/u', '/\bknp\b/u', '/\bri\b\.?/u', '/\s+/u'], [' ', 'knooppunt', 'richting', ' '], $x)); if ($x === '') continue;
        if ($s === '') $s = $x;
        elseif (preg_match('/(^|[\s.])' . preg_quote($x, '/') . '$/u', $s)) $kop = $x;                     // 'ri R\'dam-Centrum' en daaronder nog eens 'R\'dam-Centrum'
        elseif (str_ends_with($s, ' richting')) $s .= ' ' . $x;
        elseif (preg_match('/^(richting|dicht|afgesloten|gesloten|en|tot|van|t\/m|volg|via|bij|na)\b/iu', $x)) $s .= ($kop !== null && preg_match('/^(volg|via)\b/iu', $x) ? ': ' : ' ') . $x;
        else { $s .= (str_ends_with($s, '/') || str_ends_with($s, '-') ? '' : (preg_match('/\b(omleiding|werkzaamheden)$/iu', $s) ? ' ' : '. ')) . $x; $kop = $x; }
    }
    $s = (string)preg_replace('/\b([ANs]\d{1,3}) (?=[ANs]\d{1,3}\b)/u', '$1 en ', trim($s)); if ($werk && !preg_match('/werk|dicht|afgesloten|gesloten|omleiding/iu', $s)) $s = 'Werk: ' . $s;
    return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}
/** Regels met een tijd. 'A2 10 min' onder 'knp Batadorp' geeft [weg A2, naar knp Batadorp, 10]; 'Almere' met '7 min' eronder geeft [weg '', naar Almere, 7]. */
function lvBordTijden(array $r): ?array {
    $uit = []; $kop = ''; $wacht = false;
    foreach ($r as $x) {
        $x = trim((string)preg_replace(['/[↑↖↗←→]/u', '/\s+/u'], [' ', ' '], $x));
        if (preg_match('/^(?:(.*?) )?(?:(\d{1,3}) ?min|geen info)(?: ?\+ ?\d.*)?$/u', $x, $m)) {
            $v = trim($m[1] ?? ''); $min = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : null; $weg = preg_match('/^(?:via )?([ANs]\d{1,3}[a-z]?|afrit \d+[a-z]?|RING[- ]?\S*)$/u', $v, $w) ? $w[1] : '';
            $uit[] = ['weg' => $weg, 'naar' => $weg !== '' || $v === '' ? $kop : $v] + ($min !== null ? ['min' => $min] : []); $wacht = true;
        } else { $kop = $wacht || $kop === '' ? $x : trim($kop . (str_starts_with($x, '-') ? '' : ' ') . $x); $wacht = false; }
    }
    foreach ($uit as &$x) $x['naar'] = (string)preg_replace('/^knp /u', 'knooppunt ', $x['naar']); unset($x);
    return $uit && count($uit) < 5 && count(array_filter($uit, fn($x) => $x['weg'] !== '' || $x['naar'] !== '')) === count($uit) ? $uit : null;
}

/** Het hele bestand van NDW. $oud = vorige uitkomst: een plaatje dat we al kennen lezen we niet opnieuw. */
function lvLeesBorden(string $xml, array $oud, int $nu, int $max = 400): array {
    $plek = $uit = $lees = []; $ken = $oud['lees'] ?? []; $n = 0;
    if (preg_match_all('#<(?:\w+:)?vmsController [^>]*?id="([^"]+)"[^>]*>(.*?)</(?:\w+:)?vmsController>#s', $xml, $m, PREG_SET_ORDER)) foreach ($m as [, $id, $r]) {
        $la = (float)lvTag($r, 'latitude'); $lo = (float)lvTag($r, 'longitude'); $k = lvTag($r, 'bearing'); if ($la > 50 && $la < 54 && $lo > 3 && $lo < 8) $plek[$id] = [round($la, 5), round($lo, 5), is_numeric($k) ? (int)$k % 360 : null];
    }
    foreach (preg_split('#(?=<(?:\w+:)?vmsControllerStatus>)#', $xml) ?: [] as $r) {
        if (!preg_match('#vmsControllerReference [^>]*id="([^"]+)"#', $r, $m) || !isset($plek[$m[1]]) || lvTag($r, 'workingStatus') !== 'working') continue;
        $id = $m[1]; $png = preg_match('#<(?:\w+:)?imageData>([A-Za-z0-9+/=\s]+)<#', $r, $x) ? (string)preg_replace('/\s/', '', $x[1]) : '';
        if ($png !== '') {
            $h = substr(md5($png), 0, 12);
            if (array_key_exists($h, $ken)) $lees[$h] = $ken[$h];
            elseif (!array_key_exists($h, $lees)) { if (++$n > $max) continue; $b = strlen($png) < 60000 ? lvBordPixels((string)base64_decode($png)) : null; $lees[$h] = null; if ($b) { $z = lvBordLees(...$b); $lees[$h] = lvBordDuid($z['regels'], $z['klopt'], $z['verbod'], $z['werk'], $z['kaart']); } }
            $d = $lees[$h]; if ($d) $d['beeld'] = $png;
        } else { preg_match_all('#<(?:\w+:)?textLine>([^<]+)</#', $r, $t); $d = lvBordDuid(array_map(fn($s) => html_entity_decode($s, ENT_QUOTES | ENT_XML1), $t[1]), true, false, false, false); }
        if (!$d) continue;
        [$la, $lo, $k] = $plek[$id]; $uit[] = ['id' => substr(md5($id), 0, 10), 'soort' => 'bord', 'tekst' => $d['zin'] ?? implode(', ', $d['regels']), 'lat' => $la, 'lon' => $lo] + ($k !== null ? ['koers' => $k] : []) + $d;
    }
    return ['l' => $uit, 'lees' => $lees];
}
/** Haalt de borden hooguit elke twee minuten op, en alleen als een app erom vraagt. */
function lvBordenVers(int $maxOud = 120, int $sec = 15): void {
    if (!lvAan('borden') || lvNow() - (int)lvGidsMeta('borden')['at'] < $maxOud) return;
    $slot = fopen(sys_get_temp_dir() . '/laadvrij-borden-' . md5(__DIR__) . '.lock', 'c'); if (!$slot || !flock($slot, LOCK_EX | LOCK_NB)) return;
    try {
        $t = microtime(true); $r = lvHttp('GET', LV_NDW_OPEN . 'dynamische_route_informatie_paneel.xml.gz', [LV_UA], null, $sec); $xml = $r['status'] === 200 && str_starts_with($r['body'], "\x1f\x8b") ? (string)@gzdecode($r['body']) : ''; $goed = str_contains($xml, 'vmsControllerStatus');
        lvMeetHttp('borden', $r, $t, $goed); if ($goed) lvGidsZet('borden', lvJson(lvLeesBorden($xml, json_decode((string)lvGidsMeta('borden')['v'], true) ?: [], lvNow())));
    } finally { flock($slot, LOCK_UN); fclose($slot); }
}
function lvBorden(): array {
    if (!lvAan('borden')) return []; lvBordenVers(900, 6); $r = lvGidsMeta('borden'); if (lvNow() - (int)$r['at'] > 900) return [];
    return (json_decode((string)$r['v'], true) ?: [])['l'] ?? [];
}
/** De borden op de route, met 'op' in meters. Een paneel staat soms ver naast de weg, vandaar een ruimere marge dan bij verkeer. */
function lvBordenOp(LvSpoor $s, array $borden): array {
    $k = lvKader($s->p); $uit = [];
    foreach ($borden as $b) if (lvInKader($k, $b['lat'], $b['lon']) && ($op = $s->op($b['lat'], $b['lon'], isset($b['koers']) ? (float)$b['koers'] : null, 45)) !== null) { unset($b['koers']); $uit[] = ['op' => (int)$op] + $b; }
    usort($uit, fn($a, $b) => $a['op'] <=> $b['op']); return array_slice($uit, 0, 12);
}
function lvWilBorden(array $b): bool { $w = ($b['borden'] ?? false) === true && lvV2($b); if ($w) $GLOBALS['LV_BORDEN_GEVRAAGD'] = true; return $w; }

// ------------------------------------------------------------------ in een andere taal

const LV_BORD_WOORD = ['de' => ['richting' => 'Richtung', 'dicht' => 'gesperrt', 'afgesloten' => 'gesperrt', 'gesloten' => 'geschlossen', 'omleiding' => 'Umleitung', 'en' => 'und', 'via' => 'über', 'knooppunt' => 'Kreuz', 'werk' => 'Bauarbeiten', 'werkzaamheden' => 'Bauarbeiten', 'wegwerkzaamheden' => 'Bauarbeiten',
        'afrit' => 'Ausfahrt', 'centrum' => 'Zentrum', 'route' => 'Route', 'ring' => 'Ring', 'ongeval' => 'Unfall', 'file' => 'Stau', 'files' => 'Staus', 'tunnel' => 'Tunnel', 'tot' => 'bis', 'van' => 'von', 'extra' => 'viel', 'drukte' => 'Verkehr', 'evenement' => 'Veranstaltung', 'regio' => 'Region', 'station' => 'Bahnhof', 'let op' => 'Achtung', 'gladheid' => 'Glätte', 'mist' => 'Nebel'],
    'fr' => ['richting' => 'direction', 'dicht' => 'fermé', 'afgesloten' => 'fermé', 'gesloten' => 'fermé', 'omleiding' => 'Déviation', 'en' => 'et', 'via' => 'par', 'knooppunt' => 'échangeur', 'werk' => 'Travaux', 'werkzaamheden' => 'travaux', 'wegwerkzaamheden' => 'travaux',
        'afrit' => 'sortie', 'centrum' => 'centre', 'route' => 'itinéraire', 'ring' => 'ring', 'ongeval' => 'accident', 'file' => 'embouteillage', 'files' => 'embouteillages', 'tunnel' => 'tunnel', 'tot' => "jusqu'à", 'van' => 'de', 'extra' => 'forte', 'drukte' => 'affluence', 'evenement' => 'événement', 'regio' => 'région', 'station' => 'gare', 'let op' => 'attention', 'gladheid' => 'verglas', 'mist' => 'brouillard'],
    'en' => ['richting' => 'towards', 'dicht' => 'closed', 'afgesloten' => 'closed', 'gesloten' => 'closed', 'omleiding' => 'Diversion', 'en' => 'and', 'via' => 'via', 'knooppunt' => 'interchange', 'werk' => 'Roadworks', 'werkzaamheden' => 'roadworks', 'wegwerkzaamheden' => 'roadworks',
        'afrit' => 'exit', 'centrum' => 'centre', 'route' => 'route', 'ring' => 'ring', 'ongeval' => 'accident', 'file' => 'queue', 'files' => 'queues', 'tunnel' => 'tunnel', 'tot' => 'until', 'van' => 'from', 'extra' => 'extra', 'drukte' => 'traffic', 'evenement' => 'event', 'regio' => 'area', 'station' => 'station', 'let op' => 'caution', 'gladheid' => 'ice', 'mist' => 'fog']];
/** Vertaalt woord voor woord. Staat er een gewoon woord bij dat we niet kennen, dan vertalen we niets: half vertaald is erger dan het bord zelf. */
function lvBordVertaal(string $s, string $taal): ?string {
    if ($taal === 'nl') return $s; $w = LV_BORD_WOORD[$taal]; $mis = false;
    $s = (string)preg_replace_callback('/\bvolg ([^.:]+?)(?=$|[.:])/iu', fn($m) => $taal === 'de' ? "$m[1] \x01" : ($taal === 'fr' ? "\x02 $m[1]" : "\x03 $m[1]"), $s);
    $s = (string)preg_replace_callback('/\blet op\b|(?<![\p{L}\'.\/-])\p{L}[\p{L}\']*(?![\p{L}])/iu', function ($m) use ($w, &$mis) {
        $k = mb_strtolower($m[0]); if (isset($w[$k])) return $w[$k];
        if (preg_match('/^\p{Ll}/u', $m[0]) && !preg_match('/^s$/u', $m[0])) $mis = true; return $m[0];            // een naam of wegnummer begint met een hoofdletter
    }, $s);
    return $mis ? null : (string)preg_replace_callback('/(?:^|\. )\p{Ll}(?!\d)/u', fn($m) => mb_strtoupper($m[0]), strtr($s, ["\x01" => 'folgen', "\x02" => 'suivez', "\x03" => 'follow']));
}
function lvBordenIn(array $l, string $taal): array {
    if ($taal === 'nl') return $l;
    return array_map(function ($b) use ($taal) {
        if (isset($b['zin'])) { $z = lvBordVertaal($b['zin'], $taal); if ($z === null) unset($b['zin']); else $b['zin'] = $b['tekst'] = $z; }
        foreach ($b['tijden'] ?? [] as $i => $t) foreach (['weg', 'naar'] as $k) $b['tijden'][$i][$k] = str_replace(['afrit ', 'knooppunt '], [LV_BORD_WOORD[$taal]['afrit'] . ' ', ''], $t[$k]);
        return $b;
    }, $l);
}
