# Beheer uitbreiden: bronnen, schakelaars, navigatie en paal opzoeken

Akkoord van Léon op 30-12-2026, alles behalve "Bericht in de app". Dit is de afspraak tussen server, web-beheer en LRbeheer.
Alle routes staan onder `https://laadvrij.lrvdlinden.app/beheer/api`, met Bearer-token van `POST /beheer/login {user, password}` (gedeelde beheer-inlog).
Echte antwoorden (uit de voorbeelddata) staan in `docs/voorbeelden/beheer-{bronnen,schakelaars,navigatie,paal,paalzoek}.json`.
Tijden zijn seconden sinds 1970 (0 = nooit), dagen `JJJJ-MM-DD` in Nederlandse tijd. Ontbrekende velden mogen een app nooit laten crashen.

## 1. Bronnen en waarschuwingen
`GET /beheer/bronnen` →
```json
{"at": 0, "bronnen": [{"id": "ndw-palen", "naam": "NDW laadpalen", "status": "goed|traag|fout|onbekend", "ms": 420, "gezien": 0, "goedAt": 0, "foutAt": 0, "fout": "HTTP 503", "vandaag": {"goed": 1440, "fout": 2}}],
 "grenzen": [{"id": "routes", "naam": "Routes vandaag", "nu": 310, "max": 4000}, {"id": "langs", "naam": "Zoeken in het buitenland", "nu": 4, "max": 300}, {"id": "planner", "naam": "Routeplanner Android", "nu": 9, "max": 3000}],
 "waarschuwen": true}
```
- Bronnen: `cron` (controle van de palen), `ndw-palen`, `ndw-verkeer`, `autobahn`, `routes`, `overpass`, `parkeren`, `tarieven`, `apns` en `homey`.
  **Erbij gekomen: `planner`**, de routeserver van de Android-planner (OSRM). Dat is een andere server dan `routes` (Valhalla): samen zou een storing van de een
  door de ander worden weggepoetst. `homey` herkennen we aan de User-Agent `Laadvrij-Homey/`; een fout betekent daar een fout van onze eigen server.
- Toon de lijst zoals hij komt, met `naam`: er kunnen bronnen bij komen. `ms` is een lopend gemiddelde. `fout` en `foutAt` blijven staan als het weer werkt.
- We meten mee met echte verzoeken. Geen extra proefverzoeken aan vrijwilligersservers; `onbekend` als een bron vandaag niet gebruikt is (`tarieven`: 30 uur, die halen we één keer per dag op).
  `cron` is `traag` na 3 minuten zonder controle en `fout` na 10.
- `fout` pas na 3 fouten op rij, `traag` boven een grens per bron. Foutteksten zonder plek, route, toestel of internetadres.
- `POST /beheer/bronnen {"waarschuwen": bool}` zet de pushmelding naar LRbeheer aan of uit (standaard aan).
- Push via `lvAdminNotify` bij: controle van palen staat langer dan 10 minuten stil, een bron staat 10 minuten op fout, routes op 80% en op 100%. Eén keer per storing, één bericht als het weer werkt, hooguit 6 per dag samen.
  Vallen er meer tegelijk uit, dan is dat één melding. Er blijft ruimte over voor het bericht dat het weer werkt.
- **Belangrijk voor LRbeheer**: stats.lrvdlinden.app weet niets van deze storingen, dus de pushmelding komt van laadvrij.lrvdlinden.app zelf. LRbeheer moet zijn APNs-token
  daarom ook hier aanmelden: `POST /beheer/push/register {token, topic: "app.lrvdlinden.lrbeheer", env, name?, kinds?}` (bestaande route, zelfde vorm als bij stats). Alle andere
  meldingen blijven alleen via stats komen, dus er komt niets dubbel. Soort is `error`, `lrenv` is `laadvrij`, link is `https://laadvrij.lrvdlinden.app/beheer/#bronnen`.
  Proef: `POST /beheer/push/test`.
  De controle kan zijn eigen stilstand niet melden: dat doet de tik van GitHub (`/ci/tick`, elk kwartier).

## 2. Schakelaars
`GET /beheer/schakelaars` → `{"schakelaars": [{"id": "flits", "naam": "Flitspalen en trajectcontroles", "aan": true, "uitleg": "…", "at": 0}]}`; `POST /beheer/schakelaars {"id": "flits", "aan": false}` → hetzelfde antwoord.
- `flits`, `melden` (de bestaande schakelaar van `/beheer/weg`, zelfde waarde), `verkeer`, `parkeren`, `langs`. `at` = laatst gewijzigd, 0 = nog nooit.
- **`omrijden` zit er niet in.** De app vergelijkt zelf de routes en vraagt dat met precies hetzelfde verzoek als een gewone nieuwe route. De server kan die twee niet
  uit elkaar houden, en geen route teruggeven zou ook het herberekenen kapotmaken. Dit kan pas met een app-update.
- `flits` uit verbergt ook de snelheidscontroles die gebruikers melden, en die kun je dan niet melden (503, net als bij `melden` uit).
- `verkeer` uit: NDW en Autobahn weg, `verkeerIn` leeg. Meldingen van gebruikers blijven zichtbaar, die hebben hun eigen schakelaar. De iPhone vraagt de reistijd dan bij Apple op.
- `langs` werkt alleen op Android: de iPhone zoekt via Apple.
- Werken met build 7 zonder app-update: de server geeft dan lege lijsten in de bestaande vorm. Kan een schakelaar niet zonder app-update, dan komt hij er niet in.

## 3. Navigatie
`GET /beheer/navigatie?dagen=30` →
```json
{"dagen": [{"dag": "2026-12-30", "routes": 0, "auto": 0, "fiets": 0, "lopen": 0, "fouten": 0, "ms": 0, "meldingen": 0, "stemmen": 0, "parkeren": 0, "langs": 0, "rond": 0}],
 "fouten": [{"soort": "geen route", "vandaag": 0, "week": 0}],
 "meldingen": [{"mid": "", "soort": "file", "lat": 0, "lon": 0, "at": 0, "bij": 1, "af": 0, "actief": true, "melder": "a1b2c3", "geblokkeerd": false}],
 "melders": [{"melder": "a1b2c3", "aantal": 7, "nee": 5, "gewist": 2, "geblokkeerd": false}],
 "geblokkeerd": [{"id": "", "sinds": 0, "tot": 0}]}
```
- `routevrij`: `[{"dag", "routes"}]`, zelfde dagen: alleen de routes van de app Routevrij (`v: 3`), voor routevrij.lrvdlinden.app/beheer. Zit ook in `dagen`.
- `dagen`: 1 tot 365, oudste eerst, elke dag staat erin. `routes` = vragen met een antwoord (`auto` + `fiets` + `lopen`), `ms` = hoe lang de app gemiddeld op een route wachtte,
  `fouten` = vragen die misgingen, ook zoeken langs de route. **`herberekend` is vervallen**: dat verzoek ziet er hetzelfde uit als een eerste route.
- `melders`: van de laatste 24 uur, de opvallendste eerst. `nee` = zo vaak zeiden anderen dat het niet klopt, `gewist` = weggestemd of gewist door het beheer.
- `geblokkeerd[].melder` is de code zolang we die nog weten, daarna leeg. `meldingen[].melder` is leeg bij meldingen van voor deze versie.
- Alleen dagtotalen. Nooit plek, route, bestemming, toestel of internetadres bewaren. Wat niet betrouwbaar te tellen is, laten we weg.
- `melder` is een code per toestel per dag (willekeurig geheim van de server + dag), alleen bij meldingen van de laatste 24 uur, 8 tekens lang.
  Wist het beheer een melding, dan blijft alleen de code zonder plek staan tot de 24 uur om zijn; anders is niet te zien wie het vaak doet.
- `POST /beheer/navigatie {"wis": mid}`, `{"wisMelder": code}`, `{"blokkeer": code}`, `{"deblokkeer": id}` → zelfde antwoord (`?dagen=` mag mee). Een code die niet meer bestaat geeft 404.
  Een blokkade begint met de dagcode. Meldt of stemt dat toestel daarna weer, dan maakt de server er een blijvende gehashte code van, alleen in de blokkadelijst. Zo geldt hij ook morgen,
  zonder dat andere toestellen een blijvende code krijgen. Blokkade: 30 dagen, alleen melden en stemmen; het toestel krijgt gewoon een nette `ok`,
  maar er wordt niets opgeslagen. De rest van de app blijft werken.
- De privacypagina vertelt dit eerlijk (code per dag in plaats van per melding, blokkade van 30 dagen).

## 4. Paal opzoeken
`GET /beheer/paal?zoek=` (straat en plaats, paalnummer, EVSE-id of paal-id) → `{"treffers": [{"id", "naam", "adres", "aanbieder", "lat", "lon"}], "melding"?}` (hooguit 20).
De plaatsnaam komt bij de eerste meting na het online zetten in de gids (binnen een half uur); tot dan zegt `melding` dat alleen de straat werkt.
`GET /beheer/paal?id=` → `{"id", "naam", "adres", "aanbieder", "lat", "lon", "vrij", "totaal", "gewijzigd", "opgehaald", "aansluitingen": [{"stekker", "kw", "vrij", "totaal", "prijs", "start", "perMinuut"}], "volgers", "wachters", "storingen": [{"soort", "at"}], "drukte": [24 getallen 0-100 of null], "actief": true}`.
- Alleen aantallen volgers, nooit wie. `drukte` is de verwachte drukte van vandaag, per uur. `defect` = aantal punten dat de aanbieder als defect meldt.
- `stekker` is leesbare tekst (`Type 2`, `CCS`, `CHAdeMO`, `Anders`), `soort` bij storingen een van `laadt_niet`, `scherm`, `kabel`, `pas`, `geblokkeerd`, `werkt`.
- Geeft NDW geen antwoord, dan ontbreken `vrij`, `totaal`, `gewijzigd` en `actief`, is `aansluitingen` leeg en staat er een `melding`. `actief: false` = NDW kent de paal niet meer.

## Waar het komt
- Web-beheer (`website/beheer/`): menu *Bronnen*, *Navigatie* (kaart, grafieken, melders) en *Paal opzoeken*; schakelaars bij *Bronnen*. Op het dashboard een regel als iets op rood staat. Nederlands en Engels, zoals de rest.
- LRbeheer: dezelfde vier, in de omgeving Laadvrij naast de statistieken.
