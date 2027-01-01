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
 * Bewaking van alles waar Laadvrij van afhangt, en de schakelaars van het beheer. Afspraak: docs/beheer-navigatie.md.
 *
 *   GET/POST /api/beheer/bronnen       hoe het met elke bron gaat, de daglimieten en of we een pushmelding sturen
 *   GET/POST /api/beheer/schakelaars   onderdelen van de navigatie aan of uit, zonder app-update
 *
 * We meten mee met echte verzoeken en doen zelf nooit een proefverzoek. lvMeet() en lvTel() onthouden alleen iets in het geheugen;
 * lvMeetSchrijf() schrijft het weg als de app zijn antwoord al heeft. Gaat het schrijven mis, dan merkt een app daar niets van.
 * Er staat nooit een plek, route, toestel of internetadres in: alleen aantallen, tijden en een korte fouttekst van onszelf.
 */
require_once __DIR__ . '/core.php';

/** id => [naam, traag vanaf (ms)] */
const LV_BRONNEN = ['cron' => ['Controle van de palen', 45000], 'ndw-palen' => ['NDW laadpalen', 3000], 'ndw-verkeer' => ['NDW verkeer', 12000], 'borden' => ['NDW tekstborden', 4000], 'autobahn' => ['Autobahn-verkeer (Duitsland)', 4000], 'vlaanderen' => ['Verkeerscentrum (Vlaanderen)', 4000],
    'routes' => ['Routes (Valhalla)', 6000], 'planner' => ['Routeplanner Android (OSRM)', 5000], 'overpass' => ['Zoeken in het buitenland (Overpass)', 9000], 'photon' => ['Adressen buitenland (Photon)', 3000], 'parkeren' => ['Parkeergarages (RDW)', 2500],
    'tarieven' => ['Tarieven (NDW)', 60000], 'apns' => ['Meldingen via Apple', 2000], 'homey' => ['Homey-app', 2000]];
const LV_BRON_FOUTEN = 3;               // zoveel fouten op rij is een storing
const LV_WACHT_NA = 600;                // seconden storing voor we iets sturen
const LV_WACHT_DAG = 6;                 // hooguit zoveel meldingen per dag, storing en herstel samen
/** id => [naam, uitleg]. 'melden' is dezelfde schakelaar als bij /beheer/weg. */
const LV_SCHAKELAARS = [
    'flits' => ['Flitspalen en trajectcontroles', 'Uit: geen flitspalen, trajectcontroles en gemelde snelheidscontroles in de app.'],
    'melden' => ['Meldingen van gebruikers', 'Uit: melden en bevestigen kan niet, en bestaande meldingen zijn niet te zien.'],
    'verkeer' => ['Live verkeer', 'Uit: geen files, afsluitingen, bruggen en matrixborden, en de route rekent er niet mee. Meldingen van gebruikers hebben een eigen schakelaar.'],
    'borden' => ['Tekstborden boven de weg', 'Uit: de app toont geen tekstborden. Matrixborden met een kruis of snelheid vallen onder Live verkeer.'],
    'parkeren' => ['Parkeergarages', 'Uit: de app vindt geen garages bij de bestemming.'],
    'langs' => ['Zoeken langs de route', 'Uit: koffie, toilet, eten en supermarkt geven niets op Android. De iPhone zoekt dit zelf via Apple.']];

// ------------------------------------------------------------------ meten

/** Onthoudt één antwoord van een bron. Kost niets: schrijven doet lvMeetSchrijf(). */
function lvMeet(string $bron, bool $goed, float $ms, string $fout = ''): void {
    $m = &$GLOBALS['LV_METING']['bron'][$bron]; $m ??= ['goed' => 0, 'mis' => 0, 'reeks' => 0, 'ms' => 0.0, 'fout' => ''];
    if ($goed) { $m['goed']++; $m['reeks'] = 0; $m['ms'] += max(0, $ms); } else { $m['mis']++; $m['reeks']++; $m['fout'] = $fout; }
}
/** Meet een antwoord van lvHttp. $t = microtime van vlak ervoor, $goed = was de inhoud bruikbaar. */
function lvMeetHttp(string $bron, array $r, float $t, ?bool $goed = null): void {
    $goed ??= $r['status'] === 200; lvMeet($bron, $goed, (microtime(true) - $t) * 1000, $goed ? '' : lvMeetFout($r));
}
/** Een eigen korte tekst. De fout van curl nemen we nooit over: daar kan een adres in staan. */
function lvMeetFout(array $r): string {
    $s = (int)($r['status'] ?? 0); if ($s === 200) return 'Onleesbaar antwoord'; if ($s > 0) return "HTTP $s";
    return !empty($r['laat']) || preg_match('/timed? ?out/i', (string)($r['error'] ?? '')) ? 'Duurde te lang' : 'Geen verbinding';
}
/** Een dagteller van de navigatie, zie lvNaviBeheer(). */
function lvTel(string $soort, int $n = 1): void { $GLOBALS['LV_METING']['tel'][$soort] = ($GLOBALS['LV_METING']['tel'][$soort] ?? 0) + $n; }
function lvMeetIets(): bool { return !empty($GLOBALS['LV_METING']); }
/** Schrijft alles in één keer weg. De database telt zelf op, zodat gelijktijdige verzoeken elkaar niet overschrijven. */
function lvMeetSchrijf(): bool {
    $m = $GLOBALS['LV_METING'] ?? []; $GLOBALS['LV_METING'] = []; if (!$m) return true;
    $bron = $m['bron'] ?? []; $tel = $m['tel'] ?? []; ksort($bron); ksort($tel);   // altijd dezelfde volgorde: dan kunnen twee verzoeken niet op elkaar wachten
    for ($i = 0; $i < 2; $i++) {
        $db = null;
        try {
            $db = db(); $nu = lvNow(); $dag = lvDay($nu); $db->beginTransaction();
            foreach ($bron as $b => $x) {
                lvUpsert('bron_dag', ['dag' => $dag, 'bron' => $b, 'goed' => $x['goed'], 'fout' => $x['mis']], ['dag', 'bron'], ['goed', 'fout']);
                $db->prepare((lvSqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE') . " INTO bron_status (bron, reeks, ms, gezien, goed_at, fout_at, fout_sinds, fout) VALUES (?, 0, 0, 0, 0, 0, 0, '')")->execute([$b]);
                $ms = $x['goed'] ? (int)round($x['ms'] / $x['goed']) : 0; $r = $x['reeks'];
                if ($x['goed']) $db->prepare('UPDATE bron_status SET ms = CASE WHEN ms = 0 THEN ? ELSE ROUND((ms + ? * 2.0) / 3.0) END, reeks = ?, fout_sinds = ?, gezien = ?, goed_at = ? WHERE bron = ?')->execute([$ms, $ms, $r, $r >= LV_BRON_FOUTEN ? $nu : 0, $nu, $nu, $b]);
                // fout_sinds vóór reeks: MySQL rekent van links naar rechts met de nieuwe waarden
                else $db->prepare('UPDATE bron_status SET fout_sinds = CASE WHEN fout_sinds = 0 AND reeks + ? >= ? THEN ? ELSE fout_sinds END, reeks = reeks + ?, gezien = ? WHERE bron = ?')->execute([$r, LV_BRON_FOUTEN, $nu, $r, $nu, $b]);
                if ($x['mis']) $db->prepare('UPDATE bron_status SET fout_at = ?, fout = ? WHERE bron = ?')->execute([$nu, mb_substr($x['fout'], 0, 100), $b]);
            }
            foreach ($tel as $s => $n) lvUpsert('navi_dag', ['dag' => $dag, 'soort' => mb_substr((string)$s, 0, 40), 'n' => $n], ['dag', 'soort'], ['n']);
            $db->commit(); return true;
        } catch (Throwable $e) {
            try { if ($db?->inTransaction()) $db->rollBack(); } catch (Throwable) {}
            if ($i) error_log('[laadvrij meten] ' . $e->getMessage()); else usleep(random_int(5000, 40000));
        }
    }
    return false;
}
/** Telt één op bij een teller in kv, ook als twee verzoeken dat tegelijk doen. */
function lvKvTel(string $k): void {
    db()->prepare(lvSqlite() ? "INSERT INTO kv (k, v, at) VALUES (?, '1', ?) ON CONFLICT(k) DO UPDATE SET v = CAST(CAST(v AS INTEGER) + 1 AS TEXT), at = excluded.at"
        : "INSERT INTO kv (k, v, at) VALUES (?, '1', ?) ON DUPLICATE KEY UPDATE v = CAST(v AS UNSIGNED) + 1, at = VALUES(at)")->execute([$k, lvNow()]);
}
/** De Homey-app noemt zichzelf in elk verzoek (homey/lib/bron.js). Een fout is hier een fout van onze eigen server. */
function lvMeetHomey(int $status, float $t): void {
    if (str_starts_with((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'Laadvrij-Homey/')) lvMeet('homey', $status < 500, (microtime(true) - $t) * 1000, "HTTP $status");
}
/** Voert een vraag van de navigatie uit en telt hem mee: alleen hoeveel, hoe lang en wat er misging. */
function lvNaviTel(string $wat, array $b, callable $f): mixed {
    $t = microtime(true); $GLOBALS['LV_ROUTE_STATUS'] = null;
    try { $r = $f($b); }
    catch (Throwable $e) {
        $s = $e instanceof HttpError ? $e->status : 500;
        if ($s >= 500) lvTel('fout:' . match (true) { $s === 500 => 'fout in onze server', $wat === 'langs' => 'zoeken langs de route mislukt', $wat !== 'routes' => 'antwoord mislukt',
            $s === 503 => 'daglimiet bereikt', $GLOBALS['LV_ROUTE_STATUS'] === 400 => 'geen route', default => 'routeserver reageert niet' });
        throw $e;
    }
    lvTel($wat);
    if ($wat === 'routes' && lvV3($b)) lvTel('rv:routes');   // Routevrij (v: 3) apart, alleen het aantal per dag
    if ($wat === 'routes') { lvTel(in_array($b['modus'] ?? null, ['fiets', 'lopen'], true) && lvV2($b) ? $b['modus'] : 'auto'); lvTel('ms_som', (int)round((microtime(true) - $t) * 1000)); }
    return $r;
}

// ------------------------------------------------------------------ hoe gaat het ermee

/** goed, traag, fout of onbekend. De tarieven halen we maar één keer per dag op: die blijven langer staan. */
function lvBronStatus(string $id, array $r, int $nu): string {
    if ($id === 'cron') { $oud = $nu - (int)$r['gezien']; return !$r['gezien'] ? (kvAt('palen_tick') ? 'fout' : 'onbekend') : ($oud > LV_WACHT_NA ? 'fout' : ($oud > 180 || (int)$r['ms'] > LV_BRONNEN[$id][1] ? 'traag' : 'goed')); }
    if (!$r['gezien'] || ($id === 'tarieven' ? $nu - (int)$r['gezien'] > 30 * 3600 : lvDay((int)$r['gezien']) !== lvDay($nu))) return 'onbekend';
    if ((int)$r['reeks'] >= LV_BRON_FOUTEN) return 'fout';
    return (int)$r['ms'] > LV_BRONNEN[$id][1] ? 'traag' : 'goed';
}
/** @return array<string, array> per bron de rij uit bron_status, met de stand erbij */
function lvBronRijen(): array {
    $nu = lvNow(); $leeg = ['reeks' => 0, 'ms' => 0, 'gezien' => 0, 'goed_at' => 0, 'fout_at' => 0, 'fout_sinds' => 0, 'fout' => '']; $l = []; foreach (lvAll('SELECT * FROM bron_status') as $r) $l[$r['bron']] = $r;
    $uit = [];
    foreach (LV_BRONNEN as $id => $_) {
        $r = $l[$id] ?? $leeg;
        if ($id === 'cron') { $r['gezien'] = $r['goed_at'] = kvAt('cron_tick');   // niet palen_tick: die wordt ook bijgewerkt als een verzoek van een app bijspringt
            if ($r['gezien'] && $nu - $r['gezien'] > LV_WACHT_NA) { $r['fout_at'] = $r['gezien'] + LV_WACHT_NA; $r['fout'] = 'Staat stil'; } elseif (!$r['gezien'] && kvAt('palen_tick')) $r['fout'] = 'Cronjob nog nooit gezien'; }
        $uit[$id] = $r + ['status' => lvBronStatus($id, $r, $nu)];
    }
    return $uit;
}
function lvBronnen(): array {
    lvMeetSchrijf(); $dag = lvDay(); $van = []; foreach (lvAll('SELECT bron, goed, fout FROM bron_dag WHERE dag = ?', [$dag]) as $r) $van[$r['bron']] = ['goed' => (int)$r['goed'], 'fout' => (int)$r['fout']];
    $uit = [];
    foreach (lvBronRijen() as $id => $r) $uit[] = ['id' => $id, 'naam' => LV_BRONNEN[$id][0], 'status' => $r['status'], 'ms' => (int)$r['ms'], 'gezien' => (int)$r['gezien'], 'goedAt' => (int)$r['goed_at'], 'foutAt' => (int)$r['fout_at'], 'fout' => (string)$r['fout'], 'vandaag' => $van[$id] ?? ['goed' => 0, 'fout' => 0]];
    return ['at' => lvNow(), 'bronnen' => $uit, 'grenzen' => [['id' => 'routes', 'naam' => 'Routes vandaag', 'nu' => (int)kvGet('routes_navi:' . $dag), 'max' => LV_NAVI_DAG],
        ['id' => 'langs', 'naam' => 'Zoeken in het buitenland', 'nu' => (int)kvGet('langsdag:' . $dag), 'max' => LV_LANGS_DAG], ['id' => 'planner', 'naam' => 'Routeplanner Android', 'nu' => (int)kvGet('routes:' . $dag), 'max' => LV_ROUTE_DAG]],
        'waarschuwen' => lvWaarschuwen()];
}
function lvWaarschuwen(): bool { return kvGet('bron_waarschuwen') !== '0'; }
function lvBronnenZet(array $b): array {
    if (!is_bool($b['waarschuwen'] ?? null)) throw new HttpError(400, 'Kies aan of uit');
    kvSet('bron_waarschuwen', $b['waarschuwen'] ? '1' : '0'); return lvBronnen();
}

// ------------------------------------------------------------------ waarschuwen

function lvDuur(int $s): string { $m = max(1, (int)round($s / 60)); return $m < 60 ? ($m === 1 ? '1 minuut' : "$m minuten") : ($m < 1440 ? round($m / 60) . ' uur' : (round($m / 1440) == 1 ? '1 dag' : round($m / 1440) . ' dagen')); }
/** Opsomming in gewone taal: a, b en c. */
function lvEnLijst(array $l): string { $e = array_pop($l); return $l ? implode(', ', $l) . ' en ' . $e : (string)$e; }
/**
 * Stuurt één melding per storing en één als het weer werkt. Loopt elke minuut in de cron en elk kwartier in de tik van GitHub: staat de cron
 * zelf stil, dan ziet alleen die tik dat. Valt er meer tegelijk uit, dan is dat één melding. Er blijft altijd ruimte over voor 'werkt weer'.
 */
function lvBronWacht(): array {
    lvMeetSchrijf(); $slot = fopen(sys_get_temp_dir() . '/laadvrij-wacht-' . md5(__DIR__) . '.lock', 'c'); if (!$slot || !flock($slot, LOCK_EX | LOCK_NB)) return ['skipped' => 'bezig'];
    try {
        $nu = lvNow(); $dag = lvDay($nu); $open = kvJson('wacht_open') ?? []; $was = $open;
        if (!lvWaarschuwen()) { if ($open) kvSet('wacht_open', '{}'); return ['skipped' => 'uit']; }
        $t = kvJson('wacht_teller') ?? []; $n = ($t['dag'] ?? '') === $dag ? (int)$t['n'] : 0; $gestuurd = 0; $nieuw = []; $weer = [];
        $stuur = function (string $kop, string $tekst) use (&$n, &$gestuurd, $dag): void { $n++; $gestuurd++; kvSet('wacht_teller', lvJson(['dag' => $dag, 'n' => $n])); lvAdminNotify('error', $kop, $tekst, 'bronnen', true); };
        foreach (lvBronRijen() as $id => $r) {
            if (isset($open[$id])) { if ($id === 'cron' ? kvAt('cron_tick') > $open[$id]['at'] : (int)$r['reeks'] === 0) $weer[$id] = $open[$id]; }
            elseif ($r['status'] === 'fout' && ($id === 'cron' && $r['gezien'] || $r['fout_sinds'] && $nu - (int)$r['fout_sinds'] >= LV_WACHT_NA)) $nieuw[$id] = $r;
        }
        foreach ($weer as $id => $_) unset($open[$id]);
        if ($weer && $n < LV_WACHT_DAG) { $namen = array_map(fn($id) => LV_BRONNEN[$id][0], array_keys($weer)); $stuur(lvEnLijst($namen) . (count($namen) > 1 ? ' werken weer' : ' werkt weer'), 'De storing duurde ongeveer ' . lvDuur($nu - min(array_column($weer, 'sinds'))) . '.'); }
        if ($nieuw && $n + count($open) + 2 <= LV_WACHT_DAG) {
            foreach ($nieuw as $id => $r) $open[$id] = ['at' => $nu, 'sinds' => $id === 'cron' ? (int)$r['gezien'] : (int)$r['fout_sinds']];
            kvSet('wacht_open', lvJson($open));                                    // eerst vastleggen: liever één melding te weinig dan elke minuut dezelfde
            $regels = array_map(fn($id) => $id === 'cron' ? 'De controle van de palen staat ' . lvDuur($nu - (int)$nieuw[$id]['gezien']) . ' stil, dus er komen geen meldingen als een paal vrijkomt. Draait de cronjob nog?'
                : (count($nieuw) > 1 ? LV_BRONNEN[$id][0] . ': ' : 'Al ' . lvDuur($nu - (int)$nieuw[$id]['fout_sinds']) . ' fouten: ') . $nieuw[$id]['fout'] . '.', array_keys($nieuw));
            $stuur(count($nieuw) > 1 ? count($nieuw) . ' bronnen werken niet' : LV_BRONNEN[array_key_first($nieuw)][0] . (isset($nieuw['cron']) ? ' staat stil' : ' werkt niet'), implode(' ', $regels));
        }
        if ($open !== $was) kvSet('wacht_open', lvJson((object)$open));
        // de daglimiet van de routeserver: bij 80% en als hij op is
        $r = (int)kvGet('routes_navi:' . $dag); $g = kvJson('wacht_routes') ?? []; $had = ($g['dag'] ?? '') === $dag ? (int)$g['tot'] : 0; $nr = $r >= LV_NAVI_DAG ? 100 : ($r >= .8 * LV_NAVI_DAG ? 80 : 0);
        if ($nr > $had && $n + count($open) + 1 <= LV_WACHT_DAG) {
            kvSet('wacht_routes', lvJson(['dag' => $dag, 'tot' => $nr])); $f = fn(int $x) => number_format($x, 0, ',', '.');
            $nr === 100 ? $stuur('Routes zijn op voor vandaag', 'Alle ' . $f(LV_NAVI_DAG) . ' routes zijn gebruikt. Tot middernacht geeft de navigatie geen nieuwe route.')
                : $stuur('Routes bijna op voor vandaag', $f($r) . ' van de ' . $f(LV_NAVI_DAG) . ' routes zijn gebruikt.');
        }
        return ['gestuurd' => $gestuurd, 'open' => array_keys($open)];
    } finally { flock($slot, LOCK_UN); fclose($slot); }
}

/** Staat de cronjob stil, dan merkt het eerstvolgende verzoek dat en gaat de melding uit. De tik van GitHub start te onregelmatig om op te wachten. */
function lvWachtWeb(): bool {
    $c = kvAt('cron_tick'); if (!$c || lvNow() - $c <= LV_WACHT_NA || lvNow() - kvAt('wacht_web') < 300) return false;
    kvSet('wacht_web', '1'); lvBronWacht(); return true;
}

// ------------------------------------------------------------------ schakelaars

/** Staat een onderdeel aan? Bij twijfel wel: een storing in de database mag de navigatie niet uitzetten. */
function lvAan(string $id): bool {
    try { return $id === 'melden' ? lvMeldenAan() : kvGet('schakel:' . $id) !== '0'; } catch (Throwable) { return true; }
}
function lvSchakelaars(): array {
    $uit = []; foreach (LV_SCHAKELAARS as $id => [$naam, $uitleg]) $uit[] = ['id' => $id, 'naam' => $naam, 'aan' => lvAan($id), 'uitleg' => $uitleg, 'at' => kvAt($id === 'melden' ? 'gebruikers_uit' : 'schakel:' . $id)];
    return ['schakelaars' => $uit];
}
function lvSchakel(array $b): array {
    $id = $b['id'] ?? null; if (!is_string($id) || !isset(LV_SCHAKELAARS[$id]) || !is_bool($b['aan'] ?? null)) throw new HttpError(400, 'Onbekende schakelaar');
    if ($id === 'melden') lvWegZet(['aan' => $b['aan']]); else kvSet('schakel:' . $id, $b['aan'] ? '1' : '0');
    return lvSchakelaars();
}
