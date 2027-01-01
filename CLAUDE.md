# Laadvrij: werkafspraken

- `ios/` iPhone, iPad, Apple Watch en widgets (Apple Kaarten/MapKit). `android/` Android-app (PDOK-kaart). `website/` = laadvrij.lrvdlinden.app
  met het beheer in `website/beheer/` (uitleg in `beheer/README.md`).
- `homey/` Homey Pro-app (13 talen, zie `homey/README.md`); de Apple-kaart daarvan staat in `website/homey/kaart/`. Nooit publiceren zonder akkoord.
- Apps, site en beheer alleen in het Nederlands (Homey-app: 13 talen). Bundle-id en Android-pakket: `app.lrvdlinden.laadvrij`; nooit wijzigen.
- Databron: DOT-NL van NDW (open data, geen sleutel). Die geeft per paal alleen aantallen vrij/totaal, niet welke kant vrij is.
- De pagina's van de site komen uit `tools/bouw_site.py`, de deelafbeeldingen uit `tools/og.py`. HTML niet met de hand wijzigen.
- Wijzigt de API in `website/beheer/api/_lib/palen.php`? Dan ook `ios/App/Kern/Staat.swift` en `android/.../Net.kt` nalopen.
- Controle: `php beheer/tests/run.php`, `node --check website/assets/site.js`, in `android/`: `./gradlew testDebugUnitTest`.
- Geen geheimen in de repo of in een ZIP. Online zetten doet Léon zelf; geen GitHub Pages. Commits in het Nederlands.
- Elke uitgave: Android `versionCode` (`android/version.properties`) en iOS-build (`ios/maak_project.py`) omhoog.
- Navigatie: server `navi.php`, iOS `Kern/Navi.swift`+`Rit.swift`, Android `Navi.kt`+`Rit.kt` (zelfde regels, houd ze gelijk). Android Auto: `AutoDienst.kt`.
  CarPlay: eigen navigatie met het navigatierecht (nooit samen met het laadrecht), zie `ios/CARPLAY.md`. Voorbeeldritten: workflows *Schermen* en *Schermen Android*.
- Navigatie op de Watch: iPhone `Kern/Horloge.swift` stuurt, `Gedeeld/RitBericht.swift` heeft het bericht en de trilregels, `Watch/WatchRit.swift` + `RitSchermen.swift` tonen.
  Nooit coördinaten in het ritbericht. Geen Int voor tijden of nummers (oudere Watches: 32 bits).
- Versies (Léon, 30-12-2026): alles is 1.0.0 build 7, op Apple én Android (versionCode 7).
  Sinds 1-1-2027: Apple build 11 en Android versionCode 8, met tekstborden en hectometerpalen (build 10 was CarPlay-navigatie, zoeken en inspreken). Afspraken voor deze uitgave: `docs/navigatie-build7.md`.
  Terugvaltakken voor Apple: `apple-1.0.0-navigatie` (build 6) en `apple-1.0.0` (build 5, zonder navigatie).
- Tekstborden (NDW, alleen NL): server `_lib/bord.php` leest het plaatje van het bord met de tekens uit `bord_tekens.json` en geeft ze als `borden` in `/navi`, `/navi/verkeer` en `/navi/rond`, alleen als de app `"borden": true` stuurt.
  Voorlezen alleen bij `letop` en alleen als elk teken gelezen is. iOS `Borden.swift`+`BordKaart.swift`, Android `Borden.kt`+`BordKaart.kt`.
- Hectometerpalen: `tools/palen_nl.py` maakt uit het Nationaal Wegenbestand (Rijkswaterstaat, CC0) in één keer het bestand voor de server, `ios/App/palen.bin` en `android/.../res/raw/palen.gz`, voor Laadvrij én Routevrij.
  De app zoekt er zelf in (`Palen.swift`, `Palen.kt`), zonder server. `RitBericht` naar de Watch heeft alleen de naam van de paal en de gemeente, geen coördinaten.
- Gedeeld met Routevrij en daar vertaald: gebruik in `Palen`, `Borden` en `BordKaart` altijd `tr("…")`, ook al is Laadvrij alleen Nederlands.
