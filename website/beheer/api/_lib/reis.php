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
 * Paalnummers (QR-code), snelladers, routes en gemelde storingen.
 *
 *   GET  /api/paal?code=      gescande QR-code of getypt paalnummer → {"palen":[{id,naam,lat,lon,aanbieder}]}
 *   GET  /api/snelladers      alle snelladers (vanaf 50 kW) voor de routeplanner, elk half uur ververst
 *   GET  /api/route?van=lat,lon&naar=lat,lon   tot 3 autoroutes (OpenStreetMap, server van FOSSGIS) voor de Android-app
 *   POST /api/storing         {"paal","soort","install","naam","lat","lon"}: vaste keuzes, geen vrije tekst
 *   GET  /api/storingen?ids=  recente storingen per paal: gemeld door gebruikers en defect volgens de aanbieder
 *
 * De gids (gids.sqlite in de privémap) komt uit hetzelfde landelijke NDW-bestand als de drukte, dus zonder extra download.
 */
require_once __DIR__ . '/palen.php';
require_once __DIR__ . '/drukte.php';

const LV_SNEL_W = 50000;
const LV_SNEL_MAX = 1500000;          // meer bestaat niet: een tikfout van de aanbieder
const LV_ROUTE = 'https://routing.openstreetmap.de/routed-car/route/v1/driving/';
const LV_ROUTE_DAG = 3000;            // de routeserver is van vrijwilligers: niet zwaar belasten
const LV_STORING = ['laadt_niet', 'scherm', 'kabel', 'pas', 'geblokkeerd', 'werkt'];
const LV_STORING_UREN = 72;

function lvGidsDb(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = lvPrivateDir();
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $pdo = new PDO('sqlite:' . $dir . '/gids.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL;
        CREATE TABLE IF NOT EXISTS plek (id TEXT PRIMARY KEY, naam TEXT NOT NULL, lat REAL NOT NULL, lon REAL NOT NULL, wie TEXT NOT NULL, plaats TEXT NOT NULL DEFAULT \'\') WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS code (code TEXT NOT NULL, id TEXT NOT NULL, PRIMARY KEY (code, id)) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS defect (id TEXT PRIMARY KEY, n INTEGER NOT NULL) WITHOUT ROWID;
        CREATE TABLE IF NOT EXISTS meta (k TEXT PRIMARY KEY, v BLOB, at INTEGER NOT NULL)');
    // een gids van voor het zoeken op plaats: de kolom erbij, de plaatsen komen bij de volgende meting vanzelf
    if (!in_array('plaats', array_column($pdo->query('PRAGMA table_info(plek)')->fetchAll(), 'name'), true)) try { $pdo->exec("ALTER TABLE plek ADD COLUMN plaats TEXT NOT NULL DEFAULT ''"); } catch (PDOException) {}
    return $pdo;
}
function lvGidsMeta(string $k): array {
    $q = lvGidsDb()->prepare('SELECT v, at FROM meta WHERE k = ?'); $q->execute([$k]);
    return $q->fetch() ?: ['v' => '', 'at' => 0];
}
function lvGidsZet(string $k, string $v): void {
    lvGidsDb()->prepare('INSERT INTO meta (k, v, at) VALUES (?, ?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v, at = excluded.at')->execute([$k, $v, lvNow()]);
}
function lvCode(?string $s): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$s)) ?? ''; }

/** Vermogen in watt. Allego, Circle K en anderen geven alleen volt en ampère door; NDW rekent het voor de kaart net zo uit. */
function lvVermogen(array $c): int {
    $p = (int)($c['max_electric_power'] ?? 0);
    return $p > 0 ? $p : (int)($c['max_voltage'] ?? 0) * (int)($c['max_amperage'] ?? 0);
}

/** Leest mee met de drukte-meting. Eén keer per dag de hele gids, elke keer de snelladers en defecte punten. */
final class LvGids {
    private array $snel = []; private array $defect = []; private bool $alles;
    private ?PDOStatement $zetPlek = null; private ?PDOStatement $zetCode = null;
    public function __construct(?bool $alles = null) { $this->alles = $alles ?? (lvNow() - (int)lvGidsMeta('gids')['at'] > 20 * 3600 || !(int)lvGidsMeta('plaatsen')['at']);
        if (!$this->alles) return;
        $db = lvGidsDb();                 // meteen wegschrijven: zo past het in het geheugen van gewone webhosting
        $db->exec('CREATE TEMP TABLE IF NOT EXISTS plek_n (id, naam, lat, lon, wie, plaats); CREATE TEMP TABLE IF NOT EXISTS code_n (code, id); DELETE FROM plek_n; DELETE FROM code_n');
        $db->beginTransaction();
        $this->zetPlek = $db->prepare('INSERT INTO plek_n VALUES (?, ?, ?, ?, ?, ?)'); $this->zetCode = $db->prepare('INSERT INTO code_n VALUES (?, ?)');
    }

    public function neem(array $l): void {
        $id = ($l['country_code'] ?? '') . '-' . ($l['party_id'] ?? '') . '-' . ($l['id'] ?? '');
        $lat = (float)($l['coordinates']['latitude'] ?? 0); $lon = (float)($l['coordinates']['longitude'] ?? 0);
        if (strlen($id) > 120 || $lat < 50.5 || $lat > 53.8 || $lon < 3.0 || $lon > 7.5 || ($l['publish'] ?? true) === false) return;
        $kw = 0; $st = []; $tot = 0; $vrij = 0; $def = 0; $codes = [];
        foreach (($l['evses'] ?? []) as $e) {
            $s = (string)($e['status'] ?? '');
            if ($s === 'REMOVED' || $s === 'PLANNED') continue;
            if ($s === 'OUTOFORDER' || $s === 'INOPERATIVE') $def++;
            $w = 0;
            foreach (($e['connectors'] ?? []) as $c) {
                $p = lvVermogen($c);
                if ($p < LV_SNEL_W || $p > LV_SNEL_MAX) continue;
                $n = (string)($c['standard'] ?? '');
                $soort = str_contains($n, 'COMBO') ? 'ccs' : (str_starts_with($n, 'CHADEMO') ? 'chademo' : '');
                if ($soort === '') continue;
                $st[$soort] = max($st[$soort] ?? 0, $p); $w = max($w, $p);
            }
            if ($w) { $kw = max($kw, $w); $tot++; if ($s === 'AVAILABLE') $vrij++; }
            if ($this->alles) foreach ([$e['evse_id'] ?? null, $e['physical_reference'] ?? null] as $x) if (strlen($c = lvCode(is_string($x) ? $x : null)) >= 4 && strlen($c) <= 60) $codes[$c] = true;
        }
        if ($def) $this->defect[$id] = $def;
        // Milence is alleen voor vrachtwagens
        $wie = ($l['party_id'] ?? '') === 'CKE' ? 'Circle K' : (string)($l['operator']['name'] ?? $l['owner']['name'] ?? '');   // Circle K staat er als zijn softwareleverancier in
        $naam = lvStr($l['address'] ?? null, 80) ?? 'Laadpaal';
        if ($tot && !str_contains($wie, 'Milence')) $this->snel[] = [$id, $naam, $wie, round($lat, 5), round($lon, 5), intdiv($kw, 1000), array_map(fn($w) => intdiv($w, 1000), $st), $tot, $vrij];
        if ($codes) { $this->zetPlek->execute([$id, $naam, $lat, $lon, $wie, lvStr($l['city'] ?? null, 60) ?? '']); foreach ($codes as $c => $_) $this->zetCode->execute([(string)$c, $id]); }
    }
    public function klaar(): void {
        $db = lvGidsDb();
        if (count($this->snel) < 300 && !isset($GLOBALS['LV_TEST_CONFIG'])) { if ($db->inTransaction()) $db->rollBack(); return; }   // onvolledig bestand: oude lijst houden
        if (!$db->inTransaction()) $db->beginTransaction();
        lvGidsZet('snelladers', lvJson(['bijgewerkt' => lvNow(), 'palen' => $this->snel]));
        $db->exec('DELETE FROM defect'); $q = $db->prepare('INSERT INTO defect (id, n) VALUES (?, ?)');
        foreach ($this->defect as $id => $n) $q->execute([$id, $n]);
        if ($this->alles) {
            $db->exec('DELETE FROM plek; DELETE FROM code');
            $db->exec('INSERT OR REPLACE INTO plek (id, naam, lat, lon, wie, plaats) SELECT id, naam, lat, lon, wie, plaats FROM plek_n; INSERT OR IGNORE INTO code SELECT code, id FROM code_n; DELETE FROM plek_n; DELETE FROM code_n');
            lvGidsZet('plaatsen', '1'); lvGidsZet('gids', (string)$db->query('SELECT COUNT(*) FROM plek')->fetchColumn());
        }
        $db->commit();
    }
}

// ------------------------------------------------------------------ QR-code of paalnummer

/** Alles wat in een gescande tekst op een paalnummer kan lijken, het meest zekere eerst. */
function lvCodesUit(string $tekst): array {
    $t = rawurldecode(trim($tekst)); $uit = [];
    if (preg_match_all('/\b[A-Z]{2}[*\-_ ]?[A-Z0-9]{3}[*\-_ ]?E[A-Z0-9*\-_]{3,40}/i', $t, $m)) $uit = $m[0];
    if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $t)) {
        $u = parse_url($t) ?: [];
        parse_str((string)($u['query'] ?? ''), $q);
        foreach ($q as $v) if (is_string($v)) $uit[] = $v;
        foreach (array_reverse(preg_split('#[/\#]#', ($u['path'] ?? '') . '/' . ($u['fragment'] ?? '')) ?: []) as $v) $uit[] = $v;
    } else { $uit[] = $t; foreach (preg_split('/[\s,;|]+/', $t) ?: [] as $v) $uit[] = $v; }
    $uit = array_map('lvCode', $uit);
    return array_slice(array_values(array_unique(array_filter($uit, fn($c) => strlen($c) >= 4 && strlen($c) <= 60 && preg_match('/\d/', $c)))), 0, 12);
}
function lvPaalZoek(string $tekst): array {
    if (strlen($tekst) > 600 || trim($tekst) === '') throw new HttpError(400, 'Vul een paalnummer in');
    $db = lvGidsDb();
    if (!$db->query('SELECT 1 FROM plek LIMIT 1')->fetchColumn()) throw new HttpError(503, 'De lijst met paalnummers wordt nog gemaakt. Probeer het over een paar minuten opnieuw.');
    $vind = function (string $van, ?string $tot) use ($db): array {
        $q = $db->prepare('SELECT p.id, p.naam, p.lat, p.lon, p.wie AS aanbieder, length(c.code) AS n FROM code c JOIN plek p ON p.id = c.id WHERE ' . ($tot === null ? 'c.code = ?' : 'c.code >= ? AND c.code < ?') . ' ORDER BY length(c.code) LIMIT 20');
        $q->execute($tot === null ? [$van] : [$van, $tot]); $uit = [];
        foreach ($q->fetchAll() as $r) { $kort ??= $r['n']; if ($r['n'] === $kort) { unset($r['n']); $uit[$r['id']] = $r; } }   // de kortste aanvulling is de paal zelf
        return array_values($uit);
    };
    $codes = lvCodesUit($tekst);
    foreach ($codes as $c) if ($r = $vind($c, null)) return ['palen' => $r];
    foreach ($codes as $c) {
        if (strlen($c) < 6) continue;
        if ($r = $vind($c, $c . '~')) return ['palen' => $r];                    // zonder het nummer van de aansluiting erachter
        for ($i = 1; $i <= 3 && strlen($c) - $i >= 8; $i++) if ($r = $vind(substr($c, 0, -$i), null)) return ['palen' => $r];
    }
    return ['palen' => []];
}

// ------------------------------------------------------------------ route

function lvPunt(mixed $s): array {
    if (!is_string($s) || !preg_match('/^(-?\d{1,2}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)$/', $s, $m)) throw new HttpError(400, 'Ongeldige plek');
    $lat = round((float)$m[1], 3); $lon = round((float)$m[2], 3);        // op 100 meter: genoeg voor de planner, en je adres gaat niet mee
    if ($lat < 35 || $lat > 72 || $lon < -12 || $lon > 32) throw new HttpError(400, 'De routeplanner werkt alleen in Europa');
    return [$lat, $lon];
}
function lvRoute(mixed $van, mixed $naar): array {
    lvReisOpruimen(); [$a, $b] = lvPunt($van); [$c, $d] = lvPunt($naar);
    $pad = sprintf('%.3F,%.3F;%.3F,%.3F', $b, $a, $d, $c); $k = 'route:' . $pad;
    if (lvNow() - kvAt($k) < 86400 && ($j = kvJson($k))) return $j;
    $dag = 'routes:' . lvDay();
    if ((int)kvGet($dag) >= LV_ROUTE_DAG) throw new HttpError(503, 'De routeplanner is vandaag te druk. Probeer het morgen opnieuw.');
    $slot = fopen(sys_get_temp_dir() . '/laadvrij-route-' . md5(__DIR__) . '.lock', 'c+');
    for ($i = 0; !flock($slot, LOCK_EX | LOCK_NB); $i++) { if ($i > 40) throw new HttpError(503, 'Even druk. Probeer het zo opnieuw.'); usleep(150_000); }
    try {
        $rust = 1.05 - (microtime(true) - (float)stream_get_contents($slot, -1, 0));   // hooguit één verzoek per seconde
        if ($rust > 0 && $rust < 2 && !isset($GLOBALS['LV_HTTP_MOCK'])) usleep((int)($rust * 1e6));
        $vraag = function () use ($pad, $dag): array { lvKvTel($dag); $t = microtime(true); $r = lvHttp('GET', LV_ROUTE . $pad . '?overview=full&geometries=polyline&alternatives=2&steps=false', ['user-agent: Laadvrij/1.0 (+https://laadvrij.lrvdlinden.app; https://lrvdlinden.app/contact)'], null, 12); lvMeetHttp('planner', $r, $t, in_array($r['status'], [200, 400], true)); return $r; };
        $r = $vraag();
        if ($r['status'] === 0 || $r['status'] >= 500 || $r['status'] === 429) { usleep(1_300_000); $r = $vraag(); }
        ftruncate($slot, 0); rewind($slot); fwrite($slot, (string)microtime(true));
    } finally { flock($slot, LOCK_UN); fclose($slot); }
    $j = $r['status'] === 200 ? json_decode($r['body'], true) : null;
    if (($j['code'] ?? '') !== 'Ok') throw new HttpError(502, 'Geen route gevonden');
    $uit = ['routes' => array_map(fn($x) => ['m' => (int)round($x['distance']), 's' => (int)round($x['duration']), 'lijn' => (string)$x['geometry']], array_slice($j['routes'], 0, 3))];
    kvSet($k, lvJson($uit));
    return $uit;
}

// ------------------------------------------------------------------ storingen

/** Het installatienummer bewaren we niet: alleen een code per toestel én paal, zodat iemand niet dubbel telt. */
function lvStoring(array $b): array {
    lvReisOpruimen();
    $p = lvPaalInvoer(['id' => $b['paal'] ?? ''] + $b);
    $soort = (string)($b['soort'] ?? ''); $inst = strtolower((string)($b['install'] ?? ''));
    if (!$p || !in_array($soort, LV_STORING, true) || !preg_match('/^[0-9a-f\-]{32,36}$/', $inst)) throw new HttpError(400, 'Ongeldige melding');
    $ip = 'storing:' . lvDay() . ':' . substr(hash('sha256', lvDay() . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . lvZout()), 0, 24);
    if ((int)kvGet($ip) >= 20) throw new HttpError(429, 'Je hebt vandaag al veel meldingen gedaan');
    lvKvTel($ip);
    lvUpsert('storingen', ['paal' => $p['paal'], 'melder' => substr(hash('sha256', $inst . '|' . $p['paal']), 0, 32), 'soort' => $soort,
        'naam' => $p['naam'], 'lat' => $p['lat'], 'lon' => $p['lon'], 'at' => lvNow()], ['paal', 'melder']);
    return ['ok' => true] + (array)(lvStoringen($p['paal'])['storingen']->{$p['paal']} ?? ['n' => 0]);
}
/** Meldingen van de laatste 72 uur. Meldt iemand 'werkt weer', dan vervallen de meldingen van daarvoor. */
function lvStoringen(string $ids): array {
    $l = array_slice(array_values(array_unique(array_filter(explode(',', $ids), fn($x) => preg_match('/^[A-Za-z0-9*._:\-]{3,120}$/', $x)))), 0, 60);
    if (!$l) return ['storingen' => (object)[]];
    $vraag = implode(',', array_fill(0, count($l), '?')); $uit = []; $goed = [];
    $rijen = lvAll("SELECT paal, soort, at FROM storingen WHERE at > ? AND paal IN ($vraag) ORDER BY at DESC", [lvNow() - LV_STORING_UREN * 3600, ...$l]);
    foreach ($rijen as $r) if ($r['soort'] === 'werkt') $goed[$r['paal']] ??= (int)$r['at'];
    foreach ($rijen as $r) {
        if ($r['soort'] === 'werkt' || (int)$r['at'] <= ($goed[$r['paal']] ?? 0)) continue;
        $uit[$r['paal']] ??= ['n' => 0, 'soort' => $r['soort'], 'at' => (int)$r['at'], 'defect' => 0];
        $uit[$r['paal']]['n']++;
    }
    $q = lvGidsDb()->prepare("SELECT id, n FROM defect WHERE id IN ($vraag)"); $q->execute($l);
    foreach ($q as $r) { $uit[$r['id']] ??= ['n' => 0, 'soort' => '', 'at' => 0, 'defect' => 0]; $uit[$r['id']]['defect'] = (int)$r['n']; }
    return ['storingen' => (object)$uit];
}

/** Vanuit de cron, elk uur: routes en IP-tellingen na een dag weg, storingen na 30 dagen. Zo staat het ook in de privacyverklaring. */
function lvReisOpruimen(bool $force = false): void {
    if (!$force && lvNow() - kvAt('reis_opruimen') < 3600) return;
    db()->prepare("DELETE FROM kv WHERE (k LIKE 'route%' AND at < ?) OR (k LIKE 'storing:%' AND k NOT LIKE ?)")->execute([lvNow() - 86400, 'storing:' . lvDay() . ':%']);
    db()->prepare('DELETE FROM storingen WHERE at < ?')->execute([lvNow() - 30 * 86400]);
    kvSet('reis_opruimen', '1');
}

// ------------------------------------------------------------------ beheer

function lvReisBeheer(): array {
    $s = json_decode((string)lvGidsMeta('snelladers')['v'], true) ?: [];
    return ['palen' => (int)lvGidsMeta('gids')['v'], 'palenAt' => (int)lvGidsMeta('gids')['at'] ?: null, 'snelladers' => count($s['palen'] ?? []), 'snelladersAt' => $s['bijgewerkt'] ?? null,
        'routesVandaag' => (int)kvGet('routes:' . lvDay()), 'routesMax' => LV_ROUTE_DAG,
        'storingen' => array_map(fn($r) => ['lat' => (float)$r['lat'], 'lon' => (float)$r['lon'], 'at' => (int)$r['at']] + $r, lvAll('SELECT paal, melder, soort, naam, lat, lon, at FROM storingen ORDER BY at DESC LIMIT 100'))];
}
function lvStoringWis(array $b): array {
    db()->prepare('DELETE FROM storingen WHERE paal = ? AND melder = ?')->execute([(string)($b['paal'] ?? ''), (string)($b['melder'] ?? '')]);
    return lvReisBeheer();
}
