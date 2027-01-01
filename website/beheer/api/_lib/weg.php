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
 * Alles langs de weg voor apps die "v": 2 meesturen (vanaf 1.0.0 build 7). Zonder v2 verandert er niets, zie navi.php.
 *
 *   POST /api/navi               met vermijd, modus, rustig, flits en tussenstops: zie docs/navigatie-build7.md
 *   POST /api/navi/verkeer       ook bruggen, meldingen van gebruikers en flitsers op het stuk dat nog komt
 *   POST /api/navi/rond          verkeer en flitsers in de buurt, voor rijden zonder route
 *   "borden": true             bij navi, verkeer en rond: ook de tekstborden van nu, zie bord.php
 *   POST /api/navi/melding       {"soort","lat","lon","koers"?,"install"}; /melding/stem {"mid","ja","install"}
 *   POST /api/navi/langs         {"lijn","soort"}: koffie, toilet, supermarkt, eten of snellader langs de route
 *   POST /api/parkeren           {"lat","lon","straal"}: garages met, als het bekend is, de vrije plekken van nu
 *
 * Vaste gegevens (*_nl.*.gz) komen uit tools/langs_de_weg.py. Flitsers geven we alleen in Nederland en alleen als de app erom vraagt.
 * Privacy: van een melding bewaren we soort, plek, richting, tijd, een code per melding en een code per toestel per dag, korter dan 24 uur. Plekken en routes uit de
 * andere vragen bewaren we niet, ook niet in een cache.
 */
require_once __DIR__ . '/navi.php';
require_once __DIR__ . '/landen.php';
require_once __DIR__ . '/bord.php';

const LV_MELDING = ['flitser' => [90, 'Snelheidscontrole'], 'file' => [30, 'File'], 'ongeval' => [60, 'Ongeval'], 'pech' => [45, 'Stilstaand voertuig'],
    'obstakel' => [60, 'Voorwerp op de weg'], 'zicht' => [60, 'Slecht zicht'], 'glad' => [60, 'Gladde weg']];   // minuten geldig, tekst
const LV_MELDING_BEWAAR = 23 * 3600;  // een uur speling: zo is alles zeker binnen 24 uur weg
const LV_MELDING_DAG = 30;
const LV_STEM_DAG = 200;
const LV_LANGS = ['koffie' => ['k', 'nwr[amenity=cafe]'], 'toilet' => ['t', 'nwr[amenity=toilets][access!~"private|no|customers"]'], 'supermarkt' => ['s', 'nwr[shop=supermarket]'],
    'eten' => ['e', 'nwr[amenity~"^(restaurant|fast_food)$"]'], 'snellader' => ['', '']];
const LV_OVERPASS = ['https://overpass.private.coffee/api/interpreter', 'https://overpass-api.de/api/interpreter'];   // vrijwilligers: alleen buiten Nederland en hooguit zo vaak per dag
const LV_LANGS_DAG = 300;
const LV_NPR = 'https://npropendata.rdw.nl/parkingdata/v2/dynamic/';

function lvV2(array $b): bool { return (int)(is_numeric($b['v'] ?? null) ? $b['v'] : 0) >= 2; }
function lvVast(string $naam): array {
    static $m = []; $f = __DIR__ . "/{$naam}_nl.json.gz";
    return $m[$naam] ??= is_file($f) ? (json_decode((string)gzdecode((string)file_get_contents($f)), true) ?: []) : [];
}
/** Ligt een punt in Nederland? Punt-in-polygoon op de landsgrens (Kadaster, op zo'n 60 meter nauwkeurig). */
function lvInNl(float $la, float $lo): bool {
    if ($la < 50.7 || $la > 53.7 || $lo < 3.2 || $lo > 7.3) return false;
    foreach (lvVast('grens') as $r) {
        $in = false;
        for ($i = 0, $n = count($r), $j = $n - 1; $i < $n; $j = $i++) if (($r[$i][0] > $la) !== ($r[$j][0] > $la) && $lo < ($r[$j][1] - $r[$i][1]) * ($la - $r[$i][0]) / ($r[$j][0] - $r[$i][0]) + $r[$i][1]) $in = !$in;
        if ($in) return true;
    }
    return false;
}
function lvKader(array $p, float $rand = .002): array { $a = array_column($p, 0); $o = array_column($p, 1); return [min($a) - $rand, max($a) + $rand, min($o) - $rand * 1.6, max($o) + $rand * 1.6]; }
function lvInKader(array $k, float $a, float $o): bool { return $a >= $k[0] && $a <= $k[1] && $o >= $k[2] && $o <= $k[3]; }

// ------------------------------------------------------------------ open bruggen (NDW, DATEX II)

/** Bruggen die open zijn of binnenkort opengaan. 'van' en 'tot' blijven intern: lvBruggenNu kijkt pas bij het opvragen hoe het er nu voor staat. */
function lvLeesBruggen(string $xml, int $nu): array {
    $uit = [];
    foreach (preg_split('#(?=<(?:\w+:)?situationRecord\s)#', $xml) ?: [] as $r) {
        if (!str_contains($r, 'bridgeSwingInOperation')) continue;
        $actie = lvTag($r, 'operatorActionStatus'); $kans = lvTag($r, 'probabilityOfOccurrence'); $van = strtotime((string)lvTag($r, 'overallStartTime')) ?: 0; $tot = strtotime((string)lvTag($r, 'overallEndTime')) ?: 0;
        $open = $kans === 'certain' && in_array($actie, ['implemented', 'beingImplemented'], true); $straks = $kans === 'riskOf' && $actie === 'approved';
        if (!$open && !$straks || !$van || lvTag($r, 'validityStatus') === 'suspended' || $straks && ($van > $nu + 1800 || $van < $nu - 300)) continue;
        $la = (float)lvTag($r, 'latitude'); $lo = (float)lvTag($r, 'longitude'); if ($la < 50 || $la > 54 || $lo < 3 || $lo > 8) continue;
        $uit[] = ['id' => substr(md5((string)(lvTag($r, 'externalLocationCode') ?? "$la,$lo")), 0, 10), 'soort' => 'brug', 'tekst' => $open ? 'Brug open' : 'Brug gaat zo open', 'lat' => round($la, 5), 'lon' => round($lo, 5), 'open' => $open, 'van' => $van, 'tot' => $tot];
    }
    return $uit;
}
/** Een brug die al twee uur 'open' staat is een vergeten seintje. Gepland telt van een kwartier vooraf tot twee minuten erna. */
function lvBruggenNu(array $l, int $nu): array {
    $uit = [];
    foreach ($l as $x) {
        if ($x['tot'] && $x['tot'] < $nu || ($x['open'] ? $x['van'] < $nu - 7200 : $x['van'] > $nu + 900 || $x['van'] < $nu - 120)) continue;
        $k = $x['id']; if (isset($uit[$k]) && ($uit[$k]['tekst'] === 'Brug open' || !$x['open'])) continue;
        unset($x['open'], $x['van'], $x['tot']); $uit[$k] = $x;
    }
    return array_values($uit);
}

// ------------------------------------------------------------------ meldingen van gebruikers

function lvMeldenAan(): bool { return kvGet('gebruikers_uit') !== '1'; }
function lvWegToestel(array $b): string {
    $i = strtolower(is_string($b['install'] ?? null) ? $b['install'] : ''); if (!preg_match('/^[0-9a-f\-]{32,36}$/', $i)) throw new HttpError(400, 'Ongeldige melding');
    return $i;
}
/** Code per toestel én melding: twee meldingen van dezelfde telefoon zijn niet aan elkaar te koppelen. */
/** Willekeurig geheim van deze server, zodat niemand een code terug kan rekenen naar een toestel of internetadres. */
function lvZout(): string {
    static $z = null; if ($z !== null) return $z;
    $f = lvPrivateDir() . '/zout'; $z = is_file($f) ? trim((string)@file_get_contents($f)) : '';
    if (strlen($z) < 32) {
        $h = @fopen($f, 'x'); $nieuw = bin2hex(random_bytes(32));
        if ($h) { fwrite($h, $nieuw); fclose($h); @chmod($f, 0600); $z = $nieuw; } else { usleep(50000); $z = trim((string)@file_get_contents($f)); }
        if (strlen($z) < 32) $z = lvPrivateDir();
    }
    return $z;
}
function lvWegWie(string $inst, string $mid): string { return substr(hash('sha256', $inst . '|' . $mid . '|' . lvZout()), 0, 32); }
/** Teller van vandaag. De dag staat in de naam: na middernacht is hij ongeldig en wordt hij gewist, dus nooit ouder dan 24 uur. */
function lvWegTel(string $soort, string $x): string { return "melding$soort:" . lvDay() . ':' . substr(hash('sha256', lvDay() . '|' . $x . '|' . lvZout()), 0, 24); }
/** Van IPv6 alleen het netwerk (de eerste 64 bits): één aansluiting heeft miljarden adressen en zou anders elke grens omzeilen. */
function lvWegAdres(): string { $a = (string)($_SERVER['REMOTE_ADDR'] ?? ''); $b = @inet_pton($a); return is_string($b) && strlen($b) === 16 && !str_starts_with($b, str_repeat("\0", 10) . "\xff\xff") ? bin2hex(substr($b, 0, 8)) : $a; }
function lvWegRem(string $soort, int $max): void {
    $k = lvWegTel($soort, lvWegAdres()); $n = (int)kvGet($k);
    if ($n >= $max) throw new HttpError(429, 'Je hebt vandaag al veel meldingen gedaan');
    kvSet($k, (string)($n + 1));
}
function lvWegSlot(callable $f): mixed {
    $s = fopen(sys_get_temp_dir() . '/laadvrij-melding-' . md5(__DIR__) . '.lock', 'c'); if ($s) flock($s, LOCK_EX);
    try { return $f(); } finally { if ($s) { flock($s, LOCK_UN); fclose($s); } }
}
function lvMelding(array $b): array {
    lvWegOpruimen(); if (!lvMeldenAan()) throw new HttpError(503, 'Melden staat even uit');
    $inst = lvWegToestel($b); $soort = is_string($b['soort'] ?? null) ? $b['soort'] : ''; [$la, $lo] = lvNaviPunt([$b['lat'] ?? null, $b['lon'] ?? null]);
    if (!isset(LV_MELDING[$soort])) throw new HttpError(400, 'Ongeldige melding');
    // Routevrij (v: 3) meldt ook in België en Duitsland, maar daar nooit flitsers: ervoor waarschuwen is er verboden of ongewenst
    if (!lvInNl($la, $lo) && !(lvV3($b) && lvMeldBuurland($la, $lo))) throw new HttpError(400, 'Melden kan alleen in Nederland');
    if ($soort === 'flitser' && !lvInNl($la, $lo)) throw new HttpError(400, 'Een flitser melden kan alleen in Nederland');
    if ($soort === 'flitser' && !lvAan('flits')) throw new HttpError(503, 'Melden staat even uit');
    $ko = is_numeric($b['koers'] ?? null) ? ((int)$b['koers'] % 360 + 360) % 360 : null;
    return lvWegSlot(function () use ($inst, $soort, $la, $lo, $ko): array {
        $t = lvWegTel('toestel', $inst); if (lvNow() - kvAt($t) < 20) throw new HttpError(429, 'Wacht even met je volgende melding');
        lvWegRem('ip', LV_MELDING_DAG); kvSet($t, '1');
        if (lvWegGeblokkeerd($inst)) return ['ok' => true, 'mid' => bin2hex(random_bytes(6))];   // een nette ok, maar we bewaren de melding niet
        lvTel('meldingen');
        foreach (lvMeldingen(true) as $x) if ($x['soort'] === $soort && lvAfstand($la, $lo, $x['lat'], $x['lon']) < 600 && ($ko === null || !isset($x['koers']) || lvHoek($ko, $x['koers']) <= 60)) { lvWegStem($x['mid'], $inst, true); return ['ok' => true, 'mid' => $x['mid']]; }
        $mid = bin2hex(random_bytes(6)); $nu = lvNow();
        lvUpsert('wegmeldingen', ['mid' => $mid, 'soort' => $soort, 'lat' => $la, 'lon' => $lo, 'koers' => $ko, 'at' => $nu, 'laatst' => $nu, 'tot' => $nu + LV_MELDING[$soort][0] * 60, 'bij' => 1, 'af' => 0, 'melder' => lvWegWie($inst, $mid), 'weg' => 0], ['mid']);
        lvUpsert('wegmelders', ['mid' => $mid, 'code' => lvWegCode($inst, lvDay($nu)), 'dag' => lvDay($nu), 'at' => $nu, 'nee' => 0, 'gewist' => 0], ['mid']);
        return ['ok' => true, 'mid' => $mid];
    });
}
function lvMeldingStem(array $b): array {
    lvWegOpruimen(); $inst = lvWegToestel($b); $mid = is_string($b['mid'] ?? null) ? $b['mid'] : ''; if (!preg_match('/^[0-9a-f]{12}$/', $mid) || !is_bool($b['ja'] ?? null)) throw new HttpError(400, 'Ongeldige stem');
    return lvWegSlot(function () use ($inst, $mid, $b): array { lvWegRem('stem', LV_STEM_DAG); if (!lvWegGeblokkeerd($inst) && lvWegStem($mid, $inst, $b['ja'])) lvTel('stemmen'); return ['ok' => true]; });
}
/** Eén stem per toestel per melding, een tweede telt stil niet mee. Zegt de melder zelf nee, dan is de melding weg. Geeft terug of de stem telde. */
function lvWegStem(string $mid, string $inst, bool $ja): bool {
    $x = lvAll('SELECT soort, melder FROM wegmeldingen WHERE mid = ? AND weg = 0 AND tot > ? AND at > ?', [$mid, lvNow(), lvNow() - LV_MELDING_BEWAAR])[0] ?? null; if (!$x) return false;
    $wie = lvWegWie($inst, $mid);
    if (hash_equals((string)$x['melder'], $wie)) { if (!$ja) db()->prepare('UPDATE wegmeldingen SET weg = 1 WHERE mid = ?')->execute([$mid]); return false; }
    if (lvOne('SELECT ja FROM wegstemmen WHERE mid = ? AND wie = ?', [$mid, $wie]) !== false) return false;
    // van één internetadres tellen hooguit twee stemmen per melding: met drie keer nee zou één iemand elke verse melding kunnen wissen
    $k = lvWegTel('adres', $mid . '|' . lvWegAdres()); $n = (int)kvGet($k); if ($n >= 2) return false; kvSet($k, (string)($n + 1));
    lvUpsert('wegstemmen', ['mid' => $mid, 'wie' => $wie, 'ja' => $ja ? 1 : 0, 'at' => lvNow()], ['mid', 'wie']);
    if ($ja) db()->prepare('UPDATE wegmeldingen SET bij = bij + 1, laatst = ?, tot = ? WHERE mid = ?')->execute([lvNow(), lvNow() + LV_MELDING[$x['soort']][0] * 60, $mid]);
    else { db()->prepare('UPDATE wegmeldingen SET af = af + 1 WHERE mid = ?')->execute([$mid]); db()->prepare('UPDATE wegmeldingen SET weg = 1 WHERE mid = ? AND af >= bij + 2')->execute([$mid]); }
    return true;
}
/** Wat nu geldt. 'n' = aantal toestellen dat het meldde of bevestigde. */
function lvMeldingen(bool $altijd = false): array {
    if (!$altijd && !lvMeldenAan()) return [];
    return array_map(fn($r) => ['mid' => $r['mid'], 'soort' => $r['soort'], 'lat' => (float)$r['lat'], 'lon' => (float)$r['lon']] + ($r['koers'] !== null ? ['koers' => (int)$r['koers']] : []) + ['n' => (int)$r['bij'], 'at' => (int)$r['laatst']],
        array_values(array_filter(lvAll('SELECT mid, soort, lat, lon, koers, bij, laatst FROM wegmeldingen WHERE weg = 0 AND tot > ? AND at > ? ORDER BY at', [lvNow(), lvNow() - LV_MELDING_BEWAAR]), fn($r) => isset(LV_MELDING[$r['soort']]))));
}
/** Zet meldingen van gebruikers bij het officiële verkeer: zelfde soort binnen 600 meter wordt één melding, met n erbij. */
function lvVerrijk(array $l): array {
    foreach (lvMeldingen() as $m) {
        if ($m['soort'] === 'flitser') continue;
        $best = null; $bd = 600.0;
        foreach ($l as $i => $x) {
            if ($x['soort'] !== $m['soort'] || !empty($x['gebruiker']) || isset($x['koers'], $m['koers']) && lvHoek((float)$x['koers'], (float)$m['koers']) > 60) continue;
            $d = lvAfstand($m['lat'], $m['lon'], $x['lat'], $x['lon']);
            if (isset($x['eind'])) { [$a, $o] = [$x['lat'], $x['lon']]; for ($k = 1; $k <= 10; $k++) $d = min($d, lvAfstand($m['lat'], $m['lon'], $a + ($x['eind'][0] - $a) * $k / 10, $o + ($x['eind'][1] - $o) * $k / 10)); }
            if ($d < $bd) { $bd = $d; $best = $i; }
        }
        if ($best === null) $l[] = ['id' => $m['mid'], 'tekst' => LV_MELDING[$m['soort']][1], 'gebruiker' => true] + $m;
        else { $l[$best]['n'] = ($l[$best]['n'] ?? 0) + $m['n']; if ($m['at'] >= ($l[$best]['at'] ?? 0)) { $l[$best]['mid'] = $m['mid']; $l[$best]['at'] = $m['at']; } }
    }
    return $l;
}
function lvVerkeerVoor2(array $landen, array $wegen, bool $v3 = false): array {
    [$l, $in] = lvVerkeerVoor($landen, $wegen);
    if ($v3 && in_array('BE', $landen, true) && ($be = lvVerkeerBe()) !== null) { $l = array_merge($l, $be); $in[] = 'BE'; }
    if (in_array('NL', $landen, true)) $l = lvVerrijk(array_merge($l, lvVerkeerExtra())); elseif ($v3) $l = lvVerrijk($l);
    return [$l, $in];
}
/** Bruggen, slecht zicht en gladheid: soorten die oudere apps niet kennen. */
function lvVerkeerExtra(): array {
    if (!lvAan('verkeer')) return [];
    $r = lvGidsMeta('verkeer'); if (lvNow() - (int)$r['at'] > 900) return [];
    $j = json_decode((string)$r['v'], true) ?: []; return array_merge(lvBruggenNu($j['bruggen'] ?? [], lvNow()), array_values(array_filter($j['beeld'] ?? [], fn($x) => in_array($x['soort'], LV_SOORT_V2, true))));
}

// ------------------------------------------------------------------ flitspalen, trajectcontroles en verkeerslichten op de route

/** @param array<array{float,float}> $snel stukken snelweg, in meters: daar horen geen verkeerslichten en geen palen van de weg eronder */
function lvOpSnelweg(array $snel, float $op): bool { foreach ($snel as [$a, $b]) if ($op > $a + 40 && $op < $b - 40) return true; return false; }
function lvLichten(LvSpoor $s, array $snel): array {
    $k = lvKader($s->p); $uit = [];
    foreach (lvVast('lichten') as [$a, $o]) if (lvInKader($k, $a, $o) && ($op = $s->op($a, $o, null, 38)) !== null && !lvOpSnelweg($snel, $op)) $uit[] = (int)$op;
    sort($uit); $v = -999; return array_values(array_filter($uit, function ($x) use (&$v) { if ($x - $v < 60) return false; $v = $x; return true; }));
}
function lvFlits(LvSpoor $s, array $snel = []): array {
    if (!lvAan('flits')) return [];
    $k = lvKader($s->p); $uit = []; $traject = [];
    foreach (lvVast('flits')['l'] ?? [] as $f) {
        [$id, $soort, $a, $o, $ko, $lim] = $f;
        if ($soort === 'traject') { if ($t = lvTrajectOp($s, $k, $f[6])) $traject[] = ['id' => $id, 'soort' => $soort, 'op' => (int)$t[0], 'lengte' => (int)($t[1] - $t[0])] + ($lim ? ['limiet' => $lim] : []) + ['_d' => $t[2]]; continue; }
        if (!lvInKader($k, $a, $o) || ($op = $s->op($a, $o, $ko === null ? null : (float)$ko)) === null) continue;
        if (($soort === 'roodlicht' || $ko === null && ($lim ?? 0) <= 70) && lvOpSnelweg($snel, $op)) continue;
        $uit[] = ['id' => $id, 'soort' => $soort, 'op' => (int)$op] + ($lim ? ['limiet' => $lim] : []);
    }
    // hoofd- en parallelbaan liggen naast elkaar, met elk een eigen controle: de lijn die het dichtst bij de route ligt wint
    usort($traject, fn($a, $b) => $a['_d'] <=> $b['_d'] ?: $b['lengte'] <=> $a['lengte']); $gekozen = [];
    foreach ($traject as $t) {
        foreach ($gekozen as $g) if (min($t['op'] + $t['lengte'], $g['op'] + $g['lengte']) - max($t['op'], $g['op']) > .3 * min($t['lengte'], $g['lengte'])) continue 2;
        $gekozen[] = $t;
    }
    foreach ($gekozen as $t) { unset($t['_d']); $uit[] = $t; }
    foreach (lvMeldingen() as $m) if ($m['soort'] === 'flitser' && lvInKader($k, $m['lat'], $m['lon']) && ($op = $s->op($m['lat'], $m['lon'], isset($m['koers']) ? (float)$m['koers'] : null)) !== null)
        $uit[] = ['id' => $m['mid'], 'soort' => 'flitser', 'op' => (int)$op, 'n' => $m['n'], 'at' => $m['at'], 'mid' => $m['mid']];
    usort($uit, fn($a, $b) => $a['op'] <=> $b['op']); return $uit;
}
/** Begin en eind van een trajectcontrole op de route, terug gezocht vanaf de laatste streep. Ga je er eerder af, dan telt hij niet. @return ?array{float,float,float} */
function lvTrajectOp(LvSpoor $s, array $kader, array $lijn): ?array {
    $e = end($lijn); if (!lvInKader($kader, ...$e)) return null;
    $begin = $eind = $vorig = null; $mis = 0; $som = 0.0; $n = 0;
    for ($i = count($lijn) - 1; $i > 0; $i--) {
        [$a, $b] = $lijn[$i - 1]; [$c, $d] = $lijn[$i]; $k = lvKoers($a, $b, $c, $d); $st = max(1, (int)ceil(lvAfstand($a, $b, $c, $d) / 100));
        for ($j = $st; $j >= ($i === 1 ? 0 : 1); $j--) {
            $op = $s->op($a + ($c - $a) * $j / $st, $b + ($d - $b) * $j / $st, $k, 40, $af);
            if ($op === null || $vorig !== null && ($op > $vorig + 60 || $vorig - $op > 700)) { if (++$mis > 3) break 2; continue; }
            $eind ??= $op; $begin = $vorig = $op; $mis = 0; $som += $af; $n++;
        }
    }
    return $eind !== null && $eind - $begin >= 200 ? [$begin, $eind, $som / $n] : null;
}

// ------------------------------------------------------------------ de route

/** Alleen echt andere routes: meer dan 85% dezelfde weg of ruim anderhalf keer zo lang valt af. De lijst staat op volgorde, de beste eerst. */
function lvVerschillend(array $l): array {
    $uit = [];
    foreach ($l as $r) {
        if ($uit && $r['s'] > 1.6 * min(array_column($uit, 's'))) continue;
        foreach ($uit as $u) {
            $kort = $r['m'] <= $u['m'] ? $r : $u; $lang = $kort === $r ? $u : $r; $n = $raak = 0; $stap = max(50, $kort['m'] / 200);
            for ($m = $stap / 2; $m < $kort['m']; $m += $stap) { [$a, $o] = lvPlekPrecies($kort, $m); $n++; if ($lang['_s']->op($a, $o) !== null) $raak++; }
            if ($n && $raak / $n > .85) continue 2;
        }
        $uit[] = $r;
    }
    return $uit;
}
function lvPlekPrecies(array $r, float $m): array {
    $af = $r['_s']->af; $lo = 0; $hi = count($af) - 1; while ($lo < $hi) { $k = intdiv($lo + $hi, 2); if ($af[$k] < $m) $lo = $k + 1; else $hi = $k; }
    if (!$lo) return $r['_p'][0]; [$a, $b] = $r['_p'][$lo - 1]; [$c, $d] = $r['_p'][$lo]; $t = $af[$lo] > $af[$lo - 1] ? min(1, ($m - $af[$lo - 1]) / ($af[$lo] - $af[$lo - 1])) : 1;
    return [$a + ($c - $a) * $t, $b + ($d - $b) * $t];
}
/** Vierkant om een plek, om de route er één keer omheen te vragen. */
function lvBlok(float $a, float $o, float $m): array { $y = $m / 111_195; $x = $y / cos(deg2rad($a)); return [[$o - $x, $a - $y], [$o + $x, $a - $y], [$o + $x, $a + $y], [$o - $x, $a + $y], [$o - $x, $a - $y]]; }
function lvVia2(mixed $via): array {
    $uit = [];
    foreach (array_slice(array_values(is_array($via) ? $via : []), 0, 10) as $x) {
        $o = is_array($x) && isset($x['p']); $uit[] = ['p' => lvNaviPunt($o ? $x['p'] : $x), 'soort' => $o && ($x['soort'] ?? '') === 'stop' ? 'stop' : 'laad', 'naam' => $o ? lvStr($x['naam'] ?? null, 60) ?? '' : ''];
    }
    return $uit;
}
function lvNavi2(array $b): array {
    [$a, $c] = lvNaviPunt($b['van'] ?? null); [$d, $e] = lvNaviPunt($b['naar'] ?? null); $via = lvVia2($b['via'] ?? null);
    $t = microtime(true); $modus = in_array($b['modus'] ?? null, ['fiets', 'lopen'], true) ? $b['modus'] : 'auto'; $auto = $modus === 'auto'; $rustig = $auto && !empty($b['rustig']); $flits = $auto && ($b['flits'] ?? false) === true;
    $mijd = array_values(array_intersect($auto ? ['snelweg', 'tol', 'veer'] : ['veer'], array_filter(is_array($b['vermijd'] ?? null) ? $b['vermijd'] : [], 'is_string')));
    $van = ['lat' => $a, 'lon' => $c]; if ($auto && is_numeric($b['koers'] ?? null)) $van += ['heading' => ((int)$b['koers'] % 360 + 360) % 360, 'heading_tolerance' => 50];
    $cost = ['auto' => 'auto', 'fiets' => 'bicycle', 'lopen' => 'pedestrian'][$modus];
    $vraag = function (bool $hard, array $extra = []) use ($van, $via, $d, $e, $cost, $mijd, $rustig): array {
        $o = $rustig ? ['top_speed' => 90] : []; foreach ($mijd as $m) if ($hard) $o[['snelweg' => 'exclude_highways', 'tol' => 'exclude_tolls', 'veer' => 'exclude_ferries'][$m]] = true; else $o[['snelweg' => 'use_highways', 'tol' => 'use_tolls', 'veer' => 'use_ferry'][$m]] = 0;
        return ['locations' => [$van, ...array_map(fn($x) => ['lat' => $x['p'][0], 'lon' => $x['p'][1], 'type' => 'break', 'radius' => 60], $via), ['lat' => $d, 'lon' => $e]], 'costing' => $cost, 'units' => 'kilometers', 'language' => 'nl-NL', 'format' => 'osrm', 'turn_lanes' => true, 'banner_instructions' => false, 'voice_instructions' => false,
            'filters' => ['attributes' => ['shape_attributes.speed_limit'], 'action' => 'include']] + ($o ? ['costing_options' => [$cost => $o]] : []) + $extra;
    };
    $alt = $via ? [] : ['alternates' => 2]; $hard = true; $over = 1;                    // hooguit één extra verzoek per vraag: de routeserver is van vrijwilligers
    $ruw = lvValhalla($vraag(true, $alt), $st);
    if (!$ruw && $mijd && $st === 400) { $hard = false; $over = 0; $ruw = lvValhalla($vraag(false, $alt), $st, 12); }   // helemaal zonder lukt niet: dan zo min mogelijk
    if (!$ruw) throw new HttpError(502, 'Geen route gevonden');
    $lees = fn(array $r) => lvNaviLees($r, $via); $l = array_map($lees, $ruw); $vk = []; $in = [];
    if ($auto) [$vk, $in] = lvVerkeerVoor2(array_values(array_unique(array_merge(...array_column($l, 'landen')))), array_values(array_unique(array_merge(...array_column($l, 'wegen')))), lvV3($b));
    $met = function (array $r) use ($vk): array { $r['_s'] = new LvSpoor($r['_p']); $o = lvOpRoute($r['_s'], $vk); $r += $o; $r['_t'] = $r['s'] + $r['vertraging'] + (array_filter($o['verkeer'], fn($x) => $x['soort'] === 'dicht') ? 3600 : 0); return $r; };
    $orden = function (array $l): array { usort($l, fn($x, $y) => $x['_t'] <=> $y['_t']); return lvVerschillend($l); };
    $l = $orden(array_map($met, $l)); $om = []; if (microtime(true) - $t > 10) $over = 0;   // duurde het al lang, dan liever deze route dan geen antwoord
    if ($over && $auto && $l[0]['_t'] - $l[0]['s'] >= 240) {                          // ook de beste route staat vast: om de files en afsluitingen heen
        foreach ($l[0]['verkeer'] as $x) if ($x['soort'] === 'dicht' || ($x['vertraging'] ?? 0) >= 120) { [$y, $z] = lvPlekPrecies($l[0], $x['op'] + ($x['lengte'] ?? 0) / 2); $om[] = lvBlok($y, $z, 80); if (count($om) >= 8) break; }
    } elseif ($over && !$via && count($l) < 3 && $l[0]['m'] > 2500) {                 // te weinig keus: nog een route die halverwege ergens anders rijdt
        $g = min(1100 / count($l), max(120, $l[0]['m'] * .03)); foreach ($l as $r) { [$y, $z] = lvPlekPrecies($r, $r['m'] / 2); $om[] = lvBlok($y, $z, $g); }
    }
    if ($om) $l = $orden(array_merge($l, array_map(fn($r) => $met($lees($r)), lvValhalla($vraag($hard, ['exclude_polygons' => $om]), $st, 10))));
    $l = array_slice($l, 0, 3); $kort = min(array_column($l, 'm')); $snelst = array_filter($l, fn($r) => $r['snelweg']);
    foreach ($l as &$r) {
        $anders = array_filter($l, fn($x) => $x['m'] !== $r['m']);
        $r['kenmerk'] = $rustig ? 'rustig' : ($auto && !$r['snelweg'] && ($snelst || in_array('snelweg', $mijd, true)) ? 'zonder snelweg' : ($anders && $r['m'] === $kort && min(array_column($anders, 'm')) > $kort * 1.03 ? 'kortste' : ''));
        $nl = $auto && in_array('NL', $r['landen'], true); $r['lichten'] = $nl ? lvLichten($r['_s'], $r['_snel']) : []; if ($flits) $r['flits'] = $nl ? lvFlits($r['_s'], $r['_snel']) : [];
        if ($auto && lvWilBorden($b)) $r['borden'] = $nl ? lvBordenIn(lvBordenOp($r['_s'], lvBorden()), lvTaal($b)) : [];
    } unset($r);
    $taal = lvTaal($b); return ['routes' => array_map(fn($r) => lvRouteIn(array_filter($r, fn($k) => $k[0] !== '_', ARRAY_FILTER_USE_KEY), $taal), $l), 'verkeerIn' => $in];
}
function lvNaviVerkeer2(array $b): array {
    $s = new LvSpoor(lvLijnInvoer($b)); $lijst = fn($x) => array_values(array_filter(is_array($x) ? $x : [], 'is_string')); $landen = $lijst($b['landen'] ?? []);
    [$l, $in] = lvVerkeerVoor2($landen, array_slice($lijst($b['wegen'] ?? []), 0, 40), lvV3($b));
    $o = lvOpRoute($s, $l); $o['verkeer'] = lvVerkeerIn($o['verkeer'], lvTaal($b));
    return $o + ['verkeerIn' => $in] + (($b['flits'] ?? false) === true ? ['flits' => in_array('NL', $landen, true) ? lvFlits($s) : []] : []) + (lvWilBorden($b) ? ['borden' => in_array('NL', $landen, true) ? lvBordenIn(lvBordenOp($s, lvBorden()), lvTaal($b)) : []] : []);
}
/** Rijden zonder route: alles binnen de straal, het dichtstbijzijnde eerst. */
function lvNaviRond(array $b): array {
    lvWegOpruimen(false); [$la, $lo] = lvNaviPunt([$b['lat'] ?? null, $b['lon'] ?? null]); $r = max(1000, min(15000, (int)(is_numeric($b['straal'] ?? null) ? $b['straal'] : 10000)));
    $nl = lvInNl($la, $lo); $be = !$nl && lvV3($b) && $la > 50.6 && $la < 51.6 && $lo > 2.5 && $lo < 6 ? lvVerkeerBe() : null; $buur = !$nl && lvV3($b) && lvMeldBuurland($la, $lo); if (!$nl && $be === null && !$buur) return ['inNl' => false, 'verkeer' => [], 'flits' => []];
    $y = $r / 111_195; $x = $y / cos(deg2rad($la)); $k = [$la - $y, $la + $y, $lo - $x, $lo + $x]; $vk = $fl = [];
    $bij = function (float $a, float $o) use ($k, $la, $lo, $r): ?float { if (!lvInKader($k, $a, $o)) return null; $m = lvAfstand($la, $lo, $a, $o); return $m <= $r ? $m : null; };
    $hier = $nl ? lvVerkeerNl() : $be ?? []; foreach (lvVerrijk($nl ? array_merge($hier, lvVerkeerExtra()) : $hier) as $x) { $m = $bij($x['lat'], $x['lon']) ?? (isset($x['eind']) ? $bij(...$x['eind']) : null); if ($m !== null) $vk[] = [$m, $x]; }
    if ($nl && ($b['flits'] ?? false) === true && lvAan('flits')) {
        foreach (lvVast('flits')['l'] ?? [] as $f) {
            $lijn = $f[6] ?? null; $q = array_filter(array_map(fn($p) => $bij($p[0], $p[1]), $lijn ?? [[$f[2], $f[3]]]), fn($m) => $m !== null); if (!$q) continue; $lang = 0;
            foreach ($lijn ?? [] as $i => $p) if ($i) $lang += lvAfstand(...$lijn[$i - 1], ...$p);
            $fl[] = [min($q), ['id' => $f[0], 'soort' => $f[1], 'lat' => $f[2], 'lon' => $f[3]] + ($f[4] !== null ? ['koers' => $f[4]] : []) + ($f[5] ? ['limiet' => $f[5]] : []) + ($lijn ? ['lijn' => lvLijnIn($lijn), 'lengte' => (int)$lang] : [])];
        }
        foreach (lvMeldingen() as $m) if ($m['soort'] === 'flitser' && ($q = $bij($m['lat'], $m['lon'])) !== null) $fl[] = [$q, ['id' => $m['mid']] + $m];
    }
    $dicht = function (array $l): array { usort($l, fn($p, $q) => $p[0] <=> $q[0]); return array_slice(array_column($l, 1), 0, 150); };
    return ['inNl' => $nl, 'verkeerIn' => $nl ? ($hier ? ['NL'] : []) : ($be === null ? [] : ['BE']), 'verkeer' => lvVerkeerIn($dicht($vk), lvTaal($b)), 'flits' => $dicht($fl)]
        + (lvWilBorden($b) ? ['borden' => $nl ? lvBordenIn(array_slice($dicht(array_values(array_filter(array_map(fn($x) => ($m = $bij($x['lat'], $x['lon'])) === null ? null : [$m, $x], lvBorden())))), 0, 12), lvTaal($b)) : []] : []);
}

// ------------------------------------------------------------------ parkeren

/** Een paar verzoeken tegelijk. Een half antwoord telt niet: dat geeft status 0. @return array<string,array{status:int,body:string,ms:float}> */
function lvHttpSamen(array $urls, int $sec): array {
    $uit = []; if (isset($GLOBALS['LV_HTTP_MOCK'])) { foreach ($urls as $k => $u) { $t = microtime(true); $uit[$k] = lvHttp('GET', $u, [LV_UA], null, $sec); $uit[$k]['ms'] = (microtime(true) - $t) * 1000; } return $uit; }
    $mh = curl_multi_init(); $l = [];
    foreach ($urls as $k => $u) { $l[$k] = curl_init($u); curl_setopt_array($l[$k], [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $sec, CURLOPT_CONNECTTIMEOUT => $sec > 5 ? 5 : 2, CURLOPT_HTTPHEADER => [LV_UA]]); curl_multi_add_handle($mh, $l[$k]); }
    do { $s = curl_multi_exec($mh, $bezig); if ($bezig) curl_multi_select($mh, .5); } while ($bezig && $s === CURLM_OK);
    $mis = $laat = []; while ($i = curl_multi_info_read($mh)) if ($i['result'] !== CURLE_OK) { $mis[] = $i['handle']; if ($i['result'] === CURLE_OPERATION_TIMEDOUT) $laat[] = $i['handle']; }
    foreach ($l as $k => $h) { $uit[$k] = ['status' => in_array($h, $mis, true) ? 0 : (int)curl_getinfo($h, CURLINFO_HTTP_CODE), 'body' => (string)curl_multi_getcontent($h), 'ms' => (float)curl_getinfo($h, CURLINFO_TOTAL_TIME) * 1000, 'laat' => in_array($h, $laat, true)]; curl_multi_remove_handle($mh, $h); }
    curl_multi_close($mh); return $uit;
}
/** De bezetting bewaren we per garage, niet per vraag: waar je bent staat nergens. */
function lvParkeren(array $b): array {
    lvWegOpruimen(false); [$la, $lo] = lvNaviPunt([$b['lat'] ?? null, $b['lon'] ?? null]); if (!lvAan('parkeren')) return ['garages' => []]; $r = max(200, min(5000, (int)(is_numeric($b['straal'] ?? null) ? $b['straal'] : 1500))); $l = [];
    foreach (lvVast('garages') as [$id, $naam, $a, $o, $cap, $live]) if (abs($a - $la) < .05 && ($m = lvAfstand($la, $lo, $a, $o)) <= $r) $l[] = ['id' => $id, 'naam' => $naam, 'lat' => $a, 'lon' => $o, 'm' => (int)$m] + ($cap ? ['plekken' => $cap] : []) + ['_live' => $live];
    usort($l, fn($x, $y) => $x['m'] <=> $y['m']); $l = array_slice($l, 0, 30); $vraag = []; $stand = [];
    foreach (array_slice(array_filter($l, fn($g) => $g['_live']), 0, 8) as $g) if (lvNow() - kvAt('parkeer:' . $g['id']) < 120) $stand[$g['id']] = kvJson('parkeer:' . $g['id']) ?? []; else $vraag[$g['id']] = LV_NPR . $g['id'];
    $antw = $vraag ? lvHttpSamen($vraag, 4) : []; $ok = array_filter($antw, fn($x) => $x['status'] === 200); $stuk = array_filter($antw, fn($x) => $x['status'] === 0 || $x['status'] === 429 || $x['status'] >= 500);
    // één garage die niets geeft is geen storing; niemand die antwoordt wel
    if ($ok) lvMeet('parkeren', true, max(array_column($antw, 'ms'))); elseif ($stuk || count($antw) > 2) lvMeet('parkeren', false, 0, lvMeetFout(reset($stuk) ?: reset($antw)));
    foreach ($antw as $id => $x) {
        $s = $x['status'] === 200 ? json_decode($x['body'], true)['parkingFacilityDynamicInformation']['facilityActualStatus'] ?? null : null; $at = (int)($s['lastUpdated'] ?? 0); $d = [];
        if (is_array($s) && $at > lvNow() - 1800) $d = (is_numeric($s['vacantSpaces'] ?? null) ? ['vrij' => max(0, (int)$s['vacantSpaces'])] : []) + (is_bool($s['open'] ?? null) ? ['open' => $s['open']] : []) + ['at' => $at] + ((int)($s['parkingCapacity'] ?? 0) > 0 ? ['plekken' => (int)$s['parkingCapacity']] : []);
        kvSet('parkeer:' . $id, lvJson($d)); $stand[$id] = $d;                      // ook een fout bewaren: dan vragen we het niet elke keer opnieuw
    }
    return ['garages' => array_map(function ($g) use ($stand) { $g = ($stand[$g['id']] ?? []) + $g; unset($g['_live']); if (isset($g['vrij'], $g['plekken'])) $g['vrij'] = min($g['vrij'], $g['plekken']); return $g; }, $l)];
}

// ------------------------------------------------------------------ langs de route

function lvNaviLangs(array $b): array {
    $soort = is_string($b['soort'] ?? null) ? $b['soort'] : ''; if (!isset(LV_LANGS[$soort])) throw new HttpError(400, 'Onbekende soort'); $p = lvLijnInvoer($b); if (!lvAan('langs')) return ['plekken' => []];
    $s = new LvSpoor($p); $k = lvKader($p, .01); $l = []; $fout = false;
    if ($soort === 'snellader') { foreach (lvNaviLaders(['lijn' => $b['lijn']])['palen'] as $x) $l[] = [$x[3], $x[4], $x[2] !== '' && !str_contains($x[1], $x[2]) ? "$x[2], $x[1]" : $x[1]]; }
    else {
        $c = LV_LANGS[$soort][0]; $f = __DIR__ . '/plekken_nl.txt.gz'; $z = is_file($f) ? gzopen($f, 'r') : false;
        if ($z) { while (($r = gzgets($z)) !== false) if ($r[0] === $c) { [, $a, $o, $n] = explode(' ', rtrim($r), 4); if ((float)$a > $k[1]) break; if (lvInKader($k, (float)$a, (float)$o)) $l[] = [(float)$a, (float)$o, $n]; } gzclose($z); }
        $buiten = []; foreach ($p as $q) if (!lvInNl(...$q) && (!$buiten || lvAfstand(...end($buiten), ...$q) > 1500)) $buiten[] = $q;
        if (count($buiten) > 1) { $x = lvLangsBuiten($soort, array_slice($buiten, 0, 60)); $fout = $x === null; $l = array_merge($l, $x ?? []); }
    }
    $uit = [];
    foreach ($l as [$a, $o, $n]) if (($op = $s->op($a, $o, null, 800, $m)) !== null) $uit[] = ['naam' => $n, 'lat' => $a, 'lon' => $o, 'op' => (int)$op, 'm' => (int)$m];
    if (!$uit && $fout) throw new HttpError(503, 'Zoeken langs de route lukt nu even niet');
    // twintig plekken, verdeeld over de route: per stuk de plek die het dichtst bij de weg ligt
    usort($uit, fn($x, $y) => $x['m'] <=> $y['m']); $stuk = max(500, end($s->af) / 20); $vak = []; $kies = []; $rest = [];
    foreach ($uit as $x) { $v = (int)($x['op'] / $stuk); if (isset($vak[$v])) $rest[] = $x; else { $vak[$v] = true; $kies[] = $x; } }
    $kies = array_slice(array_merge($kies, $rest), 0, 20); usort($kies, fn($x, $y) => $x['op'] <=> $y['op']); $taal = lvTaal($b); return ['plekken' => array_map(fn($x) => ['naam' => lvWoord($x['naam'], $taal)] + $x, $kies)];
}
/** Buiten Nederland uit OpenStreetMap via Overpass, met plekken op 100 meter afgerond. Geen cache: die zou de route bewaren. Null als het niet lukt. */
function lvLangsBuiten(string $soort, array $p): ?array {
    $dag = 'langsdag:' . lvDay(); if ((int)kvGet($dag) >= LV_LANGS_DAG) return null;
    lvKvTel($dag); $lijn = implode(',', array_map(fn($q) => sprintf('%.3F,%.3F', $q[0], $q[1]), $p));
    // twee servers van hooguit 12 seconden: de app wacht er 30
    $filter = str_replace('nwr', 'nwr(around:700,' . $lijn . ')', LV_LANGS[$soort][1]); $j = null; $t = microtime(true);
    foreach (LV_OVERPASS as $url) { $r = lvHttp('POST', $url, ['content-type: application/x-www-form-urlencoded', LV_UA], 'data=' . rawurlencode("[out:json][timeout:10];$filter;out tags center 400;"), 12); $j = $r['status'] === 200 ? json_decode($r['body'], true)['elements'] ?? null : null; if (is_array($j)) break; }
    lvMeetHttp('overpass', $r, $t, is_array($j));
    if (!is_array($j)) return null; $uit = [];
    foreach ($j as $e) { $q = $e['center'] ?? $e; $n = lvStr($e['tags']['name'] ?? $e['tags']['brand'] ?? ($soort === 'toilet' ? 'Openbaar toilet' : null), 60); if ($n && isset($q['lat'], $q['lon'])) $uit[] = [round((float)$q['lat'], 5), round((float)$q['lon'], 5), $n]; }
    return $uit;
}

// ------------------------------------------------------------------ beheer en opruimen

/** Meldingen, stemmen en tellers zijn altijd binnen 24 uur weg, ook als een melding steeds bevestigd wordt. Loopt in de cron, in elke tik en bij aanvragen. */
function lvWegOpruimen(bool $altijd = true): void {
    if (!$altijd && lvNow() - kvAt('weg_opruimen') < 300) return;
    db()->prepare('DELETE FROM wegmeldingen WHERE at < ?')->execute([lvNow() - LV_MELDING_BEWAAR]); db()->exec('DELETE FROM wegstemmen WHERE mid NOT IN (SELECT mid FROM wegmeldingen)');
    db()->prepare('DELETE FROM wegmelders WHERE at < ?')->execute([lvNow() - LV_MELDING_BEWAAR]); db()->prepare('DELETE FROM wegblok WHERE tot <= ?')->execute([lvNow()]);
    db()->prepare("UPDATE wegblok SET code = '' WHERE code <> '' AND vast <> '' AND sinds < ?")->execute([lvNow() - LV_MELDING_BEWAAR]);   // de code van de dag is dan nergens meer voor nodig
    db()->prepare("DELETE FROM kv WHERE k LIKE 'melding%' AND (k NOT LIKE ? OR (k LIKE 'meldingtoestel:%' AND at < ?))")->execute(['%:' . lvDay() . ':%', lvNow() - 60]);
    db()->prepare("DELETE FROM kv WHERE k LIKE 'parkeer:%' AND at < ?")->execute([lvNow() - 600]); db()->prepare("DELETE FROM kv WHERE k LIKE 'langsdag:%' AND k <> ?")->execute(['langsdag:' . lvDay()]); db()->prepare("DELETE FROM kv WHERE k LIKE 'zoekdag:%' AND k <> ?")->execute(['zoekdag:' . lvDay()]);
    kvSet('weg_opruimen', '1');
}
function lvWegBeheer(): array {
    lvWegOpruimen(); $dag = (new DateTimeImmutable('today', new DateTimeZone('Europe/Amsterdam')))->getTimestamp(); $nu = lvNow();
    return ['aan' => lvMeldenAan(), 'routesVandaag' => (int)kvGet('routes_navi:' . lvDay()), 'routesMax' => LV_NAVI_DAG, 'meldingenVandaag' => (int)lvOne('SELECT COUNT(*) FROM wegmeldingen WHERE at >= ?', [$dag]), 'langsVandaag' => (int)kvGet('langsdag:' . lvDay()), 'langsMax' => LV_LANGS_DAG, 'flitsAt' => lvVast('flits')['gemaakt'] ?? null,
        'meldingen' => array_map(fn($r) => ['mid' => $r['mid'], 'soort' => $r['soort'], 'lat' => (float)$r['lat'], 'lon' => (float)$r['lon'], 'at' => (int)$r['at'], 'bij' => (int)$r['bij'], 'af' => (int)$r['af'], 'actief' => !(int)$r['weg'] && (int)$r['tot'] > $nu],
            lvAll('SELECT mid, soort, lat, lon, at, tot, bij, af, weg FROM wegmeldingen WHERE at > ? ORDER BY at DESC LIMIT 200', [$nu - LV_MELDING_BEWAAR]))];
}
/** POST /api/beheer/weg {"wis": mid} of {"aan": bool} */
function lvWegZet(array $b): array {
    if (is_string($b['wis'] ?? null)) lvWegWis($b['wis']);
    if (is_bool($b['aan'] ?? null)) kvSet('gebruikers_uit', $b['aan'] ? '0' : '1');
    return lvWegBeheer();
}
