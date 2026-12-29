<?php
// © 2026 PixelForges. Alle rechten voorbehouden. Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
// worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande schriftelijke toestemming.
// Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl
// © 2026 PixelForges. All rights reserved. This code (in whole or in part) is the property of PixelForges and may not be
// copied, reused, modified or distributed without prior written permission.
// Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
declare(strict_types=1);
/**
 * Laadvrij-beheer (laadvrij.lrvdlinden.app/beheer): configuratie, database en hulpfuncties. Zelfde opzet als
 * beheer.weekdot.com en api.a-alerts.nl: PHP op de eigen hosting, geheimen in een privé config.php buiten de webmap
 * (nooit in de repo of de ZIP).
 */

const LV_BUNDLE = 'app.lrvdlinden.laadvrij';
const LV_SITE = 'https://laadvrij.lrvdlinden.app';
const LV_ANDROID_JSON = 'https://laadvrij.lrvdlinden.app/download/android.json';
const LV_ANDROID_APK = 'https://laadvrij.lrvdlinden.app/download/laadvrij.apk';
const LV_PLATFORMS = ['android', 'ios', 'ipados', 'macos', 'watchos'];

/**
 * App Store-id van Laadvrij. Staat de app nog niet in de App Store, dan is dit leeg en slaat het beheer alles over wat
 * App Store Connect per app nodig heeft (live versie, reviews, TestFlight). Volgorde: APP_STORE_ID in config.php, anders
 * één keer per 6 uur opzoeken in App Store Connect op bundle-id (als de sleutel is ingesteld).
 */
function lvAppId(): string {
    $set = setting('APP_STORE_ID') ?: setting('ASC_APPLE_ID');
    if ($set !== '') return preg_match('/^\d{5,12}$/', $set) ? $set : '';
    $cached = kvGet('asc_app_id');
    if ($cached !== null && ($cached !== '' || lvNow() - kvAt('asc_app_id') < 6 * 3600)) return $cached;
    $id = '';
    try {
        if (function_exists('lvAscConfigured') && lvAscConfigured()) {
            $r = lvHttp('GET', 'https://api.appstoreconnect.apple.com/v1/apps?filter[bundleId]=' . LV_BUNDLE . '&fields[apps]=bundleId&limit=1',
                ['authorization: Bearer ' . lvAscJwt()], null, 15);
            $j = $r['status'] === 200 ? json_decode($r['body'], true) : null;
            $id = (string)($j['data'][0]['id'] ?? '');
            if (!preg_match('/^\d{5,12}$/', $id)) $id = '';
        }
    } catch (Throwable) { $id = ''; }
    kvSet('asc_app_id', $id);
    return $id;
}
/** App Store-link voor update-meldingen; zonder App Store-id de website. */
function lvStoreUrl(): string { $id = lvAppId(); return $id !== '' ? "https://apps.apple.com/app/id$id" : LV_SITE . '/'; }

final class HttpError extends RuntimeException {
    public function __construct(public int $status, string $message) { parent::__construct($message); }
}

/** De map met config.php en de SQLite-database: buiten de webmap. */
function lvPrivateDir(): string {
    static $dir = null;
    if ($dir !== null) return $dir;
    $env = getenv('LAADVRIJ_BEHEER_PRIVATE') ?: '';
    if ($env !== '') return $dir = rtrim($env, '/');
    // .../beheer staat IN de webmap van laadvrij.lrvdlinden.app: de privémap komt naast die webmap (twee niveaus hoger)
    $beheer = dirname(__DIR__, 2);
    $candidates = [dirname($beheer, 2) . '/laadvrij-beheer-private', $beheer . '/api/_private'];
    foreach ($candidates as $c) if (is_file($c . '/config.php')) return $dir = $c;
    return $dir = $candidates[0];
}

/** Instelling uit config.php (array), anders uit de omgeving. Nooit loggen. */
function setting(string $key): string {
    static $cfg = null;
    if ($cfg === null) {
        $cfg = [];
        $file = lvPrivateDir() . '/config.php';
        if (is_file($file)) { $c = require $file; if (is_array($c)) $cfg = $c; }
    }
    $test = isset($GLOBALS['LV_TEST_CONFIG']) && is_array($GLOBALS['LV_TEST_CONFIG']) ? $GLOBALS['LV_TEST_CONFIG'] : [];
    $v = $test[$key] ?? $cfg[$key] ?? getenv($key);
    return is_string($v) ? trim($v) : (is_scalar($v) ? (string)$v : '');
}

function lvNow(): int { return time(); }
function lvDay(?int $t = null): string {
    return (new DateTimeImmutable('@' . ($t ?? lvNow())))->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('Y-m-d');
}
function lvDaysAgo(int $n): string { return lvDay(lvNow() - $n * 86400); }
function lvJson(mixed $v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); }
function lvB64url(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function lvStr(mixed $v, int $max): ?string {
    if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
    $s = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string)$v) ?? '');
    return $s === '' ? null : mb_substr($s, 0, $max);
}

// ------------------------------------------------------------------ database (SQLite standaard, MySQL/MariaDB optioneel)

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = setting('DB_DSN');
    if ($dsn === '') {
        $dir = lvPrivateDir();
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        $dsn = 'sqlite:' . $dir . '/laadvrij-beheer.sqlite';
    }
    $pdo = new PDO($dsn, setting('DB_USER') ?: null, setting('DB_PASS') ?: null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    if (lvSqlite()) { $pdo->exec('PRAGMA busy_timeout = 5000'); $pdo->exec('PRAGMA journal_mode = WAL'); }
    lvEnsureSchema($pdo);
    return $pdo;
}
function lvSqlite(): bool { return db_driver() === 'sqlite'; }
function db_driver(): string {
    $dsn = setting('DB_DSN');
    return $dsn === '' ? 'sqlite' : strtolower(explode(':', $dsn, 2)[0]);
}
function lvEnsureSchema(PDO $pdo): void {
    $sql = (string)file_get_contents(__DIR__ . '/schema.sql');
    $ver = substr(hash('sha256', $sql), 0, 16);
    try {
        $q = $pdo->query("SELECT v FROM kv WHERE k = 'schema'");
        if ($q && $q->fetchColumn() === $ver) return;
    } catch (Throwable) {}
    $auto = db_driver() === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT PRIMARY KEY AUTO_INCREMENT';
    foreach (preg_split('/;\s*\n/', str_replace('{AUTO}', $auto, $sql)) as $st) {
        $st = trim((string)preg_replace('/^\s*--[^\n]*$/m', '', $st));
        if ($st !== '') $pdo->exec($st);
    }
    $pdo->prepare(lvUpsertSql('kv', ['k', 'v', 'at'], ['k']))->execute(['schema', $ver, lvNow()]);
}

/** INSERT … ON CONFLICT/ON DUPLICATE KEY. $add: kolommen die opgeteld worden in plaats van vervangen. */
function lvUpsertSql(string $table, array $cols, array $keys, array $add = []): string {
    $ph = implode(', ', array_fill(0, count($cols), '?'));
    $sets = [];
    foreach ($cols as $c) {
        if (in_array($c, $keys, true)) continue;
        if (db_driver() === 'sqlite') $sets[] = in_array($c, $add, true) ? "$c = $table.$c + excluded.$c" : "$c = excluded.$c";
        else $sets[] = in_array($c, $add, true) ? "$c = $c + VALUES($c)" : "$c = VALUES($c)";
    }
    $base = "INSERT INTO $table (" . implode(', ', $cols) . ") VALUES ($ph)";
    if (!$sets) return (db_driver() === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . substr($base, 6);
    return db_driver() === 'sqlite'
        ? $base . ' ON CONFLICT(' . implode(', ', $keys) . ') DO UPDATE SET ' . implode(', ', $sets)
        : $base . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $sets);
}
function lvUpsert(string $table, array $row, array $keys, array $add = []): void {
    db()->prepare(lvUpsertSql($table, array_keys($row), $keys, $add))->execute(array_values($row));
}
function lvAll(string $sql, array $args = []): array { $q = db()->prepare($sql); $q->execute($args); return $q->fetchAll(); }
function lvOne(string $sql, array $args = []): mixed { $q = db()->prepare($sql); $q->execute($args); return $q->fetchColumn(); }

function kvGet(string $k): ?string { $v = lvOne('SELECT v FROM kv WHERE k = ?', [$k]); return $v === false || $v === null ? null : (string)$v; }
function kvAt(string $k): int { return (int)(lvOne('SELECT at FROM kv WHERE k = ?', [$k]) ?: 0); }
function kvSet(string $k, string $v): void { lvUpsert('kv', ['k' => $k, 'v' => $v, 'at' => lvNow()], ['k']); }
function kvJson(string $k): ?array { $v = kvGet($k); $d = $v === null ? null : json_decode($v, true); return is_array($d) ? $d : null; }
function kvDel(string $k): void { db()->prepare('DELETE FROM kv WHERE k = ?')->execute([$k]); }

// ------------------------------------------------------------------ HTTP naar buiten

/** ['status','body','error']. $http2 voor APNs; $curl hergebruikt een handle (zelfde HTTP/2-verbinding). */
function lvHttp(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20, bool $http2 = false, mixed $curl = null): array {
    if (isset($GLOBALS['LV_HTTP_MOCK']) && is_callable($GLOBALS['LV_HTTP_MOCK'])) return ($GLOBALS['LV_HTTP_MOCK'])($method, $url, $headers, $body);
    $ch = $curl ?: curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => !$http2,
        CURLOPT_USERAGENT => 'Laadvrij-beheer/1.0 (+https://laadvrij.lrvdlinden.app)', CURLOPT_POSTFIELDS => $body ?? '',
    ] + ($http2 ? [CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0] : []));
    if ($body === null) curl_setopt($ch, CURLOPT_POSTFIELDS, null);
    if ($method === 'GET') curl_setopt($ch, CURLOPT_HTTPGET, true);
    $b = curl_exec($ch);
    $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = $b === false ? curl_error($ch) : null;
    if (!$curl) curl_close($ch);
    return ['status' => $st, 'body' => is_string($b) ? $b : '', 'error' => $err];
}

// ------------------------------------------------------------------ ES256 (APNs en App Store Connect)

function lvPem(string $p8): string {
    $pem = trim(str_replace('\n', "\n", $p8));
    if ($pem === '') return '';
    if (!str_contains($pem, "\n") || !str_contains($pem, 'BEGIN')) {
        $body = preg_replace('/-----[^-]+-----|\s+/', '', $pem);
        $pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split((string)$body, 64, "\n") . "-----END PRIVATE KEY-----";
    }
    return $pem;
}
function lvHasKey(string $kid, string $iss, string $p8): bool { return $kid !== '' && $iss !== '' && str_contains(lvPem($p8), 'PRIVATE KEY'); }
function lvDerToRaw(string $der): string {
    $o = 2; if (ord($der[1]) & 0x80) $o += ord($der[1]) & 0x7f;
    $lr = ord($der[$o + 1]); $r = substr($der, $o + 2, $lr); $o += 2 + $lr;
    $ls = ord($der[$o + 1]); $s = substr($der, $o + 2, $ls);
    return str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT) . str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
}
function lvEs256(array $header, array $claims, string $p8): string {
    $data = lvB64url(json_encode($header, JSON_UNESCAPED_SLASHES)) . '.' . lvB64url(json_encode($claims, JSON_UNESCAPED_SLASHES));
    $key = openssl_pkey_get_private(lvPem($p8));
    if (!$key) throw new RuntimeException('ES256-sleutel onleesbaar');
    if (!openssl_sign($data, $der, $key, OPENSSL_ALGO_SHA256)) throw new RuntimeException('ES256 ondertekenen mislukt');
    return $data . '.' . lvB64url(lvDerToRaw($der));
}
