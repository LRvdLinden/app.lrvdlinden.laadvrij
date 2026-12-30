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
 * Laadpalen: volgen, pushmeldingen, Live Activities en tarieven.
 *
 *   POST /api/palen/sync   de Apple-app zet hier zijn hele stand neer (favorieten, wachten, groepen, voorkeuren)
 *                          groepen: [{begonnen, liveToken, palen: [...]}], één melding zodra één van de palen vrij is
 *   POST /api/palen/weg    alles van dit apparaat wissen
 *   GET  /api/tarieven?ids=a,b   prijs per kWh (incl. btw als de aanbieder die opgeeft) uit de NDW-tarieven
 *
 * Elke minuut (cron) haalt lvPalenTick() de status van alle gevolgde palen op bij DOT-NL van NDW (open data, geen
 * sleutel) en stuurt een melding als er een plek vrijkomt of de laatste plek bezet raakt.
 * Er wordt niets over de gebruiker bewaard: alleen het push-token, de gekozen palen en de meldingsvoorkeuren.
 */
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/apple.php';

const LV_NDW = 'https://dotnl.ndw.nu/api/rest/geojson/dynamic-road-status/charge-point-data/v1/features';
const LV_NDW_TARIEF = 'https://opendata.ndw.nu/charging_point_tariffs_ocpi.json.gz';
const LV_WACHT_MAX = 8 * 3600;   // een Live Activity leeft maximaal 8 uur
const LV_ZOEK_M = 500;           // straal voor 'tip een andere paal'

// ------------------------------------------------------------------ aanmelden

function lvToken(mixed $v): ?string {
    $t = strtolower(preg_replace('/[^0-9a-fA-F]/', '', is_string($v) ? $v : '') ?? '');
    return strlen($t) >= 64 && strlen($t) <= 400 ? $t : null;
}
function lvPaalInvoer(mixed $p): ?array {
    if (!is_array($p)) return null;
    $id = (string)($p['id'] ?? '');
    $lat = $p['lat'] ?? null; $lon = $p['lon'] ?? null;
    if (!preg_match('/^[A-Za-z0-9*._:\-]{3,120}$/', $id) || !is_numeric($lat) || !is_numeric($lon)) return null;
    if ($lat < 50.5 || $lat > 53.8 || $lon < 3.0 || $lon > 7.5) return null; // alleen Nederland
    return ['paal' => $id, 'lat' => (float)$lat, 'lon' => (float)$lon, 'naam' => lvStr($p['naam'] ?? null, 80) ?? 'Laadpaal'];
}
function lvMinuut(mixed $v, int $std): int { return is_numeric($v) ? max(0, min(1440, (int)$v)) : $std; }

/** Volledige stand van één apparaat; wat er niet meer in staat, wordt gewist. */
function lvPalenSync(array $b): array {
    $token = lvToken($b['token'] ?? null);
    if (!$token || strlen($token) > 200) throw new HttpError(400, 'Ongeldig token');
    $v = is_array($b['voorkeuren'] ?? null) ? $b['voorkeuren'] : [];
    $dagen = preg_match('/^[01]{7}$/', (string)($v['dagen'] ?? '')) ? (string)$v['dagen'] : '1111111';
    lvUpsert('volg_apparaten', ['token' => $token, 'env' => ($b['env'] ?? '') === 'sandbox' ? 'sandbox' : 'production',
        'vrij' => empty($v['vrij']) ? 0 : 1, 'vol' => empty($v['vol']) ? 0 : 1, 'tip' => empty($v['tip']) ? 0 : 1, 'dagen' => $dagen,
        'van' => lvMinuut($v['van'] ?? null, 0), 'tot' => lvMinuut($v['tot'] ?? null, 1440), 'gezien' => lvNow()], ['token']);

    $oud = [];
    foreach (lvAll('SELECT * FROM volg WHERE token = ?', [$token]) as $r) $oud[$r['soort'] . '|' . $r['paal']] = $r;
    $houden = []; $klaar = [];
    foreach (array_slice(is_array($b['favorieten'] ?? null) ? $b['favorieten'] : [], 0, 20) as $p) {
        if (!$r = lvPaalInvoer($p)) continue;
        lvUpsert('volg', ['token' => $token, 'soort' => 'favoriet', 'begonnen' => 0, 'klaar' => 0, 'live_token' => null] + $r, ['token', 'paal', 'soort']);
        $houden['favoriet|' . $r['paal']] = true;
    }
    foreach (array_slice(is_array($b['wachten'] ?? null) ? $b['wachten'] : [], 0, 5) as $p) {
        if (!$r = lvPaalInvoer($p)) continue;
        $begonnen = is_numeric($p['begonnen'] ?? null) ? (int)$p['begonnen'] : lvNow();
        $was = $oud['wacht|' . $r['paal']] ?? null;
        $zelfde = $was && (int)$was['begonnen'] === $begonnen;   // al afgehandeld blijft afgehandeld
        lvUpsert('volg', ['token' => $token, 'soort' => 'wacht', 'begonnen' => $begonnen, 'klaar' => $zelfde ? (int)$was['klaar'] : 0,
            'live_token' => lvToken($p['liveToken'] ?? null) ?? ($zelfde ? $was['live_token'] : null)] + $r, ['token', 'paal', 'soort']);
        $houden['wacht|' . $r['paal']] = true;
        if ($zelfde && (int)$was['klaar']) $klaar[] = $r['paal'];
    }
    // Wachten op een groep: elke paal is een rij met soort 'groep'; 'begonnen' houdt de rijen van één groep bij elkaar.
    $groepKlaar = [];
    foreach (array_slice(is_array($b['groepen'] ?? null) ? $b['groepen'] : [], 0, 1) as $g) {
        if (!is_array($g) || !is_numeric($g['begonnen'] ?? null) || !is_array($g['palen'] ?? null)) continue;
        $begonnen = (int)$g['begonnen']; $live = lvToken($g['liveToken'] ?? null); $af = false; $rijen = [];
        foreach (array_slice($g['palen'], 0, 20) as $p) if ($r = lvPaalInvoer($p)) $rijen[$r['paal']] = $r;
        foreach ($oud as $o) if ($o['soort'] === 'groep' && (int)$o['begonnen'] === $begonnen) { $af = $af || (int)$o['klaar'] === 1; $live ??= $o['live_token']; }
        foreach ($rijen as $r) {
            lvUpsert('volg', ['token' => $token, 'soort' => 'groep', 'begonnen' => $begonnen, 'klaar' => $af ? 1 : 0, 'live_token' => $live] + $r, ['token', 'paal', 'soort']);
            $houden['groep|' . $r['paal']] = true;
        }
        if ($af) $groepKlaar[] = $begonnen;
    }
    foreach ($oud as $k => $r) if (!isset($houden[$k]))
        db()->prepare('DELETE FROM volg WHERE token = ? AND paal = ? AND soort = ?')->execute([$token, $r['paal'], $r['soort']]);
    return ['ok' => true, 'gevolgd' => count($houden), 'klaar' => $klaar, 'groepKlaar' => $groepKlaar]; // klaar: melding is al verstuurd of 8 uur voorbij
}
function lvPalenWeg(array $b): array {
    $token = lvToken($b['token'] ?? null);
    if (!$token) throw new HttpError(400, 'Ongeldig token');
    lvApparaatWeg($token);
    db()->prepare('DELETE FROM apple_devices WHERE token = ?')->execute([$token]);
    return ['ok' => true];
}
function lvApparaatWeg(string $token): void {
    db()->prepare('DELETE FROM volg WHERE token = ?')->execute([$token]);
    db()->prepare('DELETE FROM volg_apparaten WHERE token = ?')->execute([$token]);
}

// ------------------------------------------------------------------ status van NDW

/** GeoJSON → [paal-id => ['vrij','totaal','naam','lat','lon','bijgewerkt']]. */
function lvNdwLees(string $json): ?array {
    $j = json_decode($json, true);
    if (!is_array($j) || !is_array($j['features'] ?? null)) return null;
    $uit = [];
    foreach ($j['features'] as $f) {
        $p = $f['properties'] ?? []; $c = $f['geometry']['coordinates'] ?? null;
        if (!isset($f['id']) || !is_array($c)) continue;
        $vrij = 0; $tot = 0;
        foreach (($p['availabilities'] ?? []) as $a) { $vrij += (int)($a['available'] ?? 0); $tot += (int)($a['total'] ?? 0); }
        $uit[(string)$f['id']] = ['vrij' => $vrij, 'totaal' => $tot, 'naam' => (string)($p['address'] ?? 'Laadpaal'),
            'lon' => (float)$c[0], 'lat' => (float)$c[1], 'bijgewerkt' => (int)(strtotime((string)($p['last_updated'] ?? '')) ?: 0)];
    }
    return $uit;
}
/** Vak van ongeveer 700 × 1100 m; palen in hetzelfde vak kosten samen één verzoek. */
function lvVak(float $lat, float $lon): string { return sprintf('%.2f,%.2f', floor($lat * 100) / 100, floor($lon * 100) / 100); }
function lvVakBbox(string $vak): string {
    [$la, $lo] = array_map('floatval', explode(',', $vak));
    return sprintf('%.4F,%.4F,%.4F,%.4F', $lo - 0.008, $la - 0.005, $lo + 0.018, $la + 0.015); // rand van 500 m voor tips
}
function lvMeters(float $a, float $b, float $c, float $d): float {
    $x = deg2rad($d - $b) * cos(deg2rad(($a + $c) / 2)); $y = deg2rad($c - $a);
    return 6371000 * sqrt($x * $x + $y * $y);
}

// ------------------------------------------------------------------ elke minuut

function lvInVenster(array $a, ?int $nu = null): bool {
    $d = (new DateTimeImmutable('@' . ($nu ?? lvNow())))->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    $m = (int)$d->format('G') * 60 + (int)$d->format('i');
    $dag = (int)$d->format('N') - 1; $van = (int)$a['van']; $tot = (int)$a['tot'];
    if ($van === $tot) return $a['dagen'][$dag] === '1';
    if ($van < $tot) return $a['dagen'][$dag] === '1' && $m >= $van && $m < $tot;
    // over middernacht: het deel na 00:00 hoort bij de vorige dag
    return $m >= $van ? $a['dagen'][$dag] === '1' : ($m < $tot && $a['dagen'][($dag + 6) % 7] === '1');
}

function lvPalenTick(): array {
    $rijen = lvAll('SELECT v.*, a.env, a.vrij AS w_vrij, a.vol AS w_vol, a.tip AS w_tip, a.dagen, a.van, a.tot
        FROM volg v JOIN volg_apparaten a ON a.token = v.token WHERE v.klaar = 0');
    if (!$rijen) { kvSet('palen_tick', lvJson(['palen' => 0, 'fouten' => 0])); return ['palen' => 0]; }
    $vakken = [];
    foreach ($rijen as $r) $vakken[lvVak((float)$r['lat'], (float)$r['lon'])][] = $r;
    $oud = [];
    foreach (lvAll('SELECT * FROM paal_status') as $s) $oud[$s['paal']] = $s;
    $einde = microtime(true) + 45; $fouten = 0; $gestuurd = 0; $gedaan = [];
    $net = curl_init(); $apns = curl_init();
    foreach ($vakken as $vak => $volgers) {
        if (microtime(true) > $einde) break;
        $t0 = microtime(true);
        $r = lvHttp('GET', LV_NDW . '?bbox=' . lvVakBbox($vak), ['accept: application/geo+json'], null, 12, false, $net);
        $palen = $r['status'] === 200 ? lvNdwLees($r['body']) : null; lvMeetHttp('ndw-palen', $r, $t0, $palen !== null);
        if ($palen === null) { $fouten++; if ($r['status'] === 429) usleep(1_000_000); continue; }
        foreach ($volgers as $v) {
            $nu = $palen[$v['paal']] ?? null;
            if (!$nu) continue;                      // paal (tijdelijk) niet in de data
            $was = $oud[$v['paal']] ?? null;
            $gedaan[$v['paal']] = $nu;
            if ($v['soort'] === 'groep') continue;   // hieronder, als alle palen van de groep bekend zijn
            $kwamVrij = $nu['vrij'] > 0 && $was && (int)$was['vrij'] === 0;
            $raakteVol = $nu['vrij'] === 0 && $was && (int)$was['vrij'] > 0;
            $melding = null;
            if ($v['soort'] === 'wacht') {
                if ($nu['vrij'] > 0) $melding = lvMeldingVrij($v, $nu);
                elseif (lvNow() - (int)$v['begonnen'] > LV_WACHT_MAX) { lvLiveEinde($v, $nu, $apns); lvWachtKlaar($v); continue; }
                elseif ($raakteVol || !$was) lvLiveBij($v, $nu, $apns);
            } elseif (lvInVenster($v)) {
                if ($kwamVrij && $v['w_vrij'] && !lvWachtOok($rijen, $v)) $melding = lvMeldingVrij($v, $nu);
                elseif ($raakteVol && $v['w_vol']) $melding = lvMeldingVol($v, $nu, $v['w_tip'] ? lvTip($v, $palen) : null);
            }
            if (!$melding) continue;
            $res = lvPaalPush($v, $melding, 'paal-' . substr(hash('sha256', $v['paal']), 0, 20), $apns);
            if ($res['ok']) $gestuurd++; else $fouten++;
            if (lvDeadToken($res)) { lvApparaatWeg($v['token']); continue; }
            // een mislukte wacht-melding (geen dood token) proberen we de volgende minuut opnieuw
            if ($v['soort'] === 'wacht' && $res['ok']) { lvLiveEinde($v, $nu, $apns); lvWachtKlaar($v); }
        }
        $rust = 0.13 - (microtime(true) - $t0);       // NDW: hooguit 10 verzoeken per seconde
        if ($rust > 0 && !isset($GLOBALS['LV_HTTP_MOCK'])) usleep((int)($rust * 1e6));
    }
    $groepen = [];
    foreach ($rijen as $v) if ($v['soort'] === 'groep') $groepen[$v['token'] . '|' . $v['begonnen']][] = $v;
    foreach ($groepen as $leden) {
        $v = $leden[0]; $som = ['vrij' => 0, 'totaal' => 0]; $beste = null; $bekend = 0; $anders = false;
        foreach ($leden as $l) {
            if (!$n = $gedaan[$l['paal']] ?? null) continue;
            $bekend++; $som['vrij'] += $n['vrij']; $som['totaal'] += $n['totaal'];
            $was = $oud[$l['paal']] ?? null; $anders = $anders || !$was || (int)$was['vrij'] !== $n['vrij'];
            if ($n['vrij'] > 0 && (!$beste || $n['vrij'] > $beste[1]['vrij'])) $beste = [$l, $n];
        }
        if (!$beste) {
            if (lvNow() - (int)$v['begonnen'] > LV_WACHT_MAX) { lvLiveEinde($v, $som, $apns); lvWachtKlaar($v); }
            elseif ($bekend && $anders) lvLiveBij($v, $som, $apns);
            continue;
        }
        $res = lvPaalPush($v, lvMeldingGroep($beste[0], $beste[1]), 'groep-' . $v['begonnen'], $apns);
        if ($res['ok']) $gestuurd++; else $fouten++;
        if (lvDeadToken($res)) lvApparaatWeg($v['token']);
        elseif ($res['ok']) { lvLiveEinde($v, $som, $apns); lvWachtKlaar($v); }
    }
    foreach ($gedaan as $id => $n) lvUpsert('paal_status', ['paal' => $id, 'vrij' => $n['vrij'], 'totaal' => $n['totaal'], 'gezien' => lvNow()], ['paal']);
    if (lvNow() - kvAt('palen_opruimen') > 86400) {
        db()->prepare('DELETE FROM volg WHERE klaar = 1 AND begonnen < ?')->execute([lvNow() - 2 * 86400]);
        foreach (lvAll('SELECT token FROM volg_apparaten WHERE gezien < ?', [lvNow() - 180 * 86400]) as $a) lvApparaatWeg($a['token']);
        db()->prepare('DELETE FROM paal_status WHERE gezien < ?')->execute([lvNow() - 7 * 86400]);
        kvSet('palen_opruimen', '1');
    }
    $uit = ['palen' => count($gedaan), 'vakken' => count($vakken), 'gestuurd' => $gestuurd, 'fouten' => $fouten];
    kvSet('palen_tick', lvJson($uit));
    return $uit;
}
function lvWachtOok(array $rijen, array $v): bool {
    foreach ($rijen as $r) if ($r['soort'] !== 'favoriet' && $r['token'] === $v['token'] && $r['paal'] === $v['paal']) return true;
    return false;
}
function lvWachtKlaar(array $v): void {
    if ($v['soort'] === 'groep') db()->prepare("UPDATE volg SET klaar = 1 WHERE token = ? AND soort = 'groep' AND begonnen = ?")->execute([$v['token'], $v['begonnen']]);
    else db()->prepare("UPDATE volg SET klaar = 1 WHERE token = ? AND paal = ? AND soort = 'wacht'")->execute([$v['token'], $v['paal']]);
}
function lvPaalPush(array $v, array $melding, string $samen, mixed $apns): array {
    $res = lvApnsSend(['token' => $v['token'], 'env' => $v['env']], $melding, $samen, $apns);
    lvUpsert('paal_meldingen', ['day' => lvDay(), 'soort' => $melding['soort'], 'ok' => $res['ok'] ? 1 : 0, 'fout' => $res['ok'] ? 0 : 1], ['day', 'soort'], ['ok', 'fout']);
    return $res;
}
function lvTip(array $v, array $palen): ?array {
    $beste = null;
    foreach ($palen as $id => $p) {
        if ($id === $v['paal'] || $p['vrij'] < 1) continue;
        $m = lvMeters((float)$v['lat'], (float)$v['lon'], $p['lat'], $p['lon']);
        if ($m <= LV_ZOEK_M && (!$beste || $m < $beste['m'])) $beste = ['id' => $id, 'm' => $m] + $p;
    }
    return $beste;
}
function lvPaalUrl(string $id, float $lat, float $lon): string { return 'laadvrij://paal?' . http_build_query(['id' => $id, 'lat' => $lat, 'lon' => $lon]); }

function lvMeldingVrij(array $v, array $nu): array {
    $n = $nu['vrij'] === 1 ? 'Er is nu 1 plek vrij' : "Er zijn nu {$nu['vrij']} plekken vrij";
    return ['aps' => ['alert' => ['title' => 'Je laadpaal is vrij', 'body' => "$n bij {$v['naam']}."], 'sound' => 'default',
        'thread-id' => 'paal', 'category' => 'laadpaal', 'interruption-level' => 'time-sensitive'], 'soort' => 'vrij', 'url' => lvPaalUrl($v['paal'], (float)$v['lat'], (float)$v['lon'])];
}
function lvMeldingGroep(array $v, array $nu): array {
    $m = lvMeldingVrij($v, $nu); $m['aps']['alert']['title'] = 'Er is een laadpaal vrij';
    return $m;
}
function lvMeldingVol(array $v, array $nu, ?array $tip): array {
    $body = "Alle plekken bij {$v['naam']} zijn bezet.";
    $url = lvPaalUrl($v['paal'], (float)$v['lat'], (float)$v['lon']);
    if ($tip) { $body .= " Nog wel vrij: {$tip['naam']}, op " . (int)(max(10, round($tip['m'] / 10) * 10)) . ' m.'; $url = lvPaalUrl((string)$tip['id'], $tip['lat'], $tip['lon']); }
    return ['aps' => ['alert' => ['title' => 'Je laadpaal is vol', 'body' => $body], 'sound' => 'default', 'thread-id' => 'paal'], 'soort' => 'vol', 'url' => $url];
}

// ------------------------------------------------------------------ Live Activity

function lvLiveStand(array $nu): array { return ['vrij' => $nu['vrij'], 'totaal' => $nu['totaal'], 'bijgewerkt' => lvNow()]; }
function lvLiveStuur(array $v, array $aps, mixed $curl): void {
    if (!$v['live_token'] || !lvApnsConfigured()) return;
    $host = $v['env'] === 'sandbox' ? 'https://api.sandbox.push.apple.com' : 'https://api.push.apple.com';
    $t = microtime(true); $r = lvHttp('POST', $host . '/3/device/' . $v['live_token'], ['authorization: bearer ' . lvApnsJwt(),
        'apns-topic: ' . LV_BUNDLE . '.push-type.liveactivity', 'apns-push-type: liveactivity', 'apns-priority: 10', 'content-type: application/json'],
        lvJson(['aps' => ['timestamp' => lvNow()] + $aps]), 15, true, $curl); lvMeetApns($r, $t);
    if ($r['status'] !== 200) error_log('[laadvrij live] HTTP ' . $r['status'] . ' ' . substr($r['body'], 0, 80));
}
function lvLiveBij(array $v, array $nu, mixed $curl): void { lvLiveStuur($v, ['event' => 'update', 'content-state' => lvLiveStand($nu)], $curl); }
function lvLiveEinde(array $v, array $nu, mixed $curl): void {
    lvLiveStuur($v, ['event' => 'end', 'content-state' => lvLiveStand($nu), 'dismissal-date' => lvNow() + ($nu['vrij'] > 0 ? 1800 : 0)], $curl);
}

// ------------------------------------------------------------------ tarieven

/** Leest een groot JSON-bestand [ {...}, {...} ] object voor object, zonder alles in het geheugen te laden. */
function lvJsonObjecten(string $gz): Generator {
    $h = gzopen($gz, 'rb');
    if (!$h) return;
    $buf = ''; $diep = 0; $str = false; $esc = false; $van = 0; $i = 0;
    while (!gzeof($h)) {
        $buf .= gzread($h, 262144); $len = strlen($buf);
        while ($i < $len) {
            if ($str) {
                if ($esc) { $esc = false; $i++; continue; }
                $i += strcspn($buf, "\"\\", $i);
                if ($i >= $len) break;
                if ($buf[$i] === '\\') $esc = true; else $str = false;
                $i++; continue;
            }
            $i += strcspn($buf, '"{}', $i);
            if ($i >= $len) break;
            $c = $buf[$i++];
            if ($c === '"') $str = true;
            elseif ($c === '{') { if ($diep++ === 0) $van = $i - 1; }
            elseif (--$diep === 0) {
                $o = json_decode(substr($buf, $van, $i - $van), true);
                if (is_array($o)) yield $o;
                $buf = substr($buf, $i); $len = strlen($buf); $i = 0;
            }
        }
    }
    gzclose($h);
}
/** Alleen wat we tonen: per element de prijzen en de tijd/dag/datum-beperkingen. */
function lvTariefKlein(array $t): ?array {
    $els = [];
    foreach (($t['elements'] ?? []) as $e) {
        $p = [];
        foreach (($e['price_components'] ?? []) as $c) {
            $soort = (string)($c['type'] ?? '');
            if (!in_array($soort, ['ENERGY', 'FLAT', 'TIME', 'PARKING_TIME'], true) || !is_numeric($c['price'] ?? null)) continue;
            $p[$soort] = [(float)$c['price'], is_numeric($c['vat'] ?? null) ? (float)$c['vat'] : null];
        }
        if (!$p) continue;
        $r = array_filter($e['restrictions'] ?? [], fn($x) => $x !== null && $x !== []);
        $els[] = ['p' => $p] + ($r ? ['r' => $r] : []);
    }
    return $els ? $els : null;
}
function lvTarievenImport(bool $force = false): array {
    if (!$force && lvNow() - kvAt('tarieven') < 20 * 3600) return ['skipped' => 'recent'];
    if (!$force && lvNow() - kvAt('tarieven_poging') < 1800) return ['skipped' => 'net geprobeerd'];
    kvSet('tarieven_poging', '1');
    $tmp = tempnam(sys_get_temp_dir(), 'lvt');
    try {
        $f = fopen($tmp, 'wb'); $t = microtime(true);
        $ch = curl_init(LV_NDW_TARIEF);
        curl_setopt_array($ch, [CURLOPT_FILE => $f, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FAILONERROR => true, CURLOPT_FOLLOWLOCATION => true]);
        $ok = curl_exec($ch); $s = ['status' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), 'laat' => curl_errno($ch) === CURLE_OPERATION_TIMEDOUT]; curl_close($ch); fclose($f);
        $uit = $ok ? lvTarievenLees($tmp) : ['error' => 'Tarieven van NDW niet opgehaald'];
        if (!$ok && $s['laat']) $s['status'] = 0; lvMeetHttp('tarieven', $s, $t, !isset($uit['error']));
        return $uit;
    } finally { @unlink($tmp); }
}
function lvTarievenLees(string $gz): array {
    $nu = lvNow(); $n = 0; $pdo = db();
    $st = $pdo->prepare(lvUpsertSql('tarieven', ['id', 'data', 'gezien'], ['id']));
    $pdo->beginTransaction();
    foreach (lvJsonObjecten($gz) as $t) {
        $id = (string)($t['id'] ?? ''); $k = lvTariefKlein($t);
        if ($id === '' || strlen($id) > 120 || !$k || ($t['currency'] ?? 'EUR') !== 'EUR') continue;
        $st->execute([$id, lvJson($k), $nu]);
        if (++$n % 5000 === 0) { $pdo->commit(); $pdo->beginTransaction(); }
    }
    $pdo->commit();
    if ($n < 1000 && !isset($GLOBALS['LV_TEST_CONFIG'])) return ['error' => "Tarievenbestand onvolledig ($n)"];
    $pdo->prepare('DELETE FROM tarieven WHERE gezien < ?')->execute([$nu]);
    kvSet('tarieven', (string)$n);
    return ['tarieven' => $n];
}
/** Geldt dit element nu? null = hangt af van iets wat we niet weten (duur, kWh, vermogen). */
function lvGeldtNu(array $r, DateTimeImmutable $d): ?bool {
    $dag = $d->format('Y-m-d'); $uur = $d->format('H:i');
    if (isset($r['start_date']) && $dag < $r['start_date']) return false;
    if (isset($r['end_date']) && $dag >= $r['end_date']) return false;
    if (!empty($r['day_of_week']) && !in_array(strtoupper($d->format('l')), (array)$r['day_of_week'], true)) return false;
    $s = $r['start_time'] ?? null; $e = $r['end_time'] ?? null;
    if ($s && $e && $s !== $e) { $in = $s < $e ? $uur >= $s && $uur < $e : $uur >= $s || $uur < $e; if (!$in) return false; }
    elseif ($s && !$e && $uur < $s) return false;
    elseif ($e && !$s && $uur >= $e) return false;
    if (isset($r['reservation'])) return false;
    foreach (['min_kwh', 'min_duration', 'min_current', 'min_power'] as $k) if (!empty($r[$k])) return null;
    return true;
}
function lvTariefNu(array $els, ?int $nu = null): ?array {
    $d = (new DateTimeImmutable('@' . ($nu ?? lvNow())))->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    $uit = []; $extra = false;
    foreach ($els as $e) {
        $g = isset($e['r']) ? lvGeldtNu($e['r'], $d) : true;
        if ($g === false) continue;
        foreach ($e['p'] as $soort => [$prijs, $btw]) {
            if ($g === null) { if ($prijs > 0) $extra = true; continue; }
            $uit[$soort] ??= [$prijs, $btw];         // OCPI: het eerste passende element telt
        }
    }
    if (!isset($uit['ENERGY'])) return null;
    $incl = fn(array $x) => round($x[0] * (1 + ($x[1] ?? 0) / 100), 4);
    foreach (['TIME', 'PARKING_TIME'] as $k) if (($uit[$k][0] ?? 0) > 0) $extra = true;
    return ['kwh' => $incl($uit['ENERGY']), 'start' => isset($uit['FLAT']) ? $incl($uit['FLAT']) : 0.0,
        'minuut' => isset($uit['TIME']) ? round($incl($uit['TIME']) / 60, 4) : 0.0, 'tijdkosten' => $extra, 'btwBekend' => $uit['ENERGY'][1] !== null];
}
/** De kWh-prijs van elk uur van vandaag, als die over de dag wisselt; anders null (één prijs, de hele dag). */
function lvTariefDag(array $els, ?int $nu = null): ?array {
    if (!array_filter($els, fn($e) => isset($e['r']['start_time']) || isset($e['r']['end_time']))) return null;
    $m = (new DateTimeImmutable('@' . ($nu ?? lvNow())))->setTimezone(new DateTimeZone('Europe/Amsterdam')); $uit = [];
    for ($u = 0; $u < 24; $u++) $uit[] = lvTariefNu($els, $m->setTime($u, 0)->getTimestamp())['kwh'] ?? null;
    return count(array_unique(array_filter($uit, fn($x) => $x !== null))) > 1 ? $uit : null;
}
function lvTarieven(string $ids, bool $dag = false): array {
    $lijst = array_slice(array_values(array_unique(array_filter(explode(',', $ids), fn($x) => preg_match('/^[A-Za-z0-9*._:\-]{1,120}$/', $x)))), 0, 60);
    $uit = [];
    if ($lijst) foreach (lvAll('SELECT id, data FROM tarieven WHERE id IN (' . implode(',', array_fill(0, count($lijst), '?')) . ')', $lijst) as $r)
        if ($t = lvTariefNu($els = json_decode($r['data'], true) ?: [])) $uit[$r['id']] = $dag ? $t + ['dag' => lvTariefDag($els)] : $t;
    return ['tarieven' => (object)$uit];
}

// ------------------------------------------------------------------ live voorbeeld op de website

/** GET /api/palen?lat=&lon= : palen binnen 600 m, hooguit één verzoek per vak per minuut naar NDW. */
function lvPalenNabij(mixed $lat, mixed $lon): array {
    if (!is_numeric($lat) || !is_numeric($lon) || $lat < 50.5 || $lat > 53.8 || $lon < 3.0 || $lon > 7.5) throw new HttpError(400, 'Kies een plek in Nederland');
    $lat = (float)$lat; $lon = (float)$lon; $vak = lvVak($lat, $lon); $k = "nabij:$vak";
    $palen = lvNow() - kvAt($k) < 60 ? kvJson($k) : null;
    if ($palen === null) {
        $t = microtime(true); $r = lvHttp('GET', LV_NDW . '?bbox=' . lvVakBbox($vak), ['accept: application/geo+json'], null, 10);
        $palen = $r['status'] === 200 ? lvNdwLees($r['body']) : null; lvMeetHttp('ndw-palen', $r, $t, $palen !== null);
        if ($palen === null) throw new HttpError(502, 'De laadpaaldata is even niet bereikbaar');
        kvSet($k, lvJson($palen));
        db()->prepare("DELETE FROM kv WHERE k LIKE 'nabij:%' AND at < ?")->execute([lvNow() - 600]);
    }
    $uit = [];
    foreach ($palen as $p) {
        $m = (int)round(lvMeters($lat, $lon, $p['lat'], $p['lon']));
        if ($m <= 600 && $p['totaal'] > 0) $uit[] = ['naam' => $p['naam'], 'vrij' => $p['vrij'], 'totaal' => $p['totaal'], 'm' => $m];
    }
    usort($uit, fn($a, $b) => $a['m'] <=> $b['m']);
    return ['palen' => array_slice($uit, 0, 6), 'aantal' => count($uit), 'vrij' => count(array_filter($uit, fn($p) => $p['vrij'] > 0))];
}

// ------------------------------------------------------------------ beheer

function lvPalenBeheer(): array {
    $from = lvDaysAgo(29);
    return ['drukte' => lvDrukteBeheer(), 'apparaten' => (int)lvOne('SELECT COUNT(*) FROM volg_apparaten'),
        'favorieten' => (int)lvOne("SELECT COUNT(*) FROM volg WHERE soort = 'favoriet'"),
        'wachtNu' => (int)lvOne("SELECT COUNT(DISTINCT token) FROM volg WHERE soort IN ('wacht', 'groep') AND klaar = 0"),
        'palen' => (int)lvOne('SELECT COUNT(DISTINCT paal) FROM volg'),
        'tarieven' => (int)(kvGet('tarieven') ?? 0), 'tarievenAt' => kvAt('tarieven') ?: null,
        'laatste' => kvJson('palen_tick'), 'laatsteAt' => kvAt('palen_tick') ?: null,
        'meldingen' => array_map(fn($r) => ['day' => $r['day'], 'vrij' => (int)$r['v'], 'vol' => (int)$r['b'], 'fout' => (int)$r['f']],
            lvAll("SELECT day, SUM(CASE WHEN soort = 'vrij' THEN ok ELSE 0 END) AS v, SUM(CASE WHEN soort = 'vol' THEN ok ELSE 0 END) AS b, SUM(fout) AS f
                FROM paal_meldingen WHERE day >= ? GROUP BY day ORDER BY day", [$from]))];
}
