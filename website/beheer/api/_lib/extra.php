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
 * Uitbreidingen 1.1 van het Laadvrij-beheer:
 *  (1) actieve Apple-apparaten per versie, (2) overstap naar de nieuwste versie en aflevering van update-meldingen,
 *  (3) opruimen van verlopen apparaten, (4) TestFlight-feedback en crashes, (5) App Store-reviews met antwoord,
 *  (6) TestFlight-overzicht, (7) meldingen voor de beheerder (LRbeheer / WeekBeheer), (8) Android-minimumversie en
 *  "Wat is er nieuw", (9) paginaweergaven op laadvrij.lrvdlinden.app (zonder cookies/IP), (10) weekoverzicht en CSV-export.
 */
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/apple.php';

// ------------------------------------------------------------------ App Store Connect: algemeen

/** Verzoek naar de App Store Connect API (pad vanaf /v1/…); gooit bij een fout. */
function lvAsc(string $path, string $method = 'GET', ?array $body = null): array {
    if (!lvAscConfigured()) throw new HttpError(503, 'App Store Connect is niet ingesteld');
    $r = lvHttp($method, 'https://api.appstoreconnect.apple.com' . $path,
        ['authorization: Bearer ' . lvAscJwt(), 'content-type: application/json'], $body === null ? null : lvJson($body), 25);
    if ($r['status'] === 204) return [];
    $j = json_decode($r['body'], true);
    if ($r['status'] < 200 || $r['status'] >= 300) {
        $msg = $j['errors'][0]['detail'] ?? $j['errors'][0]['title'] ?? $r['error'] ?? 'onbekende fout';
        throw new RuntimeException("App Store Connect HTTP {$r['status']}: " . substr((string)$msg, 0, 160));
    }
    return is_array($j) ? $j : [];
}
function lvIso(mixed $s): int { return is_string($s) && $s !== '' && ($t = strtotime($s)) ? $t : 0; }

// ------------------------------------------------------------------ (4) TestFlight-feedback en crashes

function lvSyncFeedback(bool $force = false): array {
    if (!lvAscConfigured()) return ['skipped' => 'App Store Connect niet ingesteld'];
    if (!$force && lvNow() - kvAt('feedback_sync') < 30 * 60) return ['skipped' => 'recent'];
    if (lvAppId() === '') return ['skipped' => 'Laadvrij staat nog niet in App Store Connect (APP_STORE_ID)'];
    kvSet('feedback_sync', (string)lvNow());
    $new = [];
    try {
        foreach (['screenshot' => 'betaFeedbackScreenshotSubmissions', 'crash' => 'betaFeedbackCrashSubmissions'] as $kind => $res) {
            $j = lvAsc('/v1/apps/' . lvAppId() . "/$res?limit=50&sort=-createdDate&include=build&fields[builds]=version");
            $builds = [];
            foreach ($j['included'] ?? [] as $i) if (($i['type'] ?? '') === 'builds') $builds[$i['id']] = $i['attributes']['version'] ?? null;
            foreach ($j['data'] ?? [] as $d) {
                $a = $d['attributes'] ?? [];
                $id = (string)($d['id'] ?? '');
                if ($id === '') continue;
                $shots = array_values(array_filter(array_map(fn($s) => is_array($s) && !empty($s['url']) ? ['url' => (string)$s['url'],
                    'w' => (int)($s['width'] ?? 0), 'h' => (int)($s['height'] ?? 0), 'expires' => lvIso($s['expirationDate'] ?? null)] : null, $a['screenshots'] ?? [])));
                $comment = lvStr($a['comment'] ?? null, 4000);
                if (lvOne('SELECT id FROM feedback WHERE id = ?', [$id])) {
                    db()->prepare('UPDATE feedback SET shots = ?, comment = ? WHERE id = ?')->execute([lvJson($shots), $comment, $id]);
                    continue;
                }
                $bid = $d['relationships']['build']['data']['id'] ?? null;
                $row = ['id' => $id, 'kind' => $kind, 'created' => lvIso($a['createdDate'] ?? null) ?: lvNow(), 'comment' => $comment,
                    'email' => lvStr($a['email'] ?? null, 160), 'device' => lvStr($a['deviceModel'] ?? null, 60), 'os' => lvStr($a['osVersion'] ?? null, 40),
                    'platform' => lvStr($a['appPlatform'] ?? ($a['devicePlatform'] ?? null), 16), 'app_version' => lvStr($a['appVersion'] ?? null, 32),
                    'build' => $bid && isset($builds[$bid]) ? (string)$builds[$bid] : null, 'shots' => lvJson($shots), 'handled' => 0, 'first_seen' => lvNow()];
                lvUpsert('feedback', $row, ['id']);
                $new[] = $row;
            }
        }
        kvDel('feedback_error');
    } catch (Throwable $e) {
        kvSet('feedback_error', $e->getMessage());
        lvNotifyError('TestFlight-feedback', $e->getMessage());
        return ['error' => $e->getMessage()];
    }
    // De eerste keer is alles wat er al stond geen "nieuwe" feedback.
    if ($new && kvGet('feedback_baseline') !== null) {
        foreach (array_slice($new, 0, 5) as $f)
            lvAdminNotify('feedback', $f['kind'] === 'crash' ? 'Nieuwe TestFlight-crash' : 'Nieuwe TestFlight-feedback',
                ($f['comment'] ?? '') !== '' ? (string)$f['comment'] : trim(($f['device'] ?? '') . ' · build ' . ($f['build'] ?? '?')), 'feedback');
        if (count($new) > 5) lvAdminNotify('feedback', 'TestFlight-feedback', '+' . (count($new) - 5) . ' meer', 'feedback');
    }
    kvSet('feedback_baseline', '1');
    return ['new' => count($new)];
}

function lvFeedbackList(): array {
    return ['items' => array_map(fn($r) => ['id' => $r['id'], 'kind' => $r['kind'], 'created' => (int)$r['created'], 'comment' => $r['comment'],
        'email' => $r['email'], 'device' => $r['device'], 'os' => $r['os'], 'platform' => $r['platform'], 'build' => $r['build'],
        'shots' => json_decode((string)$r['shots'], true) ?: [], 'handled' => (bool)$r['handled'], 'handledAt' => $r['handled_at'] === null ? null : (int)$r['handled_at']],
        lvAll('SELECT * FROM feedback ORDER BY created DESC LIMIT 200')),
        'open' => (int)lvOne('SELECT COUNT(*) FROM feedback WHERE handled = 0'), 'lastSync' => kvAt('feedback_sync') ?: null, 'error' => kvGet('feedback_error')];
}
function lvFeedbackHandle(array $b): array {
    $id = (string)($b['id'] ?? '');
    if (!lvOne('SELECT id FROM feedback WHERE id = ?', [$id])) throw new HttpError(404, 'Feedback niet gevonden');
    $h = !empty($b['handled']);
    db()->prepare('UPDATE feedback SET handled = ?, handled_at = ? WHERE id = ?')->execute([$h ? 1 : 0, $h ? lvNow() : null, $id]);
    return lvFeedbackList();
}
function lvCrashLog(string $id): array {
    if (!preg_match('/^[A-Za-z0-9_-]{4,80}$/', $id)) throw new HttpError(400, 'Ongeldig id');
    $j = lvAsc('/v1/betaFeedbackCrashSubmissions/' . $id . '/crashLog');
    return ['id' => $id, 'log' => (string)($j['data']['attributes']['logText'] ?? '')];
}

// ------------------------------------------------------------------ (5) Reviews en sterren

const LV_RATING_COUNTRIES = ['nl', 'be', 'us', 'gb', 'de'];

function lvSyncReviews(bool $force = false): array {
    if (!lvAscConfigured()) return ['skipped' => 'App Store Connect niet ingesteld'];
    if (!$force && lvNow() - kvAt('reviews_sync') < 60 * 60) return ['skipped' => 'recent'];
    if (lvAppId() === '') return ['skipped' => 'Laadvrij staat nog niet in App Store Connect (APP_STORE_ID)'];
    kvSet('reviews_sync', (string)lvNow());
    $new = [];
    try {
        $j = lvAsc('/v1/apps/' . lvAppId() . '/customerReviews?limit=100&sort=-createdDate&include=response'
            . '&fields[customerReviewResponses]=responseBody,lastModifiedDate,state');
        $resp = [];
        foreach ($j['included'] ?? [] as $i) if (($i['type'] ?? '') === 'customerReviewResponses') $resp[$i['id']] = $i;
        foreach ($j['data'] ?? [] as $d) {
            $a = $d['attributes'] ?? [];
            $rid = $d['relationships']['response']['data']['id'] ?? null;
            $r = $rid ? ($resp[$rid] ?? null) : null;
            $id = (string)$d['id'];
            $first = lvOne('SELECT first_seen FROM reviews WHERE id = ?', [$id]);
            $row = ['id' => $id, 'created' => lvIso($a['createdDate'] ?? null) ?: lvNow(), 'rating' => (int)($a['rating'] ?? 0),
                'title' => lvStr($a['title'] ?? null, 300), 'body' => lvStr($a['body'] ?? null, 6000), 'nickname' => lvStr($a['reviewerNickname'] ?? null, 120),
                'territory' => lvStr($a['territory'] ?? null, 8), 'response_id' => $rid, 'response_body' => $r['attributes']['responseBody'] ?? null,
                'response_state' => $r['attributes']['state'] ?? null, 'response_at' => $r ? (lvIso($r['attributes']['lastModifiedDate'] ?? null) ?: null) : null,
                'first_seen' => $first ? (int)$first : lvNow()];
            lvUpsert('reviews', $row, ['id']);
            if (!$first) $new[] = $row;
        }
    } catch (Throwable $e) {
        lvNotifyError('reviews', $e->getMessage());
        return ['error' => $e->getMessage()];
    }
    if ($new && kvGet('reviews_baseline') !== null) {
        foreach (array_slice($new, 0, 5) as $r)
            lvAdminNotify('review', str_repeat('★', max(1, min(5, $r['rating']))) . ' ' . ($r['title'] ?: 'Nieuwe review'),
                trim(($r['territory'] ? $r['territory'] . ' · ' : '') . mb_substr((string)$r['body'], 0, 160)), 'reviews');
    }
    kvSet('reviews_baseline', '1');
    // Gemiddelde en aantal per land (openbare iTunes-lookup, geen sleutel nodig)
    $ratings = [];
    foreach (LV_RATING_COUNTRIES as $c) {
        $lr = lvHttp('GET', 'https://itunes.apple.com/lookup?id=' . lvAppId() . "&country=$c", [], null, 10);
        $res = json_decode($lr['body'], true)['results'][0] ?? null;
        if ($res) $ratings[] = ['country' => strtoupper($c), 'average' => round((float)($res['averageUserRating'] ?? 0), 2),
            'count' => (int)($res['userRatingCount'] ?? 0), 'version' => $res['version'] ?? null];
    }
    if ($ratings) kvSet('ratings', lvJson($ratings));
    return ['new' => count($new)];
}

function lvReviewList(): array {
    $dist = ['1' => 0, '2' => 0, '3' => 0, '4' => 0, '5' => 0];
    foreach (lvAll('SELECT rating, COUNT(*) AS n FROM reviews GROUP BY rating') as $r) if ($r['rating'] >= 1 && $r['rating'] <= 5) $dist[(string)$r['rating']] = (int)$r['n'];
    return ['items' => array_map(fn($r) => ['id' => $r['id'], 'created' => (int)$r['created'], 'rating' => (int)$r['rating'], 'title' => $r['title'],
        'body' => $r['body'], 'nickname' => $r['nickname'], 'territory' => $r['territory'],
        'response' => $r['response_id'] ? ['id' => $r['response_id'], 'body' => $r['response_body'], 'state' => $r['response_state'],
            'at' => $r['response_at'] === null ? null : (int)$r['response_at']] : null], lvAll('SELECT * FROM reviews ORDER BY created DESC LIMIT 300')),
        'distribution' => $dist, 'ratings' => kvJson('ratings') ?? [], 'unanswered' => (int)lvOne('SELECT COUNT(*) FROM reviews WHERE response_id IS NULL'),
        'lastSync' => kvAt('reviews_sync') ?: null];
}
/** Antwoord plaatsen of vervangen (App Store Connect vervangt een bestaand antwoord). */
function lvReviewReply(array $b): array {
    $id = (string)($b['id'] ?? '');
    $text = trim((string)($b['body'] ?? ''));
    if (!lvOne('SELECT id FROM reviews WHERE id = ?', [$id])) throw new HttpError(404, 'Review niet gevonden');
    if ($text === '' || mb_strlen($text) > 5970) throw new HttpError(400, 'Schrijf een antwoord (max. 5970 tekens)');
    $j = lvAsc('/v1/customerReviewResponses', 'POST', ['data' => ['type' => 'customerReviewResponses', 'attributes' => ['responseBody' => $text],
        'relationships' => ['review' => ['data' => ['type' => 'customerReviews', 'id' => $id]]]]]);
    $d = $j['data'] ?? [];
    db()->prepare('UPDATE reviews SET response_id = ?, response_body = ?, response_state = ?, response_at = ? WHERE id = ?')
        ->execute([$d['id'] ?? 'pending', $text, $d['attributes']['state'] ?? 'PENDING_PUBLISH', lvNow(), $id]);
    return lvReviewList();
}
function lvReviewDelete(array $b): array {
    $id = (string)($b['id'] ?? '');
    $resp = lvOne('SELECT response_id FROM reviews WHERE id = ?', [$id]);
    if (!$resp) throw new HttpError(404, 'Geen antwoord om te verwijderen');
    lvAsc('/v1/customerReviewResponses/' . rawurlencode((string)$resp), 'DELETE');
    db()->prepare('UPDATE reviews SET response_id = NULL, response_body = NULL, response_state = NULL, response_at = NULL WHERE id = ?')->execute([$id]);
    return lvReviewList();
}

// ------------------------------------------------------------------ (6) TestFlight-overzicht

function lvTestflight(bool $force = false): array {
    $cached = kvJson('testflight');
    if (!$force && $cached && lvNow() - kvAt('testflight') < 30 * 60) return $cached;
    if (!lvAscConfigured()) return ['error' => 'App Store Connect niet ingesteld', 'builds' => [], 'groups' => [], 'testers' => 0];
    if (lvAppId() === '') return ['error' => 'Laadvrij staat nog niet in App Store Connect', 'builds' => [], 'groups' => [], 'testers' => 0];
    try {
        $j = lvAsc('/v1/builds?filter[app]=' . lvAppId() . '&sort=-uploadedDate&limit=15&include=preReleaseVersion,buildBetaDetail'
            . '&fields[builds]=version,uploadedDate,expirationDate,expired,processingState,preReleaseVersion,buildBetaDetail'
            . '&fields[preReleaseVersions]=version,platform&fields[buildBetaDetails]=internalBuildState,externalBuildState');
        $pre = []; $beta = [];
        foreach ($j['included'] ?? [] as $i) {
            if (($i['type'] ?? '') === 'preReleaseVersions') $pre[$i['id']] = $i['attributes'] ?? [];
            if (($i['type'] ?? '') === 'buildBetaDetails') $beta[$i['id']] = $i['attributes'] ?? [];
        }
        $builds = array_map(function ($b) use ($pre, $beta) {
            $a = $b['attributes'] ?? [];
            $p = $pre[$b['relationships']['preReleaseVersion']['data']['id'] ?? ''] ?? [];
            $bd = $beta[$b['relationships']['buildBetaDetail']['data']['id'] ?? ''] ?? [];
            $exp = lvIso($a['expirationDate'] ?? null);
            return ['version' => $p['version'] ?? null, 'platform' => $p['platform'] ?? null, 'build' => $a['version'] ?? null,
                'uploaded' => lvIso($a['uploadedDate'] ?? null) ?: null, 'expires' => $exp ?: null, 'expired' => (bool)($a['expired'] ?? false),
                'daysLeft' => $exp ? (int)floor(($exp - lvNow()) / 86400) : null, 'processing' => $a['processingState'] ?? null,
                'internal' => $bd['internalBuildState'] ?? null, 'external' => $bd['externalBuildState'] ?? null];
        }, $j['data'] ?? []);
        $t = lvAsc('/v1/betaTesters?filter[apps]=' . lvAppId() . '&limit=1');
        $g = lvAsc('/v1/apps/' . lvAppId() . '/betaGroups?limit=20&fields[betaGroups]=name,isInternalGroup,publicLinkEnabled,publicLink,publicLinkLimit');
        $groups = array_map(fn($x) => ['name' => $x['attributes']['name'] ?? '?', 'internal' => (bool)($x['attributes']['isInternalGroup'] ?? false),
            'publicLink' => ($x['attributes']['publicLinkEnabled'] ?? false) ? ($x['attributes']['publicLink'] ?? null) : null,
            'limit' => $x['attributes']['publicLinkLimit'] ?? null], $g['data'] ?? []);
        $out = ['builds' => $builds, 'testers' => (int)($t['meta']['paging']['total'] ?? 0), 'groups' => $groups, 'at' => lvNow()];
        // Eén melding als de nieuwste build binnen 7 dagen verloopt
        $top = $builds[0] ?? null;
        if ($top && !$top['expired'] && $top['daysLeft'] !== null && $top['daysLeft'] <= 7 && kvGet('tf_expiry_warned') !== (string)$top['build']) {
            lvAdminNotify('error', 'TestFlight-build verloopt bijna', "Build {$top['build']} ({$top['version']}) verloopt over {$top['daysLeft']} dagen.", 'testflight');
            kvSet('tf_expiry_warned', (string)$top['build']);
        }
        kvSet('testflight', lvJson($out));
        return $out;
    } catch (Throwable $e) {
        return ($cached ?? ['builds' => [], 'groups' => [], 'testers' => 0]) + ['error' => $e->getMessage()];
    }
}

// ------------------------------------------------------------------ (7) Meldingen voor de beheerder

const LV_ADMIN_KINDS = ['feedback', 'review', 'live', 'android', 'error', 'report'];
const LV_ADMIN_TOPICS = ['app.lrvdlinden.lrbeheer', 'app.lrvdlinden.backupbeheer'];

/** POST /api/beheer/push/register {token, topic, env, kinds:{feedback:true,…}, name?, enabled?} → instellingen van dit apparaat. */
function lvAdminRegister(array $b): array {
    $token = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string)($b['token'] ?? '')) ?? '');
    if (strlen($token) < 64 || strlen($token) > 200) throw new HttpError(400, 'Ongeldig token');
    $topic = (string)($b['topic'] ?? '');
    if (!in_array($topic, LV_ADMIN_TOPICS, true)) throw new HttpError(400, 'Onbekende app');
    $old = lvAll('SELECT kinds FROM admin_devices WHERE token = ?', [$token]);
    $kinds = $old ? (json_decode((string)$old[0]['kinds'], true) ?: []) : [];
    if (is_array($b['kinds'] ?? null)) foreach (LV_ADMIN_KINDS as $k) if (array_key_exists($k, $b['kinds'])) $kinds[$k] = (bool)$b['kinds'][$k];
    foreach (LV_ADMIN_KINDS as $k) $kinds[$k] = $kinds[$k] ?? true;
    $enabled = !array_key_exists('enabled', $b) || $b['enabled'] !== false;
    lvUpsert('admin_devices', ['token' => $token, 'topic' => $topic, 'env' => ($b['env'] ?? '') === 'sandbox' ? 'sandbox' : 'production',
        'kinds' => lvJson($kinds), 'name' => lvStr($b['name'] ?? null, 80), 'last_seen' => lvNow(), 'enabled' => $enabled ? 1 : 0], ['token']);
    return ['ok' => true, 'enabled' => $enabled, 'kinds' => $kinds, 'notices' => lvAdminNotices()];
}

/** Melding naar alle beheer-apparaten die deze soort willen. $section: onderdeel dat bij een tik opent. */
function lvAdminNotify(string $kind, string $title, string $body = '', string $section = '', bool $zelf = false): array {
    if (!in_array($kind, LV_ADMIN_KINDS, true)) return ['skipped' => 'soort'];
    $url = 'https://laadvrij.lrvdlinden.app/beheer/' . ($section !== '' ? '#' . $section : '');
    $title = mb_substr($title, 0, 160); $body = mb_substr($body, 0, 300);
    db()->prepare('INSERT INTO admin_notices (at, kind, title, body, url) VALUES (?, ?, ?, ?, ?)')->execute([lvNow(), $kind, $title, $body, $url]);
    $nid = (int)db()->lastInsertId();
    if (!lvApnsConfigured()) return ['skipped' => 'APNs niet ingesteld'];
    $sent = 0; $failed = 0;
    foreach (lvAll('SELECT token, topic, env, kinds FROM admin_devices WHERE enabled = 1') as $d) {
        // LRbeheer krijgt zijn Laadvrij-meldingen van stats.lrvdlinden.app (geen dubbele meldingen). $zelf: iets wat stats niet weet, zoals een bron die stuk is
        if (!$zelf && $d['topic'] === 'app.lrvdlinden.lrbeheer' && function_exists('lvStatsOn') && lvStatsOn()) continue;
        $k = json_decode((string)$d['kinds'], true) ?: [];
        if (($k[$kind] ?? true) !== true) continue;
        $payload = ['aps' => ['alert' => ['title' => $title, 'body' => $body], 'sound' => 'default', 'thread-id' => "laadvrij-$kind"],
            'lrenv' => 'laadvrij', 'url' => $url, 'kind' => $kind];
        $res = lvApnsSend(['token' => $d['token'], 'env' => $d['env']], $payload, '', null, (string)$d['topic']);
        if ($res['ok']) { $sent++; continue; }
        $failed++;
        if (lvDeadToken($res)) db()->prepare('UPDATE admin_devices SET enabled = 0 WHERE token = ?')->execute([$d['token']]);
    }
    db()->prepare('UPDATE admin_notices SET sent = ?, failed = ? WHERE id = ?')->execute([$sent, $failed, $nid]);
    return ['sent' => $sent, 'failed' => $failed];
}
function lvAdminNotices(): array {
    return array_map(fn($r) => ['at' => (int)$r['at'], 'kind' => $r['kind'], 'title' => $r['title'], 'body' => $r['body'], 'sent' => (int)$r['sent'], 'failed' => (int)$r['failed']],
        lvAll('SELECT at, kind, title, body, sent, failed FROM admin_notices ORDER BY id DESC LIMIT 50'));
}
/** Een fout melden, maar dezelfde fout hooguit één keer per dag. */
function lvNotifyError(string $where, string $message): void {
    $key = 'err_notified:' . substr(hash('sha256', $where . '|' . preg_replace('/\d+/', '#', $message)), 0, 16);
    if (lvNow() - kvAt($key) < 86400 && kvGet($key) !== null) return;
    kvSet($key, '1');
    lvAdminNotify('error', "Laadvrij-beheer: $where", mb_substr($message, 0, 240), 'status');
}

// ------------------------------------------------------------------ (8) Android: minimumversie en notities

/** Wat het beheer bovenop android.json zet: minimumversie, dringende tekst en eigen notities voor één versionCode. */
function lvAndroidExtra(): array {
    return kvJson('android_extra') ?? ['minVersionCode' => 0, 'urgent' => ['nl' => '', 'en' => ''], 'notes' => null];
}
function lvAndroidExtraSet(array $b): void {
    $x = lvAndroidExtra();
    if (array_key_exists('minVersionCode', $b)) $x['minVersionCode'] = max(0, min(2_000_000_000, (int)$b['minVersionCode']));
    if (is_array($b['urgent'] ?? null)) $x['urgent'] = ['nl' => (string)(lvStr($b['urgent']['nl'] ?? '', 300) ?? ''), 'en' => (string)(lvStr($b['urgent']['en'] ?? '', 300) ?? '')];
    if (is_array($b['notesFor'] ?? null) && (int)($b['notesFor']['versionCode'] ?? 0) > 0)
        $x['notes'] = ['versionCode' => (int)$b['notesFor']['versionCode'], 'nl' => (string)(lvStr($b['notesFor']['nl'] ?? '', 2000) ?? ''),
            'en' => (string)(lvStr($b['notesFor']['en'] ?? '', 2000) ?? '')];
    kvSet('android_extra', lvJson($x));
}
/** Minimumversie en eigen notities toevoegen aan de Android-versie die de app ophaalt. */
function lvAndroidDecorate(array $latest): array {
    $x = lvAndroidExtra();
    if ((int)($x['minVersionCode'] ?? 0) > 0) {
        $latest['minVersionCode'] = (int)$x['minVersionCode'];
        $latest['urgent'] = $x['urgent'] ?? ['nl' => '', 'en' => ''];
    }
    $n = $x['notes'] ?? null;
    if (is_array($n) && (int)($n['versionCode'] ?? 0) === (int)($latest['versionCode'] ?? -1) && (($n['nl'] ?? '') !== '' || ($n['en'] ?? '') !== ''))
        $latest['notes'] = ['nl' => $n['nl'] !== '' ? $n['nl'] : ($latest['notes']['nl'] ?? ''), 'en' => $n['en'] !== '' ? $n['en'] : ($latest['notes']['en'] ?? '')];
    return $latest;
}
/** Nieuwe Android-versie online? Eén melding naar de beheerder. */
function lvAndroidWatch(): void {
    $l = lvAndroidLatest();
    $code = (int)($l['versionCode'] ?? 0);
    if ($code < 1) return;
    $seen = kvGet('android_seen');
    if ($seen !== null && (int)$seen < $code)
        lvAdminNotify('android', "Android {$l['versionName']} (build $code) staat online", 'Gebruikers krijgen binnen ongeveer 6 uur een update-melding.', 'android');
    if ($seen === null || (int)$seen < $code) kvSet('android_seen', (string)$code);
}

// ------------------------------------------------------------------ (9) Paginaweergaven

/** Alleen de host van de verwijzende site (zonder www), of '' voor direct/eigen site. Nooit pad of query. */
function lvRefHost(mixed $ref): string {
    $h = strtolower((string)parse_url((string)$ref, PHP_URL_HOST));
    $h = preg_replace('/^www\./', '', $h) ?? '';
    if ($h === '' || $h === 'laadvrij.lrvdlinden.app' || !preg_match('/^[a-z0-9.-]{3,80}$/', $h)) return '';
    if ($h === 't.co' || $h === 'x.com' || $h === 'twitter.com') return 'x.com';
    foreach (['google.' => 'google', 'bing.com' => 'bing', 'duckduckgo.com' => 'duckduckgo', 'facebook.com' => 'facebook',
                 'instagram.com' => 'instagram', 'linkedin.com' => 'linkedin', 'reddit.com' => 'reddit'] as $needle => $name)
        if (str_contains($h, $needle)) return $name;
    return $h;
}
function lvPageview(array $b): void {
    if (lvIsBot()) return;
    $page = (string)($b['page'] ?? '/');
    $page = preg_match('#^/[A-Za-z0-9/_.\-]{0,118}$#', $page) ? $page : '/';
    $lang = strtolower(substr((string)($b['lang'] ?? ''), 0, 2));
    $lang = in_array($lang, ['nl', 'en'], true) ? $lang : 'other';
    lvUpsert('page_daily', ['day' => lvDay(), 'page' => $page, 'lang' => $lang, 'ref' => lvRefHost($b['ref'] ?? ''), 'n' => 1],
        ['day', 'page', 'lang', 'ref'], ['n']);
}
function lvWebsiteStats(int $days): array {
    $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;
    $from = lvDaysAgo($days - 1);
    $perDay = [];
    for ($i = $days - 1; $i >= 0; $i--) $perDay[lvDaysAgo($i)] = 0;
    foreach (lvAll('SELECT day, SUM(n) AS n FROM page_daily WHERE day >= ? GROUP BY day', [$from]) as $r) if (isset($perDay[$r['day']])) $perDay[$r['day']] = (int)$r['n'];
    $clicks = [];
    foreach (lvAll("SELECT page, SUM(n) AS n FROM track_daily WHERE day >= ? AND event = 'download_click' GROUP BY page", [$from]) as $r) $clicks[$r['page']] = (int)$r['n'];
    $pages = array_map(fn($r) => ['page' => $r['page'], 'views' => (int)$r['n'], 'clicks' => $clicks[$r['page']] ?? 0,
        'rate' => (int)$r['n'] ? round(($clicks[$r['page']] ?? 0) / (int)$r['n'] * 100, 1) : 0],
        lvAll('SELECT page, SUM(n) AS n FROM page_daily WHERE day >= ? GROUP BY page ORDER BY n DESC LIMIT 20', [$from]));
    return ['days' => $days, 'views' => array_sum($perDay), 'perDay' => array_map(fn($d, $n) => ['day' => $d, 'views' => $n], array_keys($perDay), $perDay),
        'pages' => $pages,
        'referrers' => array_map(fn($r) => ['ref' => $r['ref'] === '' ? null : $r['ref'], 'views' => (int)$r['n']],
            lvAll('SELECT ref, SUM(n) AS n FROM page_daily WHERE day >= ? GROUP BY ref ORDER BY n DESC LIMIT 15', [$from])),
        'languages' => array_map(fn($r) => ['lang' => $r['lang'], 'views' => (int)$r['n']],
            lvAll('SELECT lang, SUM(n) AS n FROM page_daily WHERE day >= ? GROUP BY lang ORDER BY n DESC', [$from]))];
}

// ------------------------------------------------------------------ (1)(2)(3) Actief per versie, overstap, aflevering, opruimen

/** Per platform: actieve apparaten (30 dagen), hoeveel al op de nieuwste versie, en per versie (ook actief 7 dagen). */
function lvAdoption(): array {
    $t7 = lvNow() - 7 * 86400; $t30 = lvNow() - 30 * 86400;
    $out = [];
    foreach (LV_PUSH_PLATFORMS as $pf => $cfg) {
        $live = kvJson("apple_live:$pf");
        $in = implode(',', array_fill(0, count($cfg['devices']), '?'));
        $rows = lvAll("SELECT version, build, COUNT(*) AS n, SUM(CASE WHEN last_seen >= ? THEN 1 ELSE 0 END) AS a7 FROM apple_devices
            WHERE enabled = 1 AND last_seen >= ? AND platform IN ($in) GROUP BY version, build ORDER BY build DESC", array_merge([$t7, $t30], $cfg['devices']));
        $total = 0; $latest = 0;
        foreach ($rows as $r) {
            $total += (int)$r['n'];
            if (!$live || empty($live['version'])) continue;
            $on = ($live['build'] ?? null) !== null && $r['build'] !== null ? (int)$r['build'] >= (int)$live['build']
                : ($r['version'] !== null && lvVersionCmp((string)$r['version'], (string)$live['version']) >= 0);
            if ($on) $latest += (int)$r['n'];
        }
        $out[$pf] = ['latest' => $live['version'] ?? null, 'build' => $live['build'] ?? null, 'active' => $total, 'onLatest' => $latest,
            'share' => $total ? round($latest / $total * 100, 1) : null,
            'versions' => array_map(fn($r) => ['version' => $r['version'], 'build' => $r['build'] === null ? null : (int)$r['build'], 'active30' => (int)$r['n'], 'active7' => (int)$r['a7']], $rows)];
    }
    $a = lvAndroidLatest();
    $code = (int)($a['versionCode'] ?? 0);
    $total = (int)lvOne("SELECT COUNT(*) FROM installs WHERE platform = 'android' AND last_seen >= ?", [$t30]);
    $on = $code ? (int)lvOne("SELECT COUNT(*) FROM installs WHERE platform = 'android' AND last_seen >= ? AND version_code >= ?", [$t30, $code]) : 0;
    $out['android'] = ['latest' => ($a['versionName'] ?? '') ?: null, 'build' => $code ?: null, 'active' => $total, 'onLatest' => $on,
        'share' => $total ? round($on / $total * 100, 1) : null];
    return $out;
}
/** Aflevering van update-meldingen (90 dagen) en opgeruimde apparaten. */
function lvDelivery(): array {
    $since = lvNow() - 90 * 86400;
    return ['ok' => (int)lvOne('SELECT COUNT(*) FROM push_log WHERE ok = 1 AND at >= ?', [$since]),
        'failed' => (int)lvOne('SELECT COUNT(*) FROM push_log WHERE ok = 0 AND at >= ?', [$since]),
        'reasons' => array_map(fn($r) => ['reason' => $r['reason'] ?? 'onbekend', 'n' => (int)$r['n']],
            lvAll('SELECT reason, COUNT(*) AS n FROM push_log WHERE ok = 0 AND at >= ? GROUP BY reason ORDER BY n DESC', [$since])),
        'disabled' => (int)lvOne('SELECT COUNT(*) FROM apple_devices WHERE enabled = 0'), 'cleaned' => (int)(kvGet('devices_cleaned') ?? 0),
        'lastClean' => kvAt('devices_cleaned') ?: null];
}

function lvCiTick(): array {
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) throw new HttpError(401, 'Token ontbreekt');
    lvVerifyGithubOidc($m[1], ['beheer-tick.yml']);
    @set_time_limit(120);
    try { lvBronWacht(); } catch (Throwable $e) { error_log('[laadvrij wacht] ' . $e->getMessage()); }   // eerst kijken: hieronder springen we zelf bij en dan lijkt de cron weer te lopen
    if (lvNow() - kvAt('palen_tick') > 180) lvPalenTick(); // vangnet als de cron van elke minuut ontbreekt
    $out = lvTick();
    return ['ok' => true, 'skipped' => $out['skipped'] ?? null];
}
/** Apparaten die Apple als verwijderd/ongeldig meldde (uitgeschakeld) na 30 dagen weghalen. */
function lvCleanDevices(): int {
    $q = db()->prepare('DELETE FROM apple_devices WHERE enabled = 0 AND last_seen < ?');
    $q->execute([lvNow() - 30 * 86400]);
    $n = $q->rowCount();
    if ($n > 0) kvSet('devices_cleaned', (string)((int)(kvGet('devices_cleaned') ?? 0) + $n));
    db()->prepare('DELETE FROM admin_devices WHERE enabled = 0 AND last_seen < ?')->execute([lvNow() - 30 * 86400]);
    return $n;
}

// ------------------------------------------------------------------ (10) Weekoverzicht en CSV

function lvWeekNumbers(int $endDaysAgo): array {
    $to = lvDaysAgo($endDaysAgo); $from = lvDaysAgo($endDaysAgo + 6);
    $tz = new DateTimeZone('Europe/Amsterdam');
    $tFrom = (new DateTimeImmutable("$from 00:00:00", $tz))->getTimestamp(); $tTo = (new DateTimeImmutable("$to 23:59:59", $tz))->getTimestamp();
    return [
        'from' => $from, 'to' => $to,
        'appleDownloads' => (int)lvOne("SELECT COALESCE(SUM(units),0) FROM asc_sales WHERE kind = 'download' AND day BETWEEN ? AND ?", [$from, $to]),
        'appleUpdates' => (int)lvOne("SELECT COALESCE(SUM(units),0) FROM asc_sales WHERE kind = 'update' AND day BETWEEN ? AND ?", [$from, $to]),
        'androidClicks' => (int)lvOne("SELECT COALESCE(SUM(n),0) FROM track_daily WHERE event = 'download_click' AND platform = 'android' AND day BETWEEN ? AND ?", [$from, $to]),
        'androidNew' => (int)lvOne("SELECT COUNT(*) FROM installs WHERE platform = 'android' AND first_seen BETWEEN ? AND ?", [$tFrom, $tTo]),
        'pageviews' => (int)lvOne('SELECT COALESCE(SUM(n),0) FROM page_daily WHERE day BETWEEN ? AND ?', [$from, $to]),
        'reviews' => (int)lvOne('SELECT COUNT(*) FROM reviews WHERE created BETWEEN ? AND ?', [$tFrom, $tTo]),
        'feedback' => (int)lvOne('SELECT COUNT(*) FROM feedback WHERE created BETWEEN ? AND ?', [$tFrom, $tTo]),
    ];
}
/** De laatste volledige week (maandag t/m zondag) en de week daarvoor. */
function lvWeekReport(): array {
    $now = (new DateTimeImmutable('@' . lvNow()))->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    $dow = (int)$now->format('N');          // maandag 1 … zondag 7
    $sundayAgo = $dow === 7 ? 7 : $dow;     // laatste zondag die helemaal voorbij is
    $sunday = $now->modify("-$sundayAgo days");
    return ['week' => $sunday->format('o-\\WW'), 'current' => lvWeekNumbers($sundayAgo), 'previous' => lvWeekNumbers($sundayAgo + 7),
        'openFeedback' => (int)lvOne('SELECT COUNT(*) FROM feedback WHERE handled = 0'),
        'unanswered' => (int)lvOne('SELECT COUNT(*) FROM reviews WHERE response_id IS NULL'), 'adoption' => lvAdoption()];
}
function lvReportText(array $r): string {
    $c = $r['current']; $p = $r['previous'];
    $d = fn(string $k) => $c[$k] . ($p[$k] !== $c[$k] ? ' (' . ($c[$k] >= $p[$k] ? '+' : '') . ($c[$k] - $p[$k]) . ')' : '');
    return "App Store: {$d('appleDownloads')} downloads · Android: {$d('androidClicks')} downloads, {$d('androidNew')} nieuw · laadvrij.lrvdlinden.app: {$d('pageviews')} weergaven"
        . ($c['reviews'] ? " · {$c['reviews']} reviews" : '') . ($r['openFeedback'] ? " · {$r['openFeedback']} open feedback" : '');
}
/** Maandag vanaf 8:00: weekoverzicht als melding (en e-mail als REPORT_EMAIL is ingesteld). Eén keer per week. */
function lvMaybeWeekReport(bool $force = false): array {
    $now = (new DateTimeImmutable('@' . lvNow()))->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    if (!$force && ((int)$now->format('N') !== 1 || (int)$now->format('G') < 8)) return ['skipped' => 'niet maandagochtend'];
    $r = lvWeekReport();
    if (!$force && kvGet('report_sent') === $r['week']) return ['skipped' => 'al verstuurd'];
    kvSet('report_sent', $r['week']);
    kvSet('report:' . $r['week'], lvJson($r));
    $text = lvReportText($r);
    lvAdminNotify('report', 'Laadvrij · week ' . substr($r['week'], -2), $text, 'report');
    $mail = setting('REPORT_EMAIL');
    if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) && function_exists('mail')) {
        $c = $r['current'];
        $lines = ["Weekoverzicht Laadvrij, week {$r['week']} ({$c['from']} t/m {$c['to']})", '', $text, '',
            'App Store-updates: ' . $c['appleUpdates'], 'Nieuwe reviews: ' . $c['reviews'], 'Nieuwe TestFlight-feedback: ' . $c['feedback'],
            'Open feedback: ' . $r['openFeedback'], 'Reviews zonder antwoord: ' . $r['unanswered'], '', 'https://laadvrij.lrvdlinden.app/beheer/#report'];
        @mail($mail, "Laadvrij weekoverzicht {$r['week']}", implode("\n", $lines), "From: beheer@laadvrij.lrvdlinden.app\r\nContent-Type: text/plain; charset=utf-8");
    }
    return ['sent' => $r['week']];
}
function lvReports(): array {
    $list = [];
    foreach (lvAll("SELECT v FROM kv WHERE k LIKE 'report:%' ORDER BY k DESC LIMIT 12") as $r) { $d = json_decode((string)$r['v'], true); if ($d) $list[] = $d; }
    return ['current' => lvWeekReport(), 'history' => $list, 'email' => setting('REPORT_EMAIL') !== '', 'text' => lvReportText(lvWeekReport())];
}

/** CSV-export: soort daily|sales|android|pages|reviews|feedback over N dagen. Geeft [bestandsnaam, inhoud]. */
function lvExport(string $type, int $days): array {
    $days = max(1, min(800, $days));
    $from = lvDaysAgo($days - 1);
    $tFrom = lvNow() - $days * 86400;
    [$head, $rows] = match ($type) {
        'daily' => [['day', 'iphone', 'ipad', 'mac', 'watch', 'apple_updates', 'android_clicks', 'android_active', 'android_new'],
            array_map(fn($d) => [$d['day'], $d['ios'], $d['ipados'], $d['macos'], $d['watchos'], $d['updates'], $d['androidClicks'], $d['androidActive'], $d['androidNew']],
                lvOverview(in_array($days, [7, 30, 90, 365], true) ? $days : 365)['perDay'])],
        'sales' => [['day', 'device', 'kind', 'version', 'country', 'units'],
            array_map('array_values', lvAll('SELECT day, device, kind, version, country, units FROM asc_sales WHERE day >= ? ORDER BY day, device', [$from]))],
        'android' => [['day', 'version_name', 'version_code', 'active'],
            array_map('array_values', lvAll("SELECT day, version_name, version_code, COUNT(*) AS n FROM install_days WHERE day >= ? AND platform = 'android'
                GROUP BY day, version_name, version_code ORDER BY day", [$from]))],
        'pages' => [['day', 'page', 'lang', 'referrer', 'views'],
            array_map('array_values', lvAll('SELECT day, page, lang, ref, n FROM page_daily WHERE day >= ? ORDER BY day, page', [$from]))],
        'reviews' => [['date', 'rating', 'territory', 'title', 'body', 'answered'],
            array_map(fn($r) => [gmdate('Y-m-d', (int)$r['created']), $r['rating'], $r['territory'], $r['title'], $r['body'], $r['response_id'] ? 'yes' : 'no'],
                lvAll('SELECT created, rating, territory, title, body, response_id FROM reviews WHERE created >= ? ORDER BY created', [$tFrom]))],
        'feedback' => [['date', 'kind', 'build', 'device', 'os', 'comment', 'handled'],
            array_map(fn($r) => [gmdate('Y-m-d H:i', (int)$r['created']), $r['kind'], $r['build'], $r['device'], $r['os'], $r['comment'], $r['handled'] ? 'yes' : 'no'],
                lvAll('SELECT created, kind, build, device, os, comment, handled FROM feedback WHERE created >= ? ORDER BY created', [$tFrom]))],
        default => throw new HttpError(400, 'Kies daily, sales, android, pages, reviews of feedback'),
    };
    $f = fopen('php://temp', 'r+');
    fputcsv($f, $head, ',', '"', '');
    // Waarden die met = + - @ beginnen krijgen een ' ervoor, zodat Excel ze niet als formule uitvoert.
    foreach ($rows as $r) fputcsv($f, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r), ',', '"', '');
    rewind($f);
    return ["laadvrij-$type-" . lvDay() . '.csv', "\xEF\xBB\xBF" . stream_get_contents($f)];
}

// ------------------------------------------------------------------ CI: melding vanuit GitHub Actions (OIDC)

/** POST /api/ci/notify met het GitHub-OIDC-token van de workflow Android (main): melding bij een mislukte APK-upload. */
function lvCiNotify(array $b): array {
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!preg_match('/^Bearer\s+(\S+)$/i', $auth, $m)) throw new HttpError(401, 'Token ontbreekt');
    lvVerifyGithubOidc($m[1], ['android.yml']);
    return lvAdminNotify('error', lvStr($b['title'] ?? null, 120) ?? 'GitHub Actions', lvStr($b['body'] ?? null, 240) ?? '', 'android');
}
