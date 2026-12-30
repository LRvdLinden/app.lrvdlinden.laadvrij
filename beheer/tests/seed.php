<?php
declare(strict_types=1);
// Voorbeeldgegevens voor lokaal bekijken/screenshots:  LAADVRIJ_BEHEER_PRIVATE=/tmp/wdb php beheer/tests/seed.php
// Schrijft ook een test-config.php met inlog demo / demo1234 (alleen in die tijdelijke map).
$dir = getenv('LAADVRIJ_BEHEER_PRIVATE') ?: exit("Zet LAADVRIJ_BEHEER_PRIVATE\n");
@mkdir($dir, 0700, true);
file_put_contents("$dir/config.php", "<?php return ['BEHEER_USER' => 'demo', 'BEHEER_PASSWORD' => 'demo1234', 'CRON_SECRET' => 'lokaal'];\n");
require __DIR__ . '/../../website/beheer/api/_lib/beheer.php';
mt_srand(7);
$db = db();
foreach (['asc_sales', 'track_daily', 'installs', 'install_days', 'apple_devices', 'push_runs', 'push_log', 'feedback', 'reviews', 'page_daily', 'admin_notices'] as $t) $db->exec("DELETE FROM $t");
for ($i = 1; $i < 365; $i++) {
    $day = lvDaysAgo($i); $boost = $i < 20 ? 2.2 : 1; $ver = $i < 9 ? '1.0.7' : ($i < 40 ? '1.0.6' : '1.0.5');
    foreach (['iPhone' => 14, 'iPad' => 5, 'Mac' => 4] as $dev => $base) foreach (['NL' => 0.7, 'BE' => 0.2, 'DE' => 0.1] as $cc => $f) {
        $n = (int)round(mt_rand(50, 150) / 100 * $base * $boost * $f);
        if ($n) lvUpsert('asc_sales', ['day' => $day, 'device' => $dev, 'kind' => 'download', 'version' => $ver, 'country' => $cc, 'units' => $n], ['day', 'device', 'kind', 'version', 'country'], ['units']);
        if ($i === 8 || $i === 9) lvUpsert('asc_sales', ['day' => $day, 'device' => $dev, 'kind' => 'update', 'version' => '1.0.7', 'country' => $cc, 'units' => (int)($base * 6 * $f)], ['day', 'device', 'kind', 'version', 'country'], ['units']);
    }
    if ($i < 60) foreach ([['/android/', 'nl', 6], ['/en/android/', 'en', 2], ['/', 'nl', 3]] as [$p, $l, $b]) {
        $n = mt_rand(0, $b * 2); if ($n) lvUpsert('track_daily', ['day' => $day, 'event' => 'download_click', 'platform' => 'android', 'page' => $p, 'lang' => $l, 'n' => $n], ['day', 'event', 'platform', 'page', 'lang'], ['n']);
    }
    if ($i < 60) { $n = mt_rand(2, 9); lvUpsert('track_daily', ['day' => $day, 'event' => 'download_click', 'platform' => 'ios', 'page' => '/', 'lang' => 'nl', 'n' => $n], ['day', 'event', 'platform', 'page', 'lang'], ['n']); }
}
kvSet('asc_sync', (string)time()); kvSet('tick', (string)time()); kvSet('apple_check', (string)time());
for ($k = 0; $k < 140; $k++) {
    $id = sprintf('%08x-0000-4000-8000-%012x', $k, $k); $start = mt_rand(1, 55); $code = $start < 6 ? 3 : ($start < 25 ? 2 : 1);
    $name = ['1.0.0', '1.0.1', '1.1.0'][$code - 1]; $last = mt_rand(0, min($start, 20));
    lvUpsert('installs', ['install' => $id, 'platform' => 'android', 'version_name' => $name, 'version_code' => $code, 'os' => 'Android 15', 'locale' => 'nl-NL',
        'first_seen' => time() - $start * 86400, 'last_seen' => time() - $last * 86400], ['install']);
    for ($d = $last; $d <= $start; $d++) if (mt_rand(0, 3)) {
        $c = $d < 6 ? $code : min($code, $d < 25 ? 2 : 1);
        lvUpsert('install_days', ['day' => lvDaysAgo($d), 'install' => $id, 'platform' => 'android', 'version_name' => ['1.0.0', '1.0.1', '1.1.0'][$c - 1], 'version_code' => $c], ['day', 'install']);
    }
}
kvSet('android_latest', lvJson(lvAndroidValidate(['versionName' => '1.1.0', 'versionCode' => 3, 'url' => 'https://laadvrij.lrvdlinden.app/download/laadvrij.apk',
    'notes' => ['nl' => 'Widgets en een snellere weekweergave.', 'en' => 'Widgets and a faster week view.']])));
kvSet('android_remote', lvJson(lvAndroidValidate(['versionName' => '1.0.1', 'versionCode' => 2, 'url' => 'https://laadvrij.lrvdlinden.app/download/laadvrij.apk'])));
foreach (range(1, 60) as $k) {
    $pf = ['ios', 'ios', 'ios', 'ipados', 'macos'][$k % 5]; $b = $k % 4 ? 102 : 101;
    lvUpsert('apple_devices', ['token' => hash('sha256', "dev$k"), 'platform' => $pf, 'env' => $k % 13 ? 'production' : 'sandbox', 'version' => $b === 102 ? '1.0.8' : '1.0.7',
        'build' => $b, 'locale' => $k % 3 ? 'nl-NL' : 'en-US', 'first_seen' => time() - $k * 86400, 'last_seen' => time() - $k * 3000, 'enabled' => 1, 'fails' => 0], ['token']);
}
kvSet('apple_live:ios', lvJson(['version' => '1.0.8', 'build' => 102, 'states' => [['version' => '1.0.9', 'state' => 'WAITING_FOR_REVIEW'], ['version' => '1.0.8', 'state' => 'READY_FOR_DISTRIBUTION']], 'since' => time() - 86400, 'checked' => time()]));
kvSet('apple_live:macos', lvJson(['version' => '1.0.8', 'build' => 102, 'states' => [['version' => '1.0.8', 'state' => 'READY_FOR_DISTRIBUTION']], 'since' => time() - 3600, 'checked' => time()]));
kvSet('apple_pushed:ios', '1.0.8 (102)'); kvSet('apple_pushed:macos', '1.0.7 (101)'); kvSet('apple_pending:macos', '1.0.8 (102)'); kvSet('apple_push_auto', '0');
$db->exec("INSERT INTO push_runs (at, platform, version, build, kind, recipients, ok, failed) VALUES (" . (time() - 86400) . ", 'ios', '1.0.8', 102, 'auto', 41, 40, 1)");
$db->exec("INSERT INTO push_runs (at, platform, version, build, kind, recipients, ok, failed) VALUES (" . (time() - 30 * 86400) . ", 'ios', '1.0.7', 101, 'auto', 22, 22, 0)");
foreach (range(1, 8) as $k) $db->exec("INSERT INTO push_log (run_id, at, platform, token_end, env, status, reason, ok) VALUES (1, " . (time() - 86400 + $k) . ", 'ios', '" . substr(hash('sha256', "dev$k"), -8) . "', 'production', " . ($k === 3 ? "410, 'Unregistered', 0" : "200, NULL, 1") . ")");
echo "Klaar: inloggen met demo / demo1234\n";

// 1.1: paginaweergaven, feedback, reviews, TestFlight, beheermeldingen
for ($i = 0; $i < 60; $i++) foreach ([['/', 'nl', 40], ['/android/', 'nl', 18], ['/', 'en', 12], ['/support/', 'nl', 6]] as [$p, $l, $b])
    foreach (['' => 0.5, 'google' => 0.3, 'community.homey.app' => 0.15, 'tweakers.net' => 0.05] as $ref => $f) {
        $n = (int)round(mt_rand(60, 140) / 100 * $b * $f); if ($n) lvUpsert('page_daily', ['day' => lvDaysAgo($i), 'page' => $p, 'lang' => $l, 'ref' => $ref, 'n' => $n], ['day', 'page', 'lang', 'ref'], ['n']);
    }
lvUpsert('feedback', ['id' => 'fb-demo-1', 'kind' => 'screenshot', 'created' => time() - 3600, 'comment' => "There doesn't appear to be a way to enable alerts only for specific calendars, from the settings page it seems to be all or none",
    'email' => 'tester@example.org', 'device' => 'iPhone16,2', 'os' => '26.1', 'platform' => 'IOS', 'app_version' => '1.0.7', 'build' => '102', 'shots' => '[]', 'handled' => 0, 'first_seen' => time()], ['id']);
lvUpsert('feedback', ['id' => 'fb-demo-2', 'kind' => 'crash', 'created' => time() - 86400 * 2, 'comment' => null, 'email' => null, 'device' => 'iPad14,1', 'os' => '26.0',
    'platform' => 'IOS', 'app_version' => '1.0.7', 'build' => '101', 'shots' => '[]', 'handled' => 1, 'handled_at' => time() - 86400, 'first_seen' => time()], ['id']);
foreach ([['r1', 5, 'Eindelijk WeekCal-vervanger', 'Precies wat ik zocht, en de Homey-koppeling is top.', 'NLD', null], ['r2', 4, 'Great app', 'Love the week grid. Would like per-calendar alerts.', 'GBR', 'Thanks! Per-calendar alerts are in 1.0.9.'],
             ['r3', 2, 'Mist iCloud-sync op Android', 'Op Android zie ik mijn iCloud niet.', 'BEL', null]] as $k => [$id, $st, $ti, $bo, $te, $resp])
    lvUpsert('reviews', ['id' => $id, 'created' => time() - $k * 86400 * 3, 'rating' => $st, 'title' => $ti, 'body' => $bo, 'nickname' => 'gebruiker' . $k, 'territory' => $te,
        'response_id' => $resp ? 'resp' . $k : null, 'response_body' => $resp, 'response_state' => $resp ? 'PUBLISHED' : null, 'response_at' => $resp ? time() - 3600 : null, 'first_seen' => time()], ['id']);
kvSet('ratings', lvJson([['country' => 'NL', 'average' => 4.8, 'count' => 23, 'version' => '1.0.7'], ['country' => 'BE', 'average' => 4.5, 'count' => 6, 'version' => '1.0.7'],
    ['country' => 'US', 'average' => 4.0, 'count' => 2, 'version' => '1.0.7'], ['country' => 'GB', 'average' => 0, 'count' => 0, 'version' => '1.0.7'], ['country' => 'DE', 'average' => 5, 'count' => 1, 'version' => '1.0.7']]));
kvSet('testflight', lvJson(['builds' => [['version' => '1.0.9', 'platform' => 'IOS', 'build' => '103', 'uploaded' => time() - 7200, 'expires' => time() + 89 * 86400, 'expired' => false, 'daysLeft' => 89, 'processing' => 'VALID', 'internal' => 'IN_BETA_TESTING', 'external' => 'IN_BETA_TESTING'],
    ['version' => '1.0.7', 'platform' => 'IOS', 'build' => '102', 'uploaded' => time() - 86400 * 85, 'expires' => time() + 5 * 86400, 'expired' => false, 'daysLeft' => 5, 'processing' => 'VALID', 'internal' => 'IN_BETA_TESTING', 'external' => 'IN_BETA_TESTING']],
    'testers' => 87, 'groups' => [['name' => 'Openbare beta', 'internal' => false, 'publicLink' => 'https://testflight.apple.com/join/kaFEvrXd'], ['name' => 'Intern', 'internal' => true, 'publicLink' => null]], 'at' => time()]));
kvSet('feedback_sync', (string)time()); kvSet('reviews_sync', (string)time());
foreach ([['feedback', 'Nieuwe TestFlight-feedback', 'There doesn\'t appear to be a way…'], ['live', 'iPhone/iPad 1.0.7 (102) is live', 'Update-melding gaat naar 41 apparaten.'], ['report', 'Laadvrij · week 49', 'App Store: 120 downloads (+14)']] as $k => [$kind, $ti, $bo])
    $db->prepare('INSERT INTO admin_notices (at, kind, title, body, url, sent) VALUES (?, ?, ?, ?, ?, 2)')->execute([time() - $k * 7200, $kind, $ti, $bo, 'https://laadvrij.lrvdlinden.app/beheer/']);
kvSet('apple_live:ios', lvJson(['version' => '1.0.7', 'build' => 102, 'states' => [], 'since' => time(), 'checked' => time()]));
kvSet('apple_live:macos', lvJson(['version' => '1.0.7', 'build' => 102, 'states' => [], 'since' => time(), 'checked' => time()]));
echo "1.1-gegevens toegevoegd\n";

// Uitgebreid beheer: bronnen, schakelaars, navigatie, melders en palen om op te zoeken
foreach (['bron_status', 'bron_dag', 'navi_dag', 'wegmeldingen', 'wegstemmen', 'wegmelders', 'wegblok', 'storingen', 'volg', 'volg_apparaten', 'paal_meldingen'] as $t) $db->exec("DELETE FROM $t");
$nu = time(); $dag = lvDay();
foreach (['cron' => [900, 21, 0, 1219, 0, ''], 'ndw-palen' => [412, 24, 0, 1440, 2, 'HTTP 503'], 'ndw-verkeer' => [1840, 70, 0, 311, 1, 'Bruggen: geen verbinding'], 'autobahn' => [5210, 340, 0, 18, 0, ''], 'routes' => [980, 65, 0, 308, 2, 'HTTP 502'],
    'planner' => [610, 5400, 0, 9, 0, ''], 'overpass' => [7400, 300, 4, 1, 4, 'Duurde te lang'], 'tarieven' => [2100, 36000, 0, 1, 0, ''], 'apns' => [160, 480, 0, 74, 0, ''], 'homey' => [35, 90, 0, 642, 0, '']] as $id => [$ms, $geleden, $reeks, $goed, $mis, $fout]) {
    lvUpsert('bron_status', ['bron' => $id, 'reeks' => $reeks, 'ms' => $ms, 'gezien' => $nu - $geleden, 'goed_at' => $reeks ? $nu - 5400 : $nu - $geleden, 'fout_at' => $mis ? $nu - ($reeks ? $geleden : 14000) : 0, 'fout_sinds' => $reeks ? $nu - 1500 : 0, 'fout' => $fout], ['bron']);
    lvUpsert('bron_dag', ['dag' => $dag, 'bron' => $id, 'goed' => $goed, 'fout' => $mis], ['dag', 'bron']);
}
kvSet('palen_tick', lvJson(['palen' => 34, 'fouten' => 0])); kvSet('cron_tick', '1'); kvSet('routes_navi:' . $dag, '3260'); kvSet('langsdag:' . $dag, '5'); kvSet('routes:' . $dag, '9');
for ($i = 0; $i < 120; $i++) {
    $g = max(.15, 1 - $i / 70); $d = lvDaysAgo($i); $au = (int)(mt_rand(150, 320) * $g); $fi = (int)(mt_rand(8, 40) * $g); $lo = (int)(mt_rand(2, 18) * $g); $r = $au + $fi + $lo;
    foreach (['routes' => $r, 'auto' => $au, 'fiets' => $fi, 'lopen' => $lo, 'ms_som' => $r * mt_rand(700, 1500), 'meldingen' => (int)(mt_rand(4, 30) * $g), 'stemmen' => (int)(mt_rand(10, 60) * $g), 'parkeren' => (int)(mt_rand(5, 40) * $g), 'langs' => (int)(mt_rand(3, 25) * $g), 'rond' => (int)(mt_rand(60, 400) * $g),
        'fout:geen route' => mt_rand(0, 4), 'fout:routeserver reageert niet' => $i % 9 === 2 ? mt_rand(5, 22) : 0, 'fout:zoeken langs de route mislukt' => mt_rand(0, 2)] as $s => $n) if ($n) lvUpsert('navi_dag', ['dag' => $d, 'soort' => $s, 'n' => $n], ['dag', 'soort']);
}
$wie = fn(int $i) => sprintf('%08d-dddd-4ddd-8ddd-dddddddddddd', $i);
foreach ([['file', 52.0907, 5.1214, 1, 20, 6, 0], ['file', 52.3080, 4.9420, 2, 44, 3, 1], ['flitser', 52.1561, 5.3878, 3, 12, 9, 0], ['pech', 51.9850, 5.8987, 4, 65, 1, 3], ['ongeval', 51.5606, 5.0919, 5, 8, 4, 0], ['obstakel', 51.4416, 5.4697, 6, 130, 1, 0], ['glad', 53.2194, 6.5665, 7, 300, 2, 1],
    ['flitser', 52.2112, 5.9699, 8, 30, 1, 4], ['flitser', 52.2190, 5.9550, 8, 42, 1, 3], ['ongeval', 52.2050, 5.9900, 8, 55, 1, 5], ['file', 52.2300, 5.9300, 8, 61, 1, 2], ['flitser', 52.1980, 5.9400, 8, 75, 1, 3], ['pech', 51.9244, 4.4777, 9, 18, 5, 1], ['zicht', 50.8514, 5.6910, 10, 95, 3, 0], ['file', 52.0705, 4.3007, 2, 26, 7, 0], ['flitser', 52.5168, 6.0830, 11, 600, 1, 0]] as $k => [$s, $la, $lo, $i, $min, $bij, $af]) {
    $mid = substr(hash('sha256', "seed$k"), 0, 12); $at = $nu - $min * 60;
    lvUpsert('wegmeldingen', ['mid' => $mid, 'soort' => $s, 'lat' => $la, 'lon' => $lo, 'koers' => null, 'at' => $at, 'laatst' => $at, 'tot' => $at + ($min > 120 ? 60 : 180) * 60, 'bij' => $bij, 'af' => $af, 'melder' => lvWegWie($wie($i), $mid), 'weg' => $af >= $bij + 2 ? 1 : 0], ['mid']);
    lvUpsert('wegmelders', ['mid' => $mid, 'code' => lvWegCode($wie($i), $dag), 'dag' => $dag, 'at' => $at, 'nee' => 0, 'gewist' => 0], ['mid']);
}
lvNaviZet(['wis' => substr(hash('sha256', 'seed11'), 0, 12)]); lvNaviZet(['blokkeer' => lvWegCode($wie(4), $dag)]);
lvUpsert('wegblok', ['id' => 'a3f09c11d2e4', 'code' => '', 'dag' => lvDaysAgo(12), 'vast' => str_repeat('ab', 20), 'sinds' => $nu - 12 * 86400, 'tot' => $nu + 18 * 86400], ['id']);
// echte palen uit de open data van NDW, zodat 'nu vrij' op dit scherm ook echt werkt
$palen = [['ALL', 'NLLOC009193', 'Havenweg 21', 'Allego', 52.212776, 5.971498, 'NL*ALL*EGO0009193', 'ALL9193'], ['NUO', '1ae8530a-efc7-4fc3-8ce6-eca35639bbfc', 'Sophialaan 46', 'Vattenfall InCharge', 52.210869, 5.971827, 'NL*NUO*EALF*0046', 'VF0046'],
    ['NUO', '66ef931b-fcc9-45eb-894d-150d7a8d5159', 'Kalverstraat 130', 'Vattenfall InCharge', 52.211037, 5.965388, 'NL*NUO*EALF*0130', 'VF0130'], ['NUO', '5f940895d199e147ce09154779d04994', 'Nieuwendijk 144', 'Vattenfall InCharge', 52.209782, 5.96543, 'NL*NUO*EALF*0144', 'VF0144'], ['NUO', 'fc887c7b-9bd4-42bc-b2cd-868ae751907c', 'Sophialaan 23a', 'Vattenfall InCharge', 52.210571, 5.97026, 'NL*NUO*EALF*0023', 'VF0023']];
foreach (['drukte.sqlite', 'gids.sqlite'] as $f) foreach (['', '-wal', '-shm'] as $x) @unlink("$dir/$f$x");
$GLOBALS['LV_TEST_CONFIG'] = []; $f = tempnam(sys_get_temp_dir(), 'lvs');
for ($u = 0; $u < 168; $u++) for ($k = 0; $k < 2; $k++) {
    $t = $nu - $u * 3600 - $k * 7 * 86400; $uur = (int)(new DateTimeImmutable("@$t"))->setTimezone(new DateTimeZone('Europe/Amsterdam'))->format('G'); if ($uur === 4) continue;
    file_put_contents($f, gzencode(json_encode(array_map(fn($p) => ['country_code' => 'NL', 'party_id' => $p[0], 'id' => $p[1], 'address' => $p[2], 'city' => 'Apeldoorn', 'operator' => ['name' => $p[3]], 'coordinates' => ['latitude' => (string)$p[4], 'longitude' => (string)$p[5]],
        'evses' => array_map(fn($q) => ['evse_id' => $p[6] . '*' . $q, 'physical_reference' => $p[7] . '*' . $q, 'status' => mt_rand(0, 100) < ($uur > 17 || $uur < 7 ? 80 : 30) ? 'CHARGING' : 'AVAILABLE', 'last_updated' => gmdate('c', $t - 600), 'connectors' => []], range(1, 6))], $palen))));
    lvDrukteLees($f, $t, new LvGids($u + $k === 0));
}
@unlink($f); lvGidsDb()->exec("INSERT INTO defect VALUES ('NL-NUO-1ae8530a-efc7-4fc3-8ce6-eca35639bbfc', 1)");
foreach (range(1, 9) as $k) { $tk = hash('sha256', "volg$k"); lvUpsert('volg_apparaten', ['token' => $tk, 'env' => 'production', 'gezien' => $nu], ['token']);
    foreach ([['favoriet', $k % 5], ['wacht', 1]] as [$s, $i]) if ($s === 'favoriet' || $k < 3) lvUpsert('volg', ['token' => $tk, 'paal' => 'NL-' . $palen[$i][0] . '-' . $palen[$i][1], 'soort' => $s, 'lat' => $palen[$i][4], 'lon' => $palen[$i][5], 'naam' => $palen[$i][2], 'begonnen' => $nu - 600, 'klaar' => 0, 'live_token' => null], ['token', 'paal', 'soort']); }
foreach ([['kabel', 5], ['laadt_niet', 30], ['werkt', 200]] as $k => [$s, $u]) lvUpsert('storingen', ['paal' => 'NL-NUO-' . $palen[1][1], 'melder' => "seed$k", 'soort' => $s, 'naam' => $palen[1][2], 'lat' => $palen[1][4], 'lon' => $palen[1][5], 'at' => $nu - $u * 3600], ['paal', 'melder']);
foreach (['2000000000-2000000001', '2000319612-2000011292'] as $id) lvUpsert('tarieven', ['id' => $id, 'data' => lvJson([['p' => ['ENERGY' => [0.3388, 21.0], 'FLAT' => [0.29, 21.0]]]]), 'gezien' => $nu], ['id']);
kvSet('tarieven', '2'); $GLOBALS['LV_METING'] = [];
echo "Bronnen, navigatie, melders en palen toegevoegd\n";
