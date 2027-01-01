<?php
declare(strict_types=1);
// Tests van de Laadvrij-beheer API:  php beheer/tests/run.php   (geen netwerk: Apple en laadvrij.lrvdlinden.app worden nagebootst)
$tmp = sys_get_temp_dir() . '/wdb-test-' . getmypid();
@mkdir($tmp, 0700, true);
putenv("LAADVRIJ_BEHEER_PRIVATE=$tmp");
$key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
openssl_pkey_export($key, $pem);
$GLOBALS['LV_TEST_CONFIG'] = ['BEHEER_USER' => 'tester', 'BEHEER_PASSWORD' => 'geheim123', 'APN_KEY_ID' => 'APNKEY1234', 'APN_P8_CERT' => str_replace("\n", '\n', $pem),
    'TEAM_ID' => 'EU3UY476T6', 'KEY_ID_APPSTORE_CONNECT' => 'ASCKEY1234', 'ISSUER_ID_APPSTORE_CONNECT' => '00000000-0000-0000-0000-000000000000',
    'APPSTORE_CONNECT_P8' => $pem, 'VENDOR_APPSTORE_CONNECT' => '80000000', 'STATS_FORWARD' => '0', 'APP_STORE_ID' => '6800000000'];
require __DIR__ . '/../../website/beheer/api/_lib/beheer.php';

$fail = 0; $n = 0;
function ok(bool $c, string $m): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "FOUT: $m\n"; } }
function throwsStatus(callable $f, int $st, string $m): void { try { $f(); ok(false, "$m (geen fout)"); } catch (HttpError $e) { ok($e->status === $st, "$m (kreeg {$e->status})"); } }

// --- nagebootst internet
$live = ['IOS' => ['1.0.7', '101'], 'MAC_OS' => ['1.0.7', '101']];
$apns = []; $android = ['versionName' => '1.0.0', 'versionCode' => 1, 'url' => 'https://laadvrij.lrvdlinden.app/download/laadvrij.apk', 'notes' => ['nl' => 'Eerste', 'en' => 'First']];
$GLOBALS['LV_HTTP_MOCK'] = function ($method, $url, $headers, $body) use (&$live, &$apns, &$android) {
    if (str_starts_with($url, LV_ANDROID_JSON)) return ['status' => 200, 'body' => json_encode($android), 'error' => null];
    if (str_contains($url, '/appStoreVersions')) {
        preg_match('/platform\]=([A-Z_]+)/', $url, $m); [$v, $b] = $live[$m[1]];
        return ['status' => 200, 'error' => null, 'body' => json_encode([
            'data' => [['id' => 'v2', 'attributes' => ['versionString' => '9.9.9', 'appStoreState' => 'WAITING_FOR_REVIEW'], 'relationships' => ['build' => ['data' => ['id' => 'b9']]]],
                       ['id' => 'v1', 'attributes' => ['versionString' => $v, 'appStoreState' => 'READY_FOR_SALE', 'appVersionState' => 'READY_FOR_DISTRIBUTION'], 'relationships' => ['build' => ['data' => ['id' => 'b1']]]]],
            'included' => [['type' => 'builds', 'id' => 'b1', 'attributes' => ['version' => $b]], ['type' => 'builds', 'id' => 'b9', 'attributes' => ['version' => '999']]]])];
    }
    if (str_contains($url, '/salesReports')) {
        preg_match('/reportDate%5D=([0-9-]+)/', $url, $m);
        if ($m[1] !== lvDaysAgo(1) && $m[1] !== lvDaysAgo(2)) return ['status' => 404, 'body' => '', 'error' => null];
        $tsv = "Provider\tSKU\tTitle\tVersion\tProduct Type Identifier\tUnits\tCountry Code\tApple Identifier\tParent Identifier\tDevice\n"
             . "APPLE\tapp.lrvdlinden.laadvrij\tLaadvrij\t1.0.7\t1F\t5\tNL\t6800000000\t\tiPhone\n"
             . "APPLE\tapp.lrvdlinden.laadvrij\tLaadvrij\t1.0.7\t1F\t2\tBE\t6800000000\t\tiPad\n"
             . "APPLE\tapp.lrvdlinden.laadvrij\tLaadvrij\t1.0.7\tF1\t3\tNL\t6800000000\t\tDesktop\n"
             . "APPLE\tapp.lrvdlinden.laadvrij\tLaadvrij\t1.0.7\t7F\t9\tNL\t6800000000\t\tiPhone\n"
             . "APPLE\tother\tAndere app\t2.0\t1F\t50\tNL\t111\t\tiPhone\n";
        return ['status' => 200, 'body' => gzencode($tsv), 'error' => null];
    }
    if (str_contains($url, 'push.apple.com/3/device/')) {
        $apns[] = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true)];
        return str_contains($url, 'dead') || str_ends_with($url, str_repeat('d', 64)) ? ['status' => 410, 'body' => '{"reason":"Unregistered"}', 'error' => null]
            : ['status' => 200, 'body' => '', 'error' => null];
    }
    if (str_contains($url, 'betaFeedbackScreenshotSubmissions')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [
        ['id' => 'fb1', 'attributes' => ['createdDate' => '2026-12-08T08:22:00Z', 'comment' => 'Alerts per calendar please', 'email' => 't@x.uk', 'deviceModel' => 'iPhone16,2',
            'osVersion' => '26.1', 'appPlatform' => 'IOS', 'screenshots' => [['url' => 'https://example.com/s.png', 'width' => 1, 'height' => 2, 'expirationDate' => '2026-12-20T00:00:00Z']]],
         'relationships' => ['build' => ['data' => ['id' => 'b1']]]]], 'included' => [['type' => 'builds', 'id' => 'b1', 'attributes' => ['version' => '103']]]])];
    if (str_contains($url, 'betaFeedbackCrashSubmissions/fbc1/crashLog')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => ['attributes' => ['logText' => 'Thread 0 crashed']]])];
    if (str_contains($url, 'betaFeedbackCrashSubmissions')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => $GLOBALS['crashes'] ?? []])];
    if (str_contains($url, '/customerReviewResponses')) { $GLOBALS['replied'][] = [$method, json_decode((string)$body, true)];
        return $method === 'DELETE' ? ['status' => 204, 'body' => '', 'error' => null] : ['status' => 201, 'error' => null, 'body' => json_encode(['data' => ['id' => 'resp9', 'attributes' => ['state' => 'PENDING_PUBLISH']]])]; }
    if (str_contains($url, '/customerReviews')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [
        ['id' => 'rv1', 'attributes' => ['createdDate' => '2026-12-07T10:00:00Z', 'rating' => 5, 'title' => 'Top', 'body' => 'Mooie app', 'reviewerNickname' => 'a', 'territory' => 'NLD']],
        ['id' => 'rv2', 'attributes' => ['createdDate' => '2026-12-06T10:00:00Z', 'rating' => 2, 'title' => '=cmd', 'body' => 'Mist iets', 'reviewerNickname' => 'b', 'territory' => 'GBR'],
         'relationships' => ['response' => ['data' => ['id' => 'resp1']]]]],
        'included' => [['type' => 'customerReviewResponses', 'id' => 'resp1', 'attributes' => ['responseBody' => 'Dank!', 'state' => 'PUBLISHED', 'lastModifiedDate' => '2026-12-07T11:00:00Z']]]])];
    if (str_contains($url, 'itunes.apple.com/lookup')) return ['status' => 200, 'error' => null, 'body' => json_encode(['results' => [['averageUserRating' => 4.6, 'userRatingCount' => 12, 'version' => '1.0.7']]])];
    if (str_contains($url, '/v1/builds?')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [
        ['id' => 'b103', 'attributes' => ['version' => '103', 'uploadedDate' => '2026-12-08T09:00:00Z', 'expirationDate' => gmdate('c', time() + 5 * 86400), 'expired' => false, 'processingState' => 'VALID'],
         'relationships' => ['preReleaseVersion' => ['data' => ['id' => 'p1']], 'buildBetaDetail' => ['data' => ['id' => 'd1']]]]],
        'included' => [['type' => 'preReleaseVersions', 'id' => 'p1', 'attributes' => ['version' => '1.0.9', 'platform' => 'IOS']],
                       ['type' => 'buildBetaDetails', 'id' => 'd1', 'attributes' => ['internalBuildState' => 'IN_BETA_TESTING', 'externalBuildState' => 'IN_BETA_TESTING']]]])];
    if (str_contains($url, '/v1/betaTesters')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [], 'meta' => ['paging' => ['total' => 42]]])];
    if (str_contains($url, '/betaGroups')) return ['status' => 200, 'error' => null, 'body' => json_encode(['data' => [['attributes' => ['name' => 'Publiek', 'isInternalGroup' => false,
        'publicLinkEnabled' => true, 'publicLink' => 'https://testflight.apple.com/join/kaFEvrXd']]]])];
    return ['status' => 599, 'body' => '', 'error' => "onverwacht: $url"];
};

// --- track
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone)';
lvTrack(['event' => 'download_click', 'platform' => 'android', 'page' => '/android/', 'lang' => 'nl']);
lvTrack(['event' => 'download_click', 'platform' => 'android', 'page' => '/android/', 'lang' => 'nl']);
lvTrack(['event' => 'download_click', 'platform' => 'ios', 'page' => '/<script>', 'lang' => 'de']);
ok((int)lvOne("SELECT n FROM track_daily WHERE platform = 'android'") === 2, 'track telt op');
ok(lvOne("SELECT page || lang FROM track_daily WHERE platform = 'ios'") === '/other', 'track schoont pagina en taal op');
throwsStatus(fn() => lvTrack(['event' => 'x', 'platform' => 'android']), 400, 'track: onbekend event');
$_SERVER['HTTP_USER_AGENT'] = 'Googlebot';
lvTrack(['event' => 'download_click', 'platform' => 'android', 'page' => '/android/', 'lang' => 'nl']);
ok((int)lvOne("SELECT n FROM track_daily WHERE platform = 'android'") === 2, 'track: bots tellen niet');

// --- ping
$id = '3f2b8c1e-1111-4222-8333-123456789abc';
$r = lvPing(['install' => $id, 'platform' => 'android', 'versionName' => '1.0.0', 'versionCode' => 1, 'os' => 'Android 15', 'locale' => 'nl-NL']);
ok($r['ok'] === true && $r['latestVersionCode'] === 1, 'ping geeft ok en de laatste versionCode');
$first = (int)lvOne('SELECT first_seen FROM installs');
lvPing(['install' => $id, 'platform' => 'android', 'versionName' => '1.0.1', 'versionCode' => 2]);
ok((int)lvOne('SELECT COUNT(*) FROM install_days') === 1 && lvOne('SELECT version_name FROM installs') === '1.0.1', 'ping: één per dag, versie bijgewerkt');
ok((int)lvOne('SELECT first_seen FROM installs') === $first, 'ping: first_seen blijft');
throwsStatus(fn() => lvPing(['install' => 'abc']), 400, 'ping: ongeldige id');

// --- Android-versie
ok(lvAndroidLatest()['versionCode'] === 1 && lvAndroidLatest()['source'] === 'laadvrij.lrvdlinden.app', 'android/latest volgt android.json');
throwsStatus(fn() => lvAndroidSet(['versionName' => '1.1.0', 'versionCode' => 3, 'url' => 'https://evil.example/x.apk']), 400, 'android: alleen laadvrij.lrvdlinden.app-URL');
lvAndroidSet(['versionName' => '1.1.0', 'versionCode' => 3, 'url' => 'https://laadvrij.lrvdlinden.app/download/laadvrij.apk', 'notes' => ['nl' => 'Nieuw', 'en' => 'New']]);
$l = lvAndroidLatest();
ok($l['versionCode'] === 3 && $l['source'] === 'beheer' && $l['notes']['en'] === 'New', 'android: beheer-versie wint');
$android['versionCode'] = 4; $android['versionName'] = '1.2.0'; lvAndroidRemote(true);
ok(lvAndroidLatest()['versionCode'] === 4, 'android: hogere android.json wint van beheer');
foreach (['versionName', 'versionCode', 'url', 'published', 'minSdk', 'notes'] as $k) ok(array_key_exists($k, lvAndroidLatest()), "android/latest heeft $k");

// --- Apple-registratie
$tok = fn($c) => str_repeat($c, 64);
lvAppleRegister(['token' => $tok('a'), 'platform' => 'ios', 'env' => 'production', 'version' => '1.0.6', 'build' => '99', 'locale' => 'nl-NL']);
lvAppleRegister(['token' => $tok('b'), 'platform' => 'ipados', 'env' => 'sandbox', 'version' => '1.0.7', 'build' => '101', 'locale' => 'en-US']);
lvAppleRegister(['token' => $tok('c'), 'platform' => 'macos', 'env' => 'production', 'version' => '1.0.6', 'build' => '99', 'locale' => 'en-GB']);
lvAppleRegister(['token' => $tok('d'), 'platform' => 'ios', 'env' => 'production', 'version' => '1.0.6', 'build' => '99', 'locale' => 'nl-BE']);
throwsStatus(fn() => lvAppleRegister(['token' => 'xyz', 'platform' => 'ios']), 400, 'register: ongeldig token');
ok((int)lvOne('SELECT COUNT(*) FROM apple_devices') === 4, 'register: 4 apparaten');

// --- App Store-versie en meldingen
$r = lvAppleCheck(true);
ok(!empty($r['ios']['baseline']) && !empty($r['macos']['baseline']) && !$apns, 'eerste controle = nulpunt, geen melding');
$live['IOS'] = ['1.0.8', '102'];
$r = lvAppleCheck(true);
ok(($r['ios']['run']['recipients'] ?? -1) === 3 && ($r['macos']['new'] ?? null) === false, 'nieuwe iOS-versie: 3 iPhones/iPads met oudere build, Mac niet');
$d = lvDrainQueue(5);
ok($d['sent'] === 3 && count($apns) === 3, 'wachtrij verstuurd');
ok(!array_filter($apns, fn($a) => str_contains($a['url'], $tok('c'))), 'Mac kreeg geen iOS-melding');
$nl = array_values(array_filter($apns, fn($a) => str_contains($a['url'], $tok('a'))))[0];
ok($nl['body']['aps']['alert']['title'] !== '' && $nl['body']['aps']['alert']['title'] === 'Laadvrij ' . '1.0.8' . ' staat klaar'
    && $nl['body']['aps']['alert']['body'] !== '' && $nl['body']['url'] === 'https://apps.apple.com/app/id6800000000', 'melding met tekstsleutels van de app en App Store-link');
ok(in_array('apns-topic: app.lrvdlinden.laadvrij', $nl['headers'], true), 'APNs-topic is de bundle-id');
ok((int)lvOne('SELECT enabled FROM apple_devices WHERE token = ?', [$tok('d')]) === 0, 'dood token (410) wordt uitgezet');
$apns = [];
lvAppleCheck(true);
ok(!$apns && (int)lvOne('SELECT COUNT(*) FROM push_queue') === 0, 'zelfde versie: geen tweede melding');
kvSet('apple_push_auto', '0');
$live['MAC_OS'] = ['1.0.8', '102'];
$r = lvAppleCheck(true);
ok(!empty($r['macos']['pending']) && !lvDrainQueue(2)['sent'], 'automatisch uit: macOS alleen klaargezet');
$s = lvAppleSendNow(['platform' => 'macos']);
ok($s['run']['recipients'] === 1 && $s['drain']['sent'] === 1 && str_contains((string)(end($apns)['body']['aps']['alert']['title'] ?? ''), 'Laadvrij'), 'handmatig versturen naar de Mac');
$t = lvTestPush(substr($tok('b'), -8));
ok($t['ok'] && str_contains(end($apns)['url'], 'sandbox'), 'testmelding naar sandbox-apparaat');

// --- downloads uit App Store Connect
ok(count(lvParseSales("Title\tUnits\n")) === 0, 'sales: zonder kolommen leeg');
$r = lvSyncSales(true);
ok($r['fetched'] === 2, 'sales: 2 dagen opgehaald');
ok((int)lvOne("SELECT SUM(units) FROM asc_sales WHERE kind = 'download'") === 20, 'sales: alleen Laadvrij (2 dagen x 10)');
ok((int)lvOne("SELECT SUM(units) FROM asc_sales WHERE device = 'Mac'") === 6, 'sales: Mac herkend');

// --- inloggen en dashboard
throwsStatus(fn() => lvLogin(['user' => 'tester', 'password' => 'fout']), 401, 'login: fout wachtwoord');
$login = lvLogin(['user' => 'Tester', 'password' => 'geheim123']);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $login['token'];
lvRequireAdmin(); ok(true, 'token geldig');
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $login['token'] . 'x';
throwsStatus(fn() => lvRequireAdmin(), 401, 'gewijzigd token geweigerd');
$o = lvOverview(30);
ok($o['totals']['appleDownloads'] === 20 && $o['totals']['androidClicks'] === 2 && $o['totals']['androidActive7'] === 1, 'overview: totalen');
ok(count($o['perDay']) === 30 && $o['platforms'][0]['platform'] === 'ios' && $o['platforms'][0]['downloads'] === 10, 'overview: per dag en per platform');
ok($o['androidVersions'][0]['versionName'] === '1.0.1' && $o['appleVersions'][0]['version'] === '1.0.7', 'overview: per versie');
ok($o['live']['ios']['live']['version'] === '1.0.8' && $o['live']['ios']['live']['build'] === 102, 'overview: live versie');
$a = lvAppleAdmin();
ok(count($a['devices']) === 4 && count($a['runs']) >= 3, 'apple-beheer: apparaten en runs');
ok(!str_contains(lvJson($a), $tok('a')), 'apple-beheer toont geen volledige tokens');


// ================================================================== 1.1-uitbreidingen
// (9) paginaweergaven
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone)';
lvTrack(['event' => 'pageview', 'platform' => 'web', 'page' => '/android/', 'lang' => 'nl', 'ref' => 'https://www.google.nl/search?q=laadvrij']);
lvTrack(['event' => 'pageview', 'platform' => 'web', 'page' => '/android/', 'lang' => 'nl', 'ref' => 'https://community.homey.app/t/x/1?y=2']);
lvTrack(['event' => 'pageview', 'platform' => 'web', 'page' => '/', 'lang' => 'en', 'ref' => '']);
ok((int)lvOne("SELECT SUM(n) FROM page_daily") === 3, 'pageview telt');
ok(lvOne("SELECT ref FROM page_daily WHERE ref LIKE 'community%'") === 'community.homey.app', 'pageview: alleen host van verwijzer');
ok(lvRefHost('https://www.google.com/x') === 'google' && lvRefHost('https://t.co/abc') === 'x.com' && lvRefHost('https://laadvrij.lrvdlinden.app/') === '', 'refHost');
$w = lvWebsiteStats(7);
ok($w['views'] === 3 && $w['pages'][0]['page'] === '/android/' && $w['pages'][0]['clicks'] === 2, 'website-statistiek met conversie');

// (4) TestFlight-feedback
$GLOBALS['crashes'] = [];
$fb = lvSyncFeedback(true);
ok($fb['new'] === 1 && lvFeedbackList()['open'] === 1, 'feedback opgehaald');
$GLOBALS['crashes'] = [['id' => 'fbc1', 'attributes' => ['createdDate' => '2026-12-08T09:00:00Z', 'deviceModel' => 'iPad', 'osVersion' => '26.1']]];
$apnsBefore = count($apns);
lvAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'app.lrvdlinden.lrbeheer', 'env' => 'production']);
$fb = lvSyncFeedback(true);
ok($fb['new'] === 1 && count($apns) === $apnsBefore + 1, 'nieuwe crash geeft melding aan beheerder');
$last = end($apns);
ok(in_array('apns-topic: app.lrvdlinden.lrbeheer', $last['headers'], true) && $last['body']['lrenv'] === 'laadvrij' && $last['body']['kind'] === 'feedback', 'beheermelding: topic, lrenv, soort');
$l = lvFeedbackHandle(['id' => 'fb1', 'handled' => true]);
ok($l['open'] === 1 && $l['items'][1]['handled'] === true, 'feedback afvinken');
ok(lvCrashLog('fbc1')['log'] === 'Thread 0 crashed', 'crashlog ophalen');

// (7) per soort uitzetten
lvAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'app.lrvdlinden.lrbeheer', 'kinds' => ['review' => false]]);
throwsStatus(fn() => lvAdminRegister(['token' => str_repeat('c', 64), 'topic' => 'com.evil']), 400, 'onbekende app geweigerd');

// (5) reviews
$n0 = count($apns);
$rv = lvSyncReviews(true);
ok($rv['new'] === 2 && count($apns) === $n0, 'reviews opgehaald; eerste keer geen melding');
$list = lvReviewList();
ok($list['unanswered'] === 1 && $list['distribution']['5'] === 1 && $list['ratings'][0]['average'] === 4.6, 'reviews: onbeantwoord, verdeling, sterren');
$list = lvReviewReply(['id' => 'rv1', 'body' => 'Dank je wel!']);
ok($list['unanswered'] === 0 && $GLOBALS['replied'][0][1]['data']['relationships']['review']['data']['id'] === 'rv1', 'review beantwoorden');
throwsStatus(fn() => lvReviewReply(['id' => 'rv1', 'body' => '']), 400, 'leeg antwoord geweigerd');
lvReviewDelete(['id' => 'rv1']);
ok(lvReviewList()['unanswered'] === 1 && $GLOBALS['replied'][1][0] === 'DELETE', 'antwoord verwijderen');

// (6) TestFlight
$n0 = count($apns);
$tf = lvTestflight(true);
ok($tf['testers'] === 42 && $tf['builds'][0]['version'] === '1.0.9' && $tf['groups'][0]['publicLink'] !== null, 'TestFlight-overzicht');
ok(count($apns) === $n0 + 1 && lvTestflight(true) && count($apns) === $n0 + 1, 'verloopt-bijna-melding één keer');

// (8) Android minimumversie en notities
lvAndroidSet(['minVersionCode' => 2, 'urgent' => ['nl' => 'Werk bij', 'en' => 'Please update'], 'notesFor' => ['versionCode' => (int)lvAndroidLatest()['versionCode'], 'nl' => 'Nieuw!', 'en' => '']]);
$al = lvAndroidLatest();
ok($al['minVersionCode'] === 2 && $al['urgent']['nl'] === 'Werk bij' && $al['notes']['nl'] === 'Nieuw!' && $al['notes']['en'] !== '', 'android: minimumversie en notities');

// (1)(2)(3) overstap en opruimen
$ad = lvAdoption();
ok(isset($ad['ios']['share'], $ad['android']['active']) && $ad['ios']['active'] >= 1, 'overstap per platform');
db()->prepare('UPDATE apple_devices SET last_seen = ? WHERE enabled = 0')->execute([lvNow() - 40 * 86400]);
$gone = lvCleanDevices();
ok($gone >= 1 && lvDelivery()['cleaned'] === $gone, 'uitgeschakelde apparaten opgeruimd en geteld');

// (10) weekoverzicht en export
$r = lvMaybeWeekReport(true);
ok(isset($r['sent']) && lvReports()['history'][0]['week'] === $r['sent'], 'weekoverzicht bewaard');
[$name, $csv] = lvExport('reviews', 30);
ok(str_starts_with($name, 'laadvrij-reviews-') && str_contains($csv, "'=cmd") && !str_contains($csv, ',=cmd'), 'CSV-export, geen formules');
[$name, $csv] = lvExport('daily', 30);
ok(count(explode("\n", trim($csv))) === 31, 'CSV per dag');
throwsStatus(fn() => lvExport('x', 7), 400, 'onbekende export');
$o = lvOverview(7);
ok(isset($o['adoption'], $o['delivery'], $o['website'], $o['counts']['openFeedback']), 'overview bevat de nieuwe onderdelen');


// --- handmatige update-melding met eigen versie (Laadvrij: ook zonder App Store Connect)
lvAppleRegister(['token' => $tok('e'), 'platform' => 'macos', 'env' => 'sandbox', 'version' => '1.0.0', 'build' => '2', 'locale' => 'de-DE']);
lvAppleRegister(['token' => $tok('f'), 'platform' => 'macos', 'env' => 'production', 'version' => '1.0.1', 'build' => '5']);
$n0 = count($apns);
$r = lvAppleSendNow(['platform' => 'macos', 'version' => '1.0.1', 'build' => 5]);
$mine = array_values(array_filter(array_slice($apns, $n0), fn($a) => str_contains($a['url'], $tok('e'))));
ok($r['run']['recipients'] >= 1 && $mine && !array_filter(array_slice($apns, $n0), fn($a) => str_contains($a['url'], $tok('f'))), 'handmatig: alleen Macs met oudere build');
ok($mine && str_contains($mine[0]['url'], 'api.sandbox.push.apple.com') && $mine[0]['body']['aps']['alert']['body'] !== '', 'handmatig: sandbox-host en Mac-tekst');
throwsStatus(fn() => lvAppleSendNow(['platform' => 'macos', 'version' => 'nieuw']), 400, 'handmatig: ongeldige versie');
throwsStatus(fn() => lvAppleSendNow(['platform' => 'android']), 400, 'handmatig: alleen ios of macos');
// zonder App Store-id: App Store Connect-onderdelen worden overgeslagen
$GLOBALS['LV_TEST_CONFIG']['APP_STORE_ID'] = 'geen-id';
ok(lvAppId() === '' && isset(lvAppleCheck(true)['skipped']) && isset(lvSyncReviews(true)['skipped']), 'zonder App Store-id: live versie en reviews overgeslagen');
ok(lvStoreUrl() === 'https://laadvrij.lrvdlinden.app/', 'zonder App Store-id: link naar de website');
$GLOBALS['LV_TEST_CONFIG']['APP_STORE_ID'] = '6800000000';
unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
throwsStatus(fn() => lvCiTick(), 401, 'ci/tick zonder token');

// --- schema werkt ook in MySQL-vorm (alleen de SQL-opbouw)
$GLOBALS['LV_TEST_CONFIG']['DB_DSN'] = 'mysql:host=x';
ok(str_contains(lvUpsertSql('kv', ['k', 'v'], ['k']), 'ON DUPLICATE KEY UPDATE v = VALUES(v)'), 'MySQL-upsert');
unset($GLOBALS['LV_TEST_CONFIG']['DB_DSN']);

// --- doorsturen naar stats.lrvdlinden.app
$GLOBALS['LV_TEST_CONFIG']['STATS_FORWARD'] = '1';
$statsCalls = [];
$prevMock = $GLOBALS['LV_HTTP_MOCK'];
$GLOBALS['LV_HTTP_MOCK'] = function ($method, $url, $headers, $body) use (&$statsCalls, $prevMock) {
    if (!str_starts_with($url, LV_STATS_API)) return $prevMock($method, $url, $headers, $body);
    $statsCalls[] = [$url, json_decode((string)$body, true), $headers];
    if (str_ends_with($url, '/beheer/login')) return ['status' => 200, 'error' => null, 'body' => json_encode(['token' => 'tok'])];
    return ['status' => 200, 'error' => null, 'body' => '{"ok":true}'];
};
lvStatsForward('/ping', ['install' => 'x', 'platform' => 'android']);
ok(str_ends_with($statsCalls[0][0], '/ping?app=laadvrij') && $statsCalls[0][1]['app'] === 'laadvrij' && $statsCalls[0][1]['install'] === 'x', 'doorsturen met app=laadvrij');
$statsCalls = [];
$m = lvStatsMigrate(true);
$tables = array_values(array_unique(array_map(fn($c) => $c[1]['table'] ?? null, array_filter($statsCalls, fn($c) => str_contains($c[0], '/beheer/import')))));
ok(isset($m['done']) && kvGet('stats_migrated') !== null && in_array('installs', $tables, true) && in_array('apple_devices', $tables, true), 'bestaande gegevens overgezet');
ok(in_array('authorization: Bearer tok', end($statsCalls)[2], true), 'overzetten met de beheer-inlog van stats');
ok(isset(lvStatsMigrate()['skipped']), 'overzetten maar één keer');
$n0 = count($apns);
$live['IOS'] = ['2.0.0', '300'];
$r = lvAppleCheck(true);
ok(($r['ios']['via'] ?? '') === 'stats' && count($apns) === $n0 && (int)lvOne('SELECT COUNT(*) FROM push_queue') === 0, 'met stats: geen eigen update-melding');
throwsStatus(fn() => lvAdminRegister(['token' => str_repeat('f', 64), 'topic' => 'app.lrvdlinden.weekbeheer', 'env' => 'production']), 400, 'alleen LRbeheer als beheer-app');
$n0 = count($apns);
lvAdminNotify('report', 'x');
ok(count($apns) === $n0, 'met stats: LRbeheer krijgt zijn meldingen van stats, niet van hier');
$GLOBALS['LV_HTTP_MOCK'] = $prevMock;

array_map('unlink', glob("$tmp/*")); @rmdir($tmp);

// --- laadpalen: volgen, meldingen, Live Activity en tarieven
$oudeMock = $GLOBALS['LV_HTTP_MOCK']; $ndw = ['A' => [0, 2], 'B' => [1, 2]]; $push = []; $ndwStatus = 200;
$GLOBALS['LV_HTTP_MOCK'] = function ($m, $url, $h, $b) use (&$ndw, &$push, &$ndwStatus) {
    if (str_starts_with($url, LV_NDW)) { $f = [];
        foreach ($ndw as $id => [$v, $t]) $f[] = ['id' => "NL-$id", 'geometry' => ['coordinates' => [$id === 'A' ? 5.9600 : 5.9630, 52.2100]],
            'properties' => ['address' => "Straat $id", 'last_updated' => '2026-12-29T17:00:00Z', 'availabilities' => [['available' => $v, 'total' => $t]]]];
        return ['status' => $ndwStatus, 'body' => json_encode(['features' => $f]), 'error' => null]; }
    $push[] = ['url' => $url, 'h' => $h, 'b' => json_decode((string)$b, true)];
    return str_contains($url, str_repeat('e', 64)) ? ['status' => 410, 'body' => '{"reason":"Unregistered"}', 'error' => null] : ['status' => 200, 'body' => '', 'error' => null];
};
$T = str_repeat('a', 64); $L = str_repeat('b', 80); $A = ['id' => 'NL-A', 'lat' => 52.21, 'lon' => 5.96, 'naam' => 'Straat A'];
$sync = fn($x = []) => lvPalenSync($x + ['token' => $T, 'env' => 'production', 'voorkeuren' => ['vrij' => true, 'vol' => true, 'tip' => true, 'dagen' => '1111111', 'van' => 0, 'tot' => 1440], 'favorieten' => [$A]]);
throwsStatus(fn() => lvPalenSync(['token' => 'x']), 400, 'sync weigert een kapot token');
ok($sync()['gevolgd'] === 1, 'favoriet gevolgd');
lvPalenTick(); ok(!$push, 'eerste stand geeft geen melding');
$ndw['A'] = [1, 2]; lvPalenTick();
ok(count($push) === 1 && $push[0]['b']['aps']['alert']['title'] === 'Je laadpaal is vrij' && str_contains($push[0]['b']['url'], 'id=NL-A') && $push[0]['b']['aps']['category'] === 'laadpaal', 'melding als een plek vrijkomt');
lvPalenTick(); ok(count($push) === 1, 'geen dubbele melding');
$ndw['A'] = [0, 2]; lvPalenTick();
ok(count($push) === 2 && str_contains($push[1]['b']['aps']['alert']['body'], 'Straat B') && str_contains($push[1]['b']['url'], 'NL-B'), 'vol, met tip in de buurt');
$ndwStatus = 500; $ndw['A'] = [1, 2]; ok(lvPalenTick()['fouten'] === 1 && count($push) === 2, 'storing bij NDW geeft geen melding'); $ndwStatus = 200;
$ndw['A'] = [0, 2]; lvPalenTick(); $push = [];
$sync(['wachten' => [$A + ['begonnen' => lvNow() - 60, 'liveToken' => $L]], 'voorkeuren' => ['vrij' => false]]);
lvPalenTick(); ok(!$push, 'wachten zolang de paal vol is');
$ndw['A'] = [2, 2]; lvPalenTick();
$live = array_values(array_filter($push, fn($p) => str_contains($p['url'], $L)));
ok(count($push) === 2 && count($live) === 1 && $live[0]['b']['aps']['event'] === 'end' && $live[0]['b']['aps']['content-state']['vrij'] === 2, 'wacht: melding en einde van de Live Activity');
ok(in_array('apns-topic: ' . LV_BUNDLE . '.push-type.liveactivity', $live[0]['h'], true), 'Live Activity op het juiste topic');
$wb = lvNow() - 60; $sync(['wachten' => [$A + ['begonnen' => (int)lvOne("SELECT begonnen FROM volg WHERE soort = 'wacht'")]]]);
$push = []; lvPalenTick(); ok(!$push, 'zelfde wacht opnieuw gemeld: niet nog eens');
$kl = lvPalenSync(['token' => lvOne('SELECT token FROM volg WHERE klaar = 1'), 'wachten' => [$A + ['begonnen' => (int)lvOne("SELECT begonnen FROM volg WHERE soort = 'wacht' AND klaar = 1")]], 'favorieten' => []]);
ok($kl['klaar'] === [$A['id']], 'app hoort dat het wachten klaar is');
$sync(); ok((int)lvOne("SELECT COUNT(*) FROM volg WHERE soort = 'wacht'") === 0, 'weggelaten wacht wordt gewist');
// wachten op een groep: één melding, voor de paal die vrij is
$B = ['id' => 'NL-B', 'lat' => 52.21, 'lon' => 5.963, 'naam' => 'Straat B']; $gb = lvNow() - 60;
$groep = function () use ($sync, &$gb, $L, $A, $B) { return $sync(['voorkeuren' => ['vrij' => true], 'groepen' => [['begonnen' => $gb, 'liveToken' => $L, 'palen' => [$A, $B]]]]); };
$tekst = function () use (&$push) { return array_values(array_filter($push, fn($p) => isset($p['b']['aps']['alert']))); };
$ndw['A'] = [0, 2]; $ndw['B'] = [0, 2]; lvPalenTick(); $push = [];
ok($groep()['gevolgd'] === 3, 'groep van twee palen gevolgd'); lvPalenTick(); ok(!$tekst() && count($push) === 1 && $push[0]['b']['aps']['event'] === 'update', 'groep: geen melding zolang alles vol is'); $push = [];
$ndw['B'] = [1, 2]; lvPalenTick(); $live = array_values(array_filter($push, fn($p) => str_contains($p['url'], $L)));
ok(count($push) === 2 && $push[0]['b']['aps']['alert'] === ['title' => 'Er is een laadpaal vrij', 'body' => 'Er is nu 1 plek vrij bij Straat B.'] && str_contains($push[0]['b']['url'], 'NL-B'), 'groep: één melding met de vrije paal');
ok(count($live) === 1 && $live[0]['b']['aps']['event'] === 'end' && $live[0]['b']['aps']['content-state']['totaal'] === 4, 'groep: Live Activity telt alle plekken');
$push = []; lvPalenTick(); ok(!$push && $groep()['groepKlaar'] === [$gb], 'groep: niet nog eens, en de app hoort dat het klaar is');
$ndw['A'] = [1, 2]; lvPalenTick(); ok(count($push) === 1 && $push[0]['b']['aps']['alert']['title'] === 'Je laadpaal is vrij', 'vaste paal meldt weer gewoon na de groep');
$ndw['A'] = [0, 2]; $ndw['B'] = [0, 2]; lvPalenTick(); $push = []; $gb = lvNow() - LV_WACHT_MAX - 5; $groep(); lvPalenTick();
ok(count($push) === 1 && $push[0]['b']['aps']['event'] === 'end' && $groep()['groepKlaar'] === [$gb], 'groep: stopt na 8 uur');
$gb = lvNow(); $groep(); $push = []; $ndw['A'] = [2, 2]; lvPalenTick(); ok(count($tekst()) === 1, 'vaste paal in de groep geeft geen dubbele melding');
$sync(); ok((int)lvOne("SELECT COUNT(*) FROM volg WHERE soort = 'groep'") === 0, 'weggelaten groep wordt gewist');
$E = str_repeat('e', 64); lvPalenSync(['token' => $E, 'wachten' => [$A + ['begonnen' => 5]], 'favorieten' => []]); lvPalenTick();
ok((int)lvOne('SELECT COUNT(*) FROM volg_apparaten WHERE token = ?', [$E]) === 0, 'dood token opgeruimd');
$di = strtotime('2026-12-29T18:30:00+01:00');
ok(lvInVenster(['dagen' => '0100000', 'van' => 1020, 'tot' => 1320], $di) && !lvInVenster(['dagen' => '1000000', 'van' => 1020, 'tot' => 1320], $di), 'tijdvak op dinsdag');
ok(lvInVenster(['dagen' => '1000000', 'van' => 1320, 'tot' => 360], strtotime('2026-12-29T02:00:00+01:00')), 'tijdvak over middernacht hoort bij de vorige dag');
lvPalenWeg(['token' => $T]); ok((int)lvOne('SELECT COUNT(*) FROM volg') === 0, 'alles gewist');
$gz = tempnam($tmp, 't');
file_put_contents($gz, gzencode(json_encode([
    ['id' => 'T1', 'currency' => 'EUR', 'x' => 'acc{olade "en\\ quote', 'elements' => [['price_components' => [['type' => 'ENERGY', 'price' => 0.3041, 'vat' => 21.0]], 'restrictions' => ['start_date' => '2026-07-01', 'end_date' => null]]]],
    ['id' => 'T2', 'currency' => 'EUR', 'elements' => [['price_components' => [['type' => 'ENERGY', 'price' => 0.50, 'vat' => null]], 'restrictions' => ['start_time' => '17:00', 'end_time' => '21:00']],
        ['price_components' => [['type' => 'ENERGY', 'price' => 0.20, 'vat' => null], ['type' => 'FLAT', 'price' => 0.35, 'vat' => null]], 'restrictions' => null]]],
])));
ok(lvTarievenLees($gz)['tarieven'] === 2, 'tarieven streamend gelezen');
$t = (array)lvTarieven('T1,T2,onbekend')['tarieven'];
ok(count($t) === 2 && abs($t['T1']['kwh'] - 0.368) < 0.0005 && $t['T1']['btwBekend'], 'prijs inclusief btw');
$els = json_decode((string)lvOne("SELECT data FROM tarieven WHERE id = 'T2'"), true);
ok(lvTariefNu($els, $di)['kwh'] === 0.5 && lvTariefNu($els, $di)['start'] === 0.35 && lvTariefNu($els, $di + 5 * 3600)['kwh'] === 0.2, 'avondtarief en daltarief');
$dag = lvTariefDag($els, $di); ok(count($dag) === 24 && count(array_unique($dag)) > 1 && lvTariefDag([['p' => ['ENERGY' => [0.4, null]]]], $di) === null, 'prijs per uur, alleen als hij wisselt');
ok(lvTariefNu([['p' => ['ENERGY' => [0.4, 21], 'TIME' => [3.0, null]]]], $di)['minuut'] === 0.05 && array_key_exists('dag', ((array)lvTarieven('T1', true)['tarieven'])['T1']), 'minuuttarief en dagprijzen op verzoek');
ok(lvPalenBeheer()['tarieven'] === 2, 'beheeroverzicht laadpalen');

// --- verwachte drukte (di 29 dec 2026, 18:30 = vakje 1*24+18)
$ev = fn($s, $u = '2026-12-29T17:00:00Z') => ['status' => $s, 'last_updated' => $u];
$locs = fn(array $a, array $b = []) => (function () use ($a, $b, $tmp) { $f = tempnam($tmp, 'd'); file_put_contents($f, gzencode(json_encode([
    ['country_code' => 'NL', 'party_id' => 'AAA', 'id' => 'x-1', 'evses' => $a], ['country_code' => 'NL', 'party_id' => 'BBB', 'id' => 'y', 'evses' => $b]]))); return $f; })();
ok(lvDrukteCel($di) === 42 && lvDrukteCel(strtotime('2027-01-03T23:59:00+01:00')) === 167 && lvDrukteCel(strtotime('2026-07-06T00:10:00+02:00')) === 0, 'vakje per dag en uur, ook in de zomertijd');
ok(lvDrukte('NL-AAA-x-1')['sinds'] === null && lvDrukte('NL-AAA-x-1')['uren'][6][23] === null && count(lvDrukte('NL-AAA-x-1')['uren'][0]) === 24, 'onbekende paal: lege drukte');
$r = lvDrukteLees($locs([$ev('CHARGING'), $ev('AVAILABLE'), $ev('UNKNOWN'), $ev('REMOVED')], [$ev('OUTOFORDER'), $ev('CHARGING', '2026-12-20T00:00:00Z')]), $di);
ok($r['palen'] === 1 && $r['nieuw'] === 1, 'defect, onbekend en vastgelopen status tellen niet mee');
$d = lvDrukte('NL-AAA-x-1'); ok($d['uren'][1][18] === null && $d['dagen'] === 1 && $d['sinds'] === $di, 'één meting is te weinig');
lvDrukteLees($locs([$ev('BLOCKED'), $ev('RESERVED')], [$ev('AVAILABLE')]), $di + 1500);
$d = lvDrukte('NL-AAA-x-1'); ok($d['uren'][1][18] === 75 && $d['dagen'] === 1, 'gemiddelde van twee metingen, zelfde dag telt één keer');
ok($d['uren'][0][18] === 75 && $d['uren'][4][18] === 75 && $d['uren'][5][18] === null && $d['uren'][1][19] === null, 'gat gevuld uit werkdagen, niet uit het weekend');
lvDrukteLees($locs([$ev('AVAILABLE', '2026-12-30T17:00:00Z')]), $di + 86400); $d = lvDrukte('NL-AAA-x-1');
ok($d['dagen'] === 2 && $d['uren'][2][18] === 50 && $d['uren'][1][18] === 75, 'tweede dag: één eigen meting telt mee in het werkdaggemiddelde');
for ($i = 0; $i < 60; $i++) lvDrukteLees($locs([$ev('CHARGING', '2027-01-05T17:00:00Z')]), $di + 7 * 86400);
ok(lvDrukte('NL-AAA-x-1')['uren'][1][18] >= 99 && lvDrukte('NL-BBB-y')['dagen'] === 1, 'oude metingen wegen steeds minder, teller loopt niet over');
throwsStatus(fn() => lvDrukte('x y'), 400, 'drukte: ongeldige id');
ok(lvPalenBeheer()['drukte']['palen'] === 2, 'beheeroverzicht drukte');

// --- gids: paalnummers, snelladers en defecte punten
ok(lvVermogen(['max_electric_power' => null, 'max_voltage' => 1000, 'max_amperage' => 300]) === 300000 && lvVermogen(['max_electric_power' => 50000, 'max_voltage' => 1000, 'max_amperage' => 300]) === 50000 && lvVermogen([]) === 0, 'vermogen uit volt en ampère als de aanbieder het niet opgeeft');
$con = fn($w, $st = 'IEC_62196_T2_COMBO') => ['max_electric_power' => $w, 'standard' => $st];
$gz = tempnam($tmp, 'g'); file_put_contents($gz, gzencode(json_encode([
    ['country_code' => 'NL', 'party_id' => 'UFC', 'id' => '1', 'address' => 'Rijksweg A1', 'operator' => ['name' => 'Fastned'], 'coordinates' => ['latitude' => '52.18538', 'longitude' => '5.89106'], 'evses' => [
        ['evse_id' => 'NL*UFC*E900193*1', 'physical_reference' => '900193*1', 'status' => 'AVAILABLE', 'connectors' => [$con(150000), $con(50000, 'CHADEMO')]],
        ['evse_id' => 'NL*UFC*E900193*2', 'physical_reference' => '2', 'status' => 'OUTOFORDER', 'connectors' => [$con(300000)]], ['evse_id' => 'NL*UFC*E900199*9', 'status' => 'REMOVED', 'connectors' => [$con(300000)]]]],
    ['country_code' => 'NL', 'party_id' => 'NUO', 'id' => '2', 'address' => 'Lindelaan 12', 'owner' => ['name' => 'Gemeente'], 'coordinates' => ['latitude' => '52.2', 'longitude' => '5.9'], 'evses' => [
        ['evse_id' => 'NL*NUO*EEVO*GDH15*1', 'physical_reference' => 'LC7265', 'status' => 'CHARGING', 'connectors' => [$con(null)]]]],
    ['country_code' => 'BE', 'party_id' => 'X', 'id' => '3', 'coordinates' => ['latitude' => '50.1', 'longitude' => '4.9'], 'evses' => [['evse_id' => 'BE*X*E1234', 'status' => 'AVAILABLE', 'connectors' => [$con(150000)]]]]])));
throwsStatus(fn() => lvPaalZoek('LC7265'), 503, 'paalnummer: gids nog leeg');
lvDrukteLees($gz, $di + 8 * 86400, new LvGids(true));
$s = json_decode(lvGidsMeta('snelladers')['v'], true)['palen'];
ok(count($s) === 1 && $s[0] === ['NL-UFC-1', 'Rijksweg A1', 'Fastned', 52.18538, 5.89106, 300, ['ccs' => 300, 'chademo' => 50], 2, 1], 'snelladers: alleen Nederland en vanaf 50 kW, verwijderde punten tellen niet');
$vind = fn($c) => array_column(lvPaalZoek($c)['palen'], 'id');
ok($vind('lc 72-65') === ['NL-NUO-2'] && $vind('NL*NUO*EEVO*GDH15') === ['NL-NUO-2'], 'paalnummer met spaties en zonder aansluiting');
ok($vind('https://qr.example.com/s?evse=NL%2AUFC%2AE900193%2A2') === ['NL-UFC-1'] && $vind('https://laad.nl/p/900193*1') === ['NL-UFC-1'], 'QR-code met link');
ok($vind('NL*UFC*E900193*1*1') === ['NL-UFC-1'] && $vind('E900199') === [] && $vind('hallo daar') === [], 'te lang nummer, verwijderd punt en onzin');
throwsStatus(fn() => lvPaalZoek(' '), 400, 'leeg paalnummer');

// --- Apple Kaarten voor de Homey-widget
$oudeConfig = $GLOBALS['LV_TEST_CONFIG'] ?? null;
$GLOBALS['LV_TEST_CONFIG'] = ['MAPKITJS_KEY_ID' => ''] + ($oudeConfig ?? []); throwsStatus(fn() => lvMapkit(), 503, 'kaartsleutel nog niet ingesteld');
openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $kaartSleutel);
$GLOBALS['LV_TEST_CONFIG'] = ['MAPKITJS_KEY_ID' => 'KAART12345', 'MAPKITJS_P8_CERT' => $kaartSleutel, 'TEAM_ID' => 'EU3UY476T6'] + ($oudeConfig ?? []);
$m = lvMapkit(); $deel = array_map(fn($x) => json_decode(lvB64urlDecode($x), true), array_slice(explode('.', $m['token']), 0, 2));
ok($deel[0]['kid'] === 'KAART12345' && $deel[1]['origin'] === 'https://laadvrij.lrvdlinden.app' && $deel[1]['exp'] - $deel[1]['iat'] === 1800, 'kaartsleutel: half uur, alleen op ons domein');
$GLOBALS['LV_TEST_CONFIG'] = $oudeConfig;

// --- route
$vragen = 0; $GLOBALS['LV_HTTP_MOCK'] = function ($m, $u) use (&$vragen) { $vragen++;
    return ['status' => 200, 'error' => null, 'body' => json_encode(['code' => 'Ok', 'routes' => [['distance' => 125384.4, 'duration' => 6136.2, 'geometry' => 'abc'], ['distance' => 1, 'duration' => 2, 'geometry' => 'd']]])]; };
$r = lvRoute('52.21119,5.96991', '51.9244,4.4777'); lvRoute('52.2112,5.9699', '51.92441,4.47771');
ok($r['routes'][0] === ['m' => 125384, 's' => 6136, 'lijn' => 'abc'] && count($r['routes']) === 2 && $vragen === 1, 'route met alternatief, tweede keer uit de cache');
throwsStatus(fn() => lvRoute('52.2,5.9', '40.7,-74.0'), 400, 'route buiten Europa'); throwsStatus(fn() => lvRoute('x', '51.9,4.4'), 400, 'route zonder plek');

// --- navigatie
function array_all_ok(array $l, callable $f): bool { foreach ($l as $x) if (!$f($x)) return false; return true; }
$l = [[52.0, 5.0], [52.01, 5.0], [52.02, 5.001], [52.02, 5.05]];
ok(lvLijnUit(lvLijnIn($l)) === $l && lvLijnIn([[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]]) === '_p~iF~ps|U_ulLnnqC_mqNvxq`@', 'lijn heen en terug');
$sp = new LvSpoor($l); $op = $sp->op(52.005, 5.0001, 0.0);
ok($op !== null && abs($op - 556) < 3 && $sp->op(52.005, 5.0001, 180.0) === null && $sp->op(52.005, 5.002) === null, 'plek op de route, niet aan de andere kant van de weg of ernaast');
$h = lvHectoPlek('A1', 'Re', 855); $h2 = lvHectoPlek('A1', 'Li', 855);
ok($h && $h2 && lvHoek($h[2], $h2[2]) > 150 && lvAfstand($h[0], $h[1], $h2[0], $h2[1]) < 100 && lvHectoPlek('A999', 'Re', 1) === null, 'hectometerpaal met rijrichting');
$rec = fn($t, $x, $g = '') => "<sit:situationRecord xsi:type=\"sit:$t\" id=\"" . md5($t . $x . $g) . "\" version=\"1\"><com:validityStatus>active</com:validityStatus>$g<loc:bearing>5</loc:bearing><loc:latitude>52.005</loc:latitude><loc:longitude>5.0001</loc:longitude>$x</sit:situationRecord>";
$b = lvLeesBeeld('<a>' . $rec('Accident', '') . $rec('VehicleObstruction', '<sit:vehicleObstructionType>brokenDownVehicle</sit:vehicleObstructionType><loc:lane>hardShoulder</loc:lane>') . $rec('Accident', '', '<com:overallEndTime>2020-01-01T00:00:00Z</com:overallEndTime>')
    . $rec('RoadOrCarriagewayOrLaneManagement', '<sit:roadOrCarriagewayOrLaneManagementType>roadClosed</sit:roadOrCarriagewayOrLaneManagementType>') . $rec('SpeedManagement', '') . '</a>', time());
ok(array_column($b, 'tekst') === ['Ongeval', 'Pechgeval op de vluchtstrook'] && $b[0]['koers'] === 5, 'situaties: verlopen, zonder eind en andere soorten vallen af');
$bord = fn($i, $l, $d) => "<event><ts_event>x</ts_event><sign_id><uuid>u$i</uuid></sign_id><lanelocation><road>A1</road><carriageway>R</carriageway><lane>$l</lane><km>85.5</km></lanelocation></event><event><ts_event>x</ts_event><sign_id><uuid>u$i</uuid></sign_id><display>$d</display></event>";
$m = lvLeesMatrix($bord(1, 2, '<lane_closed flashing="false"/>') . $bord(2, 1, '<speedlimit flashing="false" red_ring="true">70</speedlimit>'));
ok(count($m) === 1 && $m[0]['stroken'] === ['70', 'x'] && $m[0]['soort'] === 'kruis' && $m[0]['limiet'] === 70, 'matrixborden van links naar rechts');
$meet = fn($h, $v) => "<roa:siteMeasurements><roa:measurementSiteReference id=\"RWS01_MONIBAS_0011hrr{$h}ra\"/><com:vehicleFlowRate>60</com:vehicleFlowRate><com:speed>$v</com:speed><com:vehicleFlowRate>0</com:vehicleFlowRate><com:speed>1</com:speed></roa:siteMeasurements>";
$f = lvLeesFiles(gzencode($meet('0850', 90) . $meet('0855', 20) . $meet('0860', 24) . $meet('0865', 22) . $meet('0870', 95) . $meet('0900', 30)));
ok(count($f) === 1 && $f[0]['lengte'] === 1400 && $f[0]['kmu'] === 22 && $f[0]['vertraging'] > 150 && $f[0]['tekst'] === 'Stilstaand verkeer', 'file uit meetlussen, één traag punt is geen file');
$d = lvLeesAutobahn(['identifier' => 'x', 'future' => false, 'isBlocked' => 'false', 'title' => 'A3', 'description' => [], 'abnormalTrafficType' => 'QUEUING_TRAFFIC', 'delayTimeValue' => '12', 'coordinate' => ['lat' => 51, 'long' => 6.8], 'geometry' => "{'type': 'LineString', 'coordinates': [[6.8, 51.0], [6.81, 50.99]]}"], 'A3');
ok($d['soort'] === 'file' && $d['vertraging'] === 720 && $d['eind'] === [50.99, 6.81], 'Duitse file'); ok(lvLeesAutobahn(['coordinate' => ['lat' => 51, 'long' => 6.8], 'title' => 'iets'], 'A3') === null, 'onbekende Duitse melding valt af');
$o = lvOpRoute($sp, [['soort' => 'file', 'lat' => 52.003, 'lon' => 5.0, 'koers' => 0, 'eind' => [52.013, 5.0003], 'lengte' => 1112, 'vertraging' => 100], ['soort' => 'pech', 'lat' => 52.001, 'lon' => 5.0], ['soort' => 'pech', 'lat' => 52.5, 'lon' => 5.0], ['soort' => 'dicht', 'lat' => 52.004, 'lon' => 5.0, 'eind' => [52.004, 5.02]]]);
ok(array_column($o['verkeer'], 'soort') === ['pech', 'file'] && abs($o['vertraging'] - 100) <= 1 && abs($o['verkeer'][1]['lengte'] - 1112) < 15, 'verkeer op de route, een dichte zijweg telt niet mee');
$a = lvAfslag(['maneuver' => ['type' => 'off ramp', 'modifier' => 'slight right'], 'exits' => '8', 'destinations' => 'Amersfoort, Hoevelaken', 'ref' => 'A28']);
ok($a['zin'] === 'Neem afslag 8, richting Amersfoort en Hoevelaken' && $a['pijl'] === 'licht_rechts' && $a['afrit'] === '8', 'zin voor een afslag');
$a = lvAfslag(['maneuver' => ['type' => 'fork', 'modifier' => 'slight right'], 'destinations' => 'A 28: Zwolle, Amersfoort, Utrecht']); ok($a['kop'] === 'Houd rechts aan' && $a['bord'] === 'A28' && $a['sub'] === 'Zwolle, Amersfoort', 'splitsing met wegnummer');
ok(lvAfslag(['maneuver' => ['type' => 'roundabout', 'modifier' => 'right', 'exit' => 3], 'name' => 'Kamp'])['zin'] === 'Op de rotonde: neem de derde afslag', 'rotonde'); ok(lvAfslag(['maneuver' => ['type' => 'turn', 'modifier' => 'left'], 'name' => 'Hogeweg'])['zin'] === 'Sla linksaf naar Hogeweg', 'bocht');
$weg = fn(array $p, $s) => ['distance' => 3000, 'duration' => $s, 'geometry' => (function ($p) { return lvLijnIn(array_map(fn($q) => [$q[0] * 10, $q[1] * 10], $p)); })($p), 'legs' => [['summary' => 'A1', 'admins' => [['iso_3166_1' => 'NL']], 'annotation' => ['maxspeed' => [['speed' => 130, 'unit' => 'km/h'], ['speed' => 130, 'unit' => 'km/h'], ['unknown' => true]]], 'steps' => [
    ['distance' => 2000, 'duration' => 100, 'name' => 'A1', 'ref' => 'A1', 'maneuver' => ['type' => 'depart', 'location' => [5.0, 52.0]], 'intersections' => [['geometry_index' => 0, 'admin_index' => 0, 'location' => [5.0, 52.0]]]],
    ['distance' => 10, 'duration' => 1, 'maneuver' => ['type' => 'new name', 'modifier' => 'straight', 'location' => [5.0, 52.01]], 'intersections' => []],
    ['distance' => 1000, 'duration' => 50, 'name' => 'Kamp', 'maneuver' => ['type' => 'turn', 'modifier' => 'right', 'location' => [5.001, 52.02]], 'intersections' => [['geometry_index' => 2, 'location' => [5.001, 52.02], 'lanes' => [['indications' => ['straight'], 'valid' => false], ['indications' => ['straight', 'right'], 'valid' => true, 'valid_indication' => 'right']]]]],
    ['distance' => 0, 'duration' => 0, 'maneuver' => ['type' => 'arrive', 'location' => [5.05, 52.02]], 'intersections' => [['geometry_index' => 3, 'location' => [5.05, 52.02]]]]]]]];
$omweg = [[52.0, 5.0], [52.0, 5.03], [52.02, 5.05]]; $gevraagd = [];
lvGidsZet('verkeer', lvJson(['files' => [['id' => 'f', 'soort' => 'file', 'tekst' => 'Stilstaand verkeer', 'lat' => 52.003, 'lon' => 5.0, 'koers' => 0, 'eind' => [52.013, 5.0003], 'lengte' => 1112, 'vertraging' => 900]], 'filesAt' => time()]));
$GLOBALS['LV_HTTP_MOCK'] = function ($m, $u, $h, $b) use (&$gevraagd, $weg, $l, $omweg) { $v = json_decode((string)$b, true); $gevraagd[] = $v; return ['status' => 200, 'error' => null, 'body' => json_encode(['code' => 'Ok', 'routes' => [isset($v['exclude_polygons']) ? $weg($omweg, 400) : $weg($l, 150)]])]; };
$r = lvNavi(['van' => [52.0, 5.0], 'naar' => [52.02, 5.05], 'koers' => 370]);
ok(count($gevraagd) === 2 && $gevraagd[0]['locations'][0]['heading'] === 10 && count($gevraagd[1]['exclude_polygons']) === 1, 'file op de beste route: ook om de file heen vragen');
ok(count($r['routes']) === 2 && $r['routes'][0]['s'] === 400 && $r['routes'][1]['vertraging'] >= 895 && $r['verkeerIn'] === ['NL'] && !isset($r['routes'][0]['_p']), 'snelste route met het verkeer van nu voorop');
$st = $r['routes'][1]['stappen']; ok(count($st) === 3 && $st[0]['m'] === 2010 && $st[1]['stroken'] === [['p' => ['recht'], 'g' => false], ['p' => ['recht', 'rechts'], 'g' => true, 'k' => 'rechts']] && $st[2]['kop'] === 'Je bent er', 'stappen met rijstroken, doorrijden is geen stap');
ok(in_array($r['routes'][1]['limiet'][0][1], [100, 130], true) && $r['routes'][1]['limiet'][1] === [2, 0], 'maximumsnelheid, overdag hooguit 100');
$v = lvNaviVerkeer(['lijn' => lvLijnIn($l), 'landen' => ['NL'], 'wegen' => []]); ok($v['vertraging'] >= 895 && $v['verkeer'][0]['soort'] === 'file', 'verkeer op het stuk dat nog komt');
throwsStatus(fn() => lvNavi(['van' => [99, 5], 'naar' => [52, 5]]), 400, 'navigatie met een onmogelijke plek'); throwsStatus(fn() => lvNaviVerkeer(['lijn' => '']), 400, 'verkeer zonder route');
$l = lvNaviLaders(['lijn' => lvLijnIn([[51.03, 6.75], [50.94, 6.96]]), 'stekker' => 'ccs', 'kw' => 100]); $x = $l['palen'][0];
ok(in_array('DE', $l['landen'], true) && count($l['palen']) > 20 && array_all_ok($l['palen'], fn($r) => $r[5] >= 100 && $r[8] === -1 && abs($r[3] - 51) < .2), 'Duitse snelladers langs de route, bezetting onbekend');
ok(lvNaviLaders(['lijn' => lvLijnIn([[51.03, 6.75], [50.94, 6.96]]), 'stekker' => 'chademo'])['palen'] === [], 'geen chademo-gegevens buiten Nederland'); throwsStatus(fn() => lvNaviLaders(['lijn' => '']), 400, 'laders zonder route');

// --- storingen
$st = fn($soort, $i, $paal = 'NL-NUO-2') => lvStoring(['paal' => $paal, 'soort' => $soort, 'install' => str_repeat((string)$i, 8) . '-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'naam' => 'Lindelaan 12', 'lat' => 52.2, 'lon' => 5.9]);
$st('scherm', 1); $st('laadt_niet', 1); $r = $st('kabel', 2);
ok($r['n'] === 2, 'twee toestellen, één melding per toestel per paal');
ok(!str_contains(json_encode(lvAll('SELECT * FROM storingen')), 'aaaa-4aaa'), 'installatienummer niet bewaard');
db()->exec('UPDATE storingen SET at = at - 60'); ok($st('werkt', 3)['n'] === 0, 'werkt weer: oude meldingen vervallen');
$d = (array)lvStoringen('NL-UFC-1,NL-NUO-2')['storingen']; ok($d['NL-UFC-1']['defect'] === 1 && !isset($d['NL-NUO-2']), 'defect volgens de aanbieder');
throwsStatus(fn() => $st('brand!', 4), 400, 'onbekende soort storing'); throwsStatus(fn() => lvStoring(['paal' => 'NL-NUO-2', 'soort' => 'kabel', 'lat' => 52, 'lon' => 5]), 400, 'storing zonder toestel');
$b = lvReisBeheer(); ok(count($b['storingen']) === 3 && $b['snelladers'] === 1 && $b['routesVandaag'] === 1, 'beheeroverzicht storingen');
db()->exec("UPDATE storingen SET at = at - 31 * 86400 WHERE soort = 'kabel'"); db()->exec("UPDATE kv SET at = at - 90000 WHERE k LIKE 'route:%'"); lvReisOpruimen(true);
ok(count(lvReisBeheer()['storingen']) === 2 && !lvAll("SELECT k FROM kv WHERE k LIKE 'route:%'"), 'opruimen: storing na 30 dagen, route na een dag'); $b = lvReisBeheer();
ok(count(lvStoringWis($b['storingen'][0])['storingen']) === 1, 'storing wissen');
for ($i = 0; $i < 20; $i++) try { $st('kabel', 5); } catch (HttpError) {}
throwsStatus(fn() => $st('kabel', 6), 429, 'niet eindeloos melden');
// --- langs de weg (v2)
ok(lvInNl(52.21, 5.97) && lvInNl(53.05, 4.80) && lvInNl(50.77, 6.01) && !lvInNl(50.776, 6.084) && !lvInNl(51.34, 3.28) && !lvInNl(48.8, 2.3), 'landsgrens: Texel en Vaals wel, Aken en Knokke niet');
$fl = lvVast('flits')['l']; ok(count($fl) > 500 && count(array_filter($fl, fn($f) => $f[1] === 'traject')) >= 60 && array_all_ok($fl, fn($f) => $f[2] > 50 && ($f[1] !== 'traject' || count($f[6]) > 1)) && array_all_ok(lvVast('lichten'), fn($x) => $x[0] > 50), 'vaste gegevens langs de weg compleet en alleen Europees Nederland');
$ma = array_values(array_filter($fl, fn($f) => $f[0] === 'r2396474'))[0][6]; ok($ma[0][0] > end($ma)[0], 'trajectcontrole A2 rechts loopt van noord naar zuid');
$nu = time(); $brug = fn($i, $kans, $actie, $van, $tot = null) => "<sit:situationRecord xsi:type=\"sit:GeneralNetworkManagement\" id=\"b$i\"><sit:probabilityOfOccurrence>$kans</sit:probabilityOfOccurrence><com:overallStartTime>" . gmdate('c', $nu + $van) . '</com:overallStartTime>' . ($tot !== null ? '<com:overallEndTime>' . gmdate('c', $nu + $tot) . '</com:overallEndTime>' : '') . "<loc:externalLocationCode>B$i</loc:externalLocationCode><loc:latitude>52.0{$i}5</loc:latitude><loc:longitude>5.0</loc:longitude><sit:operatorActionStatus>$actie</sit:operatorActionStatus><sit:generalNetworkManagementType>bridgeSwingInOperation</sit:generalNetworkManagementType></sit:situationRecord>";
$xml = $brug(0, 'certain', 'implemented', -300) . $brug(0, 'riskOf', 'approved', 300, 600) . $brug(1, 'riskOf', 'approved', 600, 900) . $brug(2, 'riskOf', 'approved', 1200, 1500) . $brug(3, 'certain', 'beingTerminated', -300) . $brug(4, 'certain', 'implemented', -9000);
$bl = lvLeesBruggen($xml, $nu); ok(array_column(lvBruggenNu($bl, $nu), 'tekst') === ['Brug open', 'Brug gaat zo open'], 'bruggen: open en binnen een kwartier, één per brug, vergeten seintje valt af');
ok(count(lvBruggenNu($bl, $nu + 400)) === 3, 'een geplande brug komt er vanzelf bij als het zover is');
$w2 = lvLeesBeeld('<a>' . $rec('WeatherRelatedRoadConditions', '') . $rec('PoorEnvironmentConditions', '<sit:poorEnvironmentType>denseFog</sit:poorEnvironmentType>') . $rec('PoorEnvironmentConditions', '<sit:poorEnvironmentType>strongWinds</sit:poorEnvironmentType>') . '</a>', $nu);
ok(array_column($w2, 'soort') === ['glad', 'zicht'], 'gladheid en mist uit het actuele beeld');

$inst = fn($i) => sprintf('%08d-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $i); $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
$meld = fn($s, $i, $la = 52.005, $lo = 5.0, $k = 0) => lvMelding(['soort' => $s, 'lat' => $la, 'lon' => $lo, 'koers' => $k, 'install' => $inst($i)])['mid'];
$stem = fn($mid, $ja, $i) => lvMeldingStem(['mid' => $mid, 'ja' => $ja, 'install' => $inst($i)]);
$m1 = $meld('pech', 1); throwsStatus(fn() => $meld('ongeval', 1), 429, 'één melding per 20 seconden per toestel');
ok($meld('pech', 2, 52.008) === $m1 && lvMeldingen()[0]['n'] === 2, 'zelfde soort dichtbij is één melding'); $m2 = $meld('pech', 3, 52.008, 5.0, 180); ok($m2 !== $m1, 'aan de andere kant van de weg is een eigen melding');
$stem($m1, true, 2); ok(lvMeldingen()[0]['n'] === 2, 'twee keer stemmen telt niet'); $stem($m2, false, 3); ok(count(lvMeldingen()) === 1, 'de melder zelf zegt nee: weg');
throwsStatus(fn() => $meld('pech', 4, 50.776, 6.084), 400, 'melden buiten Nederland'); throwsStatus(fn() => $meld('alcoholcontrole', 4), 400, 'onbekende soort'); throwsStatus(fn() => lvMelding(['soort' => 'pech', 'lat' => 52, 'lon' => 5]), 400, 'melding zonder toestel'); throwsStatus(fn() => $stem('x', true, 4), 400, 'stem zonder melding');
$m3 = $meld('glad', 5, 52.3, 5.5); foreach ([11, 12] as $i) $stem($m3, false, $i); $stem($m3, false, 13); ok(count(lvMeldingen()) === 2, 'van één internetadres tellen er twee: die kan een melding niet alleen wissen'); $_SERVER['REMOTE_ADDR'] = '10.0.0.3'; $stem($m3, false, 14); $_SERVER['REMOTE_ADDR'] = '10.0.0.1'; ok(count(lvMeldingen()) === 1, 'weg bij twee keer meer nee dan ja');
$m4 = $meld('glad', 6, 52.3, 5.5); foreach ([21, 22, 23, 24, 25] as $i) $stem($m4, true, $i); ok(lvMeldingen()[1]['n'] === 3, 'hooguit twee stemmen per internetadres per melding');
$adr = function (string $a): string { $o = $_SERVER['REMOTE_ADDR']; $_SERVER['REMOTE_ADDR'] = $a; $r = lvWegAdres(); $_SERVER['REMOTE_ADDR'] = $o; return $r; }; ok($adr('2001:db8:1:2::1') === $adr('2001:db8:1:2:ffff::9') && $adr('2001:db8:1:2::1') !== $adr('2001:db8:1:3::1') && $adr('10.0.0.9') === '10.0.0.9' && $adr('::ffff:10.0.0.9') !== $adr('::ffff:10.0.0.8'), 'IPv6 telt per aansluiting, niet per adres');
$zig = lvLijnIn(array_map(fn($i) => [$i % 2 ? 80 : -80, $i % 2 ? 170 : -170], range(1, 2000))); foreach ([['v' => 2], []] as $x) throwsStatus(fn() => lvNaviVerkeer($x + ['lijn' => $zig]), 400, 'onmogelijk lange lijn'); throwsStatus(fn() => lvNaviLaders(['lijn' => $zig]), 400, 'onmogelijk lange lijn bij laders');
(function () { $oud = lvGidsMeta('verkeer')['v']; $mock = $GLOBALS['LV_HTTP_MOCK']; $GLOBALS['LV_HTTP_MOCK'] = fn() => ['status' => 200, 'body' => '<html>Onderhoud</html>', 'error' => null];
    lvGidsZet('verkeer', lvJson(['files' => [['id' => 'x']], 'filesAt' => lvNow() - 60, 'matrix' => [['id' => 'y']], 'matrixAt' => lvNow() - 900])); lvVerkeerVers(-1); $j = json_decode(lvGidsMeta('verkeer')['v'], true);
    ok($j['files'] === [['id' => 'x']] && $j['matrix'] === [] && $j['matrixAt'] === 0, 'storingspagina van NDW: vorige stand nog tien minuten, niet "geen files"'); $GLOBALS['LV_HTTP_MOCK'] = $mock; lvGidsZet('verkeer', lvJson(['files' => []])); ok(lvNaviRond(['lat' => 52.1, 'lon' => 5.1])['verkeerIn'] === [], 'meerijden: zonder gegevens van NDW niet doen alsof'); lvGidsZet('verkeer', $oud); })();
// tekstborden: echte borden van 1 januari 2027, het plaatje wordt teken voor teken gelezen
(function () { $xml = gzdecode(file_get_contents(__DIR__ . '/borden.xml.gz')); $r = lvLeesBorden($xml, [], lvNow()); $l = array_column($r['l'], null, 'bord');
    ok(count($r['l']) === 3 && $l['letop']['zin'] === 'N3 dicht richting Dordrecht: volg Breda' && $l['letop']['klopt'] && str_starts_with(base64_decode($l['letop']['beeld']), "\x89PNG"), 'bord met een waarschuwing gelezen');
    ok($l['tijd']['tijden'] === [['weg' => 'A2', 'naar' => 'knooppunt Batadorp', 'min' => 10], ['weg' => 'N2', 'naar' => 'knooppunt Batadorp', 'min' => 11]] && !isset($l['tijd']['zin']), 'reistijden van een bord');
    ok($l['info']['klopt'] === false && !isset($l['info']['zin']), 'verbod voor vrachtwagens is voor een auto geen waarschuwing en wordt niet voorgelezen');
    ok(lvLeesBorden($xml, ['lees' => array_map(fn() => null, $r['lees'])], lvNow())['l'] === [], 'een bekend plaatje wordt niet opnieuw gelezen');
    ok(lvBordDuid(['Rijkswaterstaat wenst u', 'een gelukkig en veilig', 'nieuwjaar!'], true, false, false, false) === null && lvBordDuid(['.'], true, false, false, false) === null && lvBordPixels('geen plaatje') === null, 'groet, leeg bord en kapot plaatje niet doorgeven');
    ok(lvBordVertaal('N3 dicht richting Dordrecht: volg Breda', 'de') === 'N3 gesperrt Richtung Dordrecht: Breda folgen' && lvBordVertaal('Omleiding Dordrecht: via A16 en N3', 'en') === 'Diversion Dordrecht: via A16 and N3' && lvBordVertaal('Spoorbrug defect', 'fr') === null, 'bord vertaald, en bij een onbekend woord niet');
    $b = $l['letop']; $lijn = lvLijnIn(array_map(fn($i) => [$b['lat'] + $i * .001 * cos(deg2rad($b['koers'])), $b['lon'] + $i * .0016 * sin(deg2rad($b['koers']))], range(-10, 10))); lvGidsZet('borden', lvJson($r));
    $v = ['v' => 2, 'lijn' => $lijn, 'landen' => ['NL'], 'wegen' => []]; $x = lvNaviVerkeer($v + ['borden' => true]); ok(count($x['borden']) === 1 && abs($x['borden'][0]['op'] - 1110) < 120 && !isset($x['borden'][0]['koers']), 'bord op de route');
    ok(!isset(lvNaviVerkeer($v)['borden']) && lvNaviVerkeer(['lijn' => lvLijnIn(array_reverse(lvLijnUit($lijn)))] + $v + ['borden' => true])['borden'] === [], 'alleen als de app erom vraagt, en niet voor de andere rijrichting');
    ok(lvNaviVerkeer(['v' => 3, 'taal' => 'fr', 'borden' => true] + $v)['borden'][0]['zin'] === 'N3 fermé direction Dordrecht: suivez Breda', 'bord in het Frans'); ok(count(lvNaviRond(['v' => 2, 'lat' => $b['lat'], 'lon' => $b['lon'], 'borden' => true])['borden']) === 1, 'bord bij Meerijden'); })();
ok(count(lvHecto('N310|Re')) > 50 && lvHecto('N310|Re') === lvHecto('N310') && count(lvHecto('A1|Re')) > 1500, 'palen van N-wegen met één rijbaan');
db()->prepare('UPDATE wegmeldingen SET tot = ? WHERE mid = ?')->execute([$nu + 60, $m1]); $_SERVER['REMOTE_ADDR'] = '10.0.0.2'; $stem($m1, true, 31); ok((int)lvOne('SELECT tot FROM wegmeldingen WHERE mid = ?', [$m1]) >= $nu + 45 * 60, 'bevestigen verlengt');
db()->exec("UPDATE wegmeldingen SET tot = tot - 86400 WHERE mid = '$m4'"); ok(array_column(lvMeldingen(), 'mid') === [$m1], 'verlopen melding verdwijnt');
ok(!str_contains(json_encode([lvAll('SELECT * FROM wegmeldingen'), lvAll('SELECT * FROM wegstemmen'), lvAll('SELECT * FROM kv')]), '-aaaa-4aaa') && !str_contains(json_encode(lvAll("SELECT * FROM kv WHERE k LIKE 'melding%'")), '10.0.0'), 'toestel en internetadres niet bewaard');

$vk = lvVerrijk([['soort' => 'pech', 'tekst' => 'Pechgeval', 'lat' => 52.006, 'lon' => 5.0, 'koers' => 0], ['soort' => 'ongeval', 'lat' => 52.006, 'lon' => 5.0]]); ok(count($vk) === 2 && $vk[0]['n'] === 3 && $vk[0]['mid'] === $m1 && !isset($vk[0]['gebruiker']) && !isset($vk[1]['n']), 'officiële melding verrijkt met het aantal gebruikers');
$_SERVER['REMOTE_ADDR'] = '10.0.0.3'; $mf = $meld('file', 41, 52.012, 5.0002); $ms = $meld('flitser', 42, 52.015, 5.0004);
lvGidsZet('verkeer', lvJson(['files' => [], 'bruggen' => $bl, 'beeld' => $w2, 'filesAt' => $nu]));
$l = [[52.0, 5.0], [52.01, 5.0], [52.02, 5.001], [52.02, 5.05]];
$v1 = lvNaviVerkeer(['lijn' => lvLijnIn($l), 'landen' => ['NL'], 'wegen' => []]); ok($v1 === ['verkeer' => [], 'vertraging' => 0, 'verkeerIn' => ['NL']] || $v1 === ['verkeer' => [], 'vertraging' => 0, 'verkeerIn' => []], 'zonder v2 geen nieuwe soorten en velden');
$v2 = lvNaviVerkeer(['v' => 2, 'lijn' => lvLijnIn($l), 'landen' => ['NL'], 'wegen' => [], 'flits' => true]); $so = array_column($v2['verkeer'], 'soort'); sort($so);
ok($so === ['brug', 'brug', 'file', 'glad', 'pech', 'zicht'] && $v2['vertraging'] === 0 && array_column($v2['flits'], 'mid') === [$ms], 'v2: bruggen, weer en meldingen, zonder invloed op de vertraging');
ok(!isset(lvNaviVerkeer(['v' => 2, 'lijn' => lvLijnIn($l), 'landen' => ['NL']])['flits']), 'geen flitsers als de app er niet om vraagt');
$g = array_values(array_filter($v2['verkeer'], fn($x) => $x['soort'] === 'file'))[0]; ok($g['gebruiker'] === true && $g['mid'] === $mf && $g['n'] === 1 && isset($g['at'], $g['tekst']), 'melding van alleen gebruikers');

// flitspalen en trajectcontrole op de route
$a2 = new LvSpoor($ma); $t = array_values(array_filter(lvFlits($a2), fn($x) => $x['id'] === 'r2396474')); ok(count($t) === 1 && $t[0]['op'] === 0 && abs($t[0]['lengte'] - 2863) < 60 && $t[0]['limiet'] === 100, 'trajectcontrole: begin, lengte en limiet');
ok(!array_filter(lvFlits(new LvSpoor(array_reverse($ma))), fn($x) => $x['id'] === 'r2396474'), 'niet in de andere richting');
$half = [[($ma[0][0] + $ma[1][0]) / 2, ($ma[0][1] + $ma[1][1]) / 2], ...array_slice($ma, 1)]; $t = array_values(array_filter(lvFlits(new LvSpoor($half)), fn($x) => $x['id'] === 'r2396474')); ok($t && $t[0]['op'] === 0 && $t[0]['lengte'] < 2500, 'halverwege begonnen: alleen het stuk dat nog komt');
ok(!array_filter(lvFlits(new LvSpoor([$ma[0], $half[0]])), fn($x) => $x['id'] === 'r2396474'), 'er eerder af: geen trajectcontrole');
$li = lvVast('lichten')[4000]; $sp = new LvSpoor([[$li[0] - .003, $li[1]], [$li[0] + .003, $li[1]]]); ok(lvLichten($sp, []) !== [] && lvLichten($sp, [[-100, 9999]]) === [], 'verkeerslicht op de route, niet op de snelweg');

// de route zelf
$klas = function (array $r, array $c) { $r['legs'][0]['steps'][0]['intersections'][0]['classes'] = $c; return $r; }; $gevraagd = []; $antwoord = null; $l0 = $l;
$GLOBALS['LV_HTTP_MOCK'] = function ($m, $u, $h, $b) use (&$gevraagd, &$antwoord) { $v = json_decode((string)$b, true); $gevraagd[] = $v; $r = $antwoord($v); return $r ? ['status' => 200, 'error' => null, 'body' => json_encode(['code' => 'Ok', 'routes' => $r])] : ['status' => 400, 'error' => null, 'body' => '{"code":"NoRoute"}']; };
$antwoord = fn($v) => isset($v['exclude_polygons']) ? [$weg($omweg, 200)] : [$klas($weg($l0, 150), ['motorway', 'toll']), $weg($l0, 160)];
$r = lvNavi(['v' => 2, 'van' => [52.0, 5.0], 'naar' => [52.02, 5.05], 'flits' => true]);
ok(count($gevraagd) === 2 && isset($gevraagd[1]['exclude_polygons']) && count($r['routes']) === 2, 'dezelfde weg valt af, één extra verzoek voor een echt andere route');
ok($r['routes'][0]['snelweg'] && $r['routes'][0]['tol'] && !$r['routes'][0]['veer'] && $r['routes'][1]['kenmerk'] === 'zonder snelweg' && isset($r['routes'][0]['flits'], $r['routes'][0]['lichten']) && !array_filter(array_keys($r['routes'][0]), fn($k) => $k[0] === '_'), 'tol, snelweg en kenmerk uit de route zelf');
$antwoord = fn($v) => isset($v['exclude_polygons']) ? [$weg($omweg, 400)] : [$weg($l0, 150)]; ok(count(lvNavi(['v' => 2, 'van' => [52.0, 5.0], 'naar' => [52.02, 5.05]])['routes']) === 1, 'een route die meer dan 60% langer duurt valt af');
$gevraagd = []; $antwoord = fn($v) => isset($v['costing_options']['auto']['exclude_ferries']) ? [] : [$klas($weg($l0, 150), ['ferry', 'toll'])]; $r = lvNavi(['v' => 2, 'van' => [52.0, 5.0], 'naar' => [52.02, 5.05], 'vermijd' => ['veer', 'x'], 'rustig' => true]);
ok(count($gevraagd) === 2 && $gevraagd[0]['costing_options']['auto'] === ['top_speed' => 90, 'exclude_ferries' => true] && $gevraagd[1]['costing_options']['auto'] === ['top_speed' => 90, 'use_ferry' => 0] && $r['routes'][0]['veer'] && !$r['routes'][0]['tol'] && $r['routes'][0]['kenmerk'] === 'rustig', 'zonder veer lukt niet: zo min mogelijk, en eerlijk zeggen dat hij erin zit');
$gevraagd = []; $antwoord = fn($v) => [$weg($l0, 150)]; $r = lvNavi(['v' => 2, 'van' => [52.0, 5.0], 'naar' => [52.02, 5.05], 'modus' => 'fiets', 'flits' => true]); ok($gevraagd[0]['costing'] === 'bicycle' && $r['verkeerIn'] === [] && $r['routes'][0]['verkeer'] === [] && $r['routes'][0]['lichten'] === [] && !isset($r['routes'][0]['flits']), 'fiets: geen verkeer, flits of lichten');
$antwoord = function ($v) use ($weg, $l0) { $r = $weg($l0, 150); $k = $r['legs'][0] + ['distance' => 1000]; $r['legs'] = [$k, $k, $k]; return [$r]; }; $gevraagd = [];
$r = lvNavi(['v' => 2, 'van' => [52.0, 5.0], 'naar' => [52.02, 5.05], 'via' => [['p' => [52.01, 5.0], 'soort' => 'stop', 'naam' => 'Oma'], [52.02, 5.001]]]); $st = array_values(array_filter($r['routes'][0]['stappen'], fn($x) => in_array($x['soort'], ['stop', 'laadstop'], true)));
ok(count($gevraagd) === 1 && !isset($gevraagd[0]['alternates']) && $st[0]['kop'] === 'Tussenstop' && $st[0]['sub'] === 'Oma' && $st[1]['soort'] === 'laadstop', 'tussenstop met naam naast een laadstop in de oude vorm');
throwsStatus(fn() => lvNavi(['v' => 2, 'van' => [52, 5], 'naar' => [52.1, 5], 'via' => [['p' => 'x']]]), 400, 'onmogelijke tussenstop');

// rijden zonder route
$r = lvNaviRond(['lat' => 52.005, 'lon' => 5.0, 'straal' => 5000, 'flits' => true]); ok($r['inNl'] && in_array($m1, array_column($r['verkeer'], 'mid'), true) && in_array($ms, array_column($r['flits'], 'mid'), true), 'verkeer en flitsers in de buurt');
$r = lvNaviRond(['lat' => $ma[0][0], 'lon' => $ma[0][1], 'flits' => true]); $t = array_values(array_filter($r['flits'], fn($x) => $x['id'] === 'r2396474'))[0]; ok(lvLijnUit($t['lijn'])[0] === $ma[0] && $t['lengte'] > 2700, 'trajectcontrole met lijn');
ok(lvNaviRond(['lat' => 52.005, 'lon' => 5.0])['flits'] === [] && lvNaviRond(['lat' => 50.776, 'lon' => 6.084, 'flits' => true]) === ['inNl' => false, 'verkeer' => [], 'flits' => []], 'geen flitsers zonder vraag of buiten Nederland');

// parkeren
$n0 = 0; $GLOBALS['LV_HTTP_MOCK'] = function ($m, $u) use (&$n0) { $n0++; return $n0 === 2 ? ['status' => 401, 'body' => '', 'error' => null] : ['status' => 200, 'error' => null, 'body' => json_encode(['parkingFacilityDynamicInformation' => ['facilityActualStatus' => ['open' => true, 'parkingCapacity' => 100, 'vacantSpaces' => 18, 'lastUpdated' => time() - ($n0 === 3 ? 90000 : 60)]]])]; };
$g = lvParkeren(['lat' => 52.37, 'lon' => 4.89])['garages']; $n1 = $n0; lvParkeren(['lat' => 52.3701, 'lon' => 4.89]); $vrij = array_filter($g, fn($x) => isset($x['vrij']));
ok($n1 > 2 && $n1 <= 8 && $n0 === $n1 && count($vrij) === $n1 - 2 && array_values($vrij)[0]['vrij'] === 18 && $g[0]['m'] <= $g[1]['m'], 'garages op afstand, vrije plekken alleen als ze vers en bekend zijn, twee minuten bewaard'); throwsStatus(fn() => lvParkeren([]), 400, 'parkeren zonder plek');

// langs de route
$n0 = 0; $GLOBALS['LV_HTTP_MOCK'] = function ($m, $u, $h, $b) use (&$n0, &$laatste) { $n0++; $laatste = rawurldecode((string)$b); return ['status' => $n0 > 1 ? 504 : 200, 'error' => null, 'body' => json_encode(['elements' => [['type' => 'way', 'center' => ['lat' => 51.0, 'lon' => 6.8], 'tags' => ['name' => 'Kaffeehaus']], ['lat' => 51.0, 'lon' => 6.81, 'tags' => []]]])]; };
$r = lvNaviLangs(['lijn' => lvLijnIn([[52.21, 5.97], [52.16, 5.39], [52.09, 5.12]]), 'soort' => 'supermarkt'])['plekken']; $op = array_column($r, 'op'); $so = $op; sort($so); ok(count($r) === 20 && $op === $so && $n0 === 0 && max(array_column($r, 'm')) <= 800, 'supermarkten langs de route op volgorde, zonder iets op te vragen');
$du = lvLijnIn([[51.0, 6.7], [51.0, 6.75], [51.0, 6.9]]); $r = lvNaviLangs(['lijn' => $du, 'soort' => 'koffie'])['plekken']; ok(count($r) === 1 && $r[0]['naam'] === 'Kaffeehaus' && str_contains($laatste, 'around:700,51.000,6.700'), 'buiten Nederland via Overpass');
throwsStatus(fn() => lvNaviLangs(['lijn' => $du, 'soort' => 'koffie']), 503, 'Overpass stuk: nette fout'); throwsStatus(fn() => lvNaviLangs(['lijn' => $du, 'soort' => 'bier']), 400, 'onbekende soort plek');
kvSet('langsdag:' . lvDay(), (string)LV_LANGS_DAG); $n0 = 0; throwsStatus(fn() => lvNaviLangs(['lijn' => $du, 'soort' => 'eten']), 503, 'dagteller voor Overpass'); ok($n0 === 0, 'boven de dagteller niets meer opvragen');
ok(!preg_match('/52[.,]3[67]|51\.0|6\.7/', json_encode(lvAll("SELECT k, v FROM kv WHERE k LIKE 'langs%' OR k LIKE 'parkeer%'"))), 'geen plek van de gebruiker in de cache');

// beheer, uitzetten en opruimen
$b = lvWegBeheer(); ok($b['aan'] && count($b['meldingen']) === 6 && $b['meldingenVandaag'] >= 1 && $b['routesVandaag'] > 5 && !isset($b['meldingen'][0]['melder']), 'beheer: meldingen en tellers'); ok(count(lvWegZet(['wis' => $mf])['meldingen']) === 5, 'melding wissen');
lvWegZet(['aan' => false]); ok(lvMeldingen() === [] && count(lvNaviRond(['lat' => 52.005, 'lon' => 5.0, 'flits' => true])['flits']) === count(array_filter($fl, fn($f) => $f[1] !== 'traject' ? lvAfstand(52.005, 5.0, $f[2], $f[3]) <= 10000 : min(array_map(fn($p) => lvAfstand(52.005, 5.0, ...$p), $f[6])) <= 10000)), 'meldingen van gebruikers uitgezet'); throwsStatus(fn() => $meld('pech', 50), 503, 'melden staat uit'); lvWegZet(['aan' => true]);
for ($i = 0; $i < 30; $i++) try { $meld('obstakel', 100 + $i, 52.2, 5.9); } catch (HttpError) {} throwsStatus(fn() => $meld('obstakel', 200, 52.2, 5.9), 429, 'hooguit 30 meldingen per dag per internetadres');
db()->exec("UPDATE wegmeldingen SET at = at - 86000, tot = tot + 86400 WHERE mid = '$m1'"); ok(!in_array($m1, array_column(lvMeldingen(), 'mid'), true), 'een oude melding lezen we niet, ook niet als hij bevestigd is');
kvSet('meldingip:2026-01-01:abc', '3'); kvSet('storing:2026-01-01:abc', '3'); db()->exec("UPDATE kv SET at = at - 3600 WHERE k LIKE 'parkeer:%' OR k LIKE 'meldingtoestel:%'"); lvWegOpruimen(); lvReisOpruimen(true);
ok(!lvAll('SELECT mid FROM wegmeldingen WHERE mid = ?', [$m1]) && !lvAll('SELECT mid FROM wegstemmen WHERE mid = ?', [$m1]) && !lvAll("SELECT k FROM kv WHERE k LIKE '%2026-01-01%' OR k LIKE 'parkeer:%' OR k LIKE 'meldingtoestel:%'") && lvAll("SELECT k FROM kv WHERE k LIKE 'meldingip:%'"), 'opruimen: meldingen, stemmen en tellers binnen 24 uur weg');
$GLOBALS['LV_HTTP_MOCK'] = $oudeMock;

// --- het uitgebreide beheer, in een eigen proces met een eigen database
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/bewaking.php'), $mis); if ($mis) $fail++;
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/landen.php'), $mis); if ($mis) $fail++;

echo $fail ? "$fail van $n tests mislukt\n" : "Alle $n tests geslaagd\n";
exit($fail ? 1 : 0);
