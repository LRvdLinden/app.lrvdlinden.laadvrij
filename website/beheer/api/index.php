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
// Laadvrij-beheer API (laadvrij.lrvdlinden.app/beheer/api/…). Alle routes komen hier binnen via .htaccess.
require_once __DIR__ . '/_lib/beheer.php';

function lvRespond(int $status, mixed $data = null, array $headers = []): void {
    http_response_code($status);
    header('cache-control: no-store');
    foreach ($headers as $h) header($h);
    if ($status !== 204) { header('content-type: application/json; charset=utf-8'); echo lvJson($data); }
}
/** Het antwoord is compleet: de app hoeft niet te wachten op wat we daarna nog doen. */
function lvKlaar(): void { if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request(); }
function lvBody(): array {
    $raw = (string)file_get_contents('php://input', false, null, 0, 65536);
    if ($raw === '') return $_POST ?: [];
    $j = json_decode($raw, true);
    if (!is_array($j)) throw new HttpError(400, 'Ongeldige JSON');
    return $j;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = '/' . trim(explode('?', (string)($_SERVER['REQUEST_URI'] ?? '/'), 2)[0], '/');
$path = preg_replace('#^.*?/api(?=/|$)#', '', $path) ?: '/'; // /beheer/api/x → /x
$public = in_array($path, ['/track', '/ping', '/android/latest', '/apple/register', '/health', '/setup', '/ci/notify', '/ci/tick', '/palen/sync', '/palen/weg', '/tarieven', '/palen', '/drukte', '/paal', '/snelladers', '/route', '/navi', '/navi/verkeer', '/navi/laders', '/navi/rond', '/navi/melding', '/navi/melding/stem', '/navi/langs', '/zoek', '/parkeren', '/storing', '/storingen', '/mapkit'], true);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: content-type, authorization');
header('X-Robots-Tag: noindex');
if ($method === 'OPTIONS') { lvRespond(204, null, ['Access-Control-Max-Age: 86400']); exit; }

$tick = false; $gids = false; $verkeer = false; $begin = microtime(true);
$forward = null; // [pad, body]: na het antwoord doorsturen naar stats.lrvdlinden.app (zie _lib/stats.php)
try {
    $route = "$method $path";
    switch (true) {
        case $route === 'POST /track': $fb = lvBody(); lvTrack($fb); lvRespond(204); $tick = true; $forward = ['/track', $fb]; break;
        case $route === 'POST /ping': $fb = lvBody(); lvRespond(200, lvPing($fb)); $tick = true; $forward = ['/ping', $fb]; break;
        case $route === 'GET /android/latest':
            $l = lvAndroidLatest(); unset($l['source']);
            if (empty($l['versionCode'])) throw new HttpError(404, 'Nog geen Android-versie');
            http_response_code(200); header('content-type: application/json; charset=utf-8'); header('cache-control: public, max-age=300');
            echo lvJson($l); $tick = true; break;
        case $route === 'POST /apple/register': $fb = lvBody(); lvRespond(200, lvAppleRegister($fb)); $tick = true; $forward = ['/apple/register', $fb]; break;
        case $route === 'POST /palen/sync': lvRespond(200, lvPalenSync(lvBody())); break;
        case $route === 'POST /palen/weg': lvRespond(200, lvPalenWeg(lvBody())); break;
        case $route === 'GET /palen': lvRespond(200, lvPalenNabij($_GET['lat'] ?? null, $_GET['lon'] ?? null)); break;
        case $route === 'GET /drukte':
            $d = lvDrukte((string)($_GET['id'] ?? ''));
            http_response_code(200); header('content-type: application/json; charset=utf-8'); header('cache-control: public, max-age=1800');
            echo lvJson($d); break;
        case $route === 'GET /tarieven':
            http_response_code(200); header('content-type: application/json; charset=utf-8'); header('cache-control: public, max-age=900');
            echo lvJson(lvTarieven((string)($_GET['ids'] ?? ''), isset($_GET['dag']))); break;
        case $route === 'GET /mapkit': lvRespond(200, lvMapkit()); break;
        case $route === 'GET /paal':
            $gids = !(int)lvGidsMeta('gids')['at']; lvRespond(200, lvPaalZoek((string)($_GET['code'] ?? ''))); break;
        case $route === 'GET /snelladers':
            $s = lvGidsMeta('snelladers'); $gids = !$s['at'];
            http_response_code(200); header('content-type: application/json; charset=utf-8'); header($gids ? 'cache-control: no-store' : 'cache-control: public, max-age=300'); header('vary: accept-encoding');
            $uit = $s['v'] ?: '{"bijgewerkt":0,"palen":[]}';
            if (str_contains((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') && !ini_get('zlib.output_compression')) { header('content-encoding: gzip'); $uit = gzencode($uit); }
            echo $uit; break;
        case $route === 'GET /route':
            $r = lvRoute($_GET['van'] ?? null, $_GET['naar'] ?? null);
            lvRespond(200, $r); break;
        case $route === 'POST /navi': $verkeer = true; lvRespond(200, lvNaviTel('routes', lvBody(), lvNavi(...))); break;
        case $route === 'POST /navi/laders': lvRespond(200, lvNaviLaders(lvBody())); break;
        case $route === 'POST /navi/verkeer': $verkeer = true; lvRespond(200, lvNaviVerkeer(lvBody())); break;
        case $route === 'POST /navi/rond': $verkeer = true; lvRespond(200, lvNaviTel('rond', lvBody(), lvNaviRond(...))); break;
        case $route === 'POST /navi/melding': lvRespond(200, lvMelding(lvBody())); break;
        case $route === 'POST /navi/melding/stem': lvRespond(200, lvMeldingStem(lvBody())); break;
        case $route === 'POST /zoek': lvRespond(200, lvZoek(lvBody())); break;
        case $route === 'POST /navi/langs': @set_time_limit(70); lvRespond(200, lvNaviTel('langs', lvBody(), lvNaviLangs(...))); break;
        case $route === 'POST /parkeren': lvRespond(200, lvNaviTel('parkeren', lvBody(), lvParkeren(...))); break;
        case $route === 'POST /storing': lvRespond(200, lvStoring(lvBody())); break;
        case $route === 'GET /storingen': lvRespond(200, lvStoringen((string)($_GET['ids'] ?? ''))); break;
        case $route === 'GET /health': lvRespond(200, lvHealth()); break;
        case $route === 'POST /setup': lvRespond(200, lvSetup(lvBody())); break;
        case $route === 'POST /ci/notify': lvRespond(200, lvCiNotify(lvBody())); break;
        case $route === 'POST /ci/tick': lvRespond(200, lvCiTick()); break;
        case $route === 'GET /cron' || $route === 'POST /cron':
            $secret = setting('CRON_SECRET');
            if ($secret === '' || !hash_equals($secret, (string)($_GET['key'] ?? ''))) throw new HttpError(403, 'Geen toegang');
            @set_time_limit(120);
            lvRespond(200, lvTick(isset($_GET['force']))); break;

        case $route === 'POST /beheer/login': lvRespond(200, lvLogin(lvBody())); break;
        case str_starts_with($path, '/beheer/'):
            lvRequireAdmin();
            switch ($route) {
                case 'GET /beheer/overview': lvRespond(200, lvOverview((int)($_GET['days'] ?? 30))); $tick = true; break;
                case 'GET /beheer/android': lvRespond(200, lvAndroidAdmin()); break;
                case 'POST /beheer/android': lvRespond(200, lvAndroidSet(lvBody())); break;
                case 'GET /beheer/apple': lvRespond(200, lvAppleAdmin()); break;
                case 'POST /beheer/apple':
                    $b = lvBody();
                    if (array_key_exists('autoPush', $b)) kvSet('apple_push_auto', $b['autoPush'] ? '1' : '0');
                    lvRespond(200, lvAppleAdmin()); break;
                case 'POST /beheer/apple/check': @set_time_limit(90); $r = lvAppleCheck(true); $q = lvDrainQueue(20);
                    lvRespond(200, ['check' => $r, 'queue' => $q] + lvAppleAdmin()); break;
                case 'POST /beheer/apple/send': @set_time_limit(90); lvRespond(200, lvAppleSendNow(lvBody())); break;
                case 'POST /beheer/apple/test': lvRespond(200, lvTestPush((string)(lvBody()['tokenEnd'] ?? ''))); break;
                case 'POST /beheer/sync': @set_time_limit(120); lvRespond(200, lvTick(true)); break;
                case 'GET /beheer/feedback': lvRespond(200, lvFeedbackList()); break;
                case 'POST /beheer/feedback': lvRespond(200, lvFeedbackHandle(lvBody())); break;
                case 'POST /beheer/feedback/sync': @set_time_limit(90); lvSyncFeedback(true); lvRespond(200, lvFeedbackList()); break;
                case 'GET /beheer/feedback/crashlog': lvRespond(200, lvCrashLog((string)($_GET['id'] ?? ''))); break;
                case 'GET /beheer/reviews': lvRespond(200, lvReviewList()); break;
                case 'POST /beheer/reviews/sync': @set_time_limit(90); lvSyncReviews(true); lvRespond(200, lvReviewList()); break;
                case 'POST /beheer/reviews/reply': lvRespond(200, lvReviewReply(lvBody())); break;
                case 'POST /beheer/reviews/delete': lvRespond(200, lvReviewDelete(lvBody())); break;
                case 'GET /beheer/testflight': lvRespond(200, lvTestflight(isset($_GET['force']))); break;
                case 'GET /beheer/palen': lvRespond(200, lvPalenBeheer()); break;
                case 'GET /beheer/storingen': lvRespond(200, lvReisBeheer()); break;
                case 'POST /beheer/storingen/wis': lvRespond(200, lvStoringWis(lvBody())); break;
                case 'GET /beheer/weg': lvRespond(200, lvWegBeheer()); break;
                case 'POST /beheer/weg': lvRespond(200, lvWegZet(lvBody())); break;
                case 'GET /beheer/bronnen': lvRespond(200, lvBronnen()); break;
                case 'POST /beheer/bronnen': lvRespond(200, lvBronnenZet(lvBody())); break;
                case 'GET /beheer/schakelaars': lvRespond(200, lvSchakelaars()); break;
                case 'POST /beheer/schakelaars': lvRespond(200, lvSchakel(lvBody())); break;
                case 'GET /beheer/navigatie': lvRespond(200, lvNaviBeheer((int)($_GET['dagen'] ?? 30))); break;
                case 'POST /beheer/navigatie': lvRespond(200, lvNaviZet(lvBody(), (int)($_GET['dagen'] ?? 30))); break;
                case 'GET /beheer/paal': lvRespond(200, isset($_GET['id']) ? lvPaalAlles((string)$_GET['id']) : lvPaalTreffers((string)($_GET['zoek'] ?? ''))); break;
                case 'GET /beheer/website': lvRespond(200, lvWebsiteStats((int)($_GET['days'] ?? 30))); break;
                case 'POST /beheer/push/register': lvRespond(200, lvAdminRegister(lvBody())); break;
                case 'GET /beheer/push/notices': lvRespond(200, ['notices' => lvAdminNotices(), 'kinds' => LV_ADMIN_KINDS]); break;
                case 'POST /beheer/push/test': lvRespond(200, lvAdminNotify((string)(lvBody()['kind'] ?? 'report'), 'Testmelding Laadvrij-beheer', 'Meldingen werken op dit apparaat.', '', true)); break;
                case 'GET /beheer/report': lvRespond(200, lvReports()); break;
                case 'POST /beheer/report/send': lvRespond(200, lvMaybeWeekReport(true)); break;
                case 'GET /beheer/export':
                    [$name, $csv] = lvExport((string)($_GET['type'] ?? 'daily'), (int)($_GET['days'] ?? 365));
                    http_response_code(200); header('content-type: text/csv; charset=utf-8'); header('cache-control: no-store');
                    header('content-disposition: attachment; filename="' . $name . '"'); echo $csv; break;
                default: throw new HttpError(404, 'Niet gevonden');
            }
            break;
        default: throw new HttpError(404, 'Niet gevonden');
    }
} catch (HttpError $e) {
    lvRespond($e->status, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[laadvrij-beheer] ' . $e->getMessage());
    lvRespond(500, ['error' => str_contains($e->getMessage(), 'SQLSTATE') ? 'Databasefout' : 'Serverfout']);
}
lvMeetHomey((int)http_response_code(), $begin);
if (lvMeetIets()) { lvKlaar(); lvMeetSchrijf(); }   // meten: pas nadat de app zijn antwoord heeft
register_shutdown_function('lvMeetSchrijf');        // en wat er hieronder nog bij komt
if ($forward) {
    lvKlaar();
    lvStatsForward($forward[0], $forward[1]);
}
if ($verkeer) {   // er rijdt iemand: het verkeer alvast verversen voor de volgende vraag
    lvKlaar();
    ignore_user_abort(true); @set_time_limit(90); lvVerkeerVers(); if (!empty($GLOBALS["LV_BORDEN_GEVRAAGD"])) lvBordenVers();
}
if ($gids || ($public && $method === 'GET')) {   // de gids de eerste keer vullen; en bijspringen als de cronjob stilstaat
    $oud = lvNow() - max(kvAt('drukte'), kvAt('drukte_poging')) > 35 * 60;
    if ($gids || $oud || lvNow() - kvAt('palen_tick') > 180) {
        lvKlaar();
        ignore_user_abort(true); @set_time_limit(180);
        $slot = fopen(sys_get_temp_dir() . '/laadvrij-cron-' . md5(__DIR__) . '.lock', 'c');   // zelfde slot als cron.php: nooit dubbel
        if ($slot && flock($slot, LOCK_EX | LOCK_NB)) {
            if (lvNow() - kvAt('palen_tick') > 180) lvPalenTick();
            flock($slot, LOCK_UN);
        }
        if ($gids || $oud) lvDrukteTick();
    }
}
if ($tick && setting('CRON_SECRET') === '') lvMaybeTick();
if ($public) { try { if (lvNow() - kvAt('cron_tick') > LV_WACHT_NA) { lvKlaar(); lvWachtWeb(); } } catch (Throwable $e) { error_log('[laadvrij wacht] ' . $e->getMessage()); } }
