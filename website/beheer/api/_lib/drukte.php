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
 * Verwachte drukte: zelf gemeten, niet geschat.
 *
 * Elk half uur (cron) lezen we het landelijke bestand van NDW met de status van elk laadpunt en tellen we per paal het
 * percentage bezette plekken op bij het vakje 'dag van de week + uur' (Nederlandse tijd).
 *   GET /api/drukte?id=<paal>  → {"sinds":epoch|null,"dagen":n,"uren":[[24 × 0..100|null] × 7]}  (maandag eerst)
 *
 * Opslag: een eigen SQLite-bestand (drukte.sqlite in de privémap), zodat dit nooit op de meldingen hoeft te wachten of
 * andersom. Per vakje (168) en per blok van 1000 palen één rij met 3 bytes per paal: aantal metingen (1) + som (2).
 * Een meetronde schrijft daardoor maar één uur bij (ongeveer 230 kB). Er zit niets over gebruikers in.
 */
require_once __DIR__ . '/palen.php';

const LV_NDW_LOCATIES = 'https://opendata.ndw.nu/charging_point_locations_ocpi.json.gz';
const LV_DRUKTE_BLOK = 1000;
const LV_DRUKTE_MAX = 50;             // daarna halveren: recente weken wegen zwaarder
const LV_DRUKTE_OUD = 72 * 3600;      // 'laadt' maar al 3 dagen niet gewijzigd: status is blijven hangen, telt niet mee
const LV_DRUKTE_BEZET = ['CHARGING', 'OCCUPIED', 'BLOCKED', 'RESERVED'];

function lvDrukteDb(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = lvPrivateDir();
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $pdo = new PDO('sqlite:' . $dir . '/drukte.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL;
        CREATE TABLE IF NOT EXISTS paal (id TEXT PRIMARY KEY, nr INTEGER NOT NULL, sinds INTEGER NOT NULL, dagen INTEGER NOT NULL DEFAULT 0) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS meting (cel INTEGER NOT NULL, blok INTEGER NOT NULL, data BLOB NOT NULL, PRIMARY KEY (cel, blok));
        CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v BLOB)');
    return $pdo;
}
function lvDrukteMeta(string $k, ?string $zet = null): string {
    if ($zet !== null) { $q = lvDrukteDb()->prepare('INSERT INTO meta (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v'); $q->execute([$k, $zet]); return $zet; }
    $q = lvDrukteDb()->prepare('SELECT v FROM meta WHERE k = ?'); $q->execute([$k]); return (string)($q->fetchColumn() ?: '');
}
/** Vakje 0..167: maandag 0 uur = 0. */
function lvDrukteCel(int $t): int {
    $d = (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    return ((int)$d->format('N') - 1) * 24 + (int)$d->format('G');
}
/** Percentage bezet van één locatie, of null als er geen bruikbare status is. */
function lvDruktePct(array $loc, int $nu): ?int {
    $vrij = 0; $bezet = 0;
    foreach (($loc['evses'] ?? []) as $e) {
        $s = $e['status'] ?? '';
        if ($s === 'AVAILABLE') $vrij++;
        elseif (in_array($s, LV_DRUKTE_BEZET, true) && $nu - (int)(strtotime((string)($e['last_updated'] ?? '')) ?: 0) < LV_DRUKTE_OUD) $bezet++;
    }
    return $vrij + $bezet ? (int)round(100 * $bezet / ($vrij + $bezet)) : null;
}

/** Leest het bestand en telt één meting per paal op. */
function lvDrukteLees(string $gz, ?int $nu = null, ?LvGids $gids = null): array {
    $nu ??= lvNow(); $cel = lvDrukteCel($nu); $dag = lvDay($nu); $db = lvDrukteDb();
    $nrs = []; $volgend = 0;
    foreach ($db->query('SELECT id, nr FROM paal', PDO::FETCH_NUM) as [$id, $nr]) { $nrs[$id] = $nr; $volgend = max($volgend, $nr + 1); }
    $oudAantal = $volgend;
    $pct = '';                       // één byte per paal: 0..100, 255 = geen meting
    $nieuw = [];
    foreach (lvJsonObjecten($gz) as $l) {
        $gids?->neem($l);                // paalnummers, snelladers en defecte punten lezen mee (reis.php)
        $p = lvDruktePct($l, $nu);
        if ($p === null) continue;
        $id = ($l['country_code'] ?? '') . '-' . ($l['party_id'] ?? '') . '-' . ($l['id'] ?? '');   // gelijk aan de id in de GeoJSON
        if (strlen($id) > 120) continue;
        if (!isset($nrs[$id])) { $nrs[$id] = $volgend++; $nieuw[] = $id; }
        $nr = $nrs[$id];
        if ($nr >= strlen($pct)) $pct = str_pad($pct, $nr + LV_DRUKTE_BLOK, "\xff");
        $pct[$nr] = chr($p);
    }
    $n = strlen($pct) - substr_count($pct, "\xff");
    if ($n < 1000 && !isset($GLOBALS['LV_TEST_CONFIG'])) return ['error' => "Locatiebestand onvolledig ($n)"];

    $gids?->klaar();
    $db->beginTransaction();
    $in = $db->prepare('INSERT INTO paal (id, nr, sinds) VALUES (?, ?, ?)');
    foreach ($nieuw as $id) $in->execute([$id, $nrs[$id], $nu]);
    $lees = $db->prepare('SELECT data FROM meting WHERE cel = ? AND blok = ?');
    $zet = $db->prepare('INSERT INTO meting (cel, blok, data) VALUES (?, ?, ?) ON CONFLICT(cel, blok) DO UPDATE SET data = excluded.data');
    for ($b = 0; $b * LV_DRUKTE_BLOK < strlen($pct); $b++) {
        $lees->execute([$cel, $b]); $data = (string)($lees->fetchColumn() ?: ''); $lees->closeCursor();
        $data = str_pad($data, 3 * LV_DRUKTE_BLOK, "\0"); $iets = false;
        for ($i = 0; $i < LV_DRUKTE_BLOK; $i++) {
            $v = ord($pct[$b * LV_DRUKTE_BLOK + $i] ?? "\xff");
            if ($v === 255) continue;
            $o = $i * 3; $a = ord($data[$o]); $s = ord($data[$o + 1]) << 8 | ord($data[$o + 2]);
            if ($a >= LV_DRUKTE_MAX) { $a >>= 1; $s >>= 1; }
            $a++; $s += $v; $iets = true;
            $data[$o] = chr($a); $data[$o + 1] = chr($s >> 8); $data[$o + 2] = chr($s & 255);
        }
        if ($iets) { $zet->bindValue(1, $cel, PDO::PARAM_INT); $zet->bindValue(2, $b, PDO::PARAM_INT); $zet->bindValue(3, $data, PDO::PARAM_LOB); $zet->execute(); }
    }
    // meetdagen: per paal hooguit één keer per dag optellen
    $gehad = lvDrukteMeta('dag') === $dag ? lvDrukteMeta('gehad') : '';
    $gehad = str_pad($gehad, strlen($pct), '0');
    $plus = $db->prepare('UPDATE paal SET dagen = dagen + 1 WHERE id = ?');
    foreach ($nrs as $id => $nr) if ($nr < strlen($pct) && $pct[$nr] !== "\xff" && $gehad[$nr] === '0') { $plus->execute([$id]); $gehad[$nr] = '1'; }
    lvDrukteMeta('dag', $dag); lvDrukteMeta('gehad', $gehad);
    if (lvDrukteMeta('sinds') === '') lvDrukteMeta('sinds', (string)$nu);
    $db->commit();
    return ['palen' => $n, 'nieuw' => $volgend - $oudAantal];
}

/** Vanuit de cron. Eigen slot: de controle voor meldingen loopt gewoon door. */
function lvDrukteTick(bool $force = false): array {
    if (!$force && lvNow() - kvAt('drukte_poging') < 29 * 60) return ['skipped' => 'recent'];
    $slot = fopen(sys_get_temp_dir() . '/laadvrij-drukte-' . md5(__DIR__) . '.lock', 'c');
    if (!$slot || !flock($slot, LOCK_EX | LOCK_NB)) return ['skipped' => 'bezig'];
    kvSet('drukte_poging', '1');
    $t = microtime(true); $tmp = tempnam(sys_get_temp_dir(), 'lvd');
    try {
        $f = fopen($tmp, 'wb'); $ch = curl_init(LV_NDW_LOCATIES);
        curl_setopt_array($ch, [CURLOPT_FILE => $f, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FAILONERROR => true, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'Laadvrij-beheer/1.0 (+https://laadvrij.lrvdlinden.app)']);
        $ok = curl_exec($ch); curl_close($ch); fclose($f);
        $uit = $ok ? lvDrukteLees($tmp, null, new LvGids()) : ['error' => 'Locatiebestand van NDW niet opgehaald'];
    } catch (Throwable $e) {
        error_log('[laadvrij drukte] ' . $e->getMessage()); $uit = ['error' => 'Meting mislukt'];
    } finally { @unlink($tmp); }
    $uit['seconden'] = round(microtime(true) - $t, 1);
    if (isset($uit['error'])) { kvSet('drukte_fout', $uit['error']); kvSet('drukte_fouten', (string)((int)kvGet('drukte_fouten') + 1)); }
    else kvSet('drukte', lvJson($uit));
    return $uit;
}

/** Zeven dagen × 24 uur; te weinig metingen → gemiddelde van werkdagen of weekend op dat uur → anders null. */
function lvDrukte(string $id): array {
    if (!preg_match('/^[A-Za-z0-9*._:\-]{3,120}$/', $id)) throw new HttpError(400, 'Ongeldige paal');
    $leeg = ['sinds' => null, 'dagen' => 0, 'uren' => array_fill(0, 7, array_fill(0, 24, null))];
    $q = lvDrukteDb()->prepare('SELECT nr, sinds, dagen FROM paal WHERE id = ?'); $q->execute([$id]);
    if (!$p = $q->fetch()) return $leeg;
    $nr = (int)$p['nr']; $a = array_fill(0, 168, 0); $s = $a;
    $q = lvDrukteDb()->prepare('SELECT cel, substr(data, ?, 3) AS d FROM meting WHERE cel BETWEEN 0 AND 167 AND blok = ?');
    $q->bindValue(1, $nr % LV_DRUKTE_BLOK * 3 + 1, PDO::PARAM_INT); $q->bindValue(2, intdiv($nr, LV_DRUKTE_BLOK), PDO::PARAM_INT); $q->execute();
    foreach ($q as $r) { $d = str_pad((string)$r['d'], 3, "\0"); $a[$r['cel']] = ord($d[0]); $s[$r['cel']] = ord($d[1]) << 8 | ord($d[2]); }
    $uit = $leeg;
    foreach ([range(0, 4), [5, 6]] as $groep) for ($u = 0; $u < 24; $u++) {
        $ga = 0; $gs = 0;
        foreach ($groep as $dag) { $ga += $a[$dag * 24 + $u]; $gs += $s[$dag * 24 + $u]; }
        foreach ($groep as $dag) { $c = $dag * 24 + $u;
            $uit['uren'][$dag][$u] = $a[$c] >= 2 ? (int)round($s[$c] / $a[$c]) : ($ga >= 2 ? (int)round($gs / $ga) : null); }
    }
    return ['sinds' => (int)$p['sinds'], 'dagen' => (int)$p['dagen']] + $uit;
}

function lvDrukteBeheer(): array {
    $f = lvPrivateDir() . '/drukte.sqlite';
    return ['sinds' => (int)lvDrukteMeta('sinds') ?: null, 'palen' => (int)lvDrukteDb()->query('SELECT COUNT(*) FROM paal')->fetchColumn(),
        'laatste' => kvJson('drukte'), 'laatsteAt' => kvAt('drukte') ?: null, 'fouten' => (int)kvGet('drukte_fouten'),
        'fout' => kvGet('drukte_fout'), 'foutAt' => kvAt('drukte_fout') ?: null, 'mb' => is_file($f) ? round(filesize($f) / 1048576, 1) : 0];
}
