<?php
declare(strict_types=1);
// Tests van wat Routevrij extra krijgt (v: 3): talen en verkeer in Vlaanderen.  php beheer/tests/landen.php
$tmp = sys_get_temp_dir() . '/wdb-landen-' . getmypid(); @mkdir($tmp, 0700, true); putenv("LAADVRIJ_BEHEER_PRIVATE=$tmp");
$GLOBALS['LV_TEST_CONFIG'] = ['BEHEER_USER' => 'tester', 'BEHEER_PASSWORD' => 'geheim123', 'STATS_FORWARD' => '0'];
require __DIR__ . '/../../website/beheer/api/_lib/beheer.php';
$fail = $n = 0; function ok(bool $c, string $m): void { global $fail, $n; $n++; if (!$c) { $fail++; echo "FOUT: $m\n"; } }

// --- Lambert 72, vergeleken met PROJ
[$a, $o] = lvLambert(149777.6, 170931.9); ok(lvAfstand($a, $o, 50.848788590, 4.365594191) < .5, 'Lambert 72 bij Brussel');
[$a, $o] = lvLambert(155746.81, 212360.67); ok(lvAfstand($a, $o, 51.221161809, 4.451013964) < .5, 'Lambert 72 bij Antwerpen');

// --- een stukje van de echte feed
$xml = (string)file_get_contents(__DIR__ . '/vlaanderen.xml'); $nu = strtotime('2026-12-31T17:05:00+01:00'); $l = lvLeesVlaanderen($xml, $nu);
ok(array_column($l, 'soort') === ['file', 'dicht', 'werk', 'werk', 'werk'], 'file, afsluiting en werk; een tijdelijk verkeerslicht valt af');
$f = $l[0]; ok($f['tekst'] === 'Stilstaand verkeer' && $f['lengte'] > 3500 && $f['lengte'] < 5000 && $f['vertraging'] > 500 && isset($f['eind'], $f['koers']), 'file met lengte, richting en geschatte vertraging');
ok(isset($l[1]['eind']) && !isset($l[2]['eind']), 'afsluiting heeft een begin en een eind');
ok(lvLeesVlaanderen('<html>onderhoud</html>', $nu) === null && lvLeesVlaanderen($xml, $nu + 7200) === null, 'storingspagina of een bron die stilstaat is geen lege weg');

// --- alleen met v 3
$vers = str_replace('2026-12-31T17:04:00.076+01:00', date('c'), $xml); $vers = preg_replace('#<overallEndTime>[^<]+#', '<overallEndTime>2099-01-01T00:00:00Z', $vers); $weg = false; $vraag = [];
$GLOBALS['LV_HTTP_MOCK'] = function ($m, $u) use (&$weg, &$vraag, $vers) { $vraag[] = $u; return $weg ? ['status' => 503, 'body' => '', 'error' => null] : ['status' => 200, 'body' => $u === LV_VLAANDEREN ? $vers : '', 'error' => null]; };
$lijn = lvLijnIn([[$f['lat'], $f['lon']], ...array_map(fn($i) => [$f['lat'] + ($f['eind'][0] - $f['lat']) * $i / 10, $f['lon'] + ($f['eind'][1] - $f['lon']) * $i / 10], range(1, 10))]);
$oud = lvNaviVerkeer(['v' => 2, 'lijn' => $lijn, 'landen' => ['BE'], 'taal' => 'fr']); ok($oud['verkeerIn'] === [] && $oud['verkeer'] === [] && !$vraag, 'Laadvrij (v 2) merkt niets');
$r = lvNaviVerkeer(['v' => 3, 'lijn' => $lijn, 'landen' => ['BE'], 'taal' => 'fr']); ok($r['verkeerIn'] === ['BE'] && ($r['verkeer'][0]['tekst'] ?? '') === "Circulation à l'arrêt" && $r['vertraging'] > 0, 'Vlaamse file op de route, in het Frans');
lvNaviVerkeer(['v' => 3, 'lijn' => $lijn, 'landen' => ['BE']]); ok(count($vraag) === 1, 'binnen twee minuten niet opnieuw ophalen');
$r = lvNaviRond(['v' => 3, 'lat' => $f['lat'], 'lon' => $f['lon'], 'taal' => 'de', 'flits' => true]); ok($r['inNl'] === false && $r['verkeerIn'] === ['BE'] && $r['flits'] === [] && in_array('Stehender Verkehr', array_column($r['verkeer'], 'tekst'), true), 'meerijden in Vlaanderen, zonder flitspalen');
ok(lvNaviRond(['v' => 2, 'lat' => $f['lat'], 'lon' => $f['lon']]) === ['inNl' => false, 'verkeer' => [], 'flits' => []], 'meerijden in Laadvrij blijft zoals het was');
$weg = true; db()->exec("UPDATE kv SET at = at - 200 WHERE k = 'verkeer_be'"); ok(lvVerkeerBe() !== null, 'bron even weg: de vorige stand telt nog');
$j = kvJson('verkeer_be'); $j['at'] -= 700; kvSet('verkeer_be', lvJson($j)); ok(lvVerkeerBe() === null && lvNaviVerkeer(['v' => 3, 'lijn' => $lijn, 'landen' => ['BE']])['verkeerIn'] === [], 'langer weg: niet doen alsof de weg vrij is');

// --- talen
$af = fn(array $m, array $x = []) => lvAfslag(['maneuver' => $m] + $x); $zin = fn(array $s, string $t) => lvStapIn($s, $t)['zin'];
$s = $af(['type' => 'off ramp', 'modifier' => 'slight right'], ['exits' => '8', 'destinations' => 'Gent, Brugge', 'ref' => 'E40']);
ok($zin($s, 'nl') === 'Neem afslag 8, richting Gent en Brugge' && $zin($s, 'de') === 'Nimm die Ausfahrt 8, Richtung Gent und Brugge' && $zin($s, 'fr') === 'Prenez la sortie 8, direction Gent et Brugge' && $zin($s, 'en') === 'Take exit 8, towards Gent and Brugge', 'afrit in vier talen');
$s = $af(['type' => 'turn', 'modifier' => 'left'], ['name' => 'Hauptstraße']); ok($zin($s, 'de') === 'Bieg links ab auf: Hauptstraße' && $zin($s, 'fr') === 'Tournez à gauche : Hauptstraße' && $zin($s, 'en') === 'Turn left onto Hauptstraße', 'bocht in vier talen');
$s = $af(['type' => 'roundabout', 'modifier' => 'right', 'exit' => 3], ['destinations' => 'Luik']); ok($zin($s, 'de') === 'Im Kreisverkehr: nimm die dritte Ausfahrt, Richtung Luik' && $zin($s, 'fr') === 'Au rond-point : prenez la troisième sortie, direction Luik' && $zin($s, 'en') === 'At the roundabout: take the third exit, towards Luik', 'rotonde in vier talen');
ok(lvStapIn($af(['type' => 'on ramp', 'modifier' => 'right']), 'en')['kop'] === 'Take the slip road on the right', 'oprit in het Engels');
foreach (['turn', 'fork', 'merge', 'arrive', 'depart', 'on ramp', 'off ramp', 'roundabout', 'continue'] as $t) foreach (['left', 'sharp right', 'slight left', 'straight', 'uturn'] as $m) foreach (['de', 'fr', 'en'] as $taal) { $x = lvStapIn($af(['type' => $t, 'modifier' => $m]), $taal); ok($x['kop'] !== '' && !str_contains($x['kop'] . $x['zin'], '%') && !preg_match('/\b(Neem|Sla|Houd|Rijd|Ga|Je bent|Keer)\b/', $x['kop'] . ' ' . $x['zin']), "$t $m in $taal: {$x['zin']}"); }
foreach (LV_MELDING as [, $w]) foreach (['de', 'fr', 'en'] as $t) ok(isset(LV_WOORD[$w]), "$w vertaald");
ok(lvTaal(['v' => 2, 'taal' => 'de']) === 'nl' && lvTaal(['v' => 3, 'taal' => 'xx']) === 'nl' && lvWoord('Maximaal 70', 'de') === 'Höchstens 70', 'taalkeuze');
// --- melden in België en Duitsland, alleen voor Routevrij en nooit een flitser
$fout = function (callable $f): int { try { $f(); return 200; } catch (HttpError $e) { return $e->status; } }; $mt = fn(int $n) => sprintf('%08d-aaaa-4bbb-8ccc-1234567890ab', $n);
$keulen = ['lat' => 50.9413, 'lon' => 6.9583]; $antw = ['lat' => 51.2194, 'lon' => 4.4025];
ok($fout(fn() => lvMelding(['soort' => 'file', 'install' => $mt(1)] + $keulen)) === 400, 'zonder v3 alleen in Nederland');
ok($fout(fn() => lvMelding(['v' => 3, 'soort' => 'flitser', 'install' => $mt(2)] + $keulen)) === 400 && $fout(fn() => lvMelding(['v' => 3, 'soort' => 'flitser', 'install' => $mt(3)] + $antw)) === 400, 'geen flitsers buiten Nederland');
ok($fout(fn() => lvMelding(['v' => 3, 'soort' => 'pech', 'install' => $mt(4)] + $keulen)) === 200, 'pech in Duitsland');
ok($fout(fn() => lvMelding(['v' => 3, 'soort' => 'pech', 'install' => $mt(5), 'lat' => 40.4, 'lon' => -3.7])) === 400, 'niet in Spanje');
$r = lvNaviRond(['v' => 3, 'taal' => 'de'] + $keulen); ok($r['inNl'] === false && $r['verkeerIn'] === [] && $r['flits'] === [] && count(array_filter($r['verkeer'], fn($x) => $x['soort'] === 'pech' && !empty($x['gebruiker']))) === 1, 'Meerijden in Duitsland: meldingen van anderen');
ok(lvNaviRond($keulen)['verkeer'] === [], 'Laadvrij blijft gelijk');
// --- adressen buiten Nederland
$gevraagd = ''; $photon = ['features' => [['geometry' => ['coordinates' => [6.958, 50.9413]], 'properties' => ['osm_key' => 'place', 'street' => 'Domkloster', 'housenumber' => '4', 'postcode' => '50667', 'city' => 'Köln', 'country' => 'Deutschland', 'countrycode' => 'DE']],
    ['geometry' => ['coordinates' => [4.35, 50.85]], 'properties' => ['osm_key' => 'place', 'name' => 'Brussel', 'city' => 'Brussel', 'country' => 'België', 'countrycode' => 'BE']], ['geometry' => ['coordinates' => [4.4, 51.2]], 'properties' => ['osm_key' => 'highway', 'name' => 'Meir', 'postcode' => '2000', 'city' => 'Antwerpen', 'country' => 'België', 'countrycode' => 'BE']], ['geometry' => [], 'properties' => []]]];
$stand = 200; $GLOBALS['LV_HTTP_MOCK'] = function ($m, $u) use (&$gevraagd, &$stand, $photon) { $gevraagd = $u; return ['status' => $stand, 'body' => json_encode($photon), 'error' => null]; };
$r = lvZoek(['q' => 'Domkloster 4', 'taal' => 'de', 'lat' => 52.21361, 'lon' => 5.95451])['plekken']; ok(count($r) === 3 && $r[0] === ['naam' => 'Domkloster 4, 50667 Köln, Deutschland', 'straat' => 'Domkloster', 'nummer' => '4', 'plaats' => 'Köln', 'land' => 'DE', 'lat' => 50.9413, 'lon' => 6.958], 'adres in Duitsland');
ok($r[1]['naam'] === 'Brussel, België' && $r[1]['plaats'] === 'Brussel' && $r[2]['naam'] === 'Meir, 2000 Antwerpen, België' && $r[2]['straat'] === 'Meir', 'plaats en straat in België');
ok(str_contains($gevraagd, 'lat=52.2&lon=6&') && str_contains($gevraagd, 'lang=de') && !str_contains($gevraagd, '52.21'), 'je plek gaat alleen afgerond mee'); lvZoek(['q' => 'Brussel', 'taal' => 'nl']); ok(str_contains($gevraagd, 'lang=default') && !str_contains($gevraagd, 'lat='), 'Nederlands: namen zoals ze daar zijn');
ok(lvZoek(['q' => 'ab']) === ['plekken' => []] && !lvAll("SELECT k FROM kv WHERE v LIKE '%Domkloster%'"), 'te kort om te zoeken, en de vraag wordt niet bewaard');
$stand = 429; try { lvZoek(['q' => 'Brussel']); ok(false, 'storing'); } catch (HttpError $e) { ok($e->status === 502, 'storing bij Photon geeft een nette fout'); }
// --- beheer van Routevrij: alleen het aantal routes per dag, apart van Laadvrij
$eerder = end(lvNaviBeheer(7)['routevrij']) ?: ['routes' => 0]; $ok1 = fn($b) => ['routes' => []];
lvNaviTel('routes', ['v' => 2], $ok1); lvNaviTel('routes', ['v' => 3], $ok1); lvNaviTel('routes', ['v' => 3, 'modus' => 'fiets'], $ok1); lvNaviTel('rond', ['v' => 3], $ok1);
$b = lvNaviBeheer(7); $d = end($b['routevrij']); $alle = end($b['dagen']);
ok(count($b['routevrij']) === 7 && array_keys($d) === ['dag', 'routes'] && $d['routes'] === $eerder['routes'] + 2, 'routes van Routevrij apart geteld'); ok($alle['routes'] >= $d['routes'] + 1 && !isset($alle['rv:routes']), 'de totalen voor Laadvrij blijven gelijk');
echo $fail ? "$fail van $n tests mislukt (landen)\n" : "Alle $n tests geslaagd (landen)\n"; exit($fail ? 1 : 0);
