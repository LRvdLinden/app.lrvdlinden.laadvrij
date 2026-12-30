#!/usr/bin/env python3
"""Widgetvoorbeelden volgens de richtlijnen van Homey (1.10): 1024x1024, doorzichtig, licht en donker, eenvoudige vormen,
geen tekst en geen schermafbeelding.  python3 scripts/voorbeelden.py"""
import pathlib
from playwright.sync_api import sync_playwright
H = pathlib.Path(__file__).resolve().parent.parent
K = {"light": dict(kaart="#FFFFFF", schaduw="rgba(16,24,40,.16)", a="#E9ECF1", b="#CDD2DA", grond="#EEF0F4", weg="#FFFFFF", paars="#5B2CC9", limoen="#CDF24E", inkt="#1C1533"),
     "dark": dict(kaart="#2C2C2E", schaduw="rgba(0,0,0,.45)", a="#3A3A3D", b="#5A5A60", grond="#3A3A3D", weg="#505056", paars="#7C4DF0", limoen="#CDF24E", inkt="#1C1533")}
def balk(x, y, w, h, f): return f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{h/2}" fill="{f}"/>'
def kaart(c, x, y, w, h): return f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="56" fill="{c["kaart"]}" filter="url(#s)"/>'
def paal(x, y, s, f, oog):   # eenvoudige laadpaal, s = hoogte
    b = s * .56
    return f'<path fill="{f}" fill-rule="evenodd" d="M{x-b/2} {y+s/2}V{y-s/2+b*.26}a{b*.26} {b*.26} 0 0 1 {b*.26} {-b*.26}h{b*.48}a{b*.26} {b*.26} 0 0 1 {b*.26} {b*.26}V{y+s/2}z"/><circle cx="{x}" cy="{y-s*.12}" r="{b*.27}" fill="{oog}"/>'
def mijn_paal(c):
    x, y, w, h = 92, 272, 840, 480; p = 60; k = 176
    return (kaart(c, x, y, w, h) + f'<rect x="{x+p}" y="{y+p}" width="{k}" height="{k}" rx="48" fill="{c["limoen"]}"/>' + paal(x + p + k / 2, y + p + k / 2, 104, c["inkt"], c["limoen"])
            + balk(x + p + k + 40, y + p + 28, 350, 42, c["b"]) + balk(x + p + k + 40, y + p + 96, 240, 26, c["a"]) + balk(x + p + k + 40, y + p + 138, 170, 26, c["a"])
            + balk(x + p, y + h - p - 108, 424, 108, c["paars"]) + balk(x + p + 122, y + h - p - 68, 180, 28, "#FFFFFF") + balk(x + p + 448, y + h - p - 108, w - 2 * p - 448, 108, c["a"]) + balk(x + p + 520, y + h - p - 68, w - 2 * p - 592, 28, c["b"]))
def palen_kaart(c):
    x, y, w, h = 200, 62, 624, 880
    def speld(px, py, vrij, s=1):
        f, o = (c["limoen"], c["inkt"]) if vrij else (c["paars"], "#FFFFFF"); r = 50 * s
        return f'<g filter="url(#k)"><path d="M{px} {py+r*1.62}C{px-r*.35} {py+r*1.1} {px-r} {py+r*.72} {px-r} {py}a{r} {r} 0 0 1 {2*r} 0c0 {r*.72} {-r*.65} {r*1.1} {-r} {r*1.62}z" fill="{f}"/></g>' + paal(px, py, 52 * s, o, f)
    return (f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="56" fill="{c["grond"]}" filter="url(#s)"/><clipPath id="c"><rect x="{x}" y="{y}" width="{w}" height="{h}" rx="56"/></clipPath>'
            f'<g clip-path="url(#c)" fill="none" stroke="{c["weg"]}" stroke-linecap="round"><path d="M180 360H850M420 40V980M180 130L850 520" stroke-width="30"/><path d="M280 40V600M640 40V400M700 440V980M420 560H850M180 540H420" stroke-width="16"/></g>'
            + speld(300, 236, True) + speld(700, 224, False) + speld(530, 372, True, 1.3) + speld(276, 470, False) + speld(730, 520, True)
            + f'<rect x="{x+32}" y="{y+h-242}" width="{w-64}" height="210" rx="44" fill="{c["kaart"]}" filter="url(#k)"/><rect x="{x+66}" y="{y+h-202}" width="130" height="130" rx="36" fill="{c["limoen"]}"/>' + paal(x + 131, y + h - 137, 78, c["inkt"], c["limoen"])
            + balk(x + 228, y + h - 180, 210, 34, c["b"]) + balk(x + 228, y + h - 126, 140, 24, c["a"]) + f'<circle cx="{x+w-98}" cy="{y+h-137}" r="42" fill="{c["paars"]}"/><path d="M{x+w-98} {y+h-159}l17 40-17-9-17 9z" fill="#FFFFFF" stroke="#FFFFFF" stroke-width="4" stroke-linejoin="round"/>')
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome"); g = b.new_page(viewport={"width": 1024, "height": 1024})
    for naam, teken in (("mijn_paal", mijn_paal), ("palen_kaart", palen_kaart)):
        for m, c in K.items():
            f = lambda i, dy, s: f'<filter id="{i}" x="-20%" y="-20%" width="140%" height="150%"><feDropShadow dx="0" dy="{dy}" stdDeviation="{s}" flood-color="{c["schaduw"]}"/></filter>'
            g.set_content(f'<body style="margin:0"><svg xmlns="http://www.w3.org/2000/svg" width="1024" height="1024" style="display:block"><defs>{f("s",14,22)}{f("k",6,9)}</defs>{teken(c)}</svg>')
            g.screenshot(path=H / f"widgets/{naam}/preview-{m}.png", omit_background=True)
    b.close()
