# Laadvrij 1.0.0 build 7: afspraak voor server, iPhone, Android en site

Opdracht van Léon (30-12-2026): alles uit ronde 1 en 2 van het overzicht, plus meldingen van gebruikers, Siri, Bedieningspaneel, Live Activity,
finishvlag en keuze van je eigen icoon. Versie 1.0.0, build 7, op Apple én Android (Android versionName 1.0.0, versionCode 7).
Teksten in gewoon Nederlands, je-vorm, zonder gedachtestreepjes en zonder uitroeptekens. Alles werkt licht en donker, met grote tekst en schermlezer.
Bestaande apps in het veld blijven werken: nieuwe velden en soorten komen alleen als de app `"v": 2` meestuurt.

## 1. API (basis `/beheer/api`, JSON, fouten als `{"error": "..."}`)

`POST /navi`
```
{"v":2,"van":[lat,lon],"naar":[lat,lon],"koers":0-359?,
 "via":[[lat,lon] | {"p":[lat,lon],"soort":"laad"|"stop","naam":"..."}],   hooguit 10, in deze volgorde (oude vorm = laadstop)
 "vermijd":["snelweg","tol","veer"], "modus":"auto"|"fiets"|"lopen", "rustig":bool (hooguit 90 km/u), "flits":bool, "install":"uuid"}
→ {"routes":[ROUTE x 1-3], "verkeerIn":["NL"]}
```
ROUTE = wat er al was (`m,s,lijn,stappen,limiet,wegen,landen,via,verkeer,vertraging`) plus bij v2:
- `kenmerk`: "" | "zonder snelweg" | "kortste" | "rustig"; `tol`, `veer`, `snelweg`: bool (zit het er echt in; vermijden lukt niet altijd, dan zegt de app dat)
- `lichten`: [meters op de route] van kruispunten met verkeerslichten (alleen NL)
- `flits`: [{id, soort:"flitspaal"|"roodlicht"|"traject"|"flitser", op, lengte?, limiet?, n?, at?}] alleen als `flits` true is en alleen in NL
- stappen met soort `stop` (tussenstop van de gebruiker, `kop` = "Tussenstop", `sub` = naam) naast `laadstop`
- `verkeer[]`: naast file, ongeval, pech, obstakel, werk, dicht, kruis, snelheid ook `brug` (brug open of gaat zo open), `zicht` (slecht zicht), `glad`.
  Extra velden: `n` = aantal gebruikers dat dit meldde of bevestigde, `gebruiker`: true als het alleen van gebruikers komt, `mid` = id om op te stemmen, `at`.
  Een melding van gebruikers bij een officiële melding van dezelfde soort binnen 600 m wordt samengevoegd (n erbij, niet dubbel).

`POST /navi/verkeer` {"v":2, lijn, wegen, landen, flits, install} → {verkeer, vertraging, verkeerIn, flits, lichten?}

`POST /navi/rond` {"lat","lon","koers"?,"straal": tot 15000,"flits":bool,"install"} → {"inNl":bool,"verkeerIn":["NL"] (leeg als NDW even niets geeft),"verkeer":[{... lat, lon, koers?}],"flits":[{id,soort,lat,lon,koers?,limiet?,lijn?,lengte?,n?,at?,mid?}]}
  Voor rijden zonder route. Buiten Nederland: flits leeg, inNl false.

`POST /navi/melding` {"soort":"flitser"|"file"|"ongeval"|"pech"|"obstakel"|"zicht"|"glad","lat","lon","koers"?,"install"} → {"ok":true,"mid":"..."}  (alleen in NL; flitser is een snelheidscontrole, nooit een alcoholcontrole)
`POST /navi/melding/stem` {"mid","ja":bool,"install"} → {"ok":true}
  Eén melding of stem per toestel per incident. Verloopt vanzelf: flitser 90 min, file 30, ongeval 60, pech 45, obstakel/zicht/glad 60; elke bevestiging verlengt. Weg bij af >= bij + 2, of als de melder zelf nee zegt.
  429 bij te veel meldingen (30 per dag per internetadres, 1 per 20 s per toestel).

`POST /parkeren` {"lat","lon","straal":1500} (POST, zodat je plek niet in het logboek van de host komt) → {"garages":[{id,naam,lat,lon,m,plekken?,vrij?,open?,at?}]} (vrij alleen als live bekend)
`POST /navi/langs` {"lijn","soort":"koffie"|"toilet"|"supermarkt"|"eten"|"snellader"} → {"plekken":[{naam,lat,lon,op,m}]} hooguit 20, op volgorde van de route. iPhone gebruikt hiervoor MKLocalSearch; Android dit adres.

## 2. Wat de gebruiker krijgt (iPhone en Android gelijk, zelfde woorden)

**Instellingen > Navigatie** (eigen pagina):
- Jouw icoon: Pijl, Auto, Stip, Bliksem (eigen, getekende iconen van bovenaf in de huisstijl; geen automerk of bestaand figuur). Voorbeeld in beeld.
- Routes: Snelwegen vermijden, Tol vermijden, Veerponten vermijden, Rustige route (hooguit 90 km/u), Zelf omrijden bij file (bestond al)
- Kaart: Rijrichting boven / Noorden boven; 3D aan/uit
- Stem: aan/uit, volume (Zacht, Normaal, Hard), Alleen waarschuwingen
- Waarschuwingen: Files, Ongevallen en pech, Wegwerk, Open bruggen, Verkeerslichten tonen, Snelheid te hoog (toon bij meer dan 5 km/u erboven, standaard uit)
- Flitspalen en trajectcontroles (standaard UIT). Eerste keer aan: uitleg "Werkt alleen in Nederland. In Duitsland, Frankrijk en Zwitserland zijn flitswaarschuwingen verboden. In Zwitserland mag een app die dit kan niet eens op je telefoon staan. Verwijder Laadvrij voordat je Zwitserland in rijdt." met knoppen "Aanzetten" en "Laat uit".
- Meldingen van anderen tonen (aan), Vraag mij om te bevestigen (aan)
- Thuis en Werk invullen met losse velden: straat, huisnummer, plaats en land; daarna controle op de kaart (Léon, 30-12-2026)
- Thuis en Werk instellen, Opgeslagen routes beheren

**Bestemming kiezen** (navigeren-scherm): zoeken, Thuis, Werk, favorieten, recente bestemmingen, opgeslagen routes. Modus Auto / Fiets / Lopen.

**Route kiezen**: tot drie routes met tijd, afstand, kenmerk, file, tol of veerpont ("Bevat tol", ook als je die vermijdt: "Zonder tol lukt niet helemaal").
- Tussenstops: toevoegen, verwijderen, slepen (tot 9). Laadstops komen er daarnaast bij, op de juiste plek.
- Vertrekken: Nu / Vertrek om / Aankomst om. Toont "Vertrek om 8:10 om er om 9:00 te zijn" als schatting, met een herinnering (lokale melding) 10 minuten van tevoren.
- Route opslaan met een naam.

**Tijdens het rijden**:
- Herberekenen bij afwijken (bestaat). Pauzeren: stem en volgen stoppen, balk "Gepauzeerd" met Hervatten en Stop. Rit bewaard: na afsluiten van de app binnen 6 uur vragen "Verder met je rit naar X?".
- Tussenstops wijzigen kan ook onderweg (menuknop). Volgende stop overslaan.
- Melden: grote knop met zes tot zeven duidelijke soorten, één tik, zonder tekst invoeren. Bevestiging "Dank je, gemeld".
- Rijd je langs een melding van gebruikers, dan na afloop 8 seconden "Is dit er nog?" met Ja en Nee.
- Flitspaal: 600 m van tevoren melding + stem met de maximumsnelheid. Trajectcontrole: balk met je gemiddelde snelheid en de limiet, over het hele traject, kleurt als het gemiddelde te hoog is.
- Verkeerslichten als klein icoon op de kaart bij de eerstvolgende twee; de stem zegt "bij de verkeerslichten" als een afslag binnen 40 m van een licht ligt.
- Langs de route zoeken: Koffie, Toilet, Supermarkt, Eten, Snellader; kiezen = tussenstop.
- Bestemming: duidelijke FINISHVLAG (geblokt, inkt en wit met limoen stok) op de kaart bij de bestemming, en bij aankomst een feestelijk maar rustig aankomstscherm met de vlag, reistijd, afstand en gemiddelde snelheid. Tussenstop krijgt een nummer, laadstop de bliksem.
- Bij aankomst: "Onthoud waar ik sta" (parkeerplek, ook automatisch aanbieden), daarna "Loop naar je bestemming" als die verder dan 80 m is, en "Loop terug naar je auto". Parkeergarages in de buurt van de bestemming met vrije plekken.

**Rijden zonder route** ("Meerijden"): kaart volgt je, snelheid, waarschuwingen voor verkeer, bruggen, meldingen en (indien aan) flitsers; melden kan. Vraagt /navi/rond elke 60 s of na 4 km.

**Autoscherm**: Android Auto krijgt melden (knop "Melden" met lijst), flits- en verkeerswaarschuwing, tussenstop zoeken, pauzeren niet nodig. CarPlay-navigatie (code staat klaar, wacht op Apple) krijgt hetzelfde; de laadlijst van nu blijft werken.

**Systeem**: Apple: Live Activity en Dynamic Island tijdens de rit (volgende afslag, afstand, aankomsttijd), Bedieningspaneelknoppen (iOS 18+: Naar huis, Vrije laadpaal zoeken, Meld verkeer, Meerijden), Siri/Opdrachten (Navigeer naar huis, Navigeer naar werk, Navigeer naar [adres], Zoek een vrije laadpaal en rijd erheen, Stop navigatie, Hoe laat ben ik er, Meld een file/ongeval/stilstaande auto, Loop terug naar mijn auto).
Android-varianten: live ritmelding (Android 16: ProgressStyle, anders een gewone doorlopende melding met afslagpijl), tegels in snelle instellingen (Naar huis, Meerijden), snelkoppelingen onder het app-icoon, `geo:`/`google.navigation:`-links openen en deeplinks `laadvrij://naar/huis|werk`, `laadvrij://meerijden`, `laadvrij://melden` zodat Google Assistent-routines ze kunnen openen.

**Alleen met een contract (niet bouwen, wel netjes voorbereid)**: slimme verkeerslichten (UDAP) en naderende ambulances (NDW). De apps kennen `verkeer`-soort `hulpdienst` al (icoon + "Er nadert een ambulance. Maak rustig ruimte"), zodat het later zonder app-update werkt. Nergens beloven dat dit er al is.

## 3. Regels
- iPhone en Android rekenen gelijk; verschillen kort in de code uitleggen. Bestaande namen en stijl volgen (compact, Nederlandse namen).
- Geen flitsgegevens buiten Nederland, nooit "alcoholcontrole". Onderweg geen vrije tekst laten typen.
- Privacy: we bewaren van een melding alleen soort, plek, richting, tijd en een niet-herleidbare code; binnen 24 uur gewist. Ritten, thuis, werk en parkeerplek staan alleen op het toestel.
- Elke agent wijzigt alleen zijn eigen mappen en commit alleen die (`git add <pad>`, `git commit`, `git pull --rebase --autostash origin main`, `git push origin HEAD:main`). Commits in het Nederlands. Geen geheimen.
