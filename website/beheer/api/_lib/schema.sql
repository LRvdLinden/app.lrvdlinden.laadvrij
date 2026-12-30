-- © 2026 PixelForges. Alle rechten voorbehouden.
-- Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
-- worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande
-- schriftelijke toestemming.
-- Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl
--
-- © 2026 PixelForges. All rights reserved.
-- This code (in whole or in part) is the property of PixelForges and may not be
-- copied, reused, modified or distributed without prior written permission.
-- Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
-- Laadvrij-beheer. Werkt op SQLite (standaard) en MySQL/MariaDB; {AUTO} wordt per database ingevuld.
-- Geen persoonsgegevens: geen IP-adressen, alleen tellers, een willekeurige installatie-id (Android) en APNs-tokens.
CREATE TABLE IF NOT EXISTS kv (k VARCHAR(100) NOT NULL PRIMARY KEY, v TEXT, at BIGINT NOT NULL DEFAULT 0);

-- Klikken op de website (download_click …), per dag opgeteld.
CREATE TABLE IF NOT EXISTS track_daily (day CHAR(10) NOT NULL, event VARCHAR(32) NOT NULL, platform VARCHAR(16) NOT NULL,
  page VARCHAR(120) NOT NULL, lang VARCHAR(8) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY (day, event, platform, page, lang));

-- Android: actieve installaties (ping max 1x per dag per installatie).
CREATE TABLE IF NOT EXISTS installs (install CHAR(36) NOT NULL PRIMARY KEY, platform VARCHAR(16) NOT NULL, version_name VARCHAR(32),
  version_code INT, os VARCHAR(40), locale VARCHAR(16), first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL);
CREATE TABLE IF NOT EXISTS install_days (day CHAR(10) NOT NULL, install CHAR(36) NOT NULL, platform VARCHAR(16) NOT NULL,
  version_name VARCHAR(32), version_code INT, PRIMARY KEY (day, install));

-- Apple: apparaten die een melding willen bij een nieuwe App Store-versie.
CREATE TABLE IF NOT EXISTS apple_devices (token VARCHAR(200) NOT NULL PRIMARY KEY, platform VARCHAR(16) NOT NULL, env VARCHAR(12) NOT NULL,
  version VARCHAR(32), build INT, locale VARCHAR(16), first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL,
  enabled INT NOT NULL DEFAULT 1, fails INT NOT NULL DEFAULT 0);

-- App Store Connect Sales & Trends (dagrapport), per dag/apparaat/soort/versie/land.
CREATE TABLE IF NOT EXISTS asc_sales (day CHAR(10) NOT NULL, device VARCHAR(20) NOT NULL, kind VARCHAR(12) NOT NULL,
  version VARCHAR(32) NOT NULL, country CHAR(2) NOT NULL, units INT NOT NULL DEFAULT 0, PRIMARY KEY (day, device, kind, version, country));

-- Pushmeldingen bij een nieuwe versie: één run per platform/versie, wachtrij en log met het antwoord van Apple.
CREATE TABLE IF NOT EXISTS push_runs (id {AUTO}, at BIGINT NOT NULL, platform VARCHAR(8) NOT NULL, version VARCHAR(32) NOT NULL,
  build INT, kind VARCHAR(12) NOT NULL, recipients INT NOT NULL DEFAULT 0, ok INT NOT NULL DEFAULT 0, failed INT NOT NULL DEFAULT 0, note TEXT);
CREATE TABLE IF NOT EXISTS push_queue (run_id BIGINT NOT NULL, token VARCHAR(200) NOT NULL, PRIMARY KEY (run_id, token));
CREATE TABLE IF NOT EXISTS push_log (id {AUTO}, run_id BIGINT NOT NULL, at BIGINT NOT NULL, platform VARCHAR(16), token_end VARCHAR(12),
  env VARCHAR(12), status INT, reason VARCHAR(80), ok INT NOT NULL DEFAULT 0);

-- (1.1) TestFlight-feedback (screenshots en crashes) uit App Store Connect, met afhandelstatus.
CREATE TABLE IF NOT EXISTS feedback (id VARCHAR(80) NOT NULL PRIMARY KEY, kind VARCHAR(12) NOT NULL, created BIGINT NOT NULL,
  comment TEXT, email VARCHAR(160), device VARCHAR(60), os VARCHAR(40), platform VARCHAR(16), app_version VARCHAR(32), build VARCHAR(16),
  shots TEXT, handled INT NOT NULL DEFAULT 0, handled_at BIGINT, first_seen BIGINT NOT NULL);

-- (1.1) App Store-reviews met (eigen) antwoord.
CREATE TABLE IF NOT EXISTS reviews (id VARCHAR(80) NOT NULL PRIMARY KEY, created BIGINT NOT NULL, rating INT NOT NULL, title TEXT, body TEXT,
  nickname VARCHAR(120), territory VARCHAR(8), response_id VARCHAR(80), response_body TEXT, response_state VARCHAR(24), response_at BIGINT,
  first_seen BIGINT NOT NULL);

-- (1.1) Paginaweergaven op laadvrij.lrvdlinden.app (zonder cookies of IP): per dag, pagina, taal en verwijzende site (alleen de host).
CREATE TABLE IF NOT EXISTS page_daily (day CHAR(10) NOT NULL, page VARCHAR(120) NOT NULL, lang VARCHAR(8) NOT NULL, ref VARCHAR(80) NOT NULL,
  n INT NOT NULL DEFAULT 0, PRIMARY KEY (day, page, lang, ref));

-- (1.1) Meldingen voor de beheerder (LRbeheer / WeekBeheer): apparaten met per soort aan/uit, en een log.
CREATE TABLE IF NOT EXISTS admin_devices (token VARCHAR(200) NOT NULL PRIMARY KEY, topic VARCHAR(80) NOT NULL, env VARCHAR(12) NOT NULL,
  kinds TEXT, name VARCHAR(80), last_seen BIGINT NOT NULL, enabled INT NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS admin_notices (id {AUTO}, at BIGINT NOT NULL, kind VARCHAR(16) NOT NULL, title TEXT, body TEXT, url VARCHAR(200),
  sent INT NOT NULL DEFAULT 0, failed INT NOT NULL DEFAULT 0);



-- Laadpalen: apparaten met hun voorkeuren, wat ze volgen, de laatste status per paal en de NDW-tarieven.
CREATE TABLE IF NOT EXISTS volg_apparaten (token VARCHAR(200) NOT NULL PRIMARY KEY, env VARCHAR(12) NOT NULL, vrij INT NOT NULL DEFAULT 1,
  vol INT NOT NULL DEFAULT 0, tip INT NOT NULL DEFAULT 1, dagen CHAR(7) NOT NULL DEFAULT '1111111', van INT NOT NULL DEFAULT 0,
  tot INT NOT NULL DEFAULT 1440, gezien BIGINT NOT NULL);
CREATE TABLE IF NOT EXISTS volg (token VARCHAR(200) NOT NULL, paal VARCHAR(120) NOT NULL, soort VARCHAR(10) NOT NULL, lat DOUBLE PRECISION NOT NULL,
  lon DOUBLE PRECISION NOT NULL, naam VARCHAR(80) NOT NULL, begonnen BIGINT NOT NULL DEFAULT 0, klaar INT NOT NULL DEFAULT 0,
  live_token VARCHAR(400), PRIMARY KEY (token, paal, soort));
CREATE TABLE IF NOT EXISTS paal_status (paal VARCHAR(120) NOT NULL PRIMARY KEY, vrij INT NOT NULL, totaal INT NOT NULL, gezien BIGINT NOT NULL);
CREATE TABLE IF NOT EXISTS paal_meldingen (day CHAR(10) NOT NULL, soort VARCHAR(10) NOT NULL, ok INT NOT NULL DEFAULT 0, fout INT NOT NULL DEFAULT 0,
  PRIMARY KEY (day, soort));
CREATE TABLE IF NOT EXISTS tarieven (id VARCHAR(120) NOT NULL PRIMARY KEY, data TEXT NOT NULL, gezien BIGINT NOT NULL);

-- Gemelde storingen: hooguit één melding per toestel per paal, na 30 dagen gewist. 'melder' is een niet-herleidbare code.
CREATE TABLE IF NOT EXISTS storingen (paal VARCHAR(120) NOT NULL, melder VARCHAR(32) NOT NULL, soort VARCHAR(16) NOT NULL, naam VARCHAR(80) NOT NULL,
  lat DOUBLE PRECISION NOT NULL, lon DOUBLE PRECISION NOT NULL, at BIGINT NOT NULL, PRIMARY KEY (paal, melder));

-- (1.0.0 build 7) Meldingen van gebruikers onderweg. Geen toestel of internetadres: 'melder' en 'wie' zijn codes per melding. Binnen 24 uur gewist.
CREATE TABLE IF NOT EXISTS wegmeldingen (mid VARCHAR(16) NOT NULL PRIMARY KEY, soort VARCHAR(16) NOT NULL, lat DOUBLE PRECISION NOT NULL, lon DOUBLE PRECISION NOT NULL,
  koers INT, at BIGINT NOT NULL, laatst BIGINT NOT NULL, tot BIGINT NOT NULL, bij INT NOT NULL DEFAULT 1, af INT NOT NULL DEFAULT 0, melder VARCHAR(32) NOT NULL, weg INT NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS wegstemmen (mid VARCHAR(16) NOT NULL, wie VARCHAR(32) NOT NULL, ja INT NOT NULL, at BIGINT NOT NULL, PRIMARY KEY (mid, wie));

-- (beheer) Bronnen: hoe het met elke bron gaat en hoe vaak hij vandaag werkte. Alleen aantallen, tijden en een korte fouttekst.
CREATE TABLE IF NOT EXISTS bron_status (bron VARCHAR(20) NOT NULL PRIMARY KEY, reeks INT NOT NULL DEFAULT 0, ms INT NOT NULL DEFAULT 0, gezien BIGINT NOT NULL DEFAULT 0,
  goed_at BIGINT NOT NULL DEFAULT 0, fout_at BIGINT NOT NULL DEFAULT 0, fout_sinds BIGINT NOT NULL DEFAULT 0, fout VARCHAR(120) NOT NULL DEFAULT '');
CREATE TABLE IF NOT EXISTS bron_dag (dag CHAR(10) NOT NULL, bron VARCHAR(20) NOT NULL, goed INT NOT NULL DEFAULT 0, fout INT NOT NULL DEFAULT 0, PRIMARY KEY (dag, bron));

-- (beheer) Navigatie: dagtotalen per soort. Nooit een plek, route, bestemming, toestel of internetadres.
CREATE TABLE IF NOT EXISTS navi_dag (dag CHAR(10) NOT NULL, soort VARCHAR(40) NOT NULL, n BIGINT NOT NULL DEFAULT 0, PRIMARY KEY (dag, soort));

-- (beheer) Wie meldde wat: een code per toestel per dag, zonder plek, binnen 24 uur gewist. 'nee' en 'gewist' vullen we als het beheer een melding wist.
CREATE TABLE IF NOT EXISTS wegmelders (mid VARCHAR(16) NOT NULL PRIMARY KEY, code VARCHAR(12) NOT NULL, dag CHAR(10) NOT NULL, at BIGINT NOT NULL, nee INT NOT NULL DEFAULT 0, gewist INT NOT NULL DEFAULT 0);

-- (beheer) Geblokkeerde melders, 30 dagen. 'code' is de code van de dag; 'vast' komt er pas bij als dat toestel weer iets meldt.
CREATE TABLE IF NOT EXISTS wegblok (id VARCHAR(16) NOT NULL PRIMARY KEY, code VARCHAR(12) NOT NULL DEFAULT '', dag CHAR(10) NOT NULL, vast VARCHAR(64) NOT NULL DEFAULT '',
  sinds BIGINT NOT NULL, tot BIGINT NOT NULL);
