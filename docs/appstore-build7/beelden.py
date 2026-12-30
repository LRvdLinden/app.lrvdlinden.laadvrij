#!/usr/bin/env python3
"""Maakt de voorgestelde App Store-beelden voor build 7. Raakt AppStore/ niet aan.
  python3 docs/appstore-build7/beelden.py [map met de tak 'schermen']
Staat een scherm als echte opname in die map (iphone-6.3/navikeuze-light.png), dan wint die. Anders komt het beeld uit bron/.
Kader, kleuren, letters en maten zijn die van AppStore/tools/beelden.py. herkomst.json zegt per beeld waar het vandaan komt."""
import io, json, pathlib, shutil, sys
from PIL import Image, ImageDraw, ImageFont
from playwright.sync_api import sync_playwright
HIER = pathlib.Path(__file__).resolve().parent; W = HIER.parents[1]; OUD = W / "AppStore"; BRON = HIER / "bron"
OPNAMES = [pathlib.Path(a).resolve() for a in sys.argv[1:]]
F = (W / "website/assets/fonts").as_uri(); ICOON = (W / "website/assets/icon-512.png").as_uri()
PAARS, PERZIK, INKT, LIMOEN, LILA, NACHT = ("#5B2CC9", "#fff", "#CDF24E"), ("#FFE6D1", "#1C1533", "#9A3F00"), ("#1C1533", "#fff", "#CDF24E"), ("#CDF24E", "#1C1533", "#5B2CC9"), ("#E2D8FB", "#1C1533", "#5B2CC9"), ("#120C24", "#fff", "#CDF24E")
# opname, bestandsnaam, kop, regel eronder, kleuren, oud bestand (zonder maat)
S = [("vrij-light", "vrij", "Weet wanneer je paal <em>vrij is</em>", "Je vaste laadpaal in één oogopslag", PAARS, "01_vrij"),
     ("navirijstrook-light", "navigatie", "Navigeer in <em>de app zelf</em>", "Met stem, rijstroken en live verkeer", INKT, None),
     ("prijzen-light", "prijzen", "Laad waar het <em>goedkoop</em> is", "Prijzen per kWh op de kaart", LIMOEN, "04_prijzen"),
     ("blad-light", "blad", "Bezet? Krijg <em>een seintje</em>", "We kijken elke minuut voor je", PERZIK, "02_blad"),
     ("navikeuze-light", "routes", "Kies uit <em>drie routes</em>", "Met reistijd, files en afstand", LILA, None),
     ("naviladen-light", "laadstops", "Laadstops <em>onderweg</em>", "Berekend voor jouw auto en accu", PAARS, None),
     ("navifile-light", "verkeer", "File? Dan <em>rijd je om</em>", "Live verkeer in Nederland en Duitsland", PERZIK, None),
     ("naviklaar-light", "aankomst", "Je bent er, <em>vlag uit</em>", "Laat onthouden waar je auto staat", LIMOEN, None),
     ("drukte-light", "drukte", "Zie wanneer het <em>rustig</em> is", "Verwachte drukte per uur", LILA, "05_drukte"),
     ("bezet-dark", "bezet", "Ook fijn <em>in het donker</em>", "Licht, donker of automatisch", NACHT, "10_bezet")]
IPAD9 = ("reisplan-light", "reisplan", "Plan je reis met <em>laadstops</em>", "Berekend voor jouw auto", LILA, "03_reisplan")
GELIJK = {("iphone-6.3", "drukte"), ("iphone-6.1", "drukte")}      # beeld blijft byte voor byte, alleen het volgnummer verandert
# Alleen als er een echte opname is: keuze voor later, komt in reserve/
RESERVE = [("navibestemming-light", "thuis", "In één tik <em>naar huis</em>", "Vul één keer je adres en je werk in", PAARS),
           ("navimelden-light", "melden", "Meld het <em>met één tik</em>", "Andere rijders zien het ook", LIMOEN),
           ("navimee-light", "meerijden", "Rijd mee <em>zonder route</em>", "Wel gewaarschuwd voor wat eraan komt", INKT),
           ("navistops-light", "stops", "Stops in <em>jouw volgorde</em>", "Tot negen, en je sleept ze zelf", LILA)]
MAAT = {"iphone-6.3": (1206, 2622), "iphone-6.1": (1179, 2556), "ipad-13": (2064, 2752)}
CSS = f'''@font-face{{font-family:B;src:url({F}/bricolage.woff2);font-weight:200 800}}@font-face{{font-family:G;src:url({F}/figtree.woff2);font-weight:300 900}}
*{{box-sizing:border-box}}body{{margin:0;overflow:hidden;position:relative;font-family:G}}h1{{font:700 1em/1.02 B;letter-spacing:-.035em;margin:0;text-wrap:balance}}h1 em{{font-style:normal}}p{{margin:.35em 0 0;font-weight:500;opacity:.86}}
.t{{background:#0B0716;position:absolute;box-shadow:0 .04em .12em rgba(0,0,0,.18),0 3vw 7vw rgba(28,21,51,.34)}}.t img{{display:block;width:100%}}.t .k{{overflow:hidden;position:relative}}.eil{{position:absolute;left:50%;transform:translateX(-50%);background:#000;border-radius:99vw}}'''

def zoek(map_, s):
    for o in OPNAMES:
        if (o / map_ / f"{s}.png").exists(): return o / map_ / f"{s}.png", "opname"
    f = BRON / map_ / f"{s}.webp"
    return (f, "opname" if s == "vrij-light" else "reconstructie") if f.exists() else (None, "ontbreekt")
def toestel(bron, breed, ipad=False):
    w, h = Image.open(bron).size; r = breed * (.036 if ipad else .135); rand = breed * (.03 if ipad else .027)
    eil = "" if ipad else f'<i class="eil" style="top:{breed*.028:.1f}px;width:{breed*.31:.1f}px;height:{breed*.092:.1f}px"></i>'
    return lambda css: f'<div class="t" style="width:{breed+2*rand:.1f}px;padding:{rand:.1f}px;border-radius:{r+rand:.1f}px;{css}"><div class="k" style="border-radius:{r:.1f}px"><img src="{pathlib.Path(bron).as_uri()}">{eil}</div></div>'

herkomst = {}
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox", "--allow-file-access-from-files"])
    def maak(html, w, h, doel):
        t = HIER / "_t.html"; t.write_text(f'<!doctype html><meta charset="utf-8"><style>{CSS}body{{width:{w}px;height:{h}px}}</style>{html}', encoding="utf-8")
        g = b.new_page(viewport={"width": w, "height": h}); g.goto(t.as_uri()); g.evaluate("document.fonts.ready"); g.wait_for_timeout(200)
        fout = g.evaluate("""() => { const k = document.querySelector('.kop'); if (!k) return ''; const a = k.getBoundingClientRect(), t = [...document.querySelectorAll('.t')].map(x => x.getBoundingClientRect());
            if (k.scrollWidth > a.width + 1) return 'tekst te breed'; return t.some(r => r.left < a.right && r.right > a.left && r.top < a.bottom && r.bottom > a.top) ? 'tekst over toestel' : '' }""")
        if fout: raise SystemExit(f"{doel.name}: {fout}")
        doel.parent.mkdir(parents=True, exist_ok=True); i = Image.open(io.BytesIO(g.screenshot())).convert("RGB"); assert i.size == (w, h), i.size; i.save(doel, optimize=True); t.unlink(); g.close()
    def scherm(map_, bron, kop, sub, k, doel):
        w, h = MAAT[map_]; ip = map_ == "ipad-13"; m = w * (.076 if ip else .107)
        maak(f'<style>body{{background:{k[0]};color:{k[1]}}}em{{color:{k[2]}}}</style><div class="kop" style="position:absolute;left:{w*.07}px;right:{w*.07}px;top:{h*.05}px;text-align:center"><h1 style="font-size:{m}px">{kop}</h1><p style="font-size:{m*.42}px">{sub}</p></div>'
             + toestel(bron, w * (.70 if ip else .77), ip)(f"left:50%;transform:translateX(-50%);top:{h*(.225 if ip else .222)}px"), w, h, doel)
    for map_, (w, h) in MAAT.items():
        shutil.rmtree(HIER / "screenshots/nl-NL" / map_, ignore_errors=True)
        for n, x in enumerate(S, 1):
            if map_ == "ipad-13" and n == 9: x = IPAD9
            s, naam, kop, sub, k, oud = x; doel = HIER / "screenshots/nl-NL" / map_ / f"{n:02d}_{naam}_{w}x{h}.png"
            if (map_, naam) in GELIJK:
                doel.parent.mkdir(parents=True, exist_ok=True); shutil.copyfile(OUD / "screenshots/nl-NL" / map_ / f"{oud}_{w}x{h}.png", doel); herkomst[str(doel.relative_to(HIER))] = "ongewijzigd"; continue
            f, soort = zoek(map_, s)
            if not f: print("ontbreekt", map_, s); continue
            scherm(map_, f, kop, sub, k, doel); herkomst[str(doel.relative_to(HIER))] = soort
        for s, naam, kop, sub, k in RESERVE:
            f, _ = zoek(map_, s)
            if f: scherm(map_, f, kop, sub, k, HIER / "reserve/nl-NL" / map_ / f"{naam}_{w}x{h}.png"); herkomst[f"reserve/nl-NL/{map_}/{naam}_{w}x{h}.png"] = "opname"
    (I, a1), (J, a2) = zoek("iphone-6.3", "vrij-light"), zoek("iphone-6.3", "navirijstrook-light")
    for naam, w, h in (("header", 5244, 2950), ("header", 3840, 1646), ("search", 5244, 2950), ("search", 3840, 2560), ("search", 1920, 1280)):
        bw = min(w * .19, h * .36); a, c = toestel(I, bw), toestel(J, bw); fs = min(w * .062, h * .115); doel = HIER / "marketing/nl-NL" / f"{naam}_{w}x{h}.png"
        maak(f'<style>body{{background:#5B2CC9;color:#fff}}em{{color:#CDF24E}}</style><div style="position:absolute;left:{w*.075}px;top:50%;transform:translateY(-50%);width:{w*.44}px"><div style="display:flex;align-items:center;gap:{fs*.3}px;font:700 {fs*.62}px B"><img src="{ICOON}" style="width:{fs*1.15}px;border-radius:{fs*.26}px;outline:{fs*.03}px solid rgba(255,255,255,.35)">Laadvrij</div><h1 style="font-size:{fs}px;margin-top:{fs*.55}px">Een melding zodra je laadpaal <em>vrij is</em></h1><p style="font-size:{fs*.36}px;margin-top:{fs*.4}px">{"Gratis, zonder reclame en zonder account" if naam == "header" else "En daarna navigeer je er in de app naartoe"}</p></div>'
             + c(f"right:{w*.075}px;top:{h*.2}px;transform:rotate(5deg)") + a(f"right:{w*.075+bw*1.02}px;top:{h*.1}px;transform:rotate(-4deg)"), w, h, doel); herkomst[str(doel.relative_to(HIER))] = a2 if a1 == "opname" else a1
    b.close()
(HIER / "herkomst.json").write_text(json.dumps(herkomst, indent=1, ensure_ascii=False) + "\n", encoding="utf-8")

# ---------- contactbladen: oud naast nieuw ----------
L = lambda n, m: ImageFont.truetype(str(W / "ios/Gedeeld/Lettertypen/BricolageLaadvrij-Bold.ttf"), m)
def blad(doel, rijen, bw, breed=1200):
    """rijen: (titel, oud pad of None, nieuw pad of None, regel)"""
    delen = []
    for titel, o, n, regel in rijen:
        im = [Image.open(x).convert("RGB") if x else None for x in (o, n)]; vb = next(i for i in im if i); h = round(vb.height * bw / vb.width)
        r = Image.new("RGB", (breed, h + 150), "#F6F4FB"); d = ImageDraw.Draw(r); d.text((40, 14), titel, "#1C1533", L(0, 40)); d.text((40, 64), regel, "#5C5670", L(0, 26))
        for i, (x, t) in enumerate(zip(im, ("Oud", "Nieuw"))):
            px = 40 + i * (breed - 80 - bw); d.text((px, 100), t, "#5B2CC9" if i else "#9A3F00", L(0, 30))
            if x: r.paste(x.resize((bw, h), Image.LANCZOS), (px, 142))
            else: d.rectangle((px, 142, px + bw - 1, 141 + h), outline="#C9BAF3", width=3); d.text((px + bw / 2, 142 + h / 2), "bestaat nog niet" if not i else "vervalt", "#5C5670", L(0, 32), anchor="mm")
        delen.append(r)
    s = Image.new("RGB", (breed, sum(r.height + 24 for r in delen)), "#FFFFFF"); y = 0
    for r in delen: s.paste(r, (0, y)); y += r.height + 24
    s.save(doel, optimize=True)
def oudpad(map_, naam): w, h = MAAT[map_]; return OUD / "screenshots/nl-NL" / map_ / f"{naam}_{w}x{h}.png" if naam else None
for map_, kort in (("iphone-6.3", "iphone-6.3"), ("iphone-6.1", "iphone-6.1"), ("ipad-13", "ipad-13")):
    w, h = MAAT[map_]; rijen = []
    for n, x in enumerate(S, 1):
        if map_ == "ipad-13" and n == 9: x = IPAD9
        q = HIER / "screenshots/nl-NL" / map_ / f"{n:02d}_{x[1]}_{w}x{h}.png"
        if q.exists(): rijen.append((f"{n}. {q.stem.rsplit('_', 1)[0]}", oudpad(map_, x[5]), q, {"ongewijzigd": "Beeld blijft gelijk, alleen het nummer verandert", "opname": "Echte opname", "reconstructie": "Reconstructie, wordt vervangen door een echte opname"}[herkomst[str(q.relative_to(HIER))]]))
    for deel in (0, 1): blad(HIER / f"vergelijk-{kort}-{deel+1}.png", rijen[deel*5:deel*5+5], 540)
blad(HIER / "vergelijk-marketing.png", [(f"{n}", OUD / "marketing/nl-NL" / f"{n}.png", HIER / "marketing/nl-NL" / f"{n}.png", "Rechter telefoon toont nu de navigatie") for n in ("header_5244x2950", "header_3840x1646", "search_5244x2950", "search_3840x2560", "search_1920x1280")], 550)
print(len(herkomst), "beelden")
