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
 * Doorsturen naar stats.lrvdlinden.app (centrale cijfers van alle apps, gebruikt door LRbeheer).
 *
 * - Elk binnenkomend `track`, `ping` en `apple/register` wordt na het antwoord ook naar stats gestuurd (`app=laadvrij`).
 * - Eén keer worden de bestaande gegevens (installaties, kliks, paginaweergaven, Apple-apparaten) overgezet, via de
 *   gedeelde beheer-inlog (BEHEER_USER / BEHEER_PASSWORD) en POST /api/beheer/import.
 * - Zolang dit aan staat verstuurt stats de update-meldingen aan gebruikers en de meldingen aan LRbeheer; dit beheer
 *   doet dat dan niet meer zelf (geen dubbele meldingen).
 *
 * Standaard gaat dit vanzelf aan zodra stats.lrvdlinden.app Laadvrij kent (apps.php geupload); tot die tijd doet dit
 * beheer alles zelf. Forceren kan met 'STATS_FORWARD' => '1' of '0' in config.php.
 */
require_once __DIR__ . '/core.php';

const LV_STATS_API = 'https://stats.lrvdlinden.app/api';
const LV_STATS_TABLES = ['installs' => 'install', 'install_days' => 'day, install', 'track_daily' => 'day, event, platform, page, lang',
    'page_daily' => 'day, page, lang, ref', 'apple_devices' => 'token'];

function lvStatsOn(): bool {
    $s = setting('STATS_FORWARD');
    return $s === '1' || ($s !== '0' && kvGet('stats_kent_app') === '1');
}
/** Elk uur: kent stats.lrvdlinden.app deze app al? Een lege klik geeft 400 (bekend) of 404 (onbekende app). */
function lvStatsProef(): array {
    if (setting('STATS_FORWARD') !== '' || lvNow() - kvAt('stats_kent_app') < 3600) return ['aan' => lvStatsOn()];
    $r = lvHttp('POST', lvStatsApi() . '/track?app=laadvrij', ['content-type: application/json'], '{"app":"laadvrij"}', 8);
    if ($r['status'] === 400 || $r['status'] === 404) kvSet('stats_kent_app', $r['status'] === 400 ? '1' : '0');
    return ['aan' => lvStatsOn(), 'status' => $r['status']];
}
function lvStatsApi(): string { return rtrim(setting('STATS_API') ?: LV_STATS_API, '/'); }

/** Doorsturen van één openbaar verzoek (na het antwoord aan de app; fouten worden alleen gelogd). */
function lvStatsForward(string $path, array $body): void {
    if (!lvStatsOn()) return;
    try {
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Laadvrij'), 0, 200);
        $r = lvHttp('POST', lvStatsApi() . $path . '?app=laadvrij', ['content-type: application/json', 'user-agent: ' . $ua],
            lvJson(['app' => 'laadvrij'] + $body), 6);
        if ($r['status'] >= 400 || $r['error']) kvSet('stats_forward_error', lvJson(['path' => $path, 'status' => $r['status'], 'error' => $r['error'], 'at' => lvNow()]));
    } catch (Throwable $e) {
        error_log('[laadvrij-beheer stats] ' . $e->getMessage());
    }
}

/** Bearer-token van stats (gedeelde beheer-inlog), 25 dagen bewaard. */
function lvStatsToken(): ?string {
    $t = kvJson('stats_token');
    if ($t && ($t['exp'] ?? 0) > lvNow() + 86400) return (string)$t['token'];
    $r = lvHttp('POST', lvStatsApi() . '/beheer/login', ['content-type: application/json'],
        lvJson(['user' => setting('BEHEER_USER'), 'password' => setting('BEHEER_PASSWORD')]), 15);
    $j = json_decode($r['body'], true);
    if ($r['status'] !== 200 || empty($j['token'])) return null;
    kvSet('stats_token', lvJson(['token' => $j['token'], 'exp' => lvNow() + 25 * 86400]));
    return (string)$j['token'];
}

/** Eenmalig de bestaande gegevens overzetten, in stukken van 500 rijen (gaat verder waar hij gebleven was). */
function lvStatsMigrate(bool $force = false): array {
    if (!lvStatsOn()) return ['skipped' => 'uit'];
    if (!$force && kvGet('stats_migrated') !== null) return ['skipped' => 'al gedaan'];
    if (!$force && lvNow() - kvAt('stats_migrate_try') < 15 * 60) return ['skipped' => 'recent'];
    kvSet('stats_migrate_try', (string)lvNow());
    $token = lvStatsToken();
    if (!$token) return ['error' => 'Inloggen bij stats.lrvdlinden.app lukt niet (staat de site online en is Stats-config gedraaid?)'];
    $pos = kvJson('stats_migrate_pos') ?? [];
    $end = microtime(true) + 40;
    $sent = [];
    foreach (LV_STATS_TABLES as $t => $order) {
        $off = (int)($pos[$t] ?? 0);
        while (microtime(true) < $end) {
            $rows = lvAll("SELECT * FROM $t ORDER BY $order LIMIT 500 OFFSET $off");
            if (!$rows) { $pos[$t] = -1; break; }
            $r = lvHttp('POST', lvStatsApi() . '/beheer/import?app=laadvrij', ['content-type: application/json', 'authorization: Bearer ' . $token],
                lvJson(['table' => $t, 'rows' => $rows]), 30);
            if ($r['status'] === 401) { kvDel('stats_token'); return ['error' => 'stats: sessie verlopen, volgende keer opnieuw']; }
            if ($r['status'] !== 200) { kvSet('stats_migrate_pos', lvJson($pos)); return ['error' => "stats import $t: HTTP {$r['status']}"]; }
            $off += count($rows);
            $pos[$t] = $off;
            $sent[$t] = ($sent[$t] ?? 0) + count($rows);
            if (count($rows) < 500) { $pos[$t] = -1; break; }
        }
        if (($pos[$t] ?? 0) !== -1) { kvSet('stats_migrate_pos', lvJson($pos)); return ['partial' => $sent]; }
    }
    kvSet('stats_migrate_pos', lvJson($pos));
    kvSet('stats_migrated', (string)lvNow());
    return ['done' => $sent];
}

function lvStatsStatus(): array {
    return ['on' => lvStatsOn(), 'migrated' => kvAt('stats_migrated') ?: null, 'lastError' => kvJson('stats_forward_error')];
}
