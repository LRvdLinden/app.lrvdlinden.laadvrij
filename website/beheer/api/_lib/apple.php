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
 * Apple: App Store Connect (Sales & Trends-downloads en de live versie per platform) en APNs (update-meldingen).
 *
 * Geheimen (config.php, namen zoals in LRvdLinden/app.lrvdlinden.secrets):
 *   APN_KEY_ID, APN_P8_CERT, TEAM_ID                         APNs-sleutel (.p8 met APNs-rechten, voor het hele team)
 *   KEY_ID_APPSTORE_CONNECT, ISSUER_ID_APPSTORE_CONNECT,
 *   APPSTORE_CONNECT_P8, VENDOR_APPSTORE_CONNECT              App Store Connect API-sleutel + vendornummer
 *
 * Update-meldingen: iOS (iPhone en iPad) en macOS elk apart. Pas als App Store Connect voor dat platform een nieuwe
 * versie op READY_FOR_SALE / READY_FOR_DISTRIBUTION zet, krijgen de apparaten van dát platform met een oudere build één
 * melding met de App Store-link. De eerste versie die het beheer ziet is alleen een nulpunt (geen melding).
 */
require_once __DIR__ . '/core.php';

const LV_PUSH_PLATFORMS = ['ios' => ['asc' => 'IOS', 'devices' => ['ios', 'ipados']], 'macos' => ['asc' => 'MAC_OS', 'devices' => ['macos']]];

// ------------------------------------------------------------------ APNs

function lvTeamId(): string { return setting('APN_TEAM_ID') ?: setting('TEAM_ID'); }
/** Sleutel voor Apple Kaarten in de Homey-widget (website/homey/kaart/). Een half uur geldig en alleen op laadvrij.lrvdlinden.app. */
function lvMapkit(): array {
    if (!lvHasKey(setting('MAPKITJS_KEY_ID'), lvTeamId(), setting('MAPKITJS_P8_CERT'))) throw new HttpError(503, 'Apple Kaarten is nog niet ingesteld');
    $nu = lvNow();
    return ['token' => lvEs256(['alg' => 'ES256', 'kid' => setting('MAPKITJS_KEY_ID'), 'typ' => 'JWT'],
        ['iss' => lvTeamId(), 'iat' => $nu, 'exp' => $nu + 1800, 'origin' => 'https://laadvrij.lrvdlinden.app'], setting('MAPKITJS_P8_CERT')), 'exp' => $nu + 1800];
}
function lvApnsConfigured(): bool { return lvHasKey(setting('APN_KEY_ID'), lvTeamId(), setting('APN_P8_CERT')); }
function lvApnsJwt(): string {
    $row = kvJson('apns_jwt');
    if ($row && lvNow() - (int)$row['at'] < 45 * 60 && ($row['kid'] ?? '') === setting('APN_KEY_ID')) return (string)$row['t'];
    $t = lvEs256(['alg' => 'ES256', 'kid' => setting('APN_KEY_ID')], ['iss' => lvTeamId(), 'iat' => lvNow()], setting('APN_P8_CERT'));
    kvSet('apns_jwt', lvJson(['t' => $t, 'at' => lvNow(), 'kid' => setting('APN_KEY_ID')]));
    return $t;
}

/** Eén melding naar één apparaat: ['ok','status','reason']. */
function lvApnsSend(array $device, array $payload, string $collapse = '', mixed $curl = null, string $topic = '', bool $background = false): array {
    if (!lvApnsConfigured()) return ['ok' => false, 'status' => 0, 'reason' => 'APNs niet ingesteld'];
    $host = $device['env'] === 'sandbox' ? 'https://api.sandbox.push.apple.com' : 'https://api.push.apple.com';
    try {
        // stille push (content-available): Apple eist push-type background en prioriteit 5
        $h = ['authorization: bearer ' . lvApnsJwt(), 'apns-topic: ' . ($topic !== '' ? $topic : (setting('APN_TOPIC') ?: LV_BUNDLE)),
            'apns-push-type: ' . ($background ? 'background' : 'alert'), 'apns-priority: ' . ($background ? '5' : '10'),
            'apns-expiration: ' . (lvNow() + ($background ? 3600 : 3 * 86400)), 'content-type: application/json'];
        if ($collapse !== '') $h[] = 'apns-collapse-id: ' . substr($collapse, 0, 64);
        $t = microtime(true); $r = lvHttp('POST', $host . '/3/device/' . $device['token'], $h, lvJson($payload), 15, true, $curl); lvMeetApns($r, $t);
        if ($r['error']) return ['ok' => false, 'status' => 0, 'reason' => substr($r['error'], 0, 80)];
        $reason = null;
        if ($r['status'] !== 200) $reason = json_decode($r['body'], true)['reason'] ?? null;
        return ['ok' => $r['status'] === 200, 'status' => $r['status'], 'reason' => $reason];
    } catch (Throwable $e) {
        return ['ok' => false, 'status' => 0, 'reason' => substr($e->getMessage(), 0, 80)];
    }
}
/** Een oud of verkeerd token (400, 410) is geen storing bij Apple; een geweigerde sleutel (403) of geen antwoord wel. */
function lvMeetApns(array $r, float $t): void { lvMeetHttp('apns', $r, $t, in_array($r['status'], [200, 400, 410], true)); }
function lvDeadToken(array $r): bool {
    return $r['status'] === 410 || in_array($r['reason'], ['BadDeviceToken', 'Unregistered', 'DeviceTokenNotForTopic'], true);
}

/**
 * De update-melding (de app is alleen Nederlands).
 */
function lvUpdatePayload(string $pf, string $version, ?string $locale = null): array {
    return ['aps' => ['alert' => ['title' => "Laadvrij $version staat klaar", 'body' => 'Tik om de nieuwe versie in de App Store te installeren.'],
            'sound' => 'default', 'thread-id' => 'laadvrij-update'],
        'type' => 'app_update', 'platform' => $pf, 'version' => $version, 'url' => lvStoreUrl()];
}

// ------------------------------------------------------------------ App Store Connect

function lvAscP8(): string {
    $p8 = setting('APPSTORE_CONNECT_P8') ?: setting('P8_APPSTORE_CONNECT');
    if ($p8 === '' && setting('KEY_ID_APPSTORE_CONNECT') !== '' && setting('KEY_ID_APPSTORE_CONNECT') === setting('APN_KEY_ID')) $p8 = setting('APN_P8_CERT');
    return $p8;
}
function lvAscConfigured(): bool { return lvHasKey(setting('KEY_ID_APPSTORE_CONNECT'), setting('ISSUER_ID_APPSTORE_CONNECT'), lvAscP8()); }
function lvVendor(): string { return setting('VENDOR_APPSTORE_CONNECT') ?: setting('VENDOR_NUMBER_APPSTORE_CONNECT'); }
function lvAscJwt(): string {
    $t = lvNow();
    return lvEs256(['alg' => 'ES256', 'kid' => setting('KEY_ID_APPSTORE_CONNECT'), 'typ' => 'JWT'],
        ['iss' => setting('ISSUER_ID_APPSTORE_CONNECT'), 'iat' => $t, 'exp' => $t + 15 * 60, 'aud' => 'appstoreconnect-v1'], lvAscP8());
}

/** Product Type Identifier → soort (apps: 1/3/7 iPhone, F iPad/universeel, T iPad, F1/F3/F7 Mac). */
function lvSalesKind(string $type): ?string {
    $t = strtoupper(trim($type));
    if (in_array($t, ['1', '1F', '1T', 'F1', '1E', '1EP', '1EU'], true)) return 'download';
    if (in_array($t, ['3', '3F', '3T', 'F3'], true)) return 'redownload';
    if (in_array($t, ['7', '7F', '7T', 'F7'], true)) return 'update';
    return null;
}
function lvSalesDevice(string $device, string $type): string {
    $d = strtolower(trim($device));
    if (in_array($d, ['iphone', 'ipod touch', 'ipod'], true)) return 'iPhone';
    if ($d === 'ipad') return 'iPad';
    if ($d === 'desktop' || $d === 'mac' || str_starts_with(strtoupper(trim($type)), 'F')) return 'Mac';
    if ($d === 'apple watch' || $d === 'watch') return 'Apple Watch';
    if ($d === 'apple tv') return 'Apple TV';
    if ($d === 'apple vision' || $d === 'vision') return 'Vision';
    return 'Overig';
}

/** SALES/SUMMARY-rapport (tab-gescheiden) → rijen van Laadvrij per apparaat/soort/versie/land. */
function lvParseSales(string $tsv): array {
    $lines = array_values(array_filter(preg_split('/\r?\n/', $tsv), fn($l) => trim($l) !== ''));
    if (!$lines) return [];
    $head = array_map(fn($h) => strtolower(trim($h)), explode("\t", $lines[0]));
    $col = fn(string $n) => ($i = array_search($n, $head, true)) === false ? -1 : $i;
    [$iType, $iUnits, $iDevice, $iParent, $iApple, $iSku, $iTitle, $iVer, $iCountry] = [$col('product type identifier'), $col('units'),
        $col('device'), $col('parent identifier'), $col('apple identifier'), $col('sku'), $col('title'), $col('version'), $col('country code')];
    if ($iType < 0 || $iUnits < 0) return [];
    $appleId = lvAppId();
    $sum = [];
    foreach (array_slice($lines, 1) as $line) {
        $c = explode("\t", $line);
        $g = fn(int $i) => $i >= 0 ? trim($c[$i] ?? '') : '';
        if ($g($iParent) !== '') continue; // in-app aankopen
        $isOurs = $iApple >= 0 && $appleId !== '' ? $g($iApple) === $appleId
            : (strtolower($g($iSku)) === strtolower(LV_BUNDLE) || strtolower($g($iTitle)) === 'laadvrij');
        if (!$isOurs) continue;
        $kind = lvSalesKind($g($iType));
        $units = (int)$g($iUnits);
        if (!$kind || $units === 0) continue;
        $device = lvSalesDevice($g($iDevice), $g($iType));
        $version = $g($iVer) !== '' ? substr($g($iVer), 0, 32) : '?';
        $country = strtoupper(substr($g($iCountry), 0, 2)) ?: '??';
        $k = "$device|$kind|$version|$country";
        $sum[$k] ??= ['device' => $device, 'kind' => $kind, 'version' => $version, 'country' => $country, 'units' => 0];
        $sum[$k]['units'] += $units;
    }
    return array_values($sum);
}

/** Dagen (nieuwste eerst) waarvan het rapport nog opgehaald moet worden. */
function lvDaysToFetch(string $today, array $have, int $back = 365, int $max = 10): array {
    $out = [];
    $t = strtotime($today . 'T00:00:00Z');
    for ($i = 1; $i <= $back && count($out) < $max; $i++) {
        $d = gmdate('Y-m-d', $t - $i * 86400);
        if (!isset($have[$d])) $out[] = $d;
    }
    return $out;
}

/** Ontbrekende dagrapporten ophalen (max. 10 per keer, tot een jaar terug). */
function lvSyncSales(bool $force = false): array {
    if (!lvAscConfigured() || lvVendor() === '') return ['skipped' => 'App Store Connect niet ingesteld'];
    if (!$force && lvNow() - kvAt('asc_sync') < 3600) return ['skipped' => 'recent'];
    kvSet('asc_sync', (string)lvNow());
    $have = kvJson('asc_days') ?? [];
    $today = lvDay();
    $todo = lvDaysToFetch($today, $have);
    if (!$todo) return ['fetched' => 0];
    $jwt = lvAscJwt();
    $fetched = 0; $errors = [];
    foreach ($todo as $day) {
        $q = http_build_query(['filter[frequency]' => 'DAILY', 'filter[reportDate]' => $day, 'filter[reportSubType]' => 'SUMMARY',
            'filter[reportType]' => 'SALES', 'filter[vendorNumber]' => lvVendor(), 'filter[version]' => '1_1']);
        $r = lvHttp('GET', 'https://api.appstoreconnect.apple.com/v1/salesReports?' . $q, ['authorization: Bearer ' . $jwt, 'accept: application/a-gzip'], null, 40);
        $age = (int)round((strtotime($today) - strtotime($day)) / 86400);
        if ($r['status'] === 404) { if ($age >= 3) $have[$day] = 1; continue; } // geen rapport: geen downloads die dag
        if ($r['status'] !== 200) { $errors[] = "$day: HTTP {$r['status']}"; if ($r['status'] === 401 || $r['status'] === 403) break; continue; }
        $tsv = @gzdecode($r['body']);
        if ($tsv === false) $tsv = $r['body'];
        db()->beginTransaction();
        db()->prepare('DELETE FROM asc_sales WHERE day = ?')->execute([$day]);
        foreach (lvParseSales($tsv) as $row) lvUpsert('asc_sales', ['day' => $day] + $row, ['day', 'device', 'kind', 'version', 'country'], ['units']);
        db()->commit();
        if ($age >= 2) $have[$day] = 1; // de laatste dagen kunnen nog veranderen
        $fetched++;
    }
    $cut = gmdate('Y-m-d', strtotime($today) - 400 * 86400);
    $have = array_filter($have, fn($v, $d) => $d > $cut, ARRAY_FILTER_USE_BOTH);
    kvSet('asc_days', lvJson($have));
    kvSet('asc_sync_result', lvJson(['fetched' => $fetched, 'errors' => $errors, 'at' => lvNow()]));
    return ['fetched' => $fetched, 'errors' => $errors];
}

function lvVersionCmp(string $a, string $b): int {
    $x = array_map('intval', explode('.', $a)); $y = array_map('intval', explode('.', $b));
    for ($i = 0; $i < 4; $i++) if (($x[$i] ?? 0) !== ($y[$i] ?? 0)) return ($x[$i] ?? 0) <=> ($y[$i] ?? 0);
    return 0;
}

/** Nieuwste versie van één platform (IOS of MAC_OS) die live is in de App Store, met build; null als er geen is. */
function lvAscLive(string $ascPlatform, string $jwt): ?array {
    $url = 'https://api.appstoreconnect.apple.com/v1/apps/' . lvAppId() . '/appStoreVersions?filter[platform]=' . $ascPlatform
        . '&limit=10&include=build&fields[builds]=version&fields[appStoreVersions]=versionString,appStoreState,appVersionState,build';
    $r = lvHttp('GET', $url, ['authorization: Bearer ' . $jwt], null, 20);
    if ($r['status'] !== 200) throw new RuntimeException("App Store Connect $ascPlatform HTTP {$r['status']}");
    $j = json_decode($r['body'], true) ?: [];
    $builds = [];
    foreach ($j['included'] ?? [] as $i) if (($i['type'] ?? '') === 'builds') $builds[$i['id']] = $i['attributes']['version'] ?? null;
    $live = array_values(array_filter($j['data'] ?? [], fn($v) => in_array($v['attributes']['appStoreState'] ?? '', ['READY_FOR_SALE', 'READY_FOR_DISTRIBUTION'], true)
        || ($v['attributes']['appVersionState'] ?? '') === 'READY_FOR_DISTRIBUTION'));
    usort($live, fn($a, $b) => lvVersionCmp($b['attributes']['versionString'], $a['attributes']['versionString']));
    $states = array_map(fn($v) => ['version' => $v['attributes']['versionString'] ?? '?', 'state' => $v['attributes']['appVersionState'] ?? $v['attributes']['appStoreState'] ?? '?'],
        array_slice($j['data'] ?? [], 0, 3));
    if (!$live) return ['version' => null, 'build' => null, 'states' => $states];
    $v = $live[0];
    $bid = $v['relationships']['build']['data']['id'] ?? null;
    return ['version' => $v['attributes']['versionString'], 'build' => $bid && is_numeric($builds[$bid] ?? null) ? (int)$builds[$bid] : null, 'states' => $states];
}

function lvAutoPush(): bool { $v = kvGet('apple_push_auto'); return $v === null ? setting('APPLE_PUSH_AUTO') !== '0' : $v === '1'; }

/**
 * Controleert per platform de live versie. Nieuw (andere versie/build dan bij de vorige melding)? Dan een melding naar de
 * apparaten van dat platform met een oudere build. Met automatisch versturen uit: alleen 'klaar om te versturen'.
 */
function lvAppleCheck(bool $force = false): array {
    if (!lvAscConfigured()) return ['skipped' => 'App Store Connect niet ingesteld'];
    if (!$force && lvNow() - kvAt('apple_check') < 15 * 60) return ['skipped' => 'recent'];
    if (lvAppId() === '') return ['skipped' => 'Laadvrij staat nog niet in App Store Connect (APP_STORE_ID)'];
    kvSet('apple_check', (string)lvNow());
    $jwt = lvAscJwt();
    $out = [];
    foreach (LV_PUSH_PLATFORMS as $pf => $cfg) {
        try { $live = lvAscLive($cfg['asc'], $jwt); }
        catch (Throwable $e) { $out[$pf] = ['error' => $e->getMessage()]; continue; }
        $prev = kvJson("apple_live:$pf");
        $since = $prev && ($prev['version'] ?? null) === $live['version'] && ($prev['build'] ?? null) === $live['build'] ? ($prev['since'] ?? lvNow()) : lvNow();
        kvSet("apple_live:$pf", lvJson($live + ['since' => $since, 'checked' => lvNow()]));
        if (!$live['version']) { $out[$pf] = ['live' => null]; continue; }
        $key = $live['version'] . ' (' . ($live['build'] ?? '?') . ')';
        $pushed = kvGet("apple_pushed:$pf");
        if ($pushed === $key) { $out[$pf] = ['live' => $key, 'new' => false]; continue; }
        if ($pushed === null) { kvSet("apple_pushed:$pf", $key); $out[$pf] = ['live' => $key, 'baseline' => true]; continue; }
        // stats.lrvdlinden.app verstuurt de update-melding (en meldt LRbeheer); hier alleen bijhouden.
        if (function_exists('lvStatsOn') && lvStatsOn()) { kvSet("apple_pushed:$pf", $key); kvDel("apple_pending:$pf"); $out[$pf] = ['live' => $key, 'via' => 'stats']; continue; }
        if (!lvAutoPush() || !lvApnsConfigured()) {
            if (kvGet("apple_pending:$pf") !== $key && function_exists('lvAdminNotify'))
                lvAdminNotify('live', ($pf === 'macos' ? 'Mac' : 'iPhone/iPad') . " $key is live", 'De update-melding staat klaar om te versturen.', 'updates');
            kvSet("apple_pending:$pf", $key);
            $out[$pf] = ['live' => $key, 'pending' => true];
            continue;
        }
        $run = lvQueueUpdate($pf, $live['version'], $live['build'], 'auto');
        kvSet("apple_pushed:$pf", $key);
        kvDel("apple_pending:$pf");
        $out[$pf] = ['live' => $key, 'run' => $run];
        if (function_exists('lvAdminNotify')) lvAdminNotify('live', ($pf === 'macos' ? 'Mac' : 'iPhone/iPad') . " $key is live",
            "Update-melding gaat naar {$run['recipients']} apparaten.", 'updates');
    }
    kvSet('apple_check_result', lvJson($out + ['at' => lvNow()]));
    return $out;
}

/** Zet een update-melding klaar voor alle apparaten van het platform met een oudere build. Geeft de run terug. */
function lvQueueUpdate(string $pf, string $version, ?int $build, string $kind): array {
    $devs = LV_PUSH_PLATFORMS[$pf]['devices'];
    $in = implode(',', array_fill(0, count($devs), '?'));
    $rows = lvAll("SELECT token, version, build FROM apple_devices WHERE enabled = 1 AND platform IN ($in)", $devs);
    $tokens = [];
    foreach ($rows as $d) {
        if ($build !== null && $d['build'] !== null && (int)$d['build'] >= $build) continue;
        if ($build === null && $d['version'] !== null && lvVersionCmp((string)$d['version'], $version) >= 0) continue;
        $tokens[] = $d['token'];
    }
    db()->prepare('INSERT INTO push_runs (at, platform, version, build, kind, recipients) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([lvNow(), $pf, $version, $build, $kind, count($tokens)]);
    $id = (int)db()->lastInsertId();
    $ins = db()->prepare(lvUpsertSql('push_queue', ['run_id', 'token'], ['run_id', 'token']));
    foreach ($tokens as $t) $ins->execute([$id, $t]);
    return ['id' => $id, 'platform' => $pf, 'version' => $version, 'build' => $build, 'recipients' => count($tokens)];
}

/** Verstuurt de wachtrij (binnen een tijdsbudget; de rest volgt bij de volgende tik). */
function lvDrainQueue(int $budget = 20): array {
    if (!lvApnsConfigured()) return ['skipped' => 'APNs niet ingesteld'];
    $end = microtime(true) + $budget;
    $sent = 0; $ok = 0;
    $curl = curl_init();
    $runs = [];
    while (microtime(true) < $end) {
        $batch = lvAll('SELECT q.run_id, q.token, r.platform AS pf, r.version, d.env, d.locale, d.platform FROM push_queue q
            JOIN push_runs r ON r.id = q.run_id LEFT JOIN apple_devices d ON d.token = q.token ORDER BY q.run_id LIMIT 50');
        if (!$batch) break;
        foreach ($batch as $b) {
            if (microtime(true) >= $end) break;
            db()->prepare('DELETE FROM push_queue WHERE run_id = ? AND token = ?')->execute([$b['run_id'], $b['token']]);
            if ($b['env'] === null) continue; // apparaat inmiddels weg
            $res = lvApnsSend(['token' => $b['token'], 'env' => $b['env']], lvUpdatePayload($b['pf'], $b['version'], $b['locale']), 'laadvrij-update-' . $b['pf'], $curl);
            lvLogPush((int)$b['run_id'], $b, $res);
            $sent++; if ($res['ok']) $ok++;
            $runs[(int)$b['run_id']] = true;
        }
    }
    curl_close($curl);
    return ['sent' => $sent, 'ok' => $ok, 'runs' => array_keys($runs)];
}

function lvLogPush(int $runId, array $device, array $res): void {
    db()->prepare('INSERT INTO push_log (run_id, at, platform, token_end, env, status, reason, ok) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$runId, lvNow(), $device['platform'] ?? null, substr((string)$device['token'], -8), $device['env'] ?? null, $res['status'], $res['reason'], $res['ok'] ? 1 : 0]);
    if ($runId > 0) db()->prepare('UPDATE push_runs SET ' . ($res['ok'] ? 'ok = ok + 1' : 'failed = failed + 1') . ' WHERE id = ?')->execute([$runId]);
    if (!$res['ok'] && lvDeadToken($res)) db()->prepare('UPDATE apple_devices SET enabled = 0, fails = fails + 1 WHERE token = ?')->execute([$device['token']]);
}

/** Testmelding naar één apparaat (op het einde van het token gekozen in het beheer). */
function lvTestPush(string $tokenEnd): array {
    if (!preg_match('/^[0-9a-f]{6,12}$/', $tokenEnd)) throw new HttpError(400, 'Kies een apparaat');
    $d = lvAll('SELECT token, platform, env, locale, version FROM apple_devices WHERE token LIKE ? ORDER BY last_seen DESC LIMIT 1', ['%' . $tokenEnd]);
    if (!$d) throw new HttpError(404, 'Apparaat niet gevonden');
    $d = $d[0];
    $pf = $d['platform'] === 'macos' ? 'macos' : 'ios';
    $live = kvJson("apple_live:$pf");
    $v = (string)($live['version'] ?? $d['version'] ?? '1.0');
    $payload = lvUpdatePayload($pf, $v, $d['locale']);
    $payload['aps']['alert']['title-loc-args'] = ["$v (test)"];
    $res = lvApnsSend($d, $payload);
    db()->prepare('INSERT INTO push_runs (at, platform, version, build, kind, recipients) VALUES (?, ?, ?, NULL, ?, 1)')
        ->execute([lvNow(), $pf, (string)($live['version'] ?? '-'), 'test']);
    lvLogPush((int)db()->lastInsertId(), $d, $res);
    return $res;
}
