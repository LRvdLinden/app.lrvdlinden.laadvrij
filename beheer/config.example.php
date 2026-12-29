<?php
// Normaal zet de workflow Beheer-config dit bestand op de server (via /beheer/api/setup, zonder FTP).
// Met de hand: kopieer naar  <map boven de webmap van laadvrij.lrvdlinden.app>/laadvrij-beheer-private/config.php
// (dus NIET in de webmap). Lukt dat niet: beheer/api/_private/config.php (die map is via .htaccess afgeschermd). Vul de waarden in vanuit
// LRvdLinden/app.lrvdlinden.secrets (zelfde namen). Dit bestand nooit committen of in een ZIP meesturen.
return [
    // Inlog van het beheer (= BEHEER_APP_USER / BEHEER_APP_PASSWORD uit app.lrvdlinden.secrets; minstens 6 tekens)
    'BEHEER_USER' => '',
    'BEHEER_PASSWORD' => '',

    // APNs (update-meldingen naar iPhone, iPad en Mac). Team-sleutel, werkt voor app.lrvdlinden.laadvrij.
    'APN_KEY_ID' => '',
    'APN_P8_CERT' => '',          // inhoud van de .p8, mag met letterlijke \n
    'TEAM_ID' => 'EU3UY476T6',

    // App Store Connect API (downloads uit Sales & Trends + live versie per platform)
    'KEY_ID_APPSTORE_CONNECT' => '',
    'ISSUER_ID_APPSTORE_CONNECT' => '',
    'APPSTORE_CONNECT_P8' => '',
    'VENDOR_APPSTORE_CONNECT' => '',

    // Optioneel
    'APP_STORE_ID' => '',         // App Store-id van Laadvrij (apps.apple.com/…/id<nummer>); leeg = opzoeken op bundle-id
    'STATS_FORWARD' => '0',       // '1' pas als Laadvrij in apps.php van stats.lrvdlinden.app staat
    'CRON_SECRET' => '',          // leeg = achtergrondwerk loopt vanzelf mee met verzoeken; gevuld = /api/cron?key=… of cron.php
    'APPLE_PUSH_AUTO' => '1',     // '0' = meldingen bij een nieuwe versie alleen klaarzetten (versturen in het beheer)
    'DB_DSN' => '',               // leeg = SQLite in deze map; of bv. 'mysql:host=localhost;dbname=…;charset=utf8mb4'
    'DB_USER' => '',
    'DB_PASS' => '',
];
