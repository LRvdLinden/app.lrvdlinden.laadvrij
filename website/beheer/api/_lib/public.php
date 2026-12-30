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
 * Openbare endpoints (CORS open, geen persoonsgegevens), volgens het contract tussen de Laadvrij-agents:
 *   POST /api/track            klik op de website (download_click …)
 *   POST /api/ping             Android-app, max 1x per dag: actieve installaties per versie
 *   GET  /api/android/latest   huidige Android-versie (zelfde JSON als laadvrij.lrvdlinden.app/download/android.json)
 *   POST /api/apple/register   APNs-token van de iOS/iPadOS/macOS-app voor update-meldingen
 *   GET  /api/health           status zonder geheimen
 */
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/bronnen.php';
require_once __DIR__ . '/apple.php';
require_once __DIR__ . '/extra.php';
require_once __DIR__ . '/setup.php';
require_once __DIR__ . '/stats.php';
require_once __DIR__ . '/palen.php';
require_once __DIR__ . '/drukte.php';
require_once __DIR__ . '/reis.php';

const LV_TRACK_EVENTS = ['download_click', 'android_click', 'store_click', 'testflight_click', 'pageview'];

function lvIsBot(): bool {
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|monitor|curl|wget|python-requests|node-fetch/i', $ua) === 1;
}

/** POST /api/track {"event","platform","page","lang"} → 204. Bots en onbekende waarden tellen niet mee. */
function lvTrack(array $b): void {
    $event = (string)($b['event'] ?? '');
    $platform = (string)($b['platform'] ?? '');
    if (!in_array($event, LV_TRACK_EVENTS, true)) throw new HttpError(400, 'Onbekend event');
    if ($event === 'pageview') { lvPageview($b); return; }
    if (!in_array($platform, LV_PLATFORMS, true)) throw new HttpError(400, 'Onbekend platform');
    if (lvIsBot()) return;
    $page = (string)($b['page'] ?? '/');
    $page = preg_match('#^/[A-Za-z0-9/_.\-]{0,118}$#', $page) ? $page : '/';
    $lang = strtolower(substr((string)($b['lang'] ?? ''), 0, 2));
    $lang = in_array($lang, ['nl', 'en'], true) ? $lang : 'other';
    lvUpsert('track_daily', ['day' => lvDay(), 'event' => $event, 'platform' => $platform, 'page' => $page, 'lang' => $lang, 'n' => 1],
        ['day', 'event', 'platform', 'page', 'lang'], ['n']);
}

/** POST /api/ping {"install","platform","versionName","versionCode","os","locale"} → {"ok":true,"latestVersionCode":n}. */
function lvPing(array $b): array {
    $id = strtolower((string)($b['install'] ?? ''));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id)) throw new HttpError(400, 'Ongeldige install-id');
    $platform = in_array($b['platform'] ?? null, LV_PLATFORMS, true) ? $b['platform'] : 'android';
    $vn = lvStr($b['versionName'] ?? null, 32);
    if ($vn !== null && !preg_match('/^[0-9A-Za-z.\-+_ ()]+$/', $vn)) $vn = null;
    $vc = is_numeric($b['versionCode'] ?? null) ? max(0, min(2_000_000_000, (int)$b['versionCode'])) : null;
    $now = lvNow();
    $first = lvOne('SELECT first_seen FROM installs WHERE install = ?', [$id]);
    lvUpsert('installs', ['install' => $id, 'platform' => $platform, 'version_name' => $vn, 'version_code' => $vc,
        'os' => lvStr($b['os'] ?? null, 40), 'locale' => lvStr($b['locale'] ?? null, 16),
        'first_seen' => $first ? (int)$first : $now, 'last_seen' => $now], ['install']);
    lvUpsert('install_days', ['day' => lvDay(), 'install' => $id, 'platform' => $platform, 'version_name' => $vn, 'version_code' => $vc], ['day', 'install']);
    $latest = lvAndroidLatest();
    return ['ok' => true, 'latestVersionCode' => (int)($latest['versionCode'] ?? 0)];
}

// ------------------------------------------------------------------ Android-versie

/** Controleert en normaliseert een android.json-achtig object; null als het niet klopt. */
function lvAndroidValidate(mixed $j): ?array {
    if (!is_array($j)) return null;
    $vn = trim((string)($j['versionName'] ?? ''));
    $vc = (int)($j['versionCode'] ?? 0);
    $url = trim((string)($j['url'] ?? ''));
    if (!preg_match('/^\d+(\.\d+){0,3}([-.][0-9A-Za-z]+)?$/', $vn) || $vc < 1) return null;
    if (!preg_match('#^https://(www\.)?laadvrij\.lrvdlinden\.app/[A-Za-z0-9/_.\-]+\.apk$#', $url)) return null;
    $notes = is_array($j['notes'] ?? null) ? $j['notes'] : [];
    $out = ['versionName' => $vn, 'versionCode' => $vc, 'url' => $url];
    if (is_numeric($j['size'] ?? null) && (int)$j['size'] > 0) $out['size'] = (int)$j['size'];
    if (is_string($j['sha256'] ?? null) && preg_match('/^[0-9a-fA-F]{64}$/', $j['sha256'])) $out['sha256'] = strtolower($j['sha256']);
    $pub = is_string($j['published'] ?? null) ? $j['published'] : '';
    $out['published'] = $pub !== '' && strtotime($pub) ? gmdate('Y-m-d\TH:i:s\Z', (int)strtotime($pub)) : gmdate('Y-m-d\TH:i:s\Z');
    $out['minSdk'] = is_numeric($j['minSdk'] ?? null) ? (int)$j['minSdk'] : 26;
    $out['notes'] = ['nl' => (string)(lvStr($notes['nl'] ?? '', 2000) ?? ''), 'en' => (string)(lvStr($notes['en'] ?? '', 2000) ?? '')];
    return $out;
}

/** laadvrij.lrvdlinden.app/download/android.json, hooguit elke 10 minuten opgehaald (cache in kv). */
function lvAndroidRemote(bool $force = false): ?array {
    $cached = kvJson('android_remote');
    if (!$force && $cached !== null && lvNow() - kvAt('android_remote') < 600) return $cached ?: null;
    $r = lvHttp('GET', LV_ANDROID_JSON . '?t=' . lvNow(), ['Accept: application/json'], null, 10);
    $j = $r['status'] === 200 ? lvAndroidValidate(json_decode($r['body'], true)) : null;
    kvSet('android_remote', lvJson($j ?? ($cached ?: [])));
    kvSet('android_remote_status', lvJson(['status' => $r['status'], 'ok' => $j !== null, 'at' => lvNow()]));
    return $j ?? ($cached ?: null);
}

/**
 * De huidige Android-versie: de versie die in het beheer is gezet, of anders android.json van laadvrij.lrvdlinden.app. Als
 * android.json een hogere versionCode heeft dan de beheer-versie, wint android.json (Léon uploadt die naast de APK).
 */
function lvAndroidLatest(): array {
    $own = kvJson('android_latest');
    $remote = lvAndroidRemote();
    if ($own && (!$remote || (int)$own['versionCode'] >= (int)$remote['versionCode'])) return lvAndroidDecorate($own + ['source' => 'beheer']);
    if ($remote) return lvAndroidDecorate($remote + ['source' => 'laadvrij.lrvdlinden.app']);
    return ['versionName' => '', 'versionCode' => 0, 'url' => LV_ANDROID_APK, 'notes' => ['nl' => '', 'en' => ''], 'source' => 'geen'];
}

// ------------------------------------------------------------------ Apple-registratie

/** POST /api/apple/register {"token","platform","env","version","build","locale"[, "enabled":false]}. */
function lvAppleRegister(array $b): array {
    $token = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string)($b['token'] ?? '')) ?? '');
    if (strlen($token) < 64 || strlen($token) > 200) throw new HttpError(400, 'Ongeldig token');
    $platform = (string)($b['platform'] ?? '');
    if (!in_array($platform, ['ios', 'ipados', 'macos', 'watchos'], true)) throw new HttpError(400, 'Onbekend platform');
    $env = ($b['env'] ?? '') === 'sandbox' ? 'sandbox' : 'production';
    $enabled = !array_key_exists('enabled', $b) || $b['enabled'] !== false;
    $build = is_numeric($b['build'] ?? null) ? (int)$b['build'] : null;
    $now = lvNow();
    $first = lvOne('SELECT first_seen FROM apple_devices WHERE token = ?', [$token]);
    lvUpsert('apple_devices', ['token' => $token, 'platform' => $platform, 'env' => $env, 'version' => lvStr($b['version'] ?? null, 32),
        'build' => $build, 'locale' => lvStr($b['locale'] ?? null, 16), 'first_seen' => $first ? (int)$first : $now, 'last_seen' => $now,
        'enabled' => $enabled ? 1 : 0, 'fails' => 0], ['token']);
    return ['ok' => true, 'enabled' => $enabled];
}

function lvHealth(): array {
    $ok = true;
    try { db()->query('SELECT 1'); } catch (Throwable) { $ok = false; }
    return ['ok' => $ok, 'db' => $ok ? db_driver() : 'fout', 'apns' => lvApnsConfigured(), 'appStoreConnect' => lvAscConfigured(),
        'beheer' => lvBeheerConfigured(), 'time' => gmdate('c')];
}

function lvBeheerConfigured(): bool { return setting('BEHEER_USER') !== '' && mb_strlen(setting('BEHEER_PASSWORD')) >= 6; }
