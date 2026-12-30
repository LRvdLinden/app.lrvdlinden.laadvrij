# laadvrij.lrvdlinden.app/beheer

Beheer van Laadvrij, zelfde opzet als **beheer.weekdot.com** (`LRvdLinden/weekdot`, map `beheer/`): PHP op de eigen
hosting, SQLite in een privémap buiten de webmap, geheimen in een `config.php` die de workflow **Beheer-config** via OIDC
op de server zet (geen FTP, nooit in de repo of een ZIP). Inlog = de gedeelde beheer-inlog (`BEHEER_APP_USER` /
`BEHEER_APP_PASSWORD` uit `LRvdLinden/app.lrvdlinden.secrets`).

Wat het beheer doet: de **laadpalen** van iPhone en iPad elke minuut nakijken en een melding sturen als er een plek
vrijkomt of de laatste plek bezet raakt (ook de Live Activity), de NDW-tarieven bijhouden, update-meldingen (iPhone en
iPad via APNs, Android via de versie die de app zelf ophaalt), apparaten en aflevering, de huidige Android-versie, en zodra Laadvrij in App Store Connect
staat ook downloads, live versies, TestFlight-feedback, reviews en het weekoverzicht (code van Weekdot, overgeslagen
zolang er geen App Store-id is). Weekdot-eigen onderdelen (Homey-wekker, WeekBeheer-app) zijn weggelaten.

## Mappen
- `website/beheer/` — dashboard (`index.html`, `app.js`, `style.css`) + API in `website/beheer/api/` (`.htaccess` stuurt
  `/beheer/api/…` naar `api/index.php`). Gaat mee in de website-ZIP (map `web/`).
- `beheer/config.example.php` — alle instellingen. Echte waarden alleen in `<map boven de webmap>/laadvrij-beheer-private/config.php`.
- `beheer/tests/` — `php beheer/tests/run.php` (geen netwerk). Lokaal bekijken met voorbeelddata:
  `LAADVRIJ_BEHEER_PRIVATE=/tmp/btb php beheer/tests/seed.php` en
  `LAADVRIJ_BEHEER_PRIVATE=/tmp/btb php -S localhost:8099 -t website beheer/tests/router.php` → http://localhost:8099/beheer/ (demo / demo1234).

## API (onder https://laadvrij.lrvdlinden.app/beheer/api)
Openbaar: `POST /apple/register {token, platform: ios|ipados, env: production|sandbox, version, build, locale, enabled?}`,
`GET /android/latest` (versionName, versionCode, url, notes{nl,en}; 404 zolang er geen versie is), `POST /ping`, `POST /track`,
`GET /health`, `POST /setup`, `POST /palen/sync`, `POST /palen/weg`, `GET /palen?lat&lon` (demo op de site), `GET /tarieven?ids=`, `GET /drukte?id=`, `GET /paal?code=`, `GET /snelladers`, `GET /route?van=&naar=`, `POST /storing`, `GET /storingen?ids=`, `POST /navi`, `/navi/verkeer`, `/navi/laders`, `/navi/rond`, `/navi/melding`, `/navi/melding/stem`, `/navi/langs`, `POST /parkeren` en `POST /ci/tick` (alleen GitHub OIDC van deze repo, main).

Beheer (Bearer-token van `POST /beheer/login {user,password}`): zoals Weekdot (`overview`, `android`, `apple`, `apple/check`,
`apple/test`, `feedback`, `reviews`, `testflight`, `report`, `export`, `push/register` voor LRbeheer). Extra:
`POST /beheer/apple/send {platform: ios|macos, version?, build?}` — met `version` handmatig (ook zonder App Store Connect);
alleen apparaten met een oudere build/versie krijgen de melding.

## Meldingen bij een nieuwe versie
- **iPhone/iPad**: de app registreert zijn APNs-token na toestemming. Automatisch: elke 15 min kijkt het beheer in
  App Store Connect of er een nieuwe live versie is (eerste keer = nulpunt). Handmatig: *Update-meldingen* → versie (+ build)
  invullen → *Versturen naar …*. De tekst is Nederlands en staat in het beheer.
- **Android**: geen Firebase/FCM (APK buiten Google Play, zoals Weekdot). Zet in *Android* de nieuwe versionName/versionCode
  en URL (`https://laadvrij.lrvdlinden.app/download/….apk`), of zet `download/android.json` naast de APK. De app vraagt
  elke ~6 uur `GET /beheer/api/android/latest` op en toont zelf de melding met downloadlink.

## Online zetten (alleen na akkoord van Léon)
1. Website-ZIP met map `web/` (inhoud van `website/`, inclusief `beheer/`) uploaden; PHP 8.1+ met pdo_sqlite, openssl, curl.
2. In `LRvdLinden/app.lrvdlinden.secrets`: Actions → *Laadvrij beheer* → Run (zet de secrets in deze repo en start
   *Beheer-config*, dat alleen `config.php` buiten de webmap zet). Daarna `GET /beheer/api/health`.
3. Optioneel: repo-variabele `APP_STORE_ID` zodra de app in App Store Connect staat; anders zoekt het beheer hem op bundle-id.
4. **Verplicht voor de laadpaalmeldingen**: maak in cPanel een cronjob die elke minuut draait:
   `* * * * * /usr/local/bin/php ~/public_html/laadvrij.lrvdlinden.app/beheer/api/cron.php >/dev/null 2>&1`
   (pas het pad aan als je hosting een andere map gebruikt). Zonder deze cronjob komt er geen melding als een paal vrijkomt.
   In het dashboard onder *Laadpalen* staat wanneer er voor het laatst is gekeken.
   Dezelfde cronjob meet elk half uur de drukte (zie hieronder).
5. *Beheer-tick* (elke 15 min, OIDC) loopt vanzelf zodra dit op main staat en doet alleen App Store Connect en de rest.

## Navigatie (`_lib/navi.php`)

- `POST /navi` {van, naar, koers, via}: routes met stappen, rijstroken, afslagen en maximumsnelheid, plus het verkeer erlangs.
  `POST /navi/verkeer` {lijn, wegen, landen}: alleen het verkeer opnieuw. `POST /navi/laders` {lijn, stekker, kw}: snelladers langs de route.
- Routes komen van Valhalla op OpenStreetMap, wereldwijd. Standaard `valhalla1.openstreetmap.de` van FOSSGIS. Dat is een server van
  vrijwilligers: hooguit 4000 aanvragen per dag. Bij veel gebruikers een eigen of betaalde server zetten met `VALHALLA_URL` en
  `VALHALLA_KEY` in de config.
- Verkeer: NDW (files, situaties, matrixborden) en de Autobahn-API. Wordt opgehaald als iemand rijdt, hooguit elke 90 seconden.
- `_lib/laders_eu.json.gz` (snelladers in 20 landen) komt uit `python3 tools/laders_eu.py <werkmap>`. Draai het een paar keer per jaar.
- Van en naar worden niet bewaard.

## Langs de weg (`_lib/weg.php`, vanaf 1.0.0 build 7)
Alleen als de app `"v": 2` meestuurt; zonder v2 blijft het antwoord zoals het was. De afspraak staat in `docs/navigatie-build7.md`,
echte antwoorden in `docs/voorbeelden/`.
- **Routes**: vermijden is een harde uitsluiting; lukt dat niet, dan zo min mogelijk, en `tol`, `veer` en `snelweg` zeggen wat er echt in zit.
  Zijn er minder dan drie echt verschillende routes, dan volgt één extra verzoek dat halverwege ergens anders langs moet. Nooit meer dan één extra per vraag.
- **Bruggen**: `planningsfeed_brugopeningen` van NDW, samen met het andere verkeer opgehaald. Open, of gepland binnen een kwartier.
- **Meldingen van gebruikers**: tabellen `wegmeldingen` en `wegstemmen`. Ze tellen niet mee in vertraging of routekeuze. Per dag 30 meldingen en
  200 stemmen per internetadres, één melding per 20 seconden per toestel, hooguit drie stemmen per internetadres per melding.
  Uitzetten kan in het beheer bij *Bronnen*, wissen en blokkeren bij *Navigatie* (`GET` en `POST /beheer/weg` bestaat ook nog).
- **Parkeren**: vaste lijst, met vrije plekken van RDW/NPR (hooguit 8 garages per vraag, 2 minuten bewaard per garage).
- **Langs de route**: in Nederland uit een eigen lijst. Daarbuiten via Overpass (`overpass.private.coffee`, anders `overpass-api.de`), hooguit 300 keer
  per dag; dat duurt soms tien tot twintig seconden. Er gaat dan een grove lijn van de route naar die server, geen toestel of internetadres.
- **Vaste gegevens** (`*_nl.*.gz`) maak je met `python3 tools/langs_de_weg.py <lege werkmap>`, een paar keer per jaar. Dat duurt minuten, want Overpass is traag.
  Trajectcontroles komen uit OpenStreetMap. Op 30-12-2026 staan alle 11 hoofdwegen van het OM erin (de A7 alleen naar het zuiden) en 10 van de 20 N-wegen.
  Nog niet in OpenStreetMap: N230, N260, N270, N275, N277, N351, N564, N639, N706 en N787.

Wat er bewaard wordt:
| Functie | Wat | Hoelang |
|---|---|---|
| Melding | soort, plek, rijrichting, tijd, aantal ja en nee, code per melding | 23 uur, dan gewist |
| Melder | code per toestel per dag, bij welke melding, en of die gewist is; zonder plek | 23 uur, dan gewist |
| Blokkade | eerst de code van die dag, na de volgende melding een blijvende gehashte code | 30 dagen |
| Stem | code per toestel en melding, ja of nee, tijd | tegelijk met de melding |
| Rem op misbruik | teller per dagelijkse hash van het internetadres | tot middernacht |
| Wachttijd van 20 seconden | dagelijkse hash van het toestel | ongeveer een minuut |
| `/navi`, `/navi/verkeer`, `/navi/rond`, `/navi/langs` | niets van plek of route, wel het aantal vragen per dag | teller een dag |
| `/parkeren` | bezetting per garage, zonder wie of waar | 10 minuten |

Gewist wordt er in de cronjob van elke minuut, in de tik van elk kwartier en bij elke melding of stem. Zonder die drie blijft een rij staan tot de
volgende vraag, maar oudere rijen leest de server nooit.

## Bronnen, schakelaars, navigatie en paal opzoeken (`_lib/bronnen.php`, `_lib/navibeheer.php`)
De afspraak met LRbeheer staat in `docs/beheer-navigatie.md`.
- **Meten**: `lvMeet()` en `lvTel()` onthouden iets in het geheugen, `lvMeetSchrijf()` schrijft het weg na het antwoord aan de app. Een nieuwe bron: zet hem in `LV_BRONNEN`
  en roep `lvMeetHttp()` aan na het verzoek. Fouttekst altijd van onszelf (`lvMeetFout`), nooit die van curl: daar kan een adres in staan.
- **Waarschuwen**: `lvBronWacht()` loopt in de cronjob van elke minuut en in de tik van GitHub. Dat laatste is de enige die ziet dat de cronjob zelf stilstaat.
  De pushmelding komt van deze server, ook als stats.lrvdlinden.app de andere meldingen doet. LRbeheer moet zijn toestel daarvoor hier aanmelden.
- **Schakelaars**: `lvAan('flits')` en zo. Alleen onderdelen die met de apps van nu werken: de server geeft dan een lege lijst in dezelfde vorm.
- **Dagtotalen** (`bron_dag`, `navi_dag`) blijven 400 dagen staan.
- **Kaart** (`website/beheer/kaart.js`): eigen SVG van de landsgrens, zonder kaartdienst.
- Tests: `beheer/tests/bewaking.php`, loopt mee met `run.php` en werkt ook op MariaDB (zie de kop van het bestand).

## Paalnummers, snelladers, routes en storingen (`_lib/reis.php`)
- De meting van elk half uur leest ook de **gids**: alle EVSE-nummers en paalnummers (één keer per dag), de snelladers vanaf
  50 kW en de punten die de aanbieder als defect meldt. Opslag: `gids.sqlite` in de privémap, ongeveer 25 MB.
- `GET /paal?code=` zoekt een gescande QR-code of een getypt nummer op. `GET /snelladers` is de lijst voor de routeplanner.
- `GET /route` vraagt autoroutes op bij routing.openstreetmap.de (FOSSGIS, vrijwilligers): hooguit 1 per seconde, 3000 per dag,
  een dag in de cache, punten afgerond op 100 m. Alleen de Android-app gebruikt dit; iPhone en iPad rekenen met Apple Kaarten.
  Bronvermelding met link naar openstreetmap.org/fixthemap is verplicht.
- `POST /storing`: vaste keuzes, één melding per toestel per paal, 20 per dag per IP. 72 uur zichtbaar, na 30 dagen gewist.
  Wissen kan in het beheer bij Laadpalen. Het installatienummer wordt niet bewaard.
- Alle tabellen worden vanzelf aangemaakt.

## Verwachte drukte
De cronjob leest elk half uur `charging_point_locations_ocpi.json.gz` van opendata.ndw.nu (landelijk, elke minuut ververst,
17 MB) en telt per paal het percentage bezette plekken op bij dag + uur (Nederlandse tijd). `GET /drukte?id=<paal>` geeft
`{sinds, dagen, uren[7][24]}`, maandag eerst, 0-100 of null. Vrij = AVAILABLE; bezet = CHARGING, OCCUPIED, BLOCKED, RESERVED;
defect, onbekend, verwijderd en een 'bezet' dat al 72 uur niet wijzigde tellen niet mee. Minder dan 2 metingen voor een uur:
gemiddelde van de werkdagen of het weekend, anders null. Na 50 metingen per uur wordt gehalveerd, zodat recente weken zwaarder wegen.
- Opslag: `drukte.sqlite` in de privémap, los van de rest. Eigen slot, dus de meldingen wachten er nooit op.
- Gemeten op 29 december 2026: 72.732 palen, ongeveer 6 seconden, 18 MB geheugen. Het bestand is 4 MB na de eerste dag en groeit
  naar ongeveer 42 MB als alle 168 uren gevuld zijn.
- In het dashboard onder *Laadpalen* staat sinds wanneer er wordt gemeten, de laatste meting en eventuele fouten.
