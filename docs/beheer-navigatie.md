# Beheer uitbreiden: bronnen, schakelaars, navigatie en paal opzoeken

Akkoord van Léon op 30-12-2026, alles behalve "Bericht in de app". Dit is de afspraak tussen server, web-beheer en LRbeheer.
Alle routes staan onder `https://laadvrij.lrvdlinden.app/beheer/api`, met Bearer-token van `POST /beheer/login {user, password}` (gedeelde beheer-inlog).
Tijden zijn seconden sinds 1970, dagen `JJJJ-MM-DD` in Nederlandse tijd. Ontbrekende velden mogen een app nooit laten crashen.

## 1. Bronnen en waarschuwingen
`GET /beheer/bronnen` →
```json
{"at": 0, "bronnen": [{"id": "ndw-palen", "naam": "NDW laadpalen", "status": "goed|traag|fout|onbekend", "ms": 420, "gezien": 0, "goedAt": 0, "foutAt": 0, "fout": "HTTP 503", "vandaag": {"goed": 1440, "fout": 2}}],
 "grenzen": [{"id": "routes", "naam": "Routes vandaag", "nu": 310, "max": 4000}, {"id": "langs", "naam": "Zoeken in het buitenland", "nu": 4, "max": 300}],
 "waarschuwen": true}
```
- Bronnen: `cron` (controle van de palen), `ndw-palen`, `ndw-verkeer`, `autobahn`, `routes`, `overpass`, `parkeren`, `tarieven`, `apns`, en `homey` als dat uit de bestaande verzoeken te herkennen is.
- We meten mee met echte verzoeken. Geen extra proefverzoeken aan vrijwilligersservers; `onbekend` als een bron vandaag niet gebruikt is.
- `fout` pas na 3 fouten op rij, `traag` boven een grens per bron. Foutteksten zonder plek, route, toestel of internetadres.
- `POST /beheer/bronnen {"waarschuwen": bool}` zet de pushmelding naar LRbeheer aan of uit (standaard aan).
- Push via `lvAdminNotify` bij: controle van palen staat langer dan 10 minuten stil, een bron staat 10 minuten op fout, routes op 80% en op 100%. Eén keer per storing, één bericht als het weer werkt, hooguit 6 per dag samen.
  De controle kan zijn eigen stilstand niet melden: dat doet de tik van GitHub (`/ci/tick`, elk kwartier).

## 2. Schakelaars
`GET /beheer/schakelaars` → `{"schakelaars": [{"id": "flits", "naam": "Flitspalen en trajectcontroles", "aan": true, "uitleg": "…", "at": 0}]}`; `POST /beheer/schakelaars {"id": "flits", "aan": false}` → hetzelfde antwoord.
- `flits`, `melden` (de bestaande schakelaar van `/beheer/weg`, zelfde waarde), `parkeren`, `langs`, `omrijden`, `verkeer`.
- Werken met build 7 zonder app-update: de server geeft dan lege lijsten in de bestaande vorm. Kan een schakelaar niet zonder app-update, dan komt hij er niet in.

## 3. Navigatie
`GET /beheer/navigatie?dagen=30` →
```json
{"dagen": [{"dag": "2026-12-30", "routes": 0, "auto": 0, "fiets": 0, "lopen": 0, "herberekend": 0, "fouten": 0, "ms": 0, "meldingen": 0, "stemmen": 0, "parkeren": 0, "langs": 0, "rond": 0}],
 "fouten": [{"soort": "geen route", "vandaag": 0, "week": 0}],
 "meldingen": [{"mid": "", "soort": "file", "lat": 0, "lon": 0, "at": 0, "bij": 1, "af": 0, "actief": true, "melder": "a1b2c3", "geblokkeerd": false}],
 "melders": [{"melder": "a1b2c3", "aantal": 7, "nee": 5, "gewist": 2, "geblokkeerd": false}],
 "geblokkeerd": [{"id": "", "sinds": 0, "tot": 0}]}
```
- Alleen dagtotalen. Nooit plek, route, bestemming, toestel of internetadres bewaren. Wat niet betrouwbaar te tellen is, laten we weg.
- `melder` is een code per toestel per dag (willekeurig geheim van de server + dag), alleen bij meldingen van de laatste 24 uur. Verdwijnt met de melding.
- `POST /beheer/navigatie {"wis": mid}`, `{"wisMelder": code}`, `{"blokkeer": code}`, `{"deblokkeer": id}` → zelfde antwoord. Blokkade: 30 dagen, alleen melden en stemmen; het toestel krijgt gewoon een nette `ok`,
  maar er wordt niets opgeslagen. De rest van de app blijft werken.
- De privacypagina vertelt dit eerlijk (code per dag in plaats van per melding, blokkade van 30 dagen).

## 4. Paal opzoeken
`GET /beheer/paal?zoek=` (straat en plaats, paalnummer, EVSE-id of paal-id) → `{"treffers": [{"id", "naam", "adres", "aanbieder", "lat", "lon"}]}` (hooguit 20).
`GET /beheer/paal?id=` → `{"id", "naam", "adres", "aanbieder", "lat", "lon", "vrij", "totaal", "gewijzigd", "opgehaald", "aansluitingen": [{"stekker", "kw", "vrij", "totaal", "prijs", "start", "perMinuut"}], "volgers", "wachters", "storingen": [{"soort", "at"}], "drukte": [24 getallen 0-100 of null], "actief": true}`.
- Alleen aantallen volgers, nooit wie.

## Waar het komt
- Web-beheer (`website/beheer/`): menu *Bronnen*, *Navigatie* (kaart, grafieken, melders) en *Paal opzoeken*; schakelaars bij *Bronnen*. Op het dashboard een regel als iets op rood staat. Nederlands en Engels, zoals de rest.
- LRbeheer: dezelfde vier, in de omgeving Laadvrij naast de statistieken.
