# CarPlay

Apple heeft team EU3UY476T6 op 31-12-2026 het recht **CarPlay navigation app** (`com.apple.developer.carplay-maps`) gegeven. Het staat aan sinds
1.0.0 build 9 (build 8 had het al, met verstopte knoppen): `CARPLAY = "navigatie"` in `maak_project.py`. Het komt in plaats van het laadrecht (`carplay-charging`, toegekend op 30-12-2026):
Apple staat geen twee soorten in één app toe. Terugval met het laadrecht: branch `apple-1.0.0-laadrecht` (build 7).

- `App/Kern/CarPlayNavi.swift`: kaart, routes, lijsten en waarschuwingen. `App/Kern/CarPlayAfslag.swift`: de metadata voor de auto.
- `App/Kern/CarPlay.swift` start CarPlayNavi zodra iOS een kaartvenster geeft. De rest van dat bestand is het oude laadscherm en wordt met dit recht niet aangeroepen.

## Nog te doen door Léon, vóór het archiveren

1. developer.apple.com > Certificates, Identifiers & Profiles > Identifiers > `app.lrvdlinden.laadvrij`.
2. Zet CarPlay Navigation App aan en CarPlay EV Charging App **uit**. Klik op Save.
3. Archiveer in Xcode. Klaagt Xcode over het profiel, maak dan bij Profiles een nieuw profiel voor deze App ID.

## Testen

Simulator: I/O > External Displays > CarPlay. Kijk daarna in een echte auto, ook met de iPhone op slot.

## Voorwaarden van Apple (brief van 31-12-2026 en CarPlay Developer Guide, oktober 2026)

- Het CarPlay-venster toont **alleen de kaart**. Geen panelen, knoppen, snelheid, rijstroken, video of andere beelden erin; dat gaat via de sjablonen.
- Afslagen gaan altijd via `CPManeuver`, met soort, kruispunt, rijkant, rijstroken en wegnaam. Er staat steeds minstens één afslag klaar.
- `mapTemplateDidCancelNavigation` stopt de rit meteen, bijvoorbeeld als de navigatie van de auto zelf begint.
- Toegestane sjablonen: kaart, lijst, raster, waarschuwing, keuzevenster, tabbladen, spraak. Niet: informatie en laadpunten (POI). Hooguit 5 diep (nu 3).
- De stem kijkt voor elke zin naar `promptStyle` en zwijgt als iOS dat vraagt.

## Zoeken, inspreken en Siri (build 10)

- `Kern/Spraak.swift` luistert één keer, alleen met `CPVoiceControlTemplate` in beeld (eis van Apple). Toestemming regel je vooraf bij Instellingen > Navigatie > In de auto.
- `CPSearchTemplate` voor typen. Zet de auto het toetsenbord uit, dan opent het vergrootglas de microfoon.
- Standaard navigatie-app (EU, iOS 18.4): recht `com.apple.developer.navigation-app` en `geo-navigation://`, afgehandeld in `Kern/Zoeken.swift` (`GeoLink`). Zelf aan te zetten bij de App ID, geen aanvraag nodig.
- Testen zonder microfoon: start een Debug-build met `-cpspraak "Dam 1 Amsterdam"`.

## Afspraken

- Nooit naar de iPhone verwijzen; alles moet op het autoscherm af te maken zijn.
- Geef `pushTemplate`, `presentTemplate` en `dismissTemplate` altijd een completion mee, anders crasht de app bij een fout.
- CarPlay bestaat niet op de iPad; daarom staat de scène niet in `UIApplicationSceneManifest~ipad`.
- Een melding komt alleen op het autoscherm als de server `"category": "laadpaal"` in `aps` meestuurt.
- "Waarschuw mij" bij een volle paal zit alleen op de iPhone, niet meer op CarPlay.
