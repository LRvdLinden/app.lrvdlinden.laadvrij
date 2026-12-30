# App Store build 7: wat verandert er

Er is nog niets gewijzigd in `AppStore/`. Zeg per nummer JA of NEE. Alleen wat JA krijgt, gaat over.

**Over de beelden.** "Echte opname" komt uit de simulator. "Reconstructie" is een echte opname van build 5 of 6 waar de nieuwe knoppen en panelen van build 7 op zijn nagetekend vanuit de code.
Reconstructies zijn om het ontwerp te beoordelen. Ze gaan pas naar Apple als er een echte opname voor in de plaats staat.

**Over de menubalk.** Op iPhone en iPad staan in de code nog dezelfde vijf tabs als op de beelden van nu: Mijn paal, Kaart, Reis, Meldingen, Instellingen. Zelfde namen, iconen en volgorde.
Wat wel veranderd is: op de kaart kwam er rechts een zesde knop bij (navigeren), bovenaan Mijn paal staat "Groep maken", en tijdens het navigeren is de menubalk weg.

## Beelden om te bekijken

- iPhone 6,3: [1 tot 5](vergelijk-iphone-6.3-1.png), [6 tot 10](vergelijk-iphone-6.3-2.png)
- iPhone 6,1: [1 tot 5](vergelijk-iphone-6.1-1.png), [6 tot 10](vergelijk-iphone-6.1-2.png)
- iPad 13: [1 tot 5](vergelijk-ipad-13-1.png), [6 tot 10](vergelijk-ipad-13-2.png)
- [Marketingbeelden](vergelijk-marketing.png)

## A. Schermafbeeldingen iPhone (6,3 en 6,1) en iPad 13

Eén JA geldt voor alle drie de maten, tenzij je iets anders zegt.

| Nr | Oud | Nieuw | Reden | Nu | JA / NEE |
| --- | --- | --- | --- | --- | --- |
| A1 | `01_vrij` | `01_vrij` | "Groep maken" staat nu bovenaan | echte opname | |
| A2 | geen | `02_navigatie` | navigatie met rijstroken ontbrak | reconstructie | |
| A3 | `04_prijzen` | `03_prijzen` | nieuwe knop op de kaart, en een plek naar voren | reconstructie | |
| A4 | `02_blad` | `04_blad` | nieuwe knop op de kaart, en twee plekken naar achteren | reconstructie | |
| A5 | geen | `05_routes` | drie routes kiezen | reconstructie | |
| A6 | geen | `06_laadstops` | laadstops onderweg | reconstructie | |
| A7 | geen | `07_verkeer` | omrijden bij file | reconstructie | |
| A8 | geen | `08_aankomst` | aankomst met de finishvlag | reconstructie | |
| A9 | `05_drukte` (iPhone) | `09_drukte` | beeld blijft gelijk, alleen het nummer | ongewijzigd | |
| A10 | `03_reisplan` (iPad) | `09_reisplan` | knoppen Apple Kaarten en Google Maps zijn nu één knop Navigeren | reconstructie | |
| A11 | `10_bezet` | `10_bezet` | "Groep maken" erbij. **Op iPhone 6,1 staat nu een licht scherm onder de kop "Ook fijn in het donker"**, dat was fout | reconstructie | |

## B. Beelden die uit de winkel gaan

Apple staat er tien per toestel toe. Voor de vier nieuwe navigatiebeelden vallen deze af. Bij NEE blijft het beeld en kies je welk nieuw beeld er niet in komt.

| Nr | Bestand | Klopt het nog? | Reden om te laten vallen | JA / NEE |
| --- | --- | --- | --- | --- |
| B1 | `03_reis` (iPhone) | ja | `06_laadstops` vertelt hetzelfde | |
| B2 | `06_passen` (iPhone en iPad) | iPhone ja, iPad mist "Groep maken" | minder belangrijk dan navigatie | |
| B3 | `07_kaart` (iPhone en iPad) | nee, nieuwe knop ontbreekt | `03_prijzen` toont dezelfde kaart | |
| B4 | `08_auto` (iPhone en iPad) | iPhone ja, op iPad ontbreekt de nieuwe knop op de achtergrond | hoort bij laadstops | |
| B5 | `09_meldingen` (iPhone en iPad) | ja | `04_blad` toont het seintje al | |
| B6 | `05_drukte` (iPad) | mist "Groep maken" | bijna gelijk aan `01_vrij` op iPad | |

## C. Apple Watch: behouden

| Bestand | Oordeel |
| --- | --- |
| `01_vrij`, `02_bezet`, `03_lijst` | BEHOUDEN. Naast de opnames van 30-12 gelegd: alleen de klok verschilt |

## D. Marketingbeelden

| Nr | Bestand | Wijziging | Nu | JA / NEE |
| --- | --- | --- | --- | --- |
| D1 | `header_5244x2950`, `header_3840x1646` | rechter telefoon toont de navigatie, linker het nieuwe Mijn paal. Tekst blijft | reconstructie | |
| D2 | `search_5244x2950`, `search_3840x2560`, `search_1920x1280` | zelfde wissel. Regel "Zie status, prijs en drukte van openbare laadpalen" wordt "En daarna navigeer je er in de app naartoe" | reconstructie | |

## E. Teksten

Oud naast nieuw staat per nummer in [appstore-voorstel-build7.md](../appstore-voorstel-build7.md). De hele nieuwe bestanden staan in [metadata/](metadata/).

| Nr | Bestand | Oud | Nieuw | JA / NEE |
| --- | --- | --- | --- | --- |
| E1 | `nl-NL/subtitle.txt` | Weet wanneer je paal vrij is | Zie of je laadpaal vrij is (26 van 30) | |
| E2 | `nl-NL/promotional_text.txt` | 161 tekens | 152 van 170 | |
| E3 | `nl-NL/release_notes.txt` | 350 tekens | 555 | |
| E4 | `nl-NL/description.txt` | 3805 tekens | 3997 van 4000 | |
| E5 | `nl-NL/keywords.txt` | met kwh, bezet, ccs | met flitser, file (94 van 100) | |
| E6 | `en-US/subtitle.txt` | Know when your charger is free | ongewijzigd | niet nodig |
| E7 | `en-US/promotional_text.txt` | 131 tekens | 147 van 170 | |
| E8 | `en-US/release_notes.txt` | 360 tekens | 591 | |
| E9 | `en-US/description.txt` | 3835 tekens | 3999 van 4000 | |
| E10 | `en-US/keywords.txt` | met charge, point, plug | met navigation, traffic, speed, camera (96 van 100) | |
| E11 | `review_information/notes.txt` en `notes-nl.txt` | zonder flitspalen en meldingen | 3970 van 4000 | |
| E12 | `app-info.md`, App Privacy | geen locatie | Precise Location en Other User Content erbij | |
| E13 | `app-info.md`, overige regels | versie 3, drie bronnen | versie 7, alle bronnen | |
| E14 | `privacy/privacy-policy-nl.txt` en `-en.txt` | zonder navigatie | met navigeren, Meerijden, melden, Thuis en Werk | |

`name.txt` is al goedgekeurd en blijft zo. De overige bestanden (adressen, categorie, copyright, contact) blijven ongewijzigd. De `README.md` van het pakket krijgt alleen het nieuwe buildnummer.

## Opnames wisselen

Schermen die nodig zijn voor `-scherm` in de workflow *Schermen*:

- iPhone 6,3 en iPhone 6,1: `vrij navirijstrook prijzen blad navikeuze naviladen navifile naviklaar bezet`
- iPad 13: `vrij navirijstrook prijzen blad navikeuze naviladen navifile naviklaar reisplan bezet`
- Watch: geen
- Naar keuze, dan komt er een extra beeld in `reserve/`: `navibestemming navimelden navimee navistops`

Daarna in één stap:

```
git fetch origin schermen && rm -rf /tmp/schermen7 && mkdir /tmp/schermen7 && git archive origin/schermen | tar x -C /tmp/schermen7
python3 docs/appstore-build7/beelden.py /tmp/schermen7
python3 docs/appstore-build7/controle.py
```

Een opname wint altijd van een reconstructie. Zijn er meer runs, geef dan meer mappen mee, de nieuwste eerst. `herkomst.json` zegt per beeld of het een opname of een reconstructie is.

De voorbeeldgegevens in `DemoRit.swift` geven nu nog geen winkelklaar beeld. Voor de opname nodig:

1. `navikeuze`: route 3 is een kopie van route 2, dus twee keer 63 km met "Kortste" en "Zonder snelweg" bij een route over de A28. Het voorstel gebruikt een echte derde route via de N344: 45 km, 1 u 5 min, zonder snelweg.
2. `navikeuze` op iPhone: de derde route valt onder de rand. Laat het paneel 68 punten naar beneden schuiven.
3. `naviladen` op iPhone: de laadstop valt onder de rand. Laat het paneel onderaan beginnen.
4. `navirijstrook` en andere ritten: de statusbalk zegt 09:41, maar de aankomsttijd volgt de echte klok. Reken in de demo vanaf 09:41.
5. `navifile`: de knop telt af vanaf 600. In het echt is dat 20 seconden.
6. `naviklaar`: het doel is een gewoon adres. Met de paal Kamp als doel zie je ook de vrije plekken.
7. De stem staat in de demo uit. In het echt staat hij standaard aan.
