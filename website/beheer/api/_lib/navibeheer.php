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
 * Beheer van de navigatie en een paal opzoeken. Afspraak: docs/beheer-navigatie.md.
 *
 *   GET/POST /api/beheer/navigatie   dagtotalen, meldingen van gebruikers, wissen en blokkeren
 *   GET /api/beheer/paal             ?zoek= straat en plaats, paalnummer, EVSE-id of paal-id; ?id= alles van één paal
 *
 * Bij een melding bewaren we een code per toestel per dag, hooguit 24 uur. Pas als het beheer iemand blokkeert, komt er bij zijn volgende
 * melding een blijvende code, alleen in de blokkadelijst en hooguit 30 dagen.
 */
require_once __DIR__ . '/weg.php';

const LV_BLOK_DAGEN = 30;
const LV_NAVI_TEL = ['routes', 'auto', 'fiets', 'lopen', 'meldingen', 'stemmen', 'parkeren', 'langs', 'rond'];

// ------------------------------------------------------------------ melders

/** Code van een toestel voor één dag. Zonder het geheim van de server en het installatienummer is hij niet na te rekenen. */
function lvWegCode(string $inst, string $dag): string { return substr(hash('sha256', 'dag|' . $dag . '|' . $inst . '|' . lvZout()), 0, 8); }
/** Is dit toestel geblokkeerd? Een blokkade begint met de code van een dag; hier wordt dat een code die ook morgen nog klopt. */
function lvWegGeblokkeerd(string $inst): bool {
    $l = lvAll('SELECT id, code, dag, vast FROM wegblok WHERE tot > ?', [lvNow()]); if (!$l) return false;
    $vast = substr(hash('sha256', 'blok|' . $inst . '|' . lvZout()), 0, 40); $raak = false;
    foreach ($l as $r) {
        if ($r['vast'] !== '') { $raak = $raak || hash_equals((string)$r['vast'], $vast); continue; }
        if (!hash_equals((string)$r['code'], lvWegCode($inst, (string)$r['dag']))) continue;
        db()->prepare('UPDATE wegblok SET vast = ? WHERE id = ?')->execute([$vast, $r['id']]); $raak = true;
    }
    return $raak;
}
/** Wist een melding. De code van de melder houden we tot de 24 uur om zijn, zonder plek: anders is na het wissen niet te zien wie het vaak doet. */
function lvWegWis(string $mid): void {
    $af = lvOne('SELECT af FROM wegmeldingen WHERE mid = ?', [$mid]); if ($af === false) return;
    db()->prepare('UPDATE wegmelders SET gewist = 1, nee = ? WHERE mid = ?')->execute([(int)$af, $mid]);
    foreach (['wegmeldingen', 'wegstemmen'] as $t) db()->prepare("DELETE FROM $t WHERE mid = ?")->execute([$mid]);
}

function lvNaviBeheer(int $dagen = 30): array {
    lvWegOpruimen(); lvMeetSchrijf(); $dagen = max(1, min(365, $dagen)); $nu = lvNow(); $van = lvDaysAgo($dagen - 1); $per = []; $ms = []; $fout = []; $rv = [];
    $midden = (new DateTimeImmutable('today 12:00', new DateTimeZone('Europe/Amsterdam')));                       // vanaf het middaguur: zo telt een dag met zomertijd ook één keer
    for ($i = $dagen - 1; $i >= 0; $i--) { $d = $midden->modify("-$i day")->format('Y-m-d'); $per[$d] = ['dag' => $d] + array_fill_keys(['routes', 'auto', 'fiets', 'lopen', 'fouten', 'ms', 'meldingen', 'stemmen', 'parkeren', 'langs', 'rond'], 0); }
    $dag = lvDay($nu); $week = $midden->modify('-6 day')->format('Y-m-d');
    foreach (lvAll('SELECT dag, soort, n FROM navi_dag WHERE dag >= ?', [min($van, $week)]) as $r) {
        $d = $r['dag']; $s = $r['soort']; $n = (int)$r['n'];
        if (str_starts_with($s, 'fout:')) { if (isset($per[$d])) $per[$d]['fouten'] += $n; if ($d >= $week) { $k = substr($s, 5); $fout[$k] ??= ['soort' => $k, 'vandaag' => 0, 'week' => 0]; $fout[$k]['week'] += $n; if ($d === $dag) $fout[$k]['vandaag'] += $n; } }
        elseif (isset($per[$d])) { if ($s === 'rv:routes') $rv[$d] = $n; elseif ($s === 'ms_som') $ms[$d] = $n; elseif (in_array($s, LV_NAVI_TEL, true)) $per[$d][$s] = $n; }
    }
    foreach ($ms as $d => $x) if ($per[$d]['routes']) $per[$d]['ms'] = (int)round($x / $per[$d]['routes']);
    usort($fout, fn($a, $b) => $b['week'] <=> $a['week']);
    $blok = lvAll('SELECT id, code, sinds, tot FROM wegblok WHERE tot > ? ORDER BY sinds DESC', [$nu]); $dicht = array_flip(array_filter(array_column($blok, 'code')));
    $rij = lvAll('SELECT m.mid, m.soort, m.lat, m.lon, m.at, m.tot, m.bij, m.af, m.weg, w.code FROM wegmeldingen m LEFT JOIN wegmelders w ON w.mid = m.mid WHERE m.at > ? ORDER BY m.at DESC LIMIT 500', [$nu - LV_MELDING_BEWAAR]);
    $melders = [];
    foreach (lvAll('SELECT w.code, w.nee, w.gewist, m.af, m.bij, m.weg FROM wegmelders w LEFT JOIN wegmeldingen m ON m.mid = w.mid') as $r) {
        $c = $r['code']; $melders[$c] ??= ['melder' => $c, 'aantal' => 0, 'nee' => 0, 'gewist' => 0, 'geblokkeerd' => isset($dicht[$c])];
        $melders[$c]['aantal']++; $melders[$c]['nee'] += (int)($r['af'] ?? $r['nee']); if ((int)$r['gewist'] || (int)$r['weg'] && (int)$r['af'] >= (int)$r['bij'] + 2) $melders[$c]['gewist']++;
    }
    usort($melders, fn($a, $b) => $b['nee'] + 2 * $b['gewist'] <=> $a['nee'] + 2 * $a['gewist'] ?: $b['aantal'] <=> $a['aantal']);
    return ['dagen' => array_values($per), 'routevrij' => array_map(fn($d) => ['dag' => $d, 'routes' => $rv[$d] ?? 0], array_keys($per)), 'fouten' => $fout,
        'meldingen' => array_map(fn($r) => ['mid' => $r['mid'], 'soort' => $r['soort'], 'lat' => (float)$r['lat'], 'lon' => (float)$r['lon'], 'at' => (int)$r['at'], 'bij' => (int)$r['bij'], 'af' => (int)$r['af'], 'actief' => !(int)$r['weg'] && (int)$r['tot'] > $nu, 'melder' => (string)$r['code'], 'geblokkeerd' => isset($dicht[$r['code'] ?? ''])], $rij),
        'melders' => array_slice($melders, 0, 100), 'geblokkeerd' => array_map(fn($r) => ['id' => $r['id'], 'melder' => $r['code'], 'sinds' => (int)$r['sinds'], 'tot' => (int)$r['tot']], $blok)];
}
/** POST /api/beheer/navigatie: precies één van wis, wisMelder, blokkeer of deblokkeer. */
function lvNaviZet(array $b, int $dagen = 30): array {
    $t = fn(string $k) => is_string($b[$k] ?? null) && preg_match('/^[0-9a-f]{1,16}$/', $b[$k]) ? $b[$k] : null;
    if ($x = $t('wis')) lvWegWis($x);
    elseif ($x = $t('wisMelder')) foreach (lvAll('SELECT mid FROM wegmelders WHERE code = ?', [$x]) as $r) lvWegWis($r['mid']);
    elseif ($x = $t('blokkeer')) {
        $dag = lvOne('SELECT dag FROM wegmelders WHERE code = ? ORDER BY at DESC LIMIT 1', [$x]); if ($dag === false) throw new HttpError(404, 'Deze melder is niet meer bekend');
        if (lvOne('SELECT id FROM wegblok WHERE code = ? AND tot > ?', [$x, lvNow()]) === false)
            lvUpsert('wegblok', ['id' => bin2hex(random_bytes(6)), 'code' => $x, 'dag' => (string)$dag, 'vast' => '', 'sinds' => lvNow(), 'tot' => lvNow() + LV_BLOK_DAGEN * 86400], ['id']);
    } elseif ($x = $t('deblokkeer')) {
        $vast = (string)lvOne('SELECT vast FROM wegblok WHERE id = ?', [$x]); db()->prepare('DELETE FROM wegblok WHERE id = ?')->execute([$x]);
        if ($vast !== '') db()->prepare('DELETE FROM wegblok WHERE vast = ?')->execute([$vast]);                 // op twee dagen geblokkeerd is één toestel
    } else throw new HttpError(400, 'Onbekende opdracht');
    return lvNaviBeheer($dagen);
}

// ------------------------------------------------------------------ een paal opzoeken

function lvAdres(string $naam, ?string $plaats): string { return $naam . ((string)$plaats !== '' ? ', ' . $plaats : ''); }
function lvPaalTreffers(string $zoek): array {
    $zoek = trim(preg_replace('/\s+/u', ' ', $zoek) ?? ''); if (mb_strlen($zoek) < 2 || strlen($zoek) > 200) throw new HttpError(400, 'Vul een straat, paalnummer of paal-id in');
    $db = lvGidsDb(); if (!$db->query('SELECT 1 FROM plek LIMIT 1')->fetchColumn()) throw new HttpError(503, 'De lijst met palen wordt nog gemaakt. Probeer het over een paar minuten opnieuw.');
    $l = []; $neem = function (array $rijen) use (&$l): void { foreach ($rijen as $r) $l[$r['id']] ??= ['id' => $r['id'], 'naam' => $r['naam'], 'adres' => lvAdres($r['naam'], $r['plaats'] ?? ''), 'aanbieder' => $r['wie'], 'lat' => (float)$r['lat'], 'lon' => (float)$r['lon']]; };
    $q = $db->prepare('SELECT * FROM plek WHERE id = ?'); $q->execute([$zoek]); $neem($q->fetchAll());
    if (!$l && preg_match('/\d/', $zoek)) { foreach (lvPaalZoek($zoek)['palen'] as $p) { $q->execute([$p['id']]); $neem($q->fetchAll()); } }
    // alle woorden moeten voorkomen in straat, plaats of aanbieder; een huisnummer moet kloppen, dus 12 vindt niet 112
    $w = array_slice(preg_split('/[\s,]+/u', $zoek, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6); if (count($l) < 20 && $w) {
        $tekst = "(' ' || naam || ' ' || plaats || ' ' || wie || ' ')"; $esc = array_map(fn($x) => '%' . (ctype_digit($x) ? ' ' : '') . strtr($x, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%', $w);
        $q = $db->prepare('SELECT * FROM plek WHERE ' . implode(' AND ', array_fill(0, count($w), "$tekst LIKE ? ESCAPE '\\'")) . ' ORDER BY length(naam), naam, id LIMIT 20'); $q->execute($esc); $neem($q->fetchAll());
    }
    return ['treffers' => array_slice(array_values($l), 0, 20)] + (!$l && !(int)lvGidsMeta('plaatsen')['at'] ? ['melding' => 'Zoeken op plaats werkt na de volgende meting, binnen een half uur. Zoek nu alleen op straat.'] : []);
}
/** Alles over één paal: de stand van nu bij NDW, prijs, drukte van vandaag, storingen, en hoeveel mensen hem volgen. Nooit wie. */
function lvPaalAlles(string $id): array {
    if (!preg_match('/^[A-Za-z0-9*._:\-]{3,120}$/', $id)) throw new HttpError(400, 'Ongeldige paal');
    $q = lvGidsDb()->prepare('SELECT * FROM plek WHERE id = ?'); $q->execute([$id]);
    $p = $q->fetch() ?: lvAll('SELECT naam, lat, lon FROM volg WHERE paal = ? LIMIT 1', [$id])[0] ?? lvAll('SELECT naam, lat, lon FROM storingen WHERE paal = ? LIMIT 1', [$id])[0] ?? null;
    if (!$p) throw new HttpError(404, 'Deze paal kennen we niet');
    $la = (float)$p['lat']; $lo = (float)$p['lon']; $t = microtime(true);
    $r = lvHttp('GET', LV_NDW . '?bbox=' . sprintf('%.4F,%.4F,%.4F,%.4F', $lo - .001, $la - .001, $lo + .001, $la + .001), ['accept: application/geo+json'], null, 12);
    $j = $r['status'] === 200 ? json_decode($r['body'], true) : null; $live = is_array($j['features'] ?? null); lvMeetHttp('ndw-palen', $r, $t, $live); $f = null;
    foreach ($live ? $j['features'] : [] as $x) if (($x['id'] ?? '') === $id) $f = $x['properties'] ?? [];
    $uit = ['id' => $id, 'naam' => (string)$p['naam'], 'adres' => lvAdres((string)$p['naam'], $p['plaats'] ?? ''), 'aanbieder' => (string)(($p['wie'] ?? '') ?: ($f['operator_name'] ?? $f['owner_name'] ?? '')), 'lat' => $la, 'lon' => $lo]; $aan = [];
    if ($f !== null) {
        $ids = array_merge(...array_map(fn($a) => array_filter((array)($a['tariff_ids'] ?? []), 'is_string'), $f['availabilities'] ?? [])); $prijs = (array)lvTarieven(implode(',', $ids))['tarieven'];
        foreach ($f['availabilities'] ?? [] as $a) {
            $best = null; foreach ((array)($a['tariff_ids'] ?? []) as $k) if (is_string($k) && isset($prijs[$k]) && ($best === null || $prijs[$k]['kwh'] < $best['kwh'])) $best = $prijs[$k];
            $s = (string)($a['connector_type'] ?? ''); $aan[] = ['stekker' => str_contains($s, 'COMBO') ? 'CCS' : (str_starts_with($s, 'IEC_62196_T2') ? 'Type 2' : (str_starts_with($s, 'CHADEMO') ? 'CHAdeMO' : 'Anders')), 'kw' => (int)round((float)($a['power_max'] ?? 0) / 1000), 'vrij' => (int)($a['available'] ?? 0), 'totaal' => (int)($a['total'] ?? 0),
                'prijs' => $best['kwh'] ?? null, 'start' => $best['start'] ?? null, 'perMinuut' => $best['minuut'] ?? null];
        }
        $uit += ['vrij' => array_sum(array_column($aan, 'vrij')), 'totaal' => array_sum(array_column($aan, 'totaal')), 'gewijzigd' => strtotime((string)($f['last_updated'] ?? '')) ?: 0];
    }
    if (!$live) $uit['melding'] = 'De stand van nu is niet op te halen bij NDW.';
    $q = lvGidsDb()->prepare('SELECT n FROM defect WHERE id = ?'); $q->execute([$id]); $dag = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))->format('N') - 1;
    return $uit + ['opgehaald' => lvNow(), 'aansluitingen' => $aan, 'volgers' => (int)lvOne("SELECT COUNT(DISTINCT token) FROM volg WHERE paal = ? AND soort = 'favoriet'", [$id]), 'wachters' => (int)lvOne("SELECT COUNT(DISTINCT token) FROM volg WHERE paal = ? AND soort IN ('wacht', 'groep') AND klaar = 0", [$id]),
        'storingen' => array_map(fn($x) => ['soort' => $x['soort'], 'at' => (int)$x['at']], lvAll('SELECT soort, at FROM storingen WHERE paal = ? ORDER BY at DESC LIMIT 50', [$id])), 'defect' => (int)$q->fetchColumn(), 'drukte' => lvDrukte($id)['uren'][$dag]] + ($live ? ['actief' => $f !== null] : []);
}
