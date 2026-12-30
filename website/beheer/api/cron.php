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
// cPanel-cron, ELKE MINUUT (* * * * *):  php /home/<account>/<map van laadvrij.lrvdlinden.app>/beheer/api/cron.php
// Elke minuut: laadpalen en pushmeldingen. Elk half uur: drukte meten. Het zwaardere werk (App Store, reviews, tarieven) loopt hooguit elke 15 minuten mee.
// Alleen vanaf de commandoregel; via het web is dit bestand geblokkeerd (.htaccess) en gebruik je /api/cron?key=CRON_SECRET.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/_lib/beheer.php';
$slot = fopen(sys_get_temp_dir() . '/laadvrij-cron-' . md5(__DIR__) . '.lock', 'c');
if (!$slot || !flock($slot, LOCK_EX | LOCK_NB)) exit; // vorige minuut is nog bezig
$force = in_array('--force', $argv, true);
$t = microtime(true);
$uit = ['palen' => lvPalenTick()]; kvSet('cron_tick', '1'); lvMeet('cron', true, (microtime(true) - $t) * 1000);
lvReisOpruimen(); lvWegOpruimen();
try { $uit['wacht'] = lvBronWacht(); } catch (Throwable $e) { error_log('[laadvrij wacht] ' . $e->getMessage()); }
if ($force || lvNow() - kvAt('tick') >= 15 * 60) $uit['tick'] = lvTick($force);
lvMeetSchrijf();
flock($slot, LOCK_UN); fclose($slot);   // vanaf hier mag de volgende minuut gewoon beginnen
$uit['drukte'] = lvDrukteTick();         // elk half uur, met een eigen slot
echo lvJson($uit), "
";
