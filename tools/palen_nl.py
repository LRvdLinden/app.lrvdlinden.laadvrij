#!/usr/bin/env python3
"""Alle hectometerpalen van Nederland uit het Nationaal Wegenbestand (Rijkswaterstaat, CC0), voor de server en de apps.

  python3 tools/palen_nl.py <map met Hectopunten.gpkg en Wegvakken.gpkg> [map van Routevrij]
  Bron: https://downloads.rijkswaterstaatdata.nl/nwb-wegen/geogegevens/geopackage/Nederland_totaal/

Eén regel per weg, zijde en letter:  'A1|Re 874,5220410,603360,12 1,-3,89 ...'  ('N224' zonder zijde, 'A1|Re|h' met letter).
Elk punt is paalnummer, breedte en lengte (maal 100.000), telkens het verschil met het vorige; het vierde getal is de gemeente, alleen als die wisselt.
De regel '# naam|naam|...' geeft de gemeenten. De server leest alleen de eerste drie getallen (lvHecto in navi.php).
"""
import collections, glob, gzip, math, os, re, sqlite3, struct, sys, zlib

bron = sys.argv[1]; hier = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
pad = lambda n: glob.glob(f"{bron}/**/{n}.gpkg", recursive=True)[0]

def rd(x, y):
    """Rijksdriehoek naar WGS84, op een halve meter nauwkeurig."""
    dx, dy = (x - 155000) * 1e-5, (y - 463000) * 1e-5
    K = [(0, 1, 3235.65389), (2, 0, -32.58297), (0, 2, -0.2475), (2, 1, -0.84978), (0, 3, -0.0655), (2, 2, -0.01709), (1, 0, -0.00738), (4, 0, 0.0053), (2, 3, -0.00039), (4, 1, 0.00033), (1, 1, -0.00012)]
    L = [(1, 0, 5260.52916), (1, 1, 105.94684), (1, 2, 2.45656), (3, 0, -0.81885), (1, 3, 0.05594), (3, 1, -0.05607), (0, 1, 0.01199), (3, 2, -0.00256), (1, 4, 0.00128), (0, 2, 0.00022), (2, 0, -0.00022), (5, 0, 0.00026)]
    return 52.15517440 + sum(k * dx**p * dy**q for p, q, k in K) / 3600, 5.38720621 + sum(k * dx**p * dy**q for p, q, k in L) / 3600

def punt(g):
    env = (g[3] >> 1) & 7; o = 8 + [0, 32, 48, 48, 64][env]; e = "<" if g[o] else ">"
    t = struct.unpack_from(e + "I", g, o + 1)[0] % 1000
    if t == 4: o += 9
    return struct.unpack_from(e + "dd", g, o + 5)

w = sqlite3.connect(pad("Wegvakken"))
vak = {r[0]: r[1:] for r in w.execute("SELECT WVK_ID, WEGBEHSRT, WEGNUMMER, WEGNR_HMP, HECTO_LTTR, RPE_CODE, BST_CODE, GME_NAAM FROM Wegvakken WHERE WEGNR_HMP IS NOT NULL OR WEGNUMMER IS NOT NULL")}
h = sqlite3.connect(pad("Hectopunten")); uit = collections.defaultdict(dict); weg_niet = collections.Counter()
HOOFD = {"HR", "PAR", "#", "", None, "RB"}
for g, hm, wvk, zijde, letter in h.execute("SELECT geom, HECTOMTRNG, WVK_ID, ZIJDE, HECTO_LTTR FROM Hectopunten"):
    v = vak.get(wvk)
    if not v or hm is None: weg_niet["zonder weg"] += 1; continue
    beh, nr, nrh, lt, rpe, bst, gem = v; naam = (nrh or nr or "").strip().replace(" ", "")
    if re.fullmatch(r"\d+", naam): naam = ("A" if int(naam) < 100 else "N") + str(int(naam))
    m = re.fullmatch(r"([AN])0*(\d{1,3})", naam)
    if not m: weg_niet[naam[:1] or "leeg"] += 1; continue
    naam = m[1] + m[2]; z = {"R": "Re", "L": "Li"}.get(rpe or "", ""); lt = (letter or lt or "").strip("# ").lower()[:1]
    la, lo = rd(*punt(g)); k = f"{naam}|{z}|{lt}".rstrip("|"); p = (round(la * 1e5), round(lo * 1e5), gem or "")
    # staan er twee met hetzelfde nummer, dan wint die op de hoofdrijbaan
    if hm not in uit[k] or bst in ("HR",): uit[k][hm] = p
gems = sorted({p[2] for l in uit.values() for p in l.values() if p[2]}); gi = {n: i for i, n in enumerate(gems)}
def sleutel(k): a = k.split("|"); return (a[0][0], int(a[0][1:]), a[1:])
regels = ["# " + "|".join(gems)]
for k in sorted(uit, key=sleutel):
    s = []; ph = pa = po = 0; pg = None
    for hm in sorted(uit[k]):
        a, o, gem = uit[k][hm]; x = f"{hm - ph},{a - pa},{o - po}"
        if gem and gem != pg: x += f",{gi[gem]}"; pg = gem
        s.append(x); ph, pa, po = hm, a, o
    regels.append(k + " " + " ".join(s))
t = "\n".join(regels).encode(); print("wegen", len(uit), "palen", sum(map(len, uit.values())), "groot", len(t), "overgeslagen", dict(weg_niet))
gz = gzip.compress(t, 9, mtime=0); c = zlib.compressobj(9, zlib.DEFLATED, -15); kaal = c.compress(t) + c.flush()
for f, d in [(hier + "/website/beheer/api/_lib/hecto.txt.gz", gz)] + [x for m in [hier] + sys.argv[2:3] for x in ((m + "/ios/App/palen.bin", kaal), (m + "/android/app/src/main/res/raw/palen.gz", gz))]:
    os.makedirs(os.path.dirname(f), exist_ok=True); open(f, "wb").write(d); print(f, len(d))
