# CarPlay

Apple heeft het recht **CarPlay EV Charging App** (`com.apple.developer.carplay-charging`) op 30-12-2026 toegekend aan team
EU3UY476T6. Het staat sinds 1.0.0 (build 5) aan in `maak_project.py` (`CARPLAY = True`) en `Config/App.entitlements`, alleen voor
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
- Een melding komt alleen op het autoscherm als de server `"category": "laadpaal"` in `aps` meestuurt.
