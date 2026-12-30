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
 * Beheer (achter inlog met BEHEER_USER / BEHEER_PASSWORD, de gedeelde beheer-inlog van LRbeheer). Token: HMAC-gesigneerd,
 * 30 dagen geldig, zelfde vorm als api.a-alerts.nl. Wijzigen van het wachtwoord logt iedereen uit.
 */
require_once __DIR__ . '/public.php';
require_once __DIR__ . '/navi.php';
require_once __DIR__ . '/navibeheer.php';
require_once __DIR__ . '/apple.php';

function lvClientKey(): string { return hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'x')); } // alleen gehasht, voor de inlogrem
function lvHmacKey(): string { return hash('sha256', 'laadvrijbeheer|' . setting('BEHEER_USER') . '|' . setting('BEHEER_PASSWORD'), true); }

function lvLogin(array $b): array {
    if (!lvBeheerConfigured()) throw new HttpError(503, 'Beheer is nog niet ingesteld (BEHEER_USER / BEHEER_PASSWORD)');
    $key = 'login_fail:' . substr(lvClientKey(), 0, 32);
    $f = kvGet($key);
    $recent = $f !== null && lvNow() - kvAt($key) < 15 * 60 ? (int)$f : 0;
    if ($recent >= 8) throw new HttpError(429, 'Te veel pogingen. Probeer het over een kwartier opnieuw.');
    $userOk = mb_strtolower(trim((string)($b['user'] ?? ''))) === mb_strtolower(setting('BEHEER_USER'));
    $passOk = hash_equals(hash('sha256', setting('BEHEER_PASSWORD')), hash('sha256', (string)($b['password'] ?? '')));
    if (!$userOk || !$passOk) { kvSet($key, (string)($recent + 1)); throw new HttpError(401, 'Gebruikersnaam of wachtwoord klopt niet'); }
    kvDel($key);
    $exp = lvNow() + 30 * 86400;
    $payload = lvB64url(json_encode(['u' => setting('BEHEER_USER'), 'exp' => $exp]));
    return ['token' => $payload . '.' . lvB64url(hash_hmac('sha256', $payload, lvHmacKey(), true)), 'user' => setting('BEHEER_USER'),
        'expires' => gmdate('Y-m-d\TH:i:s.000\Z', $exp)];
}

function lvRequireAdmin(): void {
    if (!lvBeheerConfigured()) throw new HttpError(503, 'Beheer is nog niet ingesteld');
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
    $p = explode('.', $token);
    if (count($p) !== 2 || $p[0] === '' || $p[1] === '') throw new HttpError(401, 'Niet ingelogd');
    $sig = base64_decode(strtr($p[1], '-_', '+/'), false);
    if (!is_string($sig) || !hash_equals(hash_hmac('sha256', $p[0], lvHmacKey(), true), $sig)) throw new HttpError(401, 'Sessie ongeldig');
    $d = json_decode((string)base64_decode(strtr($p[0], '-_', '+/')), true);
    if (!is_array($d) || ($d['exp'] ?? 0) < lvNow()) throw new HttpError(401, 'Sessie verlopen');
}

const LV_DEVICE_PLATFORM = ['iPhone' => 'ios', 'iPad' => 'ipados', 'Mac' => 'macos', 'Apple Watch' => 'watchos'];

/** GET /api/beheer/overview?days=30 — alles voor het dashboard. */
function lvOverview(int $days): array {
    $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;
    $from = lvDaysAgo($days - 1);
    $today = lvDay();

    // dagen-as
    $perDay = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = lvDaysAgo($i);
        $perDay[$d] = ['day' => $d, 'ios' => 0, 'ipados' => 0, 'macos' => 0, 'watchos' => 0, 'other' => 0,
            'updates' => 0, 'androidClicks' => 0, 'androidActive' => 0, 'androidNew' => 0];
    }

    // Apple (App Store Connect)
    $apple = ['downloads' => 0, 'redownloads' => 0, 'updates' => 0];
    $applePerPlatform = [];
    foreach (lvAll('SELECT day, device, kind, SUM(units) AS n FROM asc_sales WHERE day >= ? GROUP BY day, device, kind', [$from]) as $r) {
        $n = (int)$r['n'];
        $apple[$r['kind'] === 'download' ? 'downloads' : ($r['kind'] === 'redownload' ? 'redownloads' : 'updates')] += $n;
        $pf = LV_DEVICE_PLATFORM[$r['device']] ?? 'other';
        if ($r['kind'] === 'update') { if (isset($perDay[$r['day']])) $perDay[$r['day']]['updates'] += $n; continue; }
        if ($r['kind'] !== 'download') continue;
        $applePerPlatform[$pf] = ($applePerPlatform[$pf] ?? 0) + $n;
        if (isset($perDay[$r['day']])) $perDay[$r['day']][$pf] += $n;
    }
    $appleVersions = array_map(fn($r) => ['version' => (string)$r['version'], 'downloads' => (int)$r['d'], 'updates' => (int)$r['u']],
        lvAll("SELECT version, SUM(CASE WHEN kind = 'download' THEN units ELSE 0 END) AS d, SUM(CASE WHEN kind = 'update' THEN units ELSE 0 END) AS u
               FROM asc_sales WHERE day >= ? GROUP BY version", [$from]));
    usort($appleVersions, fn($a, $b) => lvVersionCmp((string)$b['version'], (string)$a['version']));
    $countries = array_map(fn($r) => ['country' => (string)$r['country'], 'downloads' => (int)$r['n']],
        lvAll("SELECT country, SUM(units) AS n FROM asc_sales WHERE day >= ? AND kind = 'download' GROUP BY country ORDER BY n DESC LIMIT 12", [$from]));

    // Website-kliks
    $clicks = ['total' => 0, 'perPlatform' => [], 'perPage' => []];
    foreach (lvAll('SELECT day, platform, SUM(n) AS n FROM track_daily WHERE day >= ? AND event = ? GROUP BY day, platform', [$from, 'download_click']) as $r) {
        $clicks['total'] += (int)$r['n'];
        $clicks['perPlatform'][$r['platform']] = ($clicks['perPlatform'][$r['platform']] ?? 0) + (int)$r['n'];
        if ($r['platform'] === 'android' && isset($perDay[$r['day']])) $perDay[$r['day']]['androidClicks'] += (int)$r['n'];
    }
    $clicks['perPage'] = array_map(fn($r) => ['page' => $r['page'], 'lang' => $r['lang'], 'platform' => $r['platform'], 'n' => (int)$r['n']],
        lvAll('SELECT page, lang, platform, SUM(n) AS n FROM track_daily WHERE day >= ? GROUP BY page, lang, platform ORDER BY n DESC LIMIT 20', [$from]));

    // Android-installaties (ping)
    foreach (lvAll("SELECT day, COUNT(*) AS n FROM install_days WHERE day >= ? AND platform = 'android' GROUP BY day", [$from]) as $r)
        if (isset($perDay[$r['day']])) $perDay[$r['day']]['androidActive'] = (int)$r['n'];
    foreach (lvAll("SELECT first_seen FROM installs WHERE platform = 'android' AND first_seen >= ?", [lvNow() - $days * 86400 - 86400]) as $r) {
        $d = lvDay((int)$r['first_seen']);
        if (isset($perDay[$d])) $perDay[$d]['androidNew']++;
    }
    $t7 = lvNow() - 7 * 86400; $t30 = lvNow() - 30 * 86400;
    $androidVersions = array_map(fn($r) => ['versionName' => (string)($r['version_name'] ?? '?'), 'versionCode' => $r['version_code'] === null ? null : (int)$r['version_code'],
        'active7' => (int)$r['a7'], 'active30' => (int)$r['a30'], 'installs' => (int)$r['n']],
        lvAll("SELECT version_name, version_code, COUNT(*) AS n, SUM(CASE WHEN last_seen >= ? THEN 1 ELSE 0 END) AS a7,
               SUM(CASE WHEN last_seen >= ? THEN 1 ELSE 0 END) AS a30 FROM installs WHERE platform = 'android'
               GROUP BY version_name, version_code ORDER BY version_code DESC", [$t7, $t30]));
    $versionDays = array_map(fn($r) => ['day' => $r['day'], 'versionName' => (string)($r['version_name'] ?? '?'), 'n' => (int)$r['n']],
        lvAll("SELECT day, version_name, COUNT(*) AS n FROM install_days WHERE day >= ? AND platform = 'android' GROUP BY day, version_name ORDER BY day", [$from]));
    $android = [
        'installs' => (int)lvOne("SELECT COUNT(*) FROM installs WHERE platform = 'android'"),
        'active7' => (int)lvOne("SELECT COUNT(*) FROM installs WHERE platform = 'android' AND last_seen >= ?", [$t7]),
        'active30' => (int)lvOne("SELECT COUNT(*) FROM installs WHERE platform = 'android' AND last_seen >= ?", [$t30]),
        'clicks' => $clicks['perPlatform']['android'] ?? 0,
    ];

    // Platform-overzicht (downloads uit App Store Connect, Android = downloadkliks op de website)
    $platforms = [];
    foreach (['ios', 'ipados', 'macos', 'watchos'] as $pf) $platforms[] = ['platform' => $pf, 'downloads' => $applePerPlatform[$pf] ?? 0, 'source' => 'appstoreconnect'];
    $platforms[] = ['platform' => 'android', 'downloads' => $android['clicks'], 'source' => 'website'];

    $appleDevices = array_map(fn($r) => ['platform' => $r['platform'], 'version' => $r['version'] === null ? null : (string)$r['version'], 'build' => $r['build'] === null ? null : (int)$r['build'], 'n' => (int)$r['n']],
        lvAll('SELECT platform, version, build, COUNT(*) AS n FROM apple_devices WHERE enabled = 1 GROUP BY platform, version, build ORDER BY build DESC'));

    return [
        'generated' => gmdate('c'), 'days' => $days, 'today' => $today,
        'status' => lvStatus(),
        'totals' => ['appleDownloads' => $apple['downloads'], 'appleRedownloads' => $apple['redownloads'], 'appleUpdates' => $apple['updates'],
            'androidClicks' => $android['clicks'], 'androidInstalls' => $android['installs'], 'androidActive7' => $android['active7'],
            'androidActive30' => $android['active30'], 'websiteClicks' => $clicks['total'],
            'appleDevices' => (int)lvOne('SELECT COUNT(*) FROM apple_devices WHERE enabled = 1')],
        'platforms' => $platforms,
        'perDay' => array_values($perDay),
        'appleVersions' => $appleVersions,
        'countries' => $countries,
        'androidVersions' => $androidVersions,
        'androidVersionDays' => $versionDays,
        'clicks' => ['total' => $clicks['total'], 'perPlatform' => (object)$clicks['perPlatform'], 'perPage' => $clicks['perPage']],
        'appleDevices' => $appleDevices,
        'live' => lvLiveInfo(),
        'android' => lvAndroidLatest(),
        'adoption' => lvAdoption(),
        'delivery' => lvDelivery(),
        'website' => lvWebsiteStats($days),
        'counts' => ['openFeedback' => (int)lvOne('SELECT COUNT(*) FROM feedback WHERE handled = 0'),
            'unansweredReviews' => (int)lvOne('SELECT COUNT(*) FROM reviews WHERE response_id IS NULL'),
            'ratings' => kvJson('ratings') ?? []],
    ];
}

function lvStatus(): array {
    $sales = kvJson('asc_sync_result');
    return ['db' => db_driver(), 'apns' => lvApnsConfigured(), 'appStoreConnect' => lvAscConfigured(), 'vendor' => lvVendor() !== '',
        'lastTick' => kvAt('tick') ?: null, 'lastSalesSync' => kvAt('asc_sync') ?: null,
        'salesLastDay' => lvOne('SELECT MAX(day) FROM asc_sales') ?: null, 'salesErrors' => $sales['errors'] ?? [],
        'lastAppleCheck' => kvAt('apple_check') ?: null, 'autoPush' => lvAutoPush(),
        'cron' => setting('CRON_SECRET') !== '' ? 'secret' : 'auto', 'stats' => lvStatsStatus()];
}

function lvLiveInfo(): array {
    $out = [];
    foreach (array_keys(LV_PUSH_PLATFORMS) as $pf) {
        $out[$pf] = ['live' => kvJson("apple_live:$pf"), 'pushed' => kvGet("apple_pushed:$pf"), 'pending' => kvGet("apple_pending:$pf")];
    }
    return $out;
}

/** GET /api/beheer/android — huidige versie, bron, android.json van laadvrij.lrvdlinden.app en de beheer-versie. */
function lvAndroidAdmin(): array {
    return ['current' => lvAndroidLatest(), 'override' => kvJson('android_latest'), 'remote' => lvAndroidRemote(true),
        'remoteStatus' => kvJson('android_remote_status'), 'manifest' => LV_ANDROID_JSON, 'extra' => lvAndroidExtra()];
}
/** POST /api/beheer/android {versionName, versionCode, url, size?, sha256?, published?, minSdk?, notes:{nl,en}} of {reset:true}. */
function lvAndroidSet(array $b): array {
    if (!empty($b['reset'])) { kvDel('android_latest'); return lvAndroidAdmin(); }
    // Alleen minimumversie / dringende tekst / notities? Dan blijft de versie zelf zoals hij is.
    if (array_key_exists('minVersionCode', $b) || array_key_exists('urgent', $b) || array_key_exists('notesFor', $b)) {
        lvAndroidExtraSet($b);
        if (!array_key_exists('versionCode', $b)) return lvAndroidAdmin();
    }
    $v = lvAndroidValidate($b);
    if (!$v) throw new HttpError(400, 'Controleer versie, versionCode (≥ 1) en de URL (https://laadvrij.lrvdlinden.app/….apk)');
    kvSet('android_latest', lvJson($v));
    return lvAndroidAdmin();
}

/** GET /api/beheer/apple — live versies, meldingen, apparaten, runs en log. */
function lvAppleAdmin(): array {
    $devices = array_map(fn($r) => ['tokenEnd' => substr($r['token'], -8), 'platform' => $r['platform'], 'env' => $r['env'], 'version' => $r['version'],
        'build' => $r['build'] === null ? null : (int)$r['build'], 'locale' => $r['locale'], 'lastSeen' => (int)$r['last_seen'], 'enabled' => (bool)$r['enabled']],
        lvAll('SELECT token, platform, env, version, build, locale, last_seen, enabled FROM apple_devices ORDER BY last_seen DESC LIMIT 100'));
    $runs = array_map(fn($r) => ['id' => (int)$r['id'], 'at' => (int)$r['at'], 'platform' => $r['platform'], 'version' => (string)$r['version'],
        'build' => $r['build'] === null ? null : (int)$r['build'], 'kind' => $r['kind'], 'recipients' => (int)$r['recipients'], 'ok' => (int)$r['ok'], 'failed' => (int)$r['failed']],
        lvAll('SELECT id, at, platform, version, build, kind, recipients, ok, failed FROM push_runs ORDER BY id DESC LIMIT 30'));
    $log = array_map(fn($r) => ['runId' => (int)$r['run_id'], 'at' => (int)$r['at'], 'platform' => $r['platform'], 'tokenEnd' => $r['token_end'], 'env' => $r['env'],
        'status' => $r['status'] === null ? null : (int)$r['status'], 'reason' => $r['reason'], 'ok' => (bool)$r['ok']],
        lvAll('SELECT run_id, at, platform, token_end, env, status, reason, ok FROM push_log ORDER BY id DESC LIMIT 100'));
    $counts = array_map(fn($r) => ['platform' => $r['platform'], 'env' => $r['env'], 'n' => (int)$r['n']],
        lvAll('SELECT platform, env, COUNT(*) AS n FROM apple_devices WHERE enabled = 1 GROUP BY platform, env'));
    return ['live' => lvLiveInfo(), 'autoPush' => lvAutoPush(), 'apns' => lvApnsConfigured(), 'appStoreConnect' => lvAscConfigured(),
        'queued' => (int)lvOne('SELECT COUNT(*) FROM push_queue'), 'devices' => $devices,
        'counts' => $counts,
        'runs' => $runs, 'log' => $log, 'lastCheck' => kvJson('apple_check_result'), 'storeUrl' => lvStoreUrl(), 'appStoreId' => lvAppId()];
}

/**
 * POST /api/beheer/apple/send {platform[, version, build]}: update-melding naar het platform. Zonder version de live
 * versie uit App Store Connect; met version (bv. "1.0.1", build optioneel) handmatig, ook als App Store Connect (nog)
 * niets weet. Alleen apparaten met een oudere build/versie krijgen hem.
 */
function lvAppleSendNow(array $b): array {
    $pf = (string)($b['platform'] ?? '');
    if (!isset(LV_PUSH_PLATFORMS[$pf])) throw new HttpError(400, 'Kies ios of macos');
    if (!lvApnsConfigured()) throw new HttpError(503, 'APNs is niet ingesteld (APN_KEY_ID / APN_P8_CERT / TEAM_ID)');
    $manual = trim((string)($b['version'] ?? ''));
    if ($manual !== '') {
        if (!preg_match('/^\d+(\.\d+){0,3}$/', $manual)) throw new HttpError(400, 'Versie als 1.0.1');
        $build = is_numeric($b['build'] ?? null) && (int)$b['build'] > 0 ? (int)$b['build'] : null;
        $live = ['version' => $manual, 'build' => $build];
    } else {
        $live = kvJson("apple_live:$pf");
        if (!$live || empty($live['version'])) throw new HttpError(409, 'Geen live versie bekend. Vul een versie in of controleer eerst App Store Connect.');
    }
    $run = lvQueueUpdate($pf, (string)$live['version'], isset($live['build']) ? (int)$live['build'] : null, 'handmatig');
    kvSet("apple_pushed:$pf", $live['version'] . ' (' . ($live['build'] ?? '?') . ')');
    kvDel("apple_pending:$pf");
    $drain = lvDrainQueue(20);
    return ['run' => $run, 'drain' => $drain];
}

// ------------------------------------------------------------------ tikken (cron of vanzelf)

/** Achtergrondwerk: verkoopcijfers, live versies + meldingen, android.json, opruimen. Hooguit één tegelijk. */
function lvTick(bool $force = false): array {
    $lock = kvGet('tick_lock');
    if (!$force && $lock !== null && lvNow() - (int)$lock < 120) return ['skipped' => 'bezig'];
    kvSet('tick_lock', (string)lvNow());
    $out = [];
    foreach (['apple' => fn() => lvAppleCheck($force), 'queue' => fn() => lvDrainQueue(25), 'sales' => fn() => lvSyncSales($force),
                 'android' => function () use ($force) { $r = lvAndroidRemote($force) ? 'ok' : 'geen android.json'; lvAndroidWatch(); return $r; },
                 'feedback' => fn() => lvSyncFeedback($force), 'reviews' => fn() => lvSyncReviews($force),
                 'testflight' => fn() => isset(lvTestflight($force)['error']) ? 'fout' : 'ok', 'report' => fn() => lvMaybeWeekReport(),
                 'statsProef' => fn() => lvStatsProef(), 'stats' => fn() => lvStatsMigrate(), 'tarieven' => fn() => lvTarievenImport($force),
                 'opruimen' => function () { lvReisOpruimen(); lvWegOpruimen(); return 'ok'; }] as $k => $fn) {
        try { $out[$k] = $fn(); } catch (Throwable $e) { $out[$k] = ['error' => $e->getMessage()]; }
        $err = is_array($out[$k]) ? ($out[$k]['error'] ?? null) : null;
        if (is_string($err)) lvNotifyError($k, $err);
    }
    foreach (['ios', 'macos'] as $pf) if (is_string($out['apple'][$pf]['error'] ?? null)) lvNotifyError("App Store Connect ($pf)", $out['apple'][$pf]['error']);
    foreach (($out['sales']['errors'] ?? []) as $e) if (is_string($e)) lvNotifyError('verkoopcijfers', $e);
    if (lvNow() - kvAt('prune') > 86400) {
        db()->prepare('DELETE FROM install_days WHERE day < ?')->execute([lvDaysAgo(400)]);
        db()->prepare('DELETE FROM track_daily WHERE day < ?')->execute([lvDaysAgo(800)]);
        db()->prepare('DELETE FROM push_log WHERE at < ?')->execute([lvNow() - 90 * 86400]);
        db()->prepare('DELETE FROM apple_devices WHERE last_seen < ?')->execute([lvNow() - 180 * 86400]);
        lvCleanDevices();
        db()->prepare('DELETE FROM page_daily WHERE day < ?')->execute([lvDaysAgo(800)]);
        foreach (['bron_dag', 'navi_dag'] as $t) db()->prepare("DELETE FROM $t WHERE dag < ?")->execute([lvDaysAgo(400)]);
        db()->prepare('DELETE FROM admin_notices WHERE at < ?')->execute([lvNow() - 180 * 86400]);
        kvSet('prune', (string)lvNow());
    }
    kvSet('tick', (string)lvNow());
    kvDel('tick_lock');
    return $out;
}
/** Zonder cron: na een antwoord vanzelf een tik als de vorige meer dan 15 minuten geleden was. */
function lvMaybeTick(): void {
    if (lvNow() - kvAt('tick') < 15 * 60) return;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    ignore_user_abort(true);
    @set_time_limit(90);
    try { lvTick(); } catch (Throwable $e) { error_log('[laadvrij-beheer tick] ' . $e->getMessage()); }
}
