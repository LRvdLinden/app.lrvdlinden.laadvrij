#!/usr/bin/env python3
# © 2026 PixelForges. Alle rechten voorbehouden.
# Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
# worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande
# schriftelijke toestemming.
# Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl
#
# © 2026 PixelForges. All rights reserved.
# This code (in whole or in part) is the property of PixelForges and may not be
# copied, reused, modified or distributed without prior written permission.
# Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
"""Maakt de pagina's van laadvrij.lrvdlinden.app in website/ (kop, voet en meta op één plek).  python3 tools/bouw_site.py"""
import json, pathlib
W = pathlib.Path(__file__).resolve().parent.parent / "website"
URL = "https://laadvrij.lrvdlinden.app"
EIG = """<!--
© 2026 PixelForges. Alle rechten voorbehouden.
Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande
schriftelijke toestemming.
Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl

© 2026 PixelForges. All rights reserved.
This code (in whole or in part) is the property of PixelForges and may not be
copied, reused, modified or distributed without prior written permission.
Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
-->"""
LR = '<svg width="52" height="52" viewBox="0 0 512 512" aria-hidden="true"><rect width="512" height="512" rx="116" fill="#121726"/><path d="M132 146V370H232M292 370V146H340A62 62 0 0 1 340 270H292M338 270L390 370" fill="none" stroke="#fff" stroke-width="46" stroke-linecap="round" stroke-linejoin="round"/><circle cx="404" cy="126" r="34" fill="#4C6BFF"/></svg>'
ROBOT = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0 5-5m-5 5-5-5M4 20h16"/></svg>'
POP = '<g fill="#9B6BFF"><path d="M18 22.5C18 15 23.4 9.5 30.5 9.5S43 15 43 22.5Z"/><rect x="18" y="24.5" width="25" height="18" rx="2"/><rect x="11.5" y="24.5" width="5" height="17" rx="2.5"/><rect x="44.5" y="24.5" width="5" height="17" rx="2.5"/><rect x="22" y="39" width="5.5" height="9" rx="2.5"/><rect x="33.5" y="39" width="5.5" height="9" rx="2.5"/><path d="M22.5 11L19.5 5M38.5 11L41.5 5" fill="none" stroke="#9B6BFF" stroke-width="2" stroke-linecap="round"/><circle cx="25.5" cy="17" r="1.1" fill="#090909"/><circle cx="35.5" cy="17" r="1.1" fill="#090909"/></g>'
HOMEY_URL = "https://homey.app/a/app.lrvdlinden.laadvrij/test/"
WINKELS = f'''<div class="winkels"><span class="winkel" role="img" aria-label="App Store: binnenkort"><img src="/assets/app-store-badge.svg" width="165" height="55" alt=""><span class="binnenkort-pil">Binnenkort</span></span>
<a class="winkel" href="/android/" aria-label="Download voor Android (APK)" data-klik="android_click" data-pf="android"><svg width="164" height="55" viewBox="0 0 246 82" aria-hidden="true"><rect x="1" y="1" width="244" height="80" rx="11" fill="#080808" stroke="#b8b8b8" stroke-width="1.5"/><g transform="translate(10 7) scale(1.3)">{POP}</g><text x="85" y="31" fill="#fff" font-family="Arial, Helvetica, sans-serif" font-size="14.5">Download voor</text><text x="85" y="62" fill="#fff" font-family="Arial, Helvetica, sans-serif" font-size="32" font-weight="600" letter-spacing="-0.6">Android</text></svg></a>
<a class="winkel" href="{HOMEY_URL}" target="_blank" rel="noopener"><img src="/assets/homey/works-with-homey.png" width="139" height="55" alt="Works with Homey"></a></div>'''
def tel(naam, alt, klas=""): return f'<div class="tel {klas}"><img src="/assets/app/{naam}.webp" width="600" height="1299" alt="{alt}"></div>'

def kruimel(naam, pad):
    d = {"@context": "https://schema.org", "@type": "BreadcrumbList", "itemListElement": [{"@type": "ListItem", "position": 1, "name": "Laadvrij", "item": URL + "/"}, {"@type": "ListItem", "position": 2, "name": naam, "item": f"{URL}/{pad}/"}]}
    return f'<script type="application/ld+json">{json.dumps(d, ensure_ascii=False)}</script>'

def pagina(pad, titel, oms, inhoud, extra="", index=True, og="laadvrij", ogalt="Laadvrij: een melding zodra je laadpaal vrij is."):
    canon = URL + "/" + (pad + "/" if pad else "")
    canonical = f'<link rel="canonical" href="{canon}">' if index else ""
    html = f'''<!doctype html>
{EIG}
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{titel}</title>
<meta name="description" content="{oms}">
<meta name="robots" content="{'index, follow, max-image-preview:large, max-snippet:-1' if index else 'noindex'}">
{canonical}
<meta name="author" content="Léon van der Linden">
<meta name="application-name" content="Laadvrij">
<meta name="apple-mobile-web-app-title" content="Laadvrij">
<meta name="format-detection" content="telephone=no">
<meta name="theme-color" content="#F6F4FB">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Laadvrij">
<meta property="og:locale" content="nl_NL">
<meta property="og:title" content="{titel}">
<meta property="og:description" content="{oms}">
<meta property="og:url" content="{canon}">
<meta property="og:image" content="{URL}/og/{og}.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:alt" content="{ogalt}">
<meta name="twitter:image:alt" content="{ogalt}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{titel}">
<meta name="twitter:description" content="{oms}">
<meta name="twitter:image" content="{URL}/og/{og}.jpg">
<link rel="icon" href="/favicon.ico" sizes="32x32"><link rel="icon" href="/favicon.svg" type="image/svg+xml"><link rel="apple-touch-icon" href="/apple-touch-icon.png"><link rel="manifest" href="/site.webmanifest">
<link rel="preload" href="/assets/fonts/bricolage.woff2" as="font" type="font/woff2" crossorigin>
<script>document.documentElement.className="js"</script>
<link rel="stylesheet" href="/assets/site.css?v=9"><link rel="stylesheet" href="/assets/consent.css?v=9">
<script src="/assets/site.js?v=9" defer></script><script src="/assets/consent.js?v=9" defer></script>
{extra}
</head>
<body>
<a class="skip" href="#inhoud">Naar de inhoud</a>
<div class="balk"><ul class="w"><li class="vink">Gratis, zonder reclame</li><li class="vink">Geen account nodig</li><li class="vink">iPhone, iPad, Apple Watch, Android en Homey</li></ul></div>
<header><div class="w"><a class="merk" href="/"><img src="/assets/icon-192.png" alt="" width="40" height="40">Laadvrij</a>
<nav aria-label="Hoofdmenu"><ul><li><a href="/#live">Live proberen</a></li><li><a href="/#functies">Functies</a></li><li><a href="/#navigatie">Navigatie</a></li><li><a href="/#reis">Op reis</a></li><li><a href="/#vragen">Vragen</a></li><li><a class="knop" href="/#download">Download</a></li></ul></nav></div></header>
<main id="inhoud">
{inhoud}
</main>
<footer><div class="w"><div class="k"><div><a class="merk" href="/"><img src="/assets/icon-192.png" alt="" width="40" height="40">Laadvrij</a>
<p style="margin-top:14px;color:var(--grijs);max-width:38ch">Een melding zodra er een plek vrijkomt bij jouw openbare laadpaal.</p>
<a class="meer" href="https://lrvdlinden.app" style="text-decoration:none">{LR}<span><b>Meer apps van de ontwikkelaar</b><small>Apps voor iPhone, iPad, Apple TV en Homey</small></span></a></div>
<div><h3>Laadvrij</h3><ul><li><a href="/#live">Live proberen</a></li><li><a href="/#functies">Functies</a></li><li><a href="/#download">Download</a></li><li><a href="/android/">Android installeren</a></li><li><a href="/#homey">Laadvrij voor Homey</a></li></ul></div>
<div><h3>Hulp</h3><ul><li><a href="/support/">Support</a></li><li><a href="https://lrvdlinden.app/contact">Contact</a></li><li><a href="/#vragen">Veelgestelde vragen</a></li><li><a href="/privacy/">Privacy</a></li><li><button type="button" data-consent-open>Cookie-instellingen</button></li></ul></div></div>
<p class="eind">Gegevens: <a href="https://www.ndw.nu">NDW</a>, © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap-bijdragers</a> en <a href="https://github.com/KilowattApp/open-ev-data">Open EV Data</a>. <a href="/support/#bronnen">Alle bronnen</a><br>© 2026 Laadvrij · PixelForges</p></div></footer>
</body></html>
'''
    doel = W / pad / "index.html" if pad != "404" else W / "404.html"
    doel.parent.mkdir(parents=True, exist_ok=True); doel.write_text(html, encoding="utf-8")

PAAL = '''<svg class="paal" viewBox="0 0 330 500" fill="none" aria-hidden="true">
<circle class="gloed" cx="206" cy="196" r="34" fill="#CDF24E"/>
<rect x="70" y="60" width="190" height="420" rx="42" fill="#1C1533"/><rect class="lamp" x="98" y="92" width="134" height="20" rx="10" fill="#FF9A4D"/>
<path class="kabel" d="M124 216C60 250 8 300 14 400 18 460-10 474-60 476" stroke="#9A3F00" stroke-width="17"/>
<circle cx="124" cy="196" r="34" fill="#FF9A4D"/><circle class="ring" cx="206" cy="196" r="34" fill="#FF9A4D"/>
<g class="gaatjes"><circle cx="206" cy="196" r="23" fill="#1C1533"/><g fill="#CDF24E"><circle cx="199" cy="185" r="3"/><circle cx="213" cy="185" r="3"/><circle cx="193" cy="196" r="4"/><circle cx="206" cy="196" r="4"/><circle cx="219" cy="196" r="4"/><circle cx="199" cy="207" r="4"/><circle cx="213" cy="207" r="4"/></g></g>
<rect x="109" y="182" width="30" height="50" rx="13" fill="#9A3F00"/><g class="los"><path d="M206 222C290 252 322 310 312 400 306 460 330 474 390 476H760" stroke="#9A3F00" stroke-width="17"/><rect x="191" y="182" width="30" height="50" rx="13" fill="#9A3F00"/></g></svg>'''
KAART = '''<svg viewBox="0 0 520 270" width="100%" height="100%" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="520" height="270" fill="#ECEAF2"/><path d="M370 0H520V120L400 130Z" fill="#CBE5D6"/><path d="M0 236C120 206 220 256 340 232S460 226 520 240V270H0Z" fill="#C5DDEA"/><g stroke="#fff" stroke-linecap="round"><path d="M-10 90L540 128" stroke-width="18"/><path d="M130 -10L100 240" stroke-width="14"/><path d="M330 -10L300 240" stroke-width="14"/><path d="M-10 190L540 200" stroke-width="11"/></g>
<circle class="hier" cx="216" cy="152" r="24" fill="#2A6FDB"/><circle cx="216" cy="152" r="10" fill="#2A6FDB" stroke="#fff" stroke-width="4"/>
<g font-family="Figtree,sans-serif" font-weight="700" font-size="19" text-anchor="middle"><g class="pin" style="--i:0"><path d="M112 118l-11-15h22z" fill="#9A3F00"/><circle cx="112" cy="82" r="22" fill="#FFE6D1" stroke="#9A3F00" stroke-width="4"/><text x="112" y="89" fill="#9A3F00">0</text></g><g class="pin" style="--i:1"><path d="M312 134l-11-15h22z" fill="#5B2CC9"/><circle cx="312" cy="97" r="25" fill="#5B2CC9"/><text x="312" y="104" fill="#fff">2</text></g><g class="pin" style="--i:2"><path d="M424 214l-11-15h22z" fill="#5B2CC9"/><circle cx="424" cy="177" r="25" fill="#5B2CC9"/><text x="424" y="184" fill="#fff">1</text></g></g></svg>'''
BAND = [("Lindelaan 12: 1 van 2 vrij", 1), ("Stationsplein: bezet", 0), ("Beukstraat 3: 2 van 2 vrij", 1), ("Parkweg 40: bezet", 0), ("Esdoornplein: 1 van 2 vrij", 1), ("Marktstraat 8: 2 van 4 vrij", 1), ("Havenkade: bezet", 0)]
band = "".join(f'<li{"" if v else " class=b"}><i></i>{t}</li>' for t, v in BAND)
DRUKTE = [34, 30, 26, 24, 20, 24, 32, 46, 68, 86, 94, 90, 84, 76]  # voorbeeld, 9 tot en met 22 uur
VRAGEN = [
 ("Wat kost Laadvrij?", "Niets. Laadvrij is gratis, zonder reclame en zonder abonnement."),
 ("Welke laadpalen staan erin?", "De openbare laadpalen in Nederland die hun gegevens aanleveren bij het Nationaal Dataportaal Wegverkeer (NDW). Ook palen van kleinere aanbieders staan erin, zolang zij hun status doorgeven. Alle grote snellaadnetwerken doen mee. Mis je een paal, dan is dat meestal een lader bij een bedrijf, hotel of parkeergarage waarvan de eigenaar niets doorgeeft."),
 ("Werkt Laadvrij met Homey?", "Ja, met Homey Pro. Je laadpaal wordt een apparaat in Homey, je zet meerdere palen in je straat samen als één groep, of je volgt alle palen in de buurt en ziet welke vrije het goedkoopst is. Er zijn Flowkaarten en zeven widgets voor je dashboard. De Homey-app installeer je nu nog als testversie."),
 ("Kan ik meerdere palen tegelijk volgen?", "Ja. Zet tot 20 palen in je straat samen in een groep. Je ziet dan in één oogopslag of er ergens plek is, en je krijgt één melding zodra er een plek vrijkomt."),
 ("Hoe actueel is de status?", "Dat bepaalt de aanbieder van de paal. De grote aanbieders melden een wijziging meestal binnen een paar minuten, sommige kleine lopen uren of dagen achter. Laadvrij toont daarom altijd wanneer de status voor het laatst is gewijzigd."),
 ("Waar komt de verwachte drukte vandaan?", "Uit onze eigen metingen. Elk half uur kijken we bij alle openbare palen hoeveel plekken bezet zijn. De grafiek is het gemiddelde per dag en uur. Zijn er nog te weinig metingen, dan laten we dat uur leeg."),
 ("Hoe snel krijg ik de melding?", "Op iPhone en iPad controleert onze server je paal elke minuut. Op Android controleert de app zelf elke minuut zolang je op een plek wacht, en ongeveer elk kwartier voor je vaste paal."),
 ("Kan ik een plek reserveren?", "Nee. Laadvrij vertelt je dat een plek vrij is, maar houdt hem niet voor je vast. Iemand anders kan je voor zijn."),
 ("Kan ik met Laadvrij betalen of het laden starten?", "Nee, dat doe je zoals je gewend bent, met je laadpas of de app van je aanbieder."),
 ("Klopt het tarief?", "Laadvrij toont het tarief dat de paal zelf opgeeft bij NDW. Je laadpas kan een ander tarief of starttarief rekenen. Kijk bij twijfel in de app van je laadpas."),
 ("Hoe nauwkeurig is de routeplanner?", "Het is een schatting. Laadvrij rekent met de accu, het verbruik en de laadsnelheid van jouw auto. Wind, je snelheid en de temperatuur maken verschil. Zet je kou aan, dan rekent de app met 20% extra verbruik."),
 ("Werkt de navigatie ook in het buitenland?", "Ja, je kunt naar elk adres navigeren. Live files en ongevallen tonen we in Nederland en Duitsland. Snelladers langs de route staan erin voor Nederland en twintig andere Europese landen. Of een lader vrij is, weten we alleen in Nederland."),
 ("Werkt Laadvrij met Android Auto en CarPlay?", "Met CarPlay zoek je een vrije paal en open je de route in Apple Kaarten. Onze eigen navigatie mag pas op CarPlay als Apple daar toestemming voor geeft. Android Auto toont normaal alleen apps uit Google Play. Heb je de APK van onze site, zet dan in de ontwikkelaarsinstellingen van Android Auto “Onbekende bronnen” aan."),
 ("Mijn auto staat er niet bij, wat nu?", "Vul hem zelf in. Je hebt de bruikbare accu in kWh, het verbruik per 100 km en het maximale laadvermogen nodig. Die staan in je instructieboekje of op de site van de fabrikant."),
 ("Waar gaat een storingsmelding heen?", "Andere gebruikers van Laadvrij zien je melding 72 uur bij de paal. De aanbieder krijgt hem niet. Zit je kabel vast of is er gevaar, bel dan het nummer dat op de paal staat."),
 ("Heb ik een account nodig?", "Nee. Je favoriete palen staan op je eigen toestel. Op Apple-apparaten gaan ze via je eigen iCloud mee naar je iPad en Apple Watch."),
]
REIZEN = [("Route 1", "4 u 36", "2 stops, 36 min laden"), ("Route 2", "4 u 48", "2 stops, 41 min laden"), ("Route 3", "5 u 02", "3 stops, 47 min laden")]
HPAAL = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#fff" d="M7 21V6a3 3 0 0 1 3-3h4a3 3 0 0 1 3 3v15z"/><circle cx="12" cy="10.5" r="3" fill="#5B2CC9"/><circle cx="12" cy="10.5" r="1.4" fill="#CDF24E"/></svg>'
def hkaart(tekst, i, ok=True, wie="Lindelaan 12"): return f'<li class="hk" style="--i:{i}"><i class="hp">{HPAAL}</i><span><small>{wie}</small>{tekst}</span>{"<em></em>" if ok else ""}</li>'
# echte Flowkaarten uit homey/.homeycompose/flow
HOMEY = f"""<section id="homey" style="padding-top:0"><div class="w"><div class="homey r"><div class="ht"><h2>Werkt met Homey</h2><p>Zet je laadpaal, je straat of de hele buurt als apparaat in Homey. Laat een lamp knipperen zodra er één vrij is, of een speaker vertellen waar je terechtkunt.</p>
<ul class="lijst"><li class="vink">Meerdere palen samen als één groep</li><li class="vink">Flows op vrij, vol, stekkertype, prijs en storing</li><li class="vink">Prijs per kWh, starttarief en prijs per minuut</li><li class="vink">Vind de goedkoopste vrije paal in de buurt</li><li class="vink">Zeven widgets voor je dashboard</li></ul>
<div class="hknop"><a class="knop" href="{HOMEY_URL}" target="_blank" rel="noopener"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7.5 10.5 12 15l4.5-4.5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>Install on Homey</a>
<a class="hbadge" href="{HOMEY_URL}" target="_blank" rel="noopener"><img src="/assets/homey/works-with-homey.png" width="137" height="54" alt="Works with Homey" loading="lazy"></a></div>
<p class="hnoot">Voor Homey Pro. Je installeert nu de testversie.</p></div>
<div class="hflow" role="img" aria-label="Voorbeeld van een Homey-Flow. Als alle palen in de groep vol zijn, en het op dit uur meestal druk is, dan zoekt Laadvrij de dichtstbijzijnde vrije laadpaal en krijg je een seintje als er een plek vrijkomt."><div aria-hidden="true">
<b class="hs">Als...</b><ul>{hkaart("Alle palen in de groep zijn <b>vol</b>", 0, False, "Mijn straat")}</ul><i class="pijl"></i>
<b class="hs">En...</b><ul>{hkaart("Het is op dit uur meestal <b>druk</b>", 1)}</ul><i class="pijl"></i>
<b class="hs">Dan...</b><ul>{hkaart("Zoek de dichtstbijzijnde <b>vrije laadpaal</b>", 2)}{hkaart("Waarschuw mij als er een <b>plek vrijkomt</b>", 3)}</ul></div></div></div></div></section>"""

def pl(d): return f'<svg viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="3.8" stroke-linecap="round" stroke-linejoin="round"><path d="{d}"/></svg>'
P_RECHT, P_SCHUIN, P_LINKS = "M16 28V5M8 13l8-8 8 8", "M11 28V18L23 6M13 5.500h11v11", "M24 28V17a5 5 0 0 0-5-5H6M13 5l-7 7 7 7"
P_BLIKSEM = '<svg viewBox="0 0 32 32"><path fill="currentColor" d="M18.500 3 6 18.500h8.500L13 29l13-16.500h-9z"/></svg>'
NAVI = f"""<section id="navigatie" style="padding-top:0"><div class="w"><div class="kop r"><h2>Navigeer in Laadvrij zelf</h2><p>Tik op een paal of zoek een adres en rijd weg. Laadvrij vertelt welke rijstrook je nodig hebt en rijdt om als er een file staat.</p></div>
<div class="rit r" id="rit" data-fase="afrit"><canvas role="img" aria-label="Animatie van de navigatie: je wisselt van rijstrook, neemt de afslag, rijdt om voor een file en komt aan bij een vrije laadpaal"></canvas>
<div class="rs" aria-hidden="true"><div class="rs-boven"><div class="rs-kaart"><div class="rs-rij"><i class="rs-pijl"><b class="p-afrit">{pl(P_SCHUIN)}</b><b class="p-door">{pl(P_RECHT)}</b><b class="p-links">{pl(P_LINKS)}</b><b class="p-doel">{P_BLIKSEM}</b></i><div><strong class="rs-af">250 m</strong><span class="rs-kop">Neem afslag 8</span><span class="rs-regel"><em>A28</em><span class="rs-sub">Amersfoort</span></span></div></div>
<div class="rs-stroken"><i>{pl(P_RECHT)}</i><i>{pl(P_RECHT)}</i><i>{pl(P_RECHT)}</i><i class="goed">{pl(P_SCHUIN)}</i></div></div>
<div class="rs-pil"><i></i>File over 300 m</div></div>
<div class="rs-onder"><div class="rs-aankomst"><strong class="rs-tijd">18:28</strong><span class="rs-rest">8 min, 7,2 km</span></div><div class="rs-voorstel"><strong>4 minuten sneller</strong><span>Via Lindelaan. We rijden zo om, tenzij je blijft.</span><b>Rijd om</b></div></div>
<div class="rs-snel"><i class="rs-max">100</i><span><b class="rs-kmu">100</b>km/u</span></div></div>
<button type="button" id="ritknop" aria-label="Animatie pauzeren"></button></div>
<ul class="ritpunten"><li class="r" style="--i:0"><h3>Rijstroken en afslagen</h3><p>Je ziet en hoort op tijd welke strook je nodig hebt, ook bij een rood kruis boven de weg.</p></li><li class="r" style="--i:1"><h3>Live verkeer</h3><p>Files, ongevallen, pech en wegwerk in Nederland en Duitsland. Scheelt een andere weg minstens 3 minuten, dan rijden we om.</p></li><li class="r" style="--i:2"><h3>Laadstops onderweg</h3><p>Vul in hoe vol je accu is. Met het verbruik van jouw auto weet Laadvrij of je het haalt en waar je bijlaadt.</p></li><li class="r" style="--i:3"><h3>Ook over de grens</h3><p>Navigeer naar elk adres. Snelladers langs de weg staan erin voor Nederland en twintig andere landen in Europa.</p></li></ul></div></section>"""

REIS = f"""<section id="reis" style="padding-top:0"><div class="w"><div class="reis r"><div class="rt"><h2>Op reis weet je waar je stopt</h2><p>De routeplanner rekent met jouw auto. Je ziet vooraf bij welke snelladers je stopt, hoelang je daar staat en hoe vol je accu dan is.</p>
<ul class="lijst"><li class="vink">Kies je auto en hoe vol de accu is bij vertrek</li><li class="vink">Vergelijk tot drie routes op reistijd en laadtijd</li><li class="vink">Zie bij elke stop of er nu plek is</li><li class="vink">Start de route met alle stops in de app zelf</li></ul>
<p class="kp">Met CarPlay vind je een vrije paal op het scherm van je auto. De route opent daar nog in Apple Kaarten.</p></div>
<div class="reisbeeld" id="reisbeeld"><div class="rkop"><b>335 km</b><span>Voorbeeld</span></div>
<svg viewBox="0 0 520 400" aria-hidden="true"><g class="wegen"><path d="M-10 120C90 150 160 60 300 -10M-10 250C120 240 250 260 530 190M210 410C230 300 200 180 240 -10M400 410C380 280 410 160 380 -10"/></g>
<path class="spook" d="M52 350C96 286 150 322 192 262S250 190 318 186 402 112 468 52"/><path class="spook" d="M52 350C150 372 268 350 334 284S438 176 468 52"/><path class="spook" d="M52 350C34 268 62 180 132 138S292 116 352 88 432 60 468 52"/>
<path class="gekozen" d="M52 350C96 286 150 322 192 262S250 190 318 186 402 112 468 52"/><g id="rstops"></g>
<circle cx="52" cy="350" r="12" class="begin"/><g class="vlag"><circle cx="468" cy="52" r="15"/><circle cx="468" cy="52" r="6"/></g>
<g id="rauto"><rect x="-19" y="-11" width="38" height="22" rx="8"/><path d="M4-7h5q4 7 0 14H4zM-12-7h4V7h-4q-3-7 0-14z"/></g></svg>
<div class="accu" aria-hidden="true"><div class="cel"><i></i></div><div><strong>70%</strong><span>Vertrek</span></div></div>
<div class="keuze" role="group" aria-label="Kies een voorbeeldroute">{"".join(f'<button type="button" aria-pressed="{"true" if i == 0 else "false"}"><b>{b}</b><span>{c}</span></button>' for i, (a, b, c) in enumerate(REIZEN))}</div></div></div></div></section>"""
QR = "".join(f'<rect x="{x}" y="{y}" width="1" height="1"/>' for y in range(17) for x in range(17) if (x * 7 + y * 11 + x * y * 5) % 9 in (0, 2, 5, 7) and not ((x < 6 or x > 10) and y < 6 or x < 6 and y > 10))
OOG = "".join(f'<path fill-rule="evenodd" d="M{x} {y}h5v5h-5zM{x+1} {y+1}v3h3v-3z"/><rect x="{x+1.75}" y="{y+1.75}" width="1.5" height="1.5"/>' for x, y in ((0, 0), (12, 0), (0, 12)))
AUTOS = [("Volvo EX30 Single Motor", "49 kWh"), ("Kia e-Niro", "64 kWh"), ("Tesla Model 3 RWD", "62 kWh"), ("Renault Zoe ZE50", "52 kWh"), ("Peugeot e-208", "46 kWh")]
index = f'''
<div class="w hero"><div><h1>Een melding zodra je laadpaal <em>vrij is</em></h1>
<p class="in">Laadvrij houdt jouw openbare laadpaal in de gaten. Komt er een plek vrij, dan weet je het meteen.</p>
<ul class="lijst"><li class="vink">Zie vanaf de bank of er een plek vrij is</li><li class="vink">Is hij bezet? Dan tipt Laadvrij een paal in de buurt</li><li class="vink">Het tarief per kWh staat er al bij</li></ul>
{WINKELS}</div>
<div class="toneel" id="toneel" role="img" aria-label="Animatie: een bezette laadpaal komt vrij en je krijgt een melding">
<div class="woord" aria-hidden="true"><span class="b">Bezet</span><span class="v">Vrij</span></div>{PAAL}
<div class="melding" aria-hidden="true"><img src="/assets/icon-192.png" alt="" width="46" height="46"><div><b>Je laadpaal is vrij</b><span>Er is nu 1 plek vrij bij Lindelaan 12.</span></div><time>nu</time></div></div></div>
<div class="band" aria-hidden="true"><ul>{band}{band}</ul></div>

<section id="live"><div class="w"><div class="live r"><div><h2>Probeer het met je eigen straat</h2><p>Typ een straat en plaats, of een postcode. Je ziet live welke palen in de buurt vrij zijn.</p>
<form class="zoek" id="zoek"><label class="vh" for="adres">Straat en plaats, of postcode</label><input id="adres" name="adres" autocomplete="street-address" placeholder="Straat en plaats of postcode" required maxlength="90"><button class="knop limoen" type="submit">Bekijk</button></form></div>
<div class="uitslag" aria-live="polite"><h3 id="palenkop">Zo ziet het eruit</h3><ul id="palen"><li style="--i:0"><div class="bol nul">0</div><div><b>Lindelaan 12</b><span>Bezet</span></div><em>220 m</em></li><li style="--i:1"><div class="bol">2</div><div><b>Beukstraat 3</b><span>2 van 2 vrij</span></div><em>410 m</em></li><li style="--i:2"><div class="bol">1</div><div><b>Esdoornplein</b><span>1 van 2 vrij</span></div><em>480 m</em></li></ul><p class="bron" id="bron">Dit is een voorbeeld. Vul je eigen straat in voor de echte stand.</p></div></div></div></section>

<section id="kaart" style="padding-top:0"><div class="w duo"><div class="r"><h2>Alle openbare palen op één kaart</h2><p>Zie per paal hoeveel plekken vrij zijn, of schakel over naar prijzen. De goedkoopste vrije paal in beeld springt eruit.</p>
<ul class="lijst"><li class="vink">Filter op stekker, vermogen en aanbieder</li><li class="vink">Reken uit wat een laadbeurt ongeveer kost</li><li class="vink">Tik op een paal en begin direct met navigeren</li><li class="vink">Op iPhone en iPad met Apple Kaarten, met de route in 3D</li></ul></div>
<div class="tellen r">{tel("kaart-prijs", "De kaart in Laadvrij met prijzen per kWh, de goedkoopste paal is gemarkeerd", "a")}{tel("kaart-paal", "Een gekozen laadpaal in Laadvrij met vermogen, vrije plekken en prijs", "b")}</div></div></section>

{NAVI}

{REIS}

<section style="padding-top:0"><div class="w"><div class="kop r"><h2>In een minuut ingesteld</h2></div><ol class="stappen" style="margin:0;padding:0;list-style:none">
<li class="r" style="--i:0"><div class="plaat">{KAART}</div><div class="t"><h3>Kies je paal</h3><p>Zoek je straat op de kaart en tik op de paal waar je meestal laadt.</p></div></li>
<li class="r" style="--i:1"><div class="plaat beeld" style="height:220px"><div class="dagen">{"".join(f'<span style="--i:{i}">{d}</span>' for i, d in enumerate(["Ma","Di","Wo","Do","Vr","Za","Zo"]))}</div></div><div class="t"><h3>Kies wanneer</h3><p>Alleen doordeweeks na het werk, of altijd. Buiten die uren blijft het stil.</p></div></li>
<li class="r" style="--i:2"><div class="plaat beeld perzik" style="height:220px"><div class="tip"><b>Je laadpaal is vrij</b>Er is nu 1 plek vrij bij Lindelaan 12.</div></div><div class="t"><h3>Ga laden</h3><p>Je krijgt een melding. Tik erop voor de route.</p></div></li></ol></div></section>

<section id="functies" style="padding-top:0"><div class="w"><div class="kop r"><h2>Alles draait om die ene vraag: is hij vrij?</h2><p>Daarom kun je het antwoord overal zien, ook zonder de app te openen.</p></div><div class="bento">
<article class="vak breed r" style="--i:0"><div class="beeld inkt"><div class="eiland"><div><span>Lindelaan 12</span><span>net gewijzigd</span></div><strong>1 plek vrij</strong><div class="st"><span class="a">1 bezet</span><span class="c">1 vrij</span></div></div></div><div class="t"><h3>Op je toegangsscherm</h3><p>Wacht je op een plek, dan staat de stand live op het toegangsscherm van je iPhone en in de Dynamic Island. Op Android zie je hem in je meldingen.</p></div></article>
<article class="vak breed r" style="--i:1"><div class="beeld"><div class="paar"><div class="horloge">Mijn paal<strong>Vrij</strong>Lindelaan 12<span>Route</span></div><div class="widget">Lindelaan 12<strong>1 vrij</strong><span>van 2 plekken</span></div></div></div><div class="t"><h3>Op je pols en beginscherm</h3><p>Een widget voor iPhone, iPad en Android, en een eigen app voor je Apple Watch.</p></div></article>
<article class="vak r" style="--i:0"><div class="beeld perzik" style="align-content:center"><div class="tip" style="opacity:.75"><b>Je laadpaal is vol</b>Alle plekken bij Lindelaan 12 zijn bezet.</div><div class="tip"><b>Wel vrij: Beukstraat 3</b>410 meter lopen</div></div><div class="t"><h3>Een tip als hij vol is</h3><p>Raakt je paal bezet, dan noemt Laadvrij de dichtstbijzijnde paal binnen 500 meter die nog vrij is.</p></div></article>
<article class="vak r" style="--i:1"><div class="beeld inkt"><div class="prijs"><span id="prijs">€ 0,37</span><small>per kWh</small></div></div><div class="t"><h3>Het tarief vooraf</h3><p>Zie wat de paal per kWh rekent voordat je erheen loopt, en of er een starttarief is.</p></div></article>
<article class="vak r" style="--i:2"><div class="beeld"><div class="golf" aria-hidden="true">{"".join(f'<i style="--i:{i}"></i>' for i in range(11))}</div><div class="zin">Is mijn laadpaal vrij?</div></div><div class="t"><h3>Vraag het aan Siri</h3><p>Zeg “Is mijn laadpaal vrij met Laadvrij” en je hoort het antwoord, ook in de auto.</p></div></article>
<article class="vak vol r"><div class="t"><h3>Kies je auto uit ruim 700 modellen</h3><p>Accu, verbruik en laadsnelheid staan er al bij. Zo past de geschatte laadtijd bij jouw auto, bij een paal in de straat en op reis. Staat hij er niet tussen, dan vul je hem zelf in.</p></div><div class="beeld"><div class="wiel" aria-hidden="true"><ul>{"".join(f"<li><b>{a}</b><span>{k}</span></li>" for a, k in AUTOS + AUTOS[:3])}</ul></div></div></article>
<article class="vak breed r" style="--i:0"><div class="beeld"><div class="drukte" role="img" aria-label="Voorbeeld van een staafgrafiek: rond 13 uur is het rustig, rond 19 uur druk"><div class="dkop"><b>Dinsdag</b><span>Voorbeeld</span></div><div class="staven">{"".join(f'<i style="--h:{h}%;--i:{i}"{" class=nu" if i == 9 else ""}></i>' for i, h in enumerate(DRUKTE))}</div><div class="uren"><span>9</span><span>12</span><span>15</span><span>18</span><span>21</span></div></div></div><div class="t"><h3>Verwachte drukte</h3><p>Zie per dag en per uur hoe vol een paal meestal is. We meten dat zelf, elk half uur. Bij een nieuwe paal duurt het even voordat de grafiek gevuld is.</p></div></article>
<article class="vak breed r" style="--i:1"><div class="beeld perzik"><div class="passen" aria-hidden="true"><div class="pas p1"><span>Laadpas werk</span><b>€ 0,41</b></div><div class="pas p2"><span>Mijn laadpas</span><b>€ 0,36</b><small>per kWh</small></div></div></div><div class="t"><h3>Je eigen laadpassen</h3><p>Zet je laadpassen in de app met het tarief dat jij betaalt. Dan zie je wat een laadbeurt met jouw pas kost, naast de prijs van de paal zelf.</p></div></article>
<article class="vak r" style="--i:0"><div class="beeld inkt"><div class="scan" aria-hidden="true"><svg viewBox="-1 -1 19 19" shape-rendering="crispEdges">{QR}{OOG}</svg><i></i></div></div><div class="t"><h3>Scan de paal</h3><p>Richt je camera op de QR-code van een laadpaal, of typ het paalnummer. Je ziet meteen prijs, vermogen en vrije plekken.</p></div></article>
<article class="vak r" style="--i:1"><div class="beeld perzik"><ul class="stuk" aria-hidden="true"><li>De paal laadt niet</li><li class="op">Kabel of stekker is stuk</li><li>De plek is geblokkeerd</li></ul></div><div class="t"><h3>Meld een storing</h3><p>Is een paal stuk? Tik aan wat er mis is. Andere gebruikers zien het 72 uur bij die paal en rijden er niet voor niets heen.</p></div></article>
<article class="vak r" style="--i:2"><div class="beeld"><ul class="wie" aria-hidden="true"><li>Allego<i></i></li><li>Fastned<i></i></li><li>Vattenfall<i></i></li></ul></div><div class="t"><h3>Alleen jouw aanbieder</h3><p>Heb je korting bij één aanbieder? Filter de kaart en je ziet alleen die palen. Het werkt ook in de routeplanner.</p></div></article>
</div></div></section>

{HOMEY}

<section id="vragen" style="padding-top:0"><div class="w" style="max-width:860px"><div class="kop r"><h2>Veelgestelde vragen</h2></div>{"".join(f'<details class="r"><summary>{v}</summary><p>{a}</p></details>' for v, a in VRAGEN)}</div></section>

<section id="download" style="padding-top:0"><div class="w"><div class="slot r"><h2>Loop niet meer voor niets</h2><p>Laadvrij is gratis voor iPhone, iPad, Apple Watch, Android en Homey Pro.</p>{WINKELS}
<svg viewBox="130 60 250 452" aria-hidden="true"><path d="M156 512V152a48 48 0 0 1 48-48h104a48 48 0 0 1 48 48v360z" fill="#5B2CC9"/><rect x="196" y="150" width="120" height="26" rx="13" fill="#CDF24E"/><circle cx="256" cy="278" r="62" fill="#1C1533"/><circle cx="256" cy="278" r="30" fill="#CDF24E"/></svg></div></div></section>
'''
ld = {"@context": "https://schema.org", "@graph": [
 {"@type": "WebSite", "url": URL + "/", "name": "Laadvrij", "inLanguage": "nl", "publisher": {"@type": "Person", "name": "Léon van der Linden", "url": "https://lrvdlinden.app"}},
 {"@type": "MobileApplication", "name": "Laadvrij", "alternateName": "Laadvrij: laadpaal melding", "url": URL + "/", "applicationCategory": "TravelApplication", "operatingSystem": "iOS 17, Android 8", "inLanguage": "nl", "image": URL + "/assets/icon-512.png",
  "description": "Een melding zodra er een plek vrijkomt bij jouw openbare laadpaal.", "offers": {"@type": "Offer", "price": "0", "priceCurrency": "EUR"}, "author": {"@type": "Person", "name": "Léon van der Linden", "url": "https://lrvdlinden.app"}},
 {"@type": "FAQPage", "mainEntity": [{"@type": "Question", "name": v, "acceptedAnswer": {"@type": "Answer", "text": a}} for v, a in VRAGEN]}]}
pagina("", "Laadvrij | Melding zodra je openbare laadpaal vrij is", "Zie live of jouw openbare laadpaal vrij is en krijg een melding zodra er een plek vrijkomt. Gratis voor iPhone, iPad, Apple Watch en Android.", index,
       f'<script src="/assets/navi.js?v=9" defer></script><script type="application/ld+json">{json.dumps(ld, ensure_ascii=False)}</script>')

AND_LD = {"@context": "https://schema.org", "@graph": [
 {"@type": "MobileApplication", "name": "Laadvrij voor Android", "url": URL + "/android/", "operatingSystem": "Android 8.0 of nieuwer", "applicationCategory": "TravelApplication", "inLanguage": "nl", "image": URL + "/og/android.jpg", "offers": {"@type": "Offer", "price": "0", "priceCurrency": "EUR"}, "author": {"@type": "Person", "name": "Léon van der Linden", "url": "https://lrvdlinden.app"}},
 {"@type": "BreadcrumbList", "itemListElement": [{"@type": "ListItem", "position": 1, "name": "Laadvrij", "item": URL + "/"}, {"@type": "ListItem", "position": 2, "name": "Android", "item": URL + "/android/"}]}]}
pagina("android", "Laadvrij voor Android: gratis APK downloaden | Laadvrij", "Download Laadvrij voor Android als gratis APK: zie of je laadpaal vrij is, krijg een melding en vergelijk prijzen. Zonder reclame en zonder account.", f'''<div class="w apagina"><nav class="kruimel" aria-label="Kruimelpad"><a href="/">Laadvrij</a> › <span aria-current="page">Android</span></nav>
<div class="ahero"><div><h1>Laadvrij voor Android <em>je laadpaal, op zak</em></h1><p class="in">Zie of je openbare laadpaal vrij is, krijg een melding zodra er een plek vrijkomt en vind de goedkoopste paal in de buurt. Gratis, zonder reclame en zonder account.</p>
<a class="knop" data-apk hidden href="/download/laadvrij.apk" download data-klik="download_click" data-pf="android">{ROBOT}Download voor Android (APK)</a><span class="stil" data-geen-apk>De download staat hier binnenkort</span>
<dl class="feiten"><div><dt>Versie</dt><dd data-f="versie">Binnenkort</dd></div><div><dt>Grootte</dt><dd data-f="grootte">Nog niet bekend</dd></div><div><dt>Gepubliceerd</dt><dd data-f="datum">Nog niet</dd></div><div><dt>Vereist</dt><dd>Android 8.0 of nieuwer</dd></div><div class="vol"><dt>Wat is nieuw</dt><dd data-f="nieuw">Navigeren in de app, met rijstroken, live verkeer en laadstops onderweg.</dd></div><div class="vol" data-apk hidden><dt>SHA-256-controlegetal</dt><dd class="sha" data-f="sha"></dd></div></dl></div>
{tel("paal-vrij", "Laadvrij op Android: de vaste laadpaal heeft 1 van 2 plekken vrij", "schuin")}</div>
<h2>Wat de app doet</h2><div class="kaartjes"><div class="kaartje r" style="--i:0"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="3" width="10" height="18" rx="2"/><path d="M8 8h4M15 11h2a2 2 0 0 1 2 2v3a1.5 1.5 0 0 0 3 0V9l-3-3"/></svg></div><h3>Mijn paal</h3><p>Je vaste laadpaal staat groot in beeld: vrij of bezet, en wanneer dat voor het laatst veranderde.</p></div><div class="kaartje r" style="--i:1"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg></div><h3>Waarschuw mij</h3><p>Is hij bezet? De app kijkt elke minuut en geeft een seintje zodra er een plek vrijkomt, hooguit 8 uur lang.</p></div><div class="kaartje r" style="--i:2"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15M15 6v15"/></svg></div><h3>Kaart en filters</h3><p>Alle openbare palen in Nederland. Filter op vrije plekken, stekker, vermogen en aanbieder.</p></div><div class="kaartje r" style="--i:0"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6.5A7 7 0 1 0 18 17.5M3 10h9M3 14h9"/></svg></div><h3>Prijzen</h3><p>Zie wat een paal per kWh rekent en wat een laadbeurt ongeveer kost. De goedkoopste is gemarkeerd.</p></div><div class="kaartje r" style="--i:1"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/></svg></div><h3>Widget</h3><p>De stand van je vaste paal op je startscherm. Hij ververst ongeveer elk kwartier.</p></div><div class="kaartje r" style="--i:2"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="19" r="2.5"/><circle cx="18" cy="5" r="2.5"/><path d="M8.5 19H16a3.5 3.5 0 0 0 0-7H8a3.500 3.500 0 0 1 0-7h7.5"/></svg></div><h3>Routeplanner</h3><p>Kies je auto en vergelijk tot drie routes, met de laadstops en laadtijden erbij. Daarna start je de navigatie in de app.</p></div><div class="kaartje r" style="--i:0"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 8h3v3H8zM13 13h3v3h-3zM13 8h3M8 13v3"/></svg></div><h3>QR-code scannen</h3><p>Scan de code op een laadpaal of typ het paalnummer. Je ziet meteen de prijs en de vrije plekken.</p></div><div class="kaartje r" style="--i:1"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4 2.500 20h19zM12 10v4M12 17v.01"/></svg></div><h3>Storing melden</h3><p>Tik aan wat er mis is met een paal. Andere gebruikers zien je melding 72 uur.</p></div><div class="kaartje r" style="--i:2"><div class="ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></div><h3>Zonder account</h3><p>Geen reclame en geen account. Je palen en je locatie blijven op je telefoon.</p></div></div>
<h2>Installeren in vier stappen</h2><p class="noot">Laadvrij staat niet in Google Play. Je installeert de APK zelf vanaf deze pagina, dat duurt ongeveer een minuut.</p><ol class="vier"><li class="r" style="--i:0"><h3>Downloaden</h3><p>Open deze pagina op je telefoon en tik op Download voor Android. Je browser bewaart laadvrij.apk.</p></li><li class="r" style="--i:1"><h3>Onbekende apps toestaan</h3><p>Open het bestand. De eerste keer vraagt Android om toestemming: tik op Instellingen, zet Toestaan van deze bron aan en ga terug.</p></li><li class="r" style="--i:0"><h3>Installeren en openen</h3><p>Tik op Installeren en daarna op Openen. Google Play Protect kan eerst vragen de app te scannen, omdat hij niet uit Google Play komt. Dat is normaal.</p></li><li class="r" style="--i:1"><h3>Je paal kiezen</h3><p>Zoek je straat op de kaart, tik op de paal waar je meestal laadt en kies het hartje. Zet daarna bij Meldingen aan wat je wilt weten.</p></li></ol>
<p class="noot">Updates: de app meldt het als er een nieuwe versie is. Download hem hier opnieuw en installeer hem over de oude heen. Je palen en instellingen blijven staan. Elke versie is met dezelfde sleutel ondertekend.</p>
<h2>Goed om te weten</h2><p>Tik je op “Waarschuw mij als hij vrijkomt”, dan controleert de app je paal elke minuut en zie je dat in je meldingen. Voor je vaste paal bepaalt Android hoe vaak de app mag kijken, meestal elk kwartier. Komen meldingen te laat, zet dan accubesparing voor Laadvrij uit.</p>
<p>De app vraagt een paar keer per dag aan laadvrij.lrvdlinden.app welke versie de nieuwste is. Daar gaan geen persoonsgegevens bij mee. Meer lees je in de <a href="/privacy/">privacyverklaring</a>.</p>
<p class="noot">Vragen of feedback? Kijk bij <a href="/support/">Support</a>.</p></div>''', f'<script type="application/ld+json">{json.dumps(AND_LD, ensure_ascii=False)}</script>', og="android", ogalt="Laadvrij voor Android: gratis APK zonder reclame.")

pagina("support", "Hulp bij meldingen en laadpaalstatus | Laadvrij", "Krijg je geen melding, klopt de status van je laadpaal niet of ontbreekt een paal op de kaart? Hier lees je wat je kunt doen en hoe je ons bereikt.", '''<div class="w tekst"><h1>Support</h1>
<h2>Ik krijg geen melding</h2><ul><li>Kijk of meldingen voor Laadvrij aan staan in de instellingen van je telefoon.</li><li>Controleer in het tabblad Meldingen of vandaag en dit tijdstip aan staan.</li><li>Op Android: zet accubesparing voor Laadvrij uit.</li></ul>
<h2>De app zegt vrij, maar de paal is bezet</h2><p>De aanbieder van de paal geeft de status door. Bij sommige aanbieders loopt die achter. In de app zie je wanneer de status voor het laatst is gewijzigd. Het kan ook zijn dat er een auto staat die niet laadt.</p>
<h2>Mijn paal staat er niet in</h2><p>Dan levert de aanbieder hem niet aan bij NDW. Zodra dat gebeurt, verschijnt hij vanzelf.</p>
<h2>De QR-code of het paalnummer wordt niet gevonden</h2><ul><li>Niet elke QR-code op een paal bevat een nummer. Typ dan het nummer dat op de sticker staat, bijvoorbeeld het nummer dat met NL begint.</li><li>Kijk of je de letter O en het cijfer 0 niet hebt verwisseld.</li><li>Blijft het leeg, dan geeft de aanbieder dat nummer niet door. Zoek de paal op via de kaart.</li></ul>
<h2>De routeplanner vindt geen route of laadstop</h2><ul><li>Vertrek en bestemming moeten in Europa liggen.</li><li>Kan je auto een stuk niet halen? Kies een hoger accupercentage bij vertrek, een lager minimaal vermogen, of zet het filter op aanbieder uit.</li><li>De planner zoekt snelladers vanaf 50 kW, tot ongeveer 3 kilometer van de route.</li><li>De tijden zijn een schatting. Verkeer, weer en je snelheid tellen mee. Houd zelf wat accu achter de hand.</li></ul>
<h2>De navigatie start niet of raakt de weg kwijt</h2><ul><li>Geef Laadvrij toegang tot je exacte locatie. Bij een geschatte locatie weten we niet op welke weg je rijdt.</li><li>Zonder internet kunnen we geen nieuwe route zoeken. De route die al loopt, blijft gewoon werken.</li><li>Hoor je geen stem? Kijk of het geluid in het rijscherm aan staat en of het mediavolume van je telefoon hoog genoeg is.</li><li>Verkeersborden gaan altijd voor. Een snelheid of afsluiting in de app kan achterlopen.</li></ul>
<h2>Een paal is stuk</h2><p>Open de paal en kies Storing melden. Andere gebruikers zien dat 72 uur. De aanbieder krijgt je melding niet. Zit je kabel vast of is er gevaar, bel dan het nummer op de paal.</p>
<h2>Contact</h2><p>Stel je vraag via <a href="https://lrvdlinden.app/contact">lrvdlinden.app/contact</a>. Zet erbij welk toestel je hebt en om welke paal het gaat, dan kunnen we gerichter zoeken.</p>
<h2 id="bronnen">Bronnen</h2><ul><li>Status, tarieven en paalnummers: open data van het <a href="https://www.ndw.nu">Nationaal Dataportaal Wegverkeer (NDW)</a>.</li><li>Kaart op iPhone en iPad: Apple Kaarten. Op Android: PDOK, en tijdens het navigeren <a href="https://openfreemap.org">OpenFreeMap</a>.</li><li>Navigatie: © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap-bijdragers</a>, berekend door de server van <a href="https://routing.openstreetmap.de">FOSSGIS</a>. Klopt een weg niet? <a href="https://www.openstreetmap.org/fixthemap">Verbeter de kaart</a>.</li><li>Live verkeer: NDW in Nederland en <a href="https://www.autobahn.de">Die Autobahn GmbH</a> in Duitsland.</li><li>Snelladers buiten Nederland: <a href="https://www.bundesnetzagentur.de">Bundesnetzagentur</a> (CC BY 4.0, bewerkt), <a href="https://www.data.gouv.fr">data.gouv.fr</a> (Licence Ouverte) en OpenStreetMap-bijdragers (ODbL).</li><li>Autogegevens: <a href="https://github.com/KilowattApp/open-ev-data">Open EV Data</a>.</li></ul></div>''', extra=kruimel("Support", "support"), og="support", ogalt="Support voor Laadvrij: hulp bij meldingen en status.")

pagina("privacy", "Privacy: zonder account of tracking | Laadvrij", "Laadvrij werkt zonder account, reclame en tracking. Lees welke gegevens de app en deze site gebruiken, waarvoor dat nodig is en hoe je ze laat wissen.", '''<div class="w tekst"><h1>Privacy</h1><p>Laatst bijgewerkt op 30 december 2026.</p>
<p>Laadvrij heeft geen accounts, geen reclame en geen tracking. Hieronder staat wat de app en deze site wel gebruiken.</p>
<h2>Op je toestel</h2><p>Je vaste palen, de palen die je laatst bekeek, je laadpassen, je auto en je instellingen staan op je eigen toestel. Op Apple-apparaten worden je palen en laadpassen via je eigen iCloud gelijk gehouden. Daar kunnen wij niet bij.</p>
<h2>Je locatie</h2><p>Als je dat toestaat, gebruikt de app je locatie om palen in de buurt en de loopafstand te tonen. Je locatie zelf slaan we niet op. Om palen op te halen vraagt de app een stukje kaart op bij het Nationaal Dataportaal Wegverkeer (NDW). Zij zien daarbij je IP-adres en dat kaartgebied. De kaart, de route en het zoeken in de iPhone-app komen van Apple, die in de Android-app van PDOK, de kaartdienst van de overheid. Ook zij zien welk kaartgebied je opvraagt.</p>
<h2>Meldingen op iPhone en iPad</h2><p>Zet je meldingen aan, dan bewaart onze server een meldingscode van je toestel, de palen die je volgt en de dagen en tijden die je kiest. Daar staat geen naam, e-mailadres of locatie bij. Zet je de meldingen in de app uit, dan wissen we dit meteen. Toestellen die zich 180 dagen niet melden, wissen we vanzelf. De melding zelf loopt via Apple.</p>
<p>De app meldt ook zijn versie en soort toestel aan, zodat we je kunnen laten weten dat er een update is.</p>
<h2>Android</h2><p>Op Android controleert de app je palen zelf, zonder onze server. Eén keer per dag stuurt de app een willekeurig nummer, de appversie, de Android-versie en de taal naar onze server. Zo zien we hoeveel toestellen Laadvrij gebruiken en op welke versie. Dat nummer is niet aan jou te koppelen.</p>
<h2>Tarieven</h2><p>Om een prijs te tonen vraagt de app onze server naar het tarief van een paal. Dat bewaren we niet.</p>
<h2>Verwachte drukte</h2><p>We meten elk half uur hoeveel plekken bij openbare laadpalen bezet zijn. Dat zijn openbare gegevens van NDW over palen, niet over mensen of auto’s. Bekijk je de drukte van een paal, dan vraagt de app die op bij onze server. Welke paal je bekeek bewaren we niet.</p>
<h2>Camera</h2><p>De camera gebruiken we alleen om een QR-code of paalnummer te scannen, en pas als jij dat opent. Het beeld blijft op je toestel. Alleen de tekst uit de code gaat naar onze server, om de paal erbij te zoeken. Die tekst bewaren we niet.</p>
<h2>Routeplanner</h2><p>Je auto, je accustand en je laadstops worden op je toestel berekend en blijven daar. Op iPhone en iPad vraagt de app de route op bij Apple Kaarten.</p><p>Op Android gaan het begin- en eindpunt naar onze server, afgerond op ongeveer 100 meter. Onze server vraagt de route op bij FOSSGIS (routing.openstreetmap.de), een vereniging in Duitsland. FOSSGIS ziet daarbij onze server, niet jouw toestel. We houden de route ongeveer een dag vast, zonder gegevens over jou, zodat we hem niet dubbel hoeven op te vragen.</p>
<h2>Navigeren</h2><p>Start je een route, dan gaan je beginpunt en bestemming naar onze server. Die vraagt de route op bij FOSSGIS. Onderweg gebeurt dat opnieuw als je van de route af gaat of als we kijken of een andere weg sneller is. Ook vraagt de app elke paar minuten het verkeer langs je route op. We slaan je route en je locatie niet op en koppelen ze niet aan jou.</p><p>De app gebruikt je locatie ook met het scherm uit, maar alleen zolang de navigatie loopt. Op de iPhone vraagt de app de verwachte reistijd bij Apple op. Op Android komt de kaart tijdens het rijden van OpenFreeMap. Die ziet je IP-adres en het kaartgebied. Een adres in het buitenland zoekt Android met de adreszoeker van je telefoon, meestal die van Google.</p>
<h2>Storing melden</h2><p>Van een melding bewaren we om welke paal het gaat, wat er mis is en hoe laat je het meldde. Daar hoort een code bij die voorkomt dat iemand dubbel telt. Die code verschilt per paal en is niet naar jou te herleiden. Anderen zien alleen het soort storing, het aantal meldingen en de tijd. Na 30 dagen wissen we de melding.</p><p>Tegen misbruik tellen we hoeveel meldingen er per dag van een internetadres komen. Daarvoor bewaren we een versleutelde vorm van je IP-adres, hooguit twee dagen.</p>
<h2>Homey</h2><p>De app voor Homey draait op je eigen Homey Pro. Je palen en instellingen blijven daar. Homey vraagt de stand van je palen op bij NDW, en prijzen, drukte, paalnummers en storingen bij onze server. Zoek je op adres, dan loopt dat via PDOK. Zij zien daarbij het IP-adres van je Homey. Welke palen je volgt bewaren wij niet.</p><p>De kaart in de widget komt van Apple. Apple ziet welk kaartgebied je bekijkt.</p>
<h2 id="cookies">Deze website</h2><p>We gebruiken geen trackingcookies. We tellen paginabezoeken en downloads per dag, zonder cookies en zonder je IP-adres te bewaren. Staat Do Not Track aan, dan tellen we niets. Alleen je keuze in de cookiemelding bewaren we 12 maanden in je browser.</p>
<p>Gebruik je “Probeer het met je eigen straat”, dan zoeken we het adres op via PDOK, de kaartdienst van de overheid. Onze server haalt daarna de palen op. Het adres bewaren we niet.</p>
<h2>Je rechten</h2><p>Wil je weten wat we van je toestel hebben, of wil je het laten wissen? Laat het weten via <a href="https://lrvdlinden.app/contact">lrvdlinden.app/contact</a>. Je kunt ook een klacht indienen bij de Autoriteit Persoonsgegevens.</p></div>''', extra=kruimel("Privacy", "privacy"), og="privacy", ogalt="Privacy bij Laadvrij: geen account, geen tracking.")

pagina("404", "Pagina niet gevonden | Laadvrij", "Deze pagina bestaat niet.", '<div class="w tekst"><h1>Deze plek is leeg</h1><p>De pagina die je zoekt bestaat niet of is verhuisd.</p><p><a class="knop" href="/">Naar de homepage</a></p></div>', index=False)
(W / "robots.txt").write_text(f"User-agent: *\nDisallow: /beheer/\nDisallow: /homey/\nSitemap: {URL}/sitemap.xml\n")
(W / "sitemap.xml").write_text('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + "".join(f"<url><loc>{URL}/{p}</loc><lastmod>2026-12-30</lastmod></url>\n" for p in ("", "android/", "support/", "privacy/")) + "</urlset>\n")
(W / "site.webmanifest").write_text(json.dumps({"name": "Laadvrij", "short_name": "Laadvrij", "start_url": "/", "display": "browser", "background_color": "#F6F4FB", "theme_color": "#5B2CC9", "lang": "nl",
  "icons": [{"src": "/assets/icon-192.png", "sizes": "192x192", "type": "image/png"}, {"src": "/assets/icon-512.png", "sizes": "512x512", "type": "image/png"}]}, indent=1))
