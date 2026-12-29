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
"""Maakt de deelafbeeldingen (1200 × 630) per pagina in website/og/.  python3 tools/og.py  (nodig: playwright en Chrome)"""
import pathlib
from playwright.sync_api import sync_playwright
W = pathlib.Path(__file__).resolve().parent.parent / "website"
A = (W / "assets").as_uri()
P = {"laadvrij": ("Een melding zodra je laadpaal", "vrij is", "Gratis voor iPhone, iPad, Watch en Android", ["kaart-prijs", "paal-vrij"], ""),
     "android": ("Laadvrij voor Android", "op zak", "Gratis, zonder reclame of account", ["paal-vrij"], ""),
     "support": ("Hulp nodig?", "wij kijken mee", "Uitleg over meldingen, status en tarieven", ["meldingen"], ""),
     "privacy": ("Geen account,", "geen tracking", "Zo gaat Laadvrij met je gegevens om", ["paal-donker"], "donker")}
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome"); g = b.new_page(viewport={"width": 1200, "height": 630})
    for n, (a, e, o, tel, k) in P.items():
        t = "".join(f'<div class="t t{i}{len(tel)}"><img src="{A}/app/{x}.webp"></div>' for i, x in enumerate(tel))
        doel = W / "og" / f"_{n}.html"
        doel.write_text(f'''<meta charset="utf-8"><style>@font-face{{font-family:B;src:url({A}/fonts/bricolage.woff2);font-weight:200 800}}@font-face{{font-family:F;src:url({A}/fonts/figtree.woff2);font-weight:300 900}}
body{{margin:0;width:1200px;height:630px;overflow:hidden;background:#E2D8FB;color:#1C1533;font-family:F;position:relative}}body::after{{content:"";position:absolute;left:0;right:0;bottom:0;height:56px;background:#C9BAF3;z-index:-1}}
.donker{{background:#1C1533;color:#fff}}.donker::after{{background:#2A1863}}.donker em{{color:#CDF24E}}.donker p{{color:#C9BAF3}}
.l{{position:absolute;left:72px;top:64px;width:600px}}.m{{display:flex;align-items:center;gap:16px;font:700 38px B}}.m img{{width:64px}}h1{{font:700 82px/1 B;letter-spacing:-.035em;margin:46px 0 22px}}em{{font-style:normal;color:#5B2CC9;display:block}}p{{font:500 28px/1.35 F;margin:0;color:#3B2A6B;max-width:520px}}
.t{{position:absolute;width:290px;border-radius:46px;padding:9px;background:#1C1533;box-shadow:0 26px 60px rgba(28,21,51,.32)}}.donker .t{{background:#4A3A78}}.t img{{width:100%;border-radius:38px;display:block}}.t02{{right:300px;top:96px;transform:rotate(-5deg)}}.t12{{right:64px;top:52px;transform:rotate(4deg)}}.t01{{right:120px;top:52px;transform:rotate(4deg);width:320px}}</style>
<body class="{k}"><div class="l" style="{'width:520px' if len(tel) > 1 else ''}"><div class="m"><img src="{A}/icon-192.png">Laadvrij</div><h1 style="{'font-size:70px' if len(tel) > 1 else 'font-size:74px'}">{a} <em>{e}</em></h1><p>{o}</p></div>{t}''', encoding="utf-8")
        g.goto(doel.as_uri()); g.evaluate("document.fonts.ready"); g.wait_for_timeout(300); g.screenshot(path=str(W / "og" / f"{n}.jpg"), type="jpeg", quality=88); doel.unlink()
    b.close()
