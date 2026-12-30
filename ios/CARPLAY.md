# CarPlay

Apple heeft het recht **CarPlay EV Charging App** (`com.apple.developer.carplay-charging`) op 30-12-2026 toegekend aan team
EU3UY476T6. Het staat sinds 1.0.0 (build 5) aan in `maak_project.py` (`CARPLAY = "laden"`) en `Config/App.entitlements`, alleen voor
de iPhone-app, niet voor de widget of de Watch. De code zit in `App/Kern/CarPlay.swift`.

## Nog te doen door Léon, vóór het archiveren

1. Ga op developer.apple.com naar Certificates, Identifiers & Profiles > Identifiers > `app.lrvdlinden.laadvrij`.
2. Zet het recht CarPlay EV Charging App aan (tabblad Capability Requests of Additional Capabilities) en bewaar.
3. Open het project in Xcode en archiveer. Klaagt Xcode over het profiel: Settings > Accounts > Download Manual Profiles, of maak
   bij Profiles een nieuw profiel voor deze App ID.

Zonder stap 2 weigert Xcode de app te ondertekenen.

## Testen

Simulator: I/O > External Displays > CarPlay. Kijk daarna in een echte auto, ook met de iPhone op slot.

## Afspraken

- Nooit naar de iPhone verwijzen; alles moet op het autoscherm af te maken zijn. "Waarschuw mij" staat er alleen als meldingen al mogen.
- Op de kaart alleen laadpalen, hooguit 12. Hooguit 5 sjablonen diep (nu 2).
- Geef `pushTemplate`, `presentTemplate` en `dismissTemplate` altijd een completion mee, anders crasht de app bij een fout.
- CarPlay bestaat niet op de iPad; daarom staat de scène niet in `UIApplicationSceneManifest~ipad`.
- Met het laadrecht mag alleen: informatie, laadpunten op de kaart, zoeken, tabbladen, lijst, raster, spraak, keuzevenster en waarschuwing
  (Apple, EV charging, nagekeken op 30-12-2026). Toon op de kaart niets anders dan laadpalen. "Naar huis", melden, flitspalen en meerijden horen hier dus niet.
- Een melding komt alleen op het autoscherm als de server `"category": "laadpaal"` in `aps` meestuurt.

## Eigen navigatie op CarPlay

De code staat klaar in `App/Kern/CarPlayNavi.swift`: kaart, rijstroken en afslagen, drie routes met hun kenmerk, thuis, werk, favorieten en recente
bestemmingen, tussenstops langs de route, melden, "Is dit er nog?", waarschuwingen (file, brug, flitspaal, trajectcontrole met je gemiddelde), pauzeren,
meerijden en je parkeerplek onthouden. Maar Apple laat een app met alleen
het laadrecht geen eigen kaart tekenen. Tot die tijd opent "Navigeer" op CarPlay de route in Apple Kaarten. Op de iPhone zelf werkt
de eigen navigatie wel.

Aanvragen op https://developer.apple.com/contact/carplay/, soort app: **Navigation**. Tekst om te plakken:

> Laadvrij (app.lrvdlinden.laadvrij) is a turn-by-turn navigation app for drivers of electric cars. It provides its own routes with
> spoken instructions, lane guidance, exits, speed limits, live traffic, automatic rerouting and charging stops based on the battery
> level and the car model. The app currently has the EV charging entitlement (com.apple.developer.carplay-charging). Because CarPlay
> entitlements may not be combined, we would like to replace it with the navigation entitlement (com.apple.developer.carplay-maps), so
> the same navigation can run on the CarPlay screen. Until then we keep using the EV charging entitlement.

Zegt Apple ja: zet in `maak_project.py` `CARPLAY = "navigatie"`, draai het script, zet het recht aan bij de App ID en verhoog de build.
Let op: Apple staat laden en navigatie niet samen in één app toe (CarPlay Developer Guide, oktober 2026). Het navigatierecht komt dus in
plaats van het laadrecht. De losse laadlijst van Apple vervalt dan; vaste en vrije palen staan in onze eigen kaart achter een knop.
