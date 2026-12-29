# CarPlay aanzetten

De code voor CarPlay zit in de app (`App/Kern/CarPlay.swift`), maar iOS start hem pas als Apple het recht heeft gegeven.

1. Vraag het aan op https://developer.apple.com/contact/carplay met het account van team EU3UY476T6. Kies **EV Charging** en
   bundle-id `app.lrvdlinden.laadvrij`. Omschrijving: zie `CarPlay-aanvraag.txt`.
2. Keurt Apple het goed, zet dan op developer.apple.com bij Identifiers > app.lrvdlinden.laadvrij het recht CarPlay EV Charging aan.
3. Zet in `maak_project.py` `CARPLAY = True` en draai `python3 maak_project.py`. Zonder script: voeg in `Config/App.entitlements`
   de sleutel `com.apple.developer.carplay-charging` toe met waarde `YES`.
4. Hoog de build op en archiveer.

Zet het recht niet eerder aan: dan weigert Xcode de app te ondertekenen.
