# App Store: voorstel voor 1.0.0 build 7

Er is nog niets gewijzigd in `AppStore/`. Per bestand staat hier oud naast nieuw. Zeg per nummer JA of NEE, dan zetten we alleen de goedgekeurde teksten over.
De teksten zijn op 30-12-2026 naast de code van build 7 gelegd, inclusief Thuis en Werk. Valt er een functie af, haal hem dan ook hier weg.
De hele nieuwe bestanden staan klaar in `docs/appstore-build7/metadata/`. De beelden en de lijst met JA/NEE staan in `docs/appstore-build7/VOORSTEL.md`.

| Nr | Bestand | Oud | Nieuw | Grens |
| --- | --- | --- | --- | --- |
| 1 | `metadata/nl-NL/subtitle.txt` | 28 tekens | 26 tekens | 30 tekens |
| 2 | `metadata/nl-NL/promotional_text.txt` | 161 tekens | 152 tekens | 170 tekens |
| 3 | `metadata/nl-NL/release_notes.txt` | 350 tekens | 555 tekens | 4000 tekens |
| 4 | `metadata/nl-NL/description.txt` | 3805 tekens | 3997 tekens | 4000 tekens |
| 5 | `metadata/nl-NL/keywords.txt` | 95 bytes | 94 bytes | 100 bytes |
| 6 | `metadata/en-US/subtitle.txt` | 30 tekens | ongewijzigd | 30 tekens |
| 7 | `metadata/en-US/promotional_text.txt` | 131 tekens | 147 tekens | 170 tekens |
| 8 | `metadata/en-US/release_notes.txt` | 360 tekens | 591 tekens | 4000 tekens |
| 9 | `metadata/en-US/description.txt` | 3835 tekens | 3999 tekens | 4000 tekens |
| 10 | `metadata/en-US/keywords.txt` | 96 bytes | 96 bytes | 100 bytes |
| 11 | `metadata/review_information/notes.txt` | 3981 tekens | 3970 tekens | 4000 tekens |
| 12 | `app-info.md`: App Privacy | zie onder | zie onder | |
| 13 | `app-info.md`: overige regels | zie onder | zie onder | |
| 14 | `metadata/privacy/privacy-policy-nl.txt` en `-en.txt` | zie onder | zie onder | |

## 1. `metadata/nl-NL/subtitle.txt`

| Oud (28 tekens) | Nieuw (26 tekens) |
| --- | --- |
| Weet wanneer je paal vrij is | Zie of je laadpaal vrij is |

Waarom: de naam is nu “Laadvrij: laden en navigatie” (akkoord van Léon, 30-12-2026). Daardoor staat “laadpaal” niet meer in de naam, terwijl mensen juist daarop zoeken.

## 2. `metadata/nl-NL/promotional_text.txt`

| Oud (161 tekens) | Nieuw (152 tekens) |
| --- | --- |
| Is je openbare laadpaal bezet? Laadvrij geeft een seintje zodra er een plek vrijkomt. Navigeer in de app, met laadstops voor jouw auto. Gratis en zonder reclame. | Is je laadpaal bezet? Laadvrij geeft een seintje zodra er een plek vrijkomt. Navigeer erheen met rijstroken, live verkeer en laadstops onderweg. Gratis. |

## 3. `metadata/nl-NL/release_notes.txt`

| Oud (350 tekens) | Nieuw (555 tekens) |
| --- | --- |
| De eerste versie van Laadvrij. Zie of je vaste laadpaal vrij is, krijg een melding als er een plek vrijkomt en vind op de kaart andere palen met hun prijs. Navigeer in de app met stem, rijstroken en live verkeer, en met laadstops die bij jouw auto passen. Zet de palen in je straat samen in een groep, scan de QR-code op een paal en meld een storing. | De eerste versie van Laadvrij. Zie of je vaste laadpaal vrij is, krijg een melding als er een plek vrijkomt en vind op de kaart andere palen met hun prijs.<br><br>Navigeren doe je in de app zelf:<br>• tot drie routes, tussenstops en laadstops die bij jouw auto passen<br>• live verkeer, en meldingen van andere rijders<br>• flitspalen en trajectcontroles in Nederland, als je dat aanzet<br>• Meerijden zonder route, en ook fietsen en lopen<br>• Thuis en Werk als vaste plekken, ook met Siri en vanuit het Bedieningspaneel<br>• je rit op het toegangsscherm en in de Dynamic Island |

## 4. `metadata/nl-NL/description.txt`

Alleen de gewijzigde stukken staan naast elkaar. Daaronder de hele nieuwe tekst om te plakken.

| Deel | Oud | Nieuw |
| --- | --- | --- |
| Alles op de kaart | • Openbare laadpalen in Nederland op Apple Kaarten<br>• Filter op vrije plekken, stekker, vermogen en aanbieder<br>• Scan de QR-code op een paal, of typ het paalnummer, en zie meteen de status en prijs<br>• Schakel over naar prijzen en zie de goedkoopste vrije paal in beeld<br>• Vind eten, koffie en winkels op loopafstand van de paal<br>• Meld een storing en zie wat anderen over een paal melden | • Openbare laadpalen in Nederland op Apple Kaarten<br>• Filter op vrije plekken, stekker, vermogen en aanbieder<br>• Scan de QR-code op een paal, of typ het nummer<br>• Schakel over naar prijzen en zie de goedkoopste vrije paal in beeld<br>• Meld een storing en zie wat anderen over een paal melden |
| Navigeren in de app | • Rijd naar een laadpaal of naar elk ander adres, ook buiten Nederland<br>• Volg de stem en zie op tijd welke rijstrook en afslag je nodig hebt<br>• Zie files, ongevallen, pech en wegwerk live in Nederland en Duitsland<br>• Bij een file zoekt Laadvrij zelf een snellere route<br>• Vul in hoe vol je accu is en zie of je het haalt, of waar je bijlaadt<br>• Raakt je laadpaal onderweg vol, dan krijg je een vrije paal in de buurt voorgesteld | • Rijd naar een laadpaal of een ander adres, ook buiten Nederland, met stem en rijstroken<br>• Kies uit hooguit drie routes en vermijd snelwegen, tol of veerponten<br>• Zet tussenstops erbij en sleep ze in de goede volgorde<br>• Zie files, ongevallen, wegwerk en open bruggen. Buiten Nederland is er alleen in Duitsland live verkeer<br>• Bij een file zoekt Laadvrij zelf een snellere route<br>• Vul Thuis en Werk in en vertrek met één tik<br>• Meld een file of ongeval en zie wat anderen melden<br>• Zet flitspalen en trajectcontroles aan. Alleen in Nederland, standaard uit<br>• Gebruik Meerijden als je de weg kent en toch waarschuwingen wilt<br>• Navigeer ook op de fiets of te voet<br>• Vind je geparkeerde auto terug<br>• Raakt je laadpaal onderweg vol, dan krijg je een vrije paal in de buurt voorgesteld |
| Op reis | • Kies je auto uit ruim 700 modellen, of vul hem zelf in<br>• Vergelijk tot drie routes met reistijd, laadtijd en laadstops<br>• Zie per stop met hoeveel procent je aankomt en hoe lang je laadt. In Nederland zie je ook of er nu plek is<br>• Kies zelf je accu bij vertrek, het minimale vermogen en je aanbieder<br>• Start de route met alle stops in de app | • Kies je auto uit ruim 700 modellen, of vul hem zelf in<br>• Vergelijk tot drie routes met reistijd, laadtijd en laadstops<br>• Zie per stop met hoeveel procent je aankomt en hoe lang je laadt. In Nederland zie je ook of er nu plek is<br>• Start de route met alle stops in de app |
| Prijs en drukte | • Zie wat een paal per kWh rekent, als de aanbieder dat doorgeeft<br>• Schat wat een laadbeurt kost<br>• Voeg je eigen laadpassen toe met het tarief uit je contract en zie welke het voordeligst is<br>• Bekijk per uur hoe druk een paal meestal is. Onze server meet dat zelf. Een nieuwe paal heeft daar eerst wat tijd voor nodig | • Zie wat een paal per kWh rekent, als de aanbieder dat doorgeeft<br>• Voeg je laadpassen toe met je eigen tarief en zie welke het voordeligst is<br>• Bekijk per uur hoe druk een paal meestal is. We meten dat zelf, dus een nieuwe paal heeft eerst wat tijd nodig |
| Ook zonder de app te openen | • Widgets voor je beginscherm en toegangsscherm<br>• Een eigen app voor je Apple Watch<br>• Laadpalen in de buurt op CarPlay. De route opent daar in Apple Kaarten<br>• Vraag het aan Siri: “Is mijn laadpaal vrij met Laadvrij” | • Widgets, en een eigen app voor je Apple Watch<br>• Je rit op je toegangsscherm en in de Dynamic Island<br>• Knoppen voor het Bedieningspaneel, vanaf iOS 18<br>• Siri: “Is mijn laadpaal vrij met Laadvrij” of “Navigeer naar huis met Laadvrij”<br>• Laadpalen in de buurt op CarPlay. De route opent daar in Apple Kaarten |
| Goed om te weten | • De status komt uit de open data van het Nationaal Dataportaal Wegverkeer (NDW). Hoe snel een wijziging binnenkomt, hangt af van de aanbieder van de paal<br>• De actieradius is een schatting. Je echte verbruik hangt af van je snelheid en het weer<br>• Snelladers langs de route staan erin voor Nederland en twintig andere Europese landen. Of ze vrij zijn, weten we alleen in Nederland<br>• Verkeersborden gaan altijd voor. Navigeren met het scherm uit gebruikt je locatie en kost extra batterij<br>• Een storingsmelding is zichtbaar voor andere gebruikers en gaat niet naar de aanbieder van de paal<br>• Laadvrij reserveert geen plek. Laden en betalen doe je met je eigen laadpas of app<br>• Laadvrij is een onafhankelijke app en is niet verbonden aan NDW of een aanbieder van laadpalen | • De status komt uit de open data van NDW. Hoe snel een wijziging binnenkomt, hangt af van de aanbieder<br>• De actieradius is een schatting en hangt af van je snelheid en het weer<br>• Snelladers langs de route staan erin voor Nederland en twintig andere Europese landen. Of ze vrij zijn, weten we alleen in Nederland<br>• In Zwitserland kan een app die voor flitsers waarschuwt al op je telefoon een probleem zijn. Verwijder Laadvrij voordat je erheen rijdt<br>• Verkeersborden gaan altijd voor. Navigeren met het scherm uit gebruikt je locatie en kost extra batterij<br>• Een storingsmelding gaat niet naar de aanbieder van de paal<br>• Laadvrij reserveert geen plek. Laden en betalen doe je met je eigen laadpas of app<br>• Laadvrij is niet verbonden aan NDW of een aanbieder van laadpalen |
| Privacy | Geen account, geen reclame en geen tracking. Je palen en laadpassen staan op je toestel en in je eigen iCloud. Zet je meldingen aan, dan bewaart onze server alleen een meldingscode, de palen die je volgt en je gekozen tijden. Zet je alles uit, dan wissen we dat. Je auto en je accustand blijven op je toestel. Navigeer je, dan gaan je beginpunt en bestemming naar onze server om de route op te halen. We bewaren ze niet. Een storingsmelding bewaren we 30 dagen, zonder gegevens die naar jou te herleiden zijn.<br><br>Meer apps van de ontwikkelaar: https://lrvdlinden.app | Geen account, geen reclame en geen tracking. Je palen en laadpassen staan op je toestel en in je eigen iCloud. Voor meldingen bewaart onze server een meldingscode, je palen en je tijden, tot je ze uitzet. Bij navigeren en Meerijden gaat je plek naar onze server voor de route en het verkeer. Die bewaren we niet. Meld je iets op de weg, dan bewaren we het soort, de plek, de richting en de tijd hooguit 24 uur. Een storing bij een paal bewaren we 30 dagen. Beide zijn niet naar jou te herleiden.<br><br>Meer apps van de ontwikkelaar: https://lrvdlinden.app |

Hele nieuwe tekst (3997 tekens):

```text
Loop niet meer voor niets naar je laadpaal. Laadvrij laat zien of jouw openbare laadpaal vrij is en stuurt een melding zodra er een plek vrijkomt. Daarna navigeer je er in de app naartoe, met laadstops onderweg als dat nodig is.

JE VASTE PAAL
• Zie in één oogopslag of er een plek vrij is, en wanneer dat voor het laatst veranderde
• Tik op “Waarschuw mij als hij vrijkomt” en onze server kijkt elke minuut voor je, hooguit 8 uur lang
• Volg het wachten live op je toegangsscherm en in de Dynamic Island
• Krijg een melding als je paal vol raakt, met een tip voor een vrije paal binnen 500 meter
• Kies zelf op welke dagen en tijden je meldingen wilt

ALLES OP DE KAART
• Openbare laadpalen in Nederland op Apple Kaarten
• Filter op vrije plekken, stekker, vermogen en aanbieder
• Scan de QR-code op een paal, of typ het nummer
• Schakel over naar prijzen en zie de goedkoopste vrije paal in beeld
• Meld een storing en zie wat anderen over een paal melden

NAVIGEREN IN DE APP
• Rijd naar een laadpaal of een ander adres, ook buiten Nederland, met stem en rijstroken
• Kies uit hooguit drie routes en vermijd snelwegen, tol of veerponten
• Zet tussenstops erbij en sleep ze in de goede volgorde
• Zie files, ongevallen, wegwerk en open bruggen. Buiten Nederland is er alleen in Duitsland live verkeer
• Bij een file zoekt Laadvrij zelf een snellere route
• Vul Thuis en Werk in en vertrek met één tik
• Meld een file of ongeval en zie wat anderen melden
• Zet flitspalen en trajectcontroles aan. Alleen in Nederland, standaard uit
• Gebruik Meerijden als je de weg kent en toch waarschuwingen wilt
• Navigeer ook op de fiets of te voet
• Vind je geparkeerde auto terug
• Raakt je laadpaal onderweg vol, dan krijg je een vrije paal in de buurt voorgesteld

OP REIS
• Kies je auto uit ruim 700 modellen, of vul hem zelf in
• Vergelijk tot drie routes met reistijd, laadtijd en laadstops
• Zie per stop met hoeveel procent je aankomt en hoe lang je laadt. In Nederland zie je ook of er nu plek is
• Start de route met alle stops in de app

PRIJS EN DRUKTE
• Zie wat een paal per kWh rekent, als de aanbieder dat doorgeeft
• Voeg je laadpassen toe met je eigen tarief en zie welke het voordeligst is
• Bekijk per uur hoe druk een paal meestal is. We meten dat zelf, dus een nieuwe paal heeft eerst wat tijd nodig

OOK ZONDER DE APP TE OPENEN
• Widgets, en een eigen app voor je Apple Watch
• Je rit op je toegangsscherm en in de Dynamic Island
• Knoppen voor het Bedieningspaneel, vanaf iOS 18
• Siri: “Is mijn laadpaal vrij met Laadvrij” of “Navigeer naar huis met Laadvrij”
• Laadpalen in de buurt op CarPlay. De route opent daar in Apple Kaarten

GOED OM TE WETEN
• De status komt uit de open data van NDW. Hoe snel een wijziging binnenkomt, hangt af van de aanbieder
• De actieradius is een schatting en hangt af van je snelheid en het weer
• Snelladers langs de route staan erin voor Nederland en twintig andere Europese landen. Of ze vrij zijn, weten we alleen in Nederland
• In Zwitserland kan een app die voor flitsers waarschuwt al op je telefoon een probleem zijn. Verwijder Laadvrij voordat je erheen rijdt
• Verkeersborden gaan altijd voor. Navigeren met het scherm uit gebruikt je locatie en kost extra batterij
• Een storingsmelding gaat niet naar de aanbieder van de paal
• Laadvrij reserveert geen plek. Laden en betalen doe je met je eigen laadpas of app
• Laadvrij is niet verbonden aan NDW of een aanbieder van laadpalen

PRIVACY
Geen account, geen reclame en geen tracking. Je palen en laadpassen staan op je toestel en in je eigen iCloud. Voor meldingen bewaart onze server een meldingscode, je palen en je tijden, tot je ze uitzet. Bij navigeren en Meerijden gaat je plek naar onze server voor de route en het verkeer. Die bewaren we niet. Meld je iets op de weg, dan bewaren we het soort, de plek, de richting en de tijd hooguit 24 uur. Een storing bij een paal bewaren we 30 dagen. Beide zijn niet naar jou te herleiden.

Meer apps van de ontwikkelaar: https://lrvdlinden.app
```

## 5. `metadata/nl-NL/keywords.txt`

Eruit: kwh, bezet, ccs. Erin: flitser, file. “Navigatie” staat al in de naam. Bij NEE op nummer 1: vervang “prijs” door “laadpaal”. De titel telt al mee in de zoekresultaten, dus woorden daaruit staan er niet nog eens in.

| Oud (95 bytes) | Nieuw (94 bytes) |
| --- | --- |
| laadpalen,opladen,elektrisch,auto,ev,laadpas,laadpunt,snellader,kwh,prijs,route,kaart,bezet,ccs | laadpalen,opladen,elektrisch,auto,ev,laadpas,laadpunt,snellader,prijs,flitser,file,route,kaart |

## 6. `metadata/en-US/subtitle.txt`

Blijft: “Know when your charger is free” (30 tekens). Advies: laten staan. De melding blijft de kern, en de ondertitel zit al tegen de grens.

## 7. `metadata/en-US/promotional_text.txt`

| Oud (131 tekens) | Nieuw (147 tekens) |
| --- | --- |
| Public charger taken? Laadvrij tells you when a spot opens up, and navigates you there with charging stops. In Dutch. Free, no ads. | Charger taken? Laadvrij tells you when a spot opens up. Navigate there with lane guidance, live traffic and charging stops. In Dutch. Free, no ads. |

## 8. `metadata/en-US/release_notes.txt`

| Oud (360 tekens) | Nieuw (591 tekens) |
| --- | --- |
| The first version of Laadvrij. See if your regular charge point is free, get a notification when a spot opens up, and find other chargers with their prices on the map. Navigate in the app with voice, lane guidance and live traffic, and with charging stops that suit your car. Group the chargers in your street, scan the QR code on a charger and report a fault. | The first version of Laadvrij. See if your regular charge point is free, get a notification when a spot opens up, and find other chargers with their prices on the map.<br><br>You navigate in the app itself:<br>• up to three routes, stops, and charging stops that suit your car<br>• live traffic, and reports from other drivers<br>• speed cameras and average speed checks in the Netherlands, if you turn them on<br>• Meerijden (ride along) without a route, plus cycling and walking<br>• Home and Work as fixed places, also with Siri and from Control Center<br>• your trip on the Lock Screen and in the Dynamic Island |

## 9. `metadata/en-US/description.txt`

Alleen de gewijzigde stukken staan naast elkaar. Daaronder de hele nieuwe tekst om te plakken.

| Deel | Oud | Nieuw |
| --- | --- | --- |
| Your regular charger | • See at a glance if a spot is free, and when that last changed<br>• Ask to be alerted and our server checks every minute for you, for up to 8 hours<br>• Follow the wait live on your Lock Screen and Dynamic Island<br>• Get a notification when your charger fills up, with a tip for a free one within 500 metres<br>• Choose the days and times for your notifications | • See at a glance if a spot is free, and when that last changed<br>• Ask to be alerted and our server checks every minute for up to 8 hours<br>• Follow the wait live on your Lock Screen and Dynamic Island<br>• Get a notification when your charger fills up, with a tip for a free one within 500 metres<br>• Choose the days and times for your notifications |
| Everything on the map | • Public charge points in the Netherlands on Apple Maps<br>• Filter by free spots, connector, power and operator<br>• Scan the QR code on a charger, or type its number, to see its status and price right away<br>• Switch to prices and see the cheapest free charger in view<br>• Find food, coffee and shops within walking distance<br>• Report a fault and see what others reported about a charger | • Public charge points in the Netherlands on Apple Maps<br>• Filter by free spots, connector, power and operator<br>• Scan the QR code on a charger, or type its number<br>• Switch to prices and see the cheapest free charger<br>• Report a fault and see what others reported about a charger |
| Navigation in the app | • Drive to a charger or any other address, also outside the Netherlands<br>• Follow the voice and see in time which lane and exit you need<br>• See traffic jams, accidents, breakdowns and roadworks live in the Netherlands and Germany<br>• Laadvrij looks for a faster route when there is a jam<br>• Enter your battery level and see if you will make it, or where to charge<br>• If your charger fills up on the way, we suggest a free one nearby | • Drive to a charger or another address, also outside the Netherlands, with voice and lane guidance<br>• Pick from up to three routes and avoid motorways, tolls or ferries<br>• Add stops and drag them into the right order<br>• See traffic jams, accidents, roadworks and open bridges. Outside the Netherlands, live traffic covers Germany only<br>• Laadvrij looks for a faster route when there is a jam<br>• Set Home and Work and leave with one tap<br>• Report a jam or accident and see what others report<br>• Turn on speed cameras and average speed checks. Netherlands only, off by default<br>• Use Meerijden (ride along) when you know the way but still want alerts<br>• Navigate by bike or on foot too<br>• Find your parked car again<br>• If your charger fills up on the way, we suggest a free one nearby |
| On a trip | • Pick your car from more than 700 models, or enter it yourself<br>• Compare up to three routes by travel time, charging time and stops<br>• See your battery level on arrival at each stop and how long you charge. In the Netherlands you also see if a spot is free now<br>• Set your battery level at departure, minimum power and preferred operator<br>• Start the route with all stops in the app | • Pick your car from more than 700 models, or enter it yourself<br>• Compare up to three routes by travel time, charging time and stops<br>• See your battery level on arrival at each stop and how long you charge. In the Netherlands you also see if a spot is free now<br>• Start the route with all stops in the app |
| Prices and busy times | • See the price per kWh, when the operator publishes it<br>• Estimate the cost of a charging session<br>• Add your own charge cards with the rates from your contract and see which is cheapest<br>• See how busy a charger usually is per hour. Our server measures this itself, so a new charger needs some time first | • See the price per kWh, when the operator publishes it<br>• Add your charge cards with your own rates<br>• See how busy a charger usually is per hour. We measure this ourselves, so a new charger needs some time first |
| Without opening the app | • Widgets for your Home Screen and Lock Screen<br>• An app for Apple Watch<br>• Nearby chargers on CarPlay. The route opens there in Apple Maps<br>• Siri and Shortcuts, in Dutch | • Widgets, and an app for Apple Watch<br>• Your trip on the Lock Screen and in the Dynamic Island<br>• Buttons for Control Center, from iOS 18<br>• Siri and Shortcuts, in Dutch<br>• Nearby chargers on CarPlay. The route opens there in Apple Maps |
| Good to know | • Status comes from the open data of the Dutch National Road Traffic Data Portal (NDW). How quickly a change arrives depends on the operator<br>• The range is an estimate. Your real consumption depends on your speed and the weather<br>• Fast chargers along the route are included for the Netherlands and twenty other European countries. We only know if they are free in the Netherlands<br>• Road signs always come first. Navigating with the screen off uses your location and extra battery<br>• A fault report is visible to other users and is not sent to the operator<br>• Laadvrij does not reserve a spot. You charge and pay with your own card or app<br>• Laadvrij is an independent app and is not affiliated with NDW or any charge point operator | • Status comes from the open data of NDW, the Dutch road traffic data portal. How quickly a change arrives depends on the operator<br>• The range is an estimate and depends on your speed and the weather<br>• Fast chargers along the route are included for the Netherlands and twenty other European countries. We only know if they are free in the Netherlands<br>• In Switzerland, merely having an app that warns about speed cameras on your phone can be a problem. Delete Laadvrij before you drive there<br>• Road signs always come first. Navigating with the screen off uses your location and extra battery<br>• A fault report is not sent to the operator<br>• Laadvrij does not reserve a spot. You charge and pay with your own card or app<br>• Laadvrij is not affiliated with NDW or any charge point operator |
| Privacy | No account, no ads, no tracking. Your chargers and charge cards stay on your device and in your own iCloud. If you turn on notifications, our server only stores a notification token, the chargers you follow and the times you chose. Turn everything off and we delete that. Your car and battery level stay on your device. When you navigate, your start and destination go to our server to fetch the route. We do not store them. We keep a fault report for 30 days, without details that can be traced back to you.<br><br>More apps from the developer: https://lrvdlinden.app | No account, no ads, no tracking. Your chargers and charge cards stay on your device and in your own iCloud. For notifications, our server stores a token, your chargers and your times until you turn them off. While you navigate or use Meerijden, your position goes to our server to fetch the route and traffic. We do not store it. If you report something on the road, we keep the type, place, direction and time for at most 24 hours. We keep a charger fault for 30 days. Neither can be traced back to you.<br><br>More apps from the developer: https://lrvdlinden.app |

Hele nieuwe tekst (3999 tekens):

```text
Stop walking to your charger for nothing. Laadvrij shows whether your public charge point is free and sends a notification as soon as a spot opens up. Then it navigates you there in the app, with charging stops along the way if you need them.

The app is available in Dutch and shows live charge point status in the Netherlands only. Voice guidance is in Dutch.

YOUR REGULAR CHARGER
• See at a glance if a spot is free, and when that last changed
• Ask to be alerted and our server checks every minute for up to 8 hours
• Follow the wait live on your Lock Screen and Dynamic Island
• Get a notification when your charger fills up, with a tip for a free one within 500 metres
• Choose the days and times for your notifications

EVERYTHING ON THE MAP
• Public charge points in the Netherlands on Apple Maps
• Filter by free spots, connector, power and operator
• Scan the QR code on a charger, or type its number
• Switch to prices and see the cheapest free charger
• Report a fault and see what others reported about a charger

NAVIGATION IN THE APP
• Drive to a charger or another address, also outside the Netherlands, with voice and lane guidance
• Pick from up to three routes and avoid motorways, tolls or ferries
• Add stops and drag them into the right order
• See traffic jams, accidents, roadworks and open bridges. Outside the Netherlands, live traffic covers Germany only
• Laadvrij looks for a faster route when there is a jam
• Set Home and Work and leave with one tap
• Report a jam or accident and see what others report
• Turn on speed cameras and average speed checks. Netherlands only, off by default
• Use Meerijden (ride along) when you know the way but still want alerts
• Navigate by bike or on foot too
• Find your parked car again
• If your charger fills up on the way, we suggest a free one nearby

ON A TRIP
• Pick your car from more than 700 models, or enter it yourself
• Compare up to three routes by travel time, charging time and stops
• See your battery level on arrival at each stop and how long you charge. In the Netherlands you also see if a spot is free now
• Start the route with all stops in the app

PRICES AND BUSY TIMES
• See the price per kWh, when the operator publishes it
• Add your charge cards with your own rates
• See how busy a charger usually is per hour. We measure this ourselves, so a new charger needs some time first

WITHOUT OPENING THE APP
• Widgets, and an app for Apple Watch
• Your trip on the Lock Screen and in the Dynamic Island
• Buttons for Control Center, from iOS 18
• Siri and Shortcuts, in Dutch
• Nearby chargers on CarPlay. The route opens there in Apple Maps

GOOD TO KNOW
• Status comes from the open data of NDW, the Dutch road traffic data portal. How quickly a change arrives depends on the operator
• The range is an estimate and depends on your speed and the weather
• Fast chargers along the route are included for the Netherlands and twenty other European countries. We only know if they are free in the Netherlands
• In Switzerland, merely having an app that warns about speed cameras on your phone can be a problem. Delete Laadvrij before you drive there
• Road signs always come first. Navigating with the screen off uses your location and extra battery
• A fault report is not sent to the operator
• Laadvrij does not reserve a spot. You charge and pay with your own card or app
• Laadvrij is not affiliated with NDW or any charge point operator

PRIVACY
No account, no ads, no tracking. Your chargers and charge cards stay on your device and in your own iCloud. For notifications, our server stores a token, your chargers and your times until you turn them off. While you navigate or use Meerijden, your position goes to our server to fetch the route and traffic. We do not store it. If you report something on the road, we keep the type, place, direction and time for at most 24 hours. We keep a charger fault for 30 days. Neither can be traced back to you.

More apps from the developer: https://lrvdlinden.app
```

## 10. `metadata/en-US/keywords.txt`

Eruit: charge, point, available, ccs, plug. Erin: navigation, traffic, speed, camera. De titel telt al mee in de zoekresultaten, dus woorden daaruit staan er niet nog eens in.

| Oud (96 bytes) | Nieuw (96 bytes) |
| --- | --- |
| ev,charging,station,electric,car,netherlands,dutch,charge,point,route,kwh,map,available,ccs,plug | ev,charging,station,electric,car,netherlands,dutch,navigation,traffic,speed,camera,route,kwh,map |

## 11. `metadata/review_information/notes.txt`

Alleen de gewijzigde stukken staan naast elkaar. Daaronder de hele nieuwe tekst om te plakken.

| Deel | Oud | Nieuw |
| --- | --- | --- |
| What the app does | Laadvrij shows whether a public EV charge point in the Netherlands is free and notifies the driver when a spot opens up. It also has its own turn-by-turn navigation with charging stops. The app is in Dutch only. | Laadvrij shows whether a public EV charge point in the Netherlands is free and notifies the driver when a spot opens up. It also has its own turn-by-turn navigation. The app is in Dutch only. |
| How to test | No login is required. Please note that all charge points are in the Netherlands.<br>1. Open the app and tap "Verder" (Next) twice in the welcome screens. On the last screen tap "Nu niet" (Not now) or "Gebruik mijn locatie" (Use my location).<br>2. The tab "Kaart" (Map) opens. If you are outside the Netherlands, your own location has no charge points. Type "Klompstraat 44 Apeldoorn" in the search field and tap a result. Pins with the number of free spots appear.<br>3. Tap a pin. A sheet shows the status, power, free spots and price. Drag it up for busy times, cost estimate, connectors and places nearby.<br>4. Tap the heart to make it your regular charge point. It now appears in the tab "Mijn paal" (My charger), in the widget and on Apple Watch.<br>5. On the map, tap "Prijzen" (Prices) to show the price per kWh.<br>6. Notifications: open a charge point that shows "Bezet" (occupied; pin with 0) and tap "Waarschuw mij" (Alert me). Allow notifications. A Live Activity starts. The notification arrives when a spot really becomes free, which can take minutes to hours. "Stop" ends the wait.<br>7. The tab "Meldingen" (Notifications) sets alerts, days and times for the regular charge point.<br>8. The tab "Reis" (Trip): tap "Van" (From) and pick "Apeldoorn", tap "Naar" (To) and pick "Maastricht", choose a car, set the battery to 50% and tap "Bereken de route". Up to three routes with stops appear.<br>   Navigation: open a charge point and tap "Navigeren" or "Ga, … min", or use the top right button on the map and type an address. Allow location, choose a route and tap "Start navigatie". It starts at your own location and works worldwide.<br>9. The QR icon in the map's search field opens the scanner. Without a charger, type "LC7265" and tap "Zoek".<br>10. At the bottom of a charger's sheet, "Meld een storing" (Report a fault) offers six fixed choices.<br>11. The tab "Instellingen" (Settings) contains your car, charge cards, appearance, privacy policy and support. | No login is required. All charge points are in the Netherlands.<br>1. Open the app and tap "Verder" (Next) twice in the welcome screens. On the last screen tap "Nu niet" (Not now) or "Gebruik mijn locatie" (Use my location).<br>2. The tab "Kaart" (Map) opens. If you are outside the Netherlands, your own location has no charge points. Type "Klompstraat 44 Apeldoorn" in the search field and tap a result. Pins with the number of free spots appear.<br>3. Tap a pin. A sheet shows the status, power, free spots and price.<br>4. Tap the heart to make it your regular charge point.<br>5. Notifications: open a charge point that shows "Bezet" (occupied; pin with 0) and tap "Waarschuw mij" (Alert me). Allow notifications. A Live Activity starts. The notification arrives when a spot really becomes free, which can take minutes to hours. "Stop" ends the wait.<br>6. The tab "Reis" (Trip): tap "Van" (From) and pick "Apeldoorn", tap "Naar" (To) and pick "Maastricht", choose a car, set the battery to 50% and tap "Bereken de route". Up to three routes with stops appear.<br>7. Navigation: open a charge point and tap "Navigeren" or "Ga, … min", or use the top right button on the map and type an address. Allow location, choose a route and tap "Start navigatie". It works worldwide.<br>8. The QR icon in the map's search field opens the scanner. Without a charger, type "LC7265" and tap "Zoek".<br>9. "Instellingen" (Settings) > "Navigatie": route, voice and warning options, "Thuis" (Home) and "Werk" (Work). |
| Expected empty states | - Busy times ("Verwachte drukte") are measured by our own server and are empty at first.<br>- Without a published price the app shows "Onbekend" (unknown).<br>- Live traffic covers the Netherlands and Germany. Elsewhere the app says it has none. | - Busy times ("Verwachte drukte") are measured by our own server and are empty at first.<br>- Live traffic covers the Netherlands and Germany. Speed cameras and road reports work in the Netherlands only. |
| Data source | Status and prices: public open data of NDW, the Dutch national road traffic data portal. Car data: Open EV Data (MIT). The app is independent and not affiliated with NDW or an operator. Map and search use MapKit. Navigation: OpenStreetMap data, routes by FOSSGIS, traffic by NDW and Autobahn GmbH. | Status, prices, traffic and bridges: open data of NDW. Speed cameras and routes: OpenStreetMap, FOSSGIS. Parking: RDW. German traffic: Autobahn GmbH. Cars: Open EV Data (MIT). Map and search: MapKit. The app is independent. |
| Permissions | - Location, while using the app: nearby charge points, distances and navigation. Only navigation requires it.<br>- Background location and audio: only during a navigation the user started, for guidance with the screen off. Both stop with "Stop" or on arrival. Start and destination go to our server for routing and are not stored.<br>- Camera: only when the scanner opens. Images stay on the device. Typing the number works too.<br>- Notifications: asked only when the user turns on an alert. | - Location, while using the app: nearby chargers and navigation.<br>- Background location and audio: only during a trip or "Meerijden" (ride along, alerts without a route) that the user started, for guidance with the screen off. Both stop with "Stop", a trip also on arrival. Positions sent for routes and traffic are not stored. Only the place of a road report is.<br>- Camera: only when the scanner opens. Images stay on the device.<br>- Notifications: asked only when the user turns on an alert. |
| Push, live activities and time sensitive | Our server checks followed charge points every minute, sends a push when a spot becomes free and updates the Live Activity, which ends after at most 8 hours. The "spot is free" alert is Time Sensitive: the user asked for it and a spot can be taken within minutes. We send no marketing. | Our server checks followed charge points every minute and sends a push when a spot becomes free. That Live Activity ends after at most 8 hours. The alert is Time Sensitive: the user asked for it and a spot can be taken within minutes. A second Live Activity shows the next turn during a trip and ends with the trip. No marketing. |
| Purchases | The app contains no in-app purchases, subscriptions or ads. | None. No ads. |
| Other | - CarPlay uses the EV charging entitlement. It lists nearby and saved charge points; choosing one opens Apple Maps, not our own navigation.<br>- The system review prompt appears at the earliest 4 hours after first use and at most once a week.<br>- Settings contains a card with a link to the developer's website, lrvdlinden.app. | - CarPlay uses the EV charging entitlement: it lists charge points and opens the route in Apple Maps.<br>- Settings has a link to the developer's website. |
| Speed cameras (guideline 1.4.4) | (nieuw) | Speed camera warnings are off by default and only work inside the Netherlands, where they are legal. Our server returns none elsewhere. When turning them on, the app explains the rules in Germany, France and Switzerland. Fixed cameras show the speed limit when known, to help drivers keep to it. The app has no DUI or alcohol checkpoints: no category, no data and no way to report one. |
| Road reports | (nieuw) | Drivers can report seven fixed types: speed check, traffic jam, accident, stopped car, obstacle, poor visibility, slippery road. No free text, photos, names or contact between users. Others confirm or reject a report. Unconfirmed reports expire in 30 to 90 minutes. All are deleted after 24 hours. Rate limits apply. |

Hele nieuwe tekst (3970 tekens):

```text
WHAT THE APP DOES
Laadvrij shows whether a public EV charge point in the Netherlands is free and notifies the driver when a spot opens up. It also has its own turn-by-turn navigation. The app is in Dutch only.

HOW TO TEST
No login is required. All charge points are in the Netherlands.
1. Open the app and tap "Verder" (Next) twice in the welcome screens. On the last screen tap "Nu niet" (Not now) or "Gebruik mijn locatie" (Use my location).
2. The tab "Kaart" (Map) opens. If you are outside the Netherlands, your own location has no charge points. Type "Klompstraat 44 Apeldoorn" in the search field and tap a result. Pins with the number of free spots appear.
3. Tap a pin. A sheet shows the status, power, free spots and price.
4. Tap the heart to make it your regular charge point.
5. Notifications: open a charge point that shows "Bezet" (occupied; pin with 0) and tap "Waarschuw mij" (Alert me). Allow notifications. A Live Activity starts. The notification arrives when a spot really becomes free, which can take minutes to hours. "Stop" ends the wait.
6. The tab "Reis" (Trip): tap "Van" (From) and pick "Apeldoorn", tap "Naar" (To) and pick "Maastricht", choose a car, set the battery to 50% and tap "Bereken de route". Up to three routes with stops appear.
7. Navigation: open a charge point and tap "Navigeren" or "Ga, … min", or use the top right button on the map and type an address. Allow location, choose a route and tap "Start navigatie". It works worldwide.
8. The QR icon in the map's search field opens the scanner. Without a charger, type "LC7265" and tap "Zoek".
9. "Instellingen" (Settings) > "Navigatie": route, voice and warning options, "Thuis" (Home) and "Werk" (Work).

EXPECTED EMPTY STATES
- Busy times ("Verwachte drukte") are measured by our own server and are empty at first.
- Live traffic covers the Netherlands and Germany. Speed cameras and road reports work in the Netherlands only.

SPEED CAMERAS (GUIDELINE 1.4.4)
Speed camera warnings are off by default and only work inside the Netherlands, where they are legal. Our server returns none elsewhere. When turning them on, the app explains the rules in Germany, France and Switzerland. Fixed cameras show the speed limit when known, to help drivers keep to it. The app has no DUI or alcohol checkpoints: no category, no data and no way to report one.

ROAD REPORTS
Drivers can report seven fixed types: speed check, traffic jam, accident, stopped car, obstacle, poor visibility, slippery road. No free text, photos, names or contact between users. Others confirm or reject a report. Unconfirmed reports expire in 30 to 90 minutes. All are deleted after 24 hours. Rate limits apply.

DATA SOURCE
Status, prices, traffic and bridges: open data of NDW. Speed cameras and routes: OpenStreetMap, FOSSGIS. Parking: RDW. German traffic: Autobahn GmbH. Cars: Open EV Data (MIT). Map and search: MapKit. The app is independent.

PERMISSIONS
- Location, while using the app: nearby chargers and navigation.
- Background location and audio: only during a trip or "Meerijden" (ride along, alerts without a route) that the user started, for guidance with the screen off. Both stop with "Stop", a trip also on arrival. Positions sent for routes and traffic are not stored. Only the place of a road report is.
- Camera: only when the scanner opens. Images stay on the device.
- Notifications: asked only when the user turns on an alert.

PUSH, LIVE ACTIVITIES AND TIME SENSITIVE
Our server checks followed charge points every minute and sends a push when a spot becomes free. That Live Activity ends after at most 8 hours. The alert is Time Sensitive: the user asked for it and a spot can be taken within minutes. A second Live Activity shows the next turn during a trip and ends with the trip. No marketing.

PURCHASES
None. No ads.

OTHER
- CarPlay uses the EV charging entitlement: it lists charge points and opens the route in Apple Maps.
- Settings has a link to the developer's website.
```

## 12. `app-info.md`: App Privacy

**Er moet een locatieregel bij.** De tekst van nu ("Locatie: niet opgeven. De app stuurt geen locatie naar onze server") klopt niet meer.

Wat Apple zegt ([App privacy details](https://developer.apple.com/app-store/app-privacy-details/), bekeken op 30-12-2026):

- Gegevens tellen als verzameld als ze het toestel verlaten en langer leesbaar blijven dan nodig is om het verzoek direct te beantwoorden.
- Een plek met drie of meer decimalen is Precise Location. Minder nauwkeurig is Coarse Location. Rond je meteen af en bewaar je de precieze plek niet, dan geef je alleen Coarse Location op.
- Inhoud die een gebruiker zelf maakt en die niet onder een andere soort valt, is Other User Content.
- Een uitzondering geldt alleen als het zelden gebeurt, niet bij de kern van de app hoort, en de naam van de gebruiker zichtbaar bij het formulier staat. Aan die voorwaarden voldoen onze meldingen niet.

| Handeling | Naar onze server | Bewaard | Opgeven |
| --- | --- | --- | --- |
| Iets op de weg melden | soort, plek, richting, tijd | 24 uur | ja: Precise Location en Other User Content |
| Bevestigen met Ja of Nee | melding en stem | 24 uur | ja, valt onder Other User Content |
| Route zoeken en herberekenen | begin, tussenstops, bestemming | nee | nee |
| Verkeer langs de route | route | nee | nee |
| Meerijden | plek, elke minuut of 4 km | nee | nee, zolang er echt niets blijft staan |
| Parkeren en zoeken langs de route | plek of route | nee | nee |
| Thuis, Werk, ritten, parkeerplek | niets | alleen op het toestel | nee |

Voorstel voor de tabel in App Store Connect. Tracking blijft **nee**.

| Gegeven | Oud | Nieuw | Gekoppeld | Doel |
| --- | --- | --- | --- | --- |
| Meldingscode (push-token) | Device ID | Device ID | nee | App Functionality |
| Gevolgde palen, dagen en tijden | Other Data Types | Other Data Types | nee | App Functionality |
| Plek van een melding op de weg | niet opgegeven | **Location: Precise Location** | nee | App Functionality |
| Soort melding op de weg en stem | niet opgegeven | **User Content: Other User Content** | nee | App Functionality |
| Storing bij een paal | Other Data Types | **User Content: Other User Content** | nee | App Functionality |
| Versleutelde vorm van het IP-adres, tegen misbruik | Other Data Types | Other Data Types | nee | App Functionality |

Waarom "niet gekoppeld": er is geen account, en de code per melding verschilt steeds. Dat klopt, want de server bewaart het installatienummer nergens en rekent de code nooit terug. Nagekeken in `weg.php`: het nummer gaat alleen in de code per melding op.

De storingsmelding verhuist, omdat Apple Other Data Types bedoelt voor gegevens die nergens anders passen. Wil je dat niet, dan is alleen de plek van een melding op de weg het minimum.

**In de code staat het al**: `ios/App/PrivacyInfo.xcprivacy` noemt dezelfde vier soorten.

Nieuwe onderbouwing voor `app-info.md`, in plaats van de regels "Locatie: niet opgeven" en "Auto en reis":

> - **Locatie: Precise Location opgeven.** Meldt iemand iets op de weg, dan bewaart de server de plek 24 uur. De plek voor een route, verkeer, Meerijden of parkeren beantwoordt de server direct en bewaart hij niet.
> - Auto, accu, Thuis, Werk, ritten en parkeerplek blijven op het toestel. De route komt van onze server, die hem opvraagt bij FOSSGIS.

## 13. `app-info.md`: overige regels

| Regel | Oud | Nieuw |
| --- | --- | --- |
| Versie | 1.0.0 (3) | 1.0.0 (7) |
| Rechten op inhoud | NDW, Open EV Data, MapKit | ook: OpenStreetMap (ODbL) voor wegen, flitspalen en verkeerslichten, FOSSGIS voor de route, RDW en Nationaal Parkeerregister voor garages, Autobahn GmbH, CBS en Kadaster via PDOK (CC BY 4.0) voor de landsgrens |
| Beschikbaarheid | advies: alleen Nederland | blijft. **Zet Zwitserland zeker uit**, vanwege de flitswaarschuwingen |
| Leeftijd | alles "None" / "No" | blijft voor chat, geweld enzovoort. Bij User-Generated Content: zie hieronder |

**User-Generated Content in de leeftijdsvragen.** Apple bedoelt daarmee inhoud van gebruikers die breed wordt verspreid, zoals video, foto, tekst en geluid ([definities](https://developer.apple.com/help/app-store-connect/reference/app-information/age-ratings-values-and-definitions/)). Onze meldingen zijn zeven vaste keuzes, zonder tekst, foto, geluid of naam. "No" is dus te verdedigen. Geef je de meldingen bij App Privacy op als Other User Content, dan kan een beoordelaar ernaar vragen. De reviewnotities leggen het daarom uit. Kies je liever de veilige kant, antwoord dan "Yes" en kijk wat dat met de leeftijd doet voordat je bewaart.

**Richtlijn 1.4.4** ([App Review Guidelines](https://developer.apple.com/app-store/review/guidelines/)): een app mag alleen alcoholcontroles tonen die de politie zelf bekendmaakt, en mag te hard rijden niet aanmoedigen. Wij tonen geen alcoholcontroles. Gebruik in winkelteksten en schermafbeeldingen daarom nooit "ontwijk een boete" of iets wat daarop lijkt.

## 14. `metadata/privacy/privacy-policy-nl.txt` en `-en.txt`

Deze teksten gaan nog uit van een app zonder eigen navigatie. Ze lopen dus achter op de privacypagina. Vervang dit:

| Stuk | Oud (nl) | Nieuw (nl) | Nieuw (en) |
| --- | --- | --- | --- |
| Op je toestel / On your device | Je vaste palen, (...) je auto en je instellingen staan op je eigen toestel. | Voeg toe: Dat geldt ook voor Thuis en Werk, je bestemmingen, je opgeslagen routes, je ritten en de plek waar je geparkeerd staat. | Add: The same goes for Home and Work, your destinations, saved routes, trips and the place where you parked. |
| Je locatie / Your location | Wij slaan je locatie niet op. (...) De kaart, de route en het zoeken komen van Apple. | We slaan je locatie niet op. Er is één uitzondering: meld je onderweg iets, dan bewaren we de plek van die melding hooguit 24 uur. (...) De kaart en het zoeken komen van Apple. | We do not store your location. There is one exception: if you report something on the road, we keep the place of that report for at most 24 hours. (...) The map and search are provided by Apple. |
| Navigeren / Navigating | (ontbreekt) | Start je een route, dan gaan je beginpunt, tussenstops en bestemming naar onze server. Die vraagt de route op bij FOSSGIS. Onderweg vraagt de app elke paar minuten het verkeer langs je route op. We slaan je route en je locatie niet op. De app gebruikt je locatie met het scherm uit alleen zolang de navigatie of Meerijden loopt. | When you start a route, your start, stops and destination go to our server, which requests the route from FOSSGIS. During the trip the app requests traffic along your route every few minutes. We do not store your route or location. The app only uses your location with the screen off while navigation or Meerijden is running. |
| Routeplanner / Route planner | De app vraagt de route op bij Apple Kaarten. | De app vraagt de route op bij Apple Kaarten. Om snelladers te vinden stuurt de app een vereenvoudigde lijn van de route naar onze server. Die bewaren we niet. | The app requests the route from Apple Maps. To find fast chargers, the app sends a simplified line of the route to our server. We do not store it. |
| Thuis en Werk / Home and Work | (ontbreekt) | Vul je bij Thuis of Werk een adres in, dan zoekt Apple de plek erbij. Het adres zelf blijft op je toestel. | When you enter an address for Home or Work, Apple looks up the place. The address itself stays on your device. |
| Meerijden | (ontbreekt) | De app stuurt ongeveer elke minuut of elke 4 kilometer je plek en rijrichting naar onze server. Die stuurt het verkeer in de buurt terug. We bewaren je plek niet. | About every minute or every 4 kilometres, the app sends your position and direction to our server, which returns nearby traffic. We do not store your position. |
| Melden wat je ziet / Reporting | (ontbreekt) | Van een melding op de weg bewaren we het soort, de plek, de rijrichting en de tijd, met een code die niet naar jou te herleiden is. Anderen zien het soort, de plek, de tijd en het aantal melders. Na 24 uur wissen we de melding. Tegen misbruik gebruiken we een versleutelde vorm van je IP-adres die elke dag verandert. | For a report on the road we store the type, place, direction and time, with a code that cannot be traced back to you. Others see the type, place, time and number of reporters. We delete the report after 24 hours. To prevent abuse we use an encrypted form of your IP address that changes every day. |

## Nagekeken in de code (30-12-2026)

| Punt | Uitkomst |
| --- | --- |
| Meldingen binnen 24 uur weg | klopt: de server wist na 23 uur, elke minuut via de cron (`weg.php`). De cronjob moet dus echt elke minuut lopen |
| Plek bij parkeren in het adres | opgelost: het is nu `POST /parkeren` |
| `PrivacyInfo.xcprivacy` | noemt Device ID, Other Data Types, Precise Location en Other User Content, alles niet gekoppeld |
| Limiet bij flitsers | alleen als die bekend is. Een snelheidscontrole die een gebruiker meldt heeft er geen. De reviewnotities zeiden "elke waarschuwing" en zijn aangepast |
| Melden "met één tik" | het zijn er twee: Melden en daarna de soort. Die belofte is geschrapt |
| Drie routes | hooguit drie. Soms is er maar één |
| Thuis en Werk | nieuw: straat, huisnummer en plaats, of zoeken. Toegevoegd |
| Verkeerslichten met tijden, ambulances, CarPlay-navigatie | staan nergens in de teksten |
| Autolijst | 748 modellen, dus "ruim 700" klopt |
| Snelladers buiten Nederland | 20 landen in de lijst, dus "twintig" klopt |

## Openstaand voordat dit naar Apple gaat

1. Kijk of de webhost de inhoud van aanvragen niet logt. Dat kan niet uit de code blijken.
2. Schermafbeeldingen: laat flitspalen alleen zien met de maximumsnelheid erbij, en alleen met een plek in Nederland. In het voorstel staan ze op geen enkel beeld.
3. De Engelse naam van Meerijden staat hier als "ride along". De app zelf is alleen in het Nederlands.
4. Telefoonnummer en e-mailadres voor de beoordelaar vul je zelf in App Store Connect in.
