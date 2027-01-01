#!/usr/bin/env python3
"""Maakt de vaste gegevens langs de weg voor de navigatie: flitspalen en trajectcontroles, verkeerslichten, parkeergarages,
adressen voor onderweg (koffie, toilet, supermarkt, eten) en de landsgrens. Bronnen: OpenStreetMap (ODbL) via Overpass, RDW en NPR (CC0), CBS/Kadaster via PDOK (CC BY). Een paar keer per jaar draaien:
  python3 tools/langs_de_weg.py <werkmap>        (bestanden in de werkmap worden hergebruikt; gooi ze weg voor verse gegevens)"""
import concurrent.futures, gzip, json, math, pathlib, re, sys, time, urllib.parse, urllib.request
W = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else "/tmp/langs"); W.mkdir(parents=True, exist_ok=True)
UIT = pathlib.Path(__file__).resolve().parent.parent / "website/beheer/api/_lib"
UA = {"User-Agent": "Laadvrij/1.0 (+https://laadvrij.lrvdlinden.app)"}
def haal(naam, url, data=None):
    f = W / naam
    if not f.exists() or not f.stat().st_size:
        b = urllib.request.urlopen(urllib.request.Request(url, data, UA), timeout=300).read(); f.write_bytes(b)
    return json.loads(f.read_bytes())
def overpass(naam, q):
    for i, h in enumerate(("https://maps.mail.ru/osm/tools/overpass/api/interpreter", "https://overpass-api.de/api/interpreter") * 2):
        try: return haal(naam, h, urllib.parse.urlencode({"data": q}).encode())["elements"]
        except Exception as e: print(naam, e); time.sleep(5 * (i + 1))
    sys.exit(f"{naam} niet op te halen")
def schrijf(naam, d): b = gzip.compress(json.dumps(d, ensure_ascii=False, separators=(",", ":")).encode(), 9, mtime=0); (UIT / naam).write_bytes(b); print(naam, len(b))
def meter(a, b): return 111195 * math.hypot(b[0] - a[0], (b[1] - a[1]) * math.cos(math.radians(a[0])))
def koers(a, b): return round(math.degrees(math.atan2((b[1] - a[1]) * math.cos(math.radians(a[0])), b[0] - a[0]))) % 360
def dun(p, m):
    if len(p) < 3: return p
    a, b = p[0], p[-1]; k = math.cos(math.radians(a[0])); dx, dy = (b[1] - a[1]) * k, b[0] - a[0]; l = math.hypot(dx, dy) or 1e-12
    best = max(range(1, len(p) - 1), key=lambda i: abs((p[i][1] - a[1]) * k * dy - (p[i][0] - a[0]) * dx) / l if l > 1e-9 else math.hypot((p[i][1] - a[1]) * k, p[i][0] - a[0]))
    q = p[best]; d = 111195 * (abs((q[1] - a[1]) * k * dy - (q[0] - a[0]) * dx) / l if l > 1e-9 else math.hypot((q[1] - a[1]) * k, q[0] - a[0]))
    return [a, b] if d < m else dun(p[:best + 1], m)[:-1] + dun(p[best:], m)
getal = lambda x: int(str(x).split(";")[0].split("|")[0]) if str(x or "").split(";")[0].split("|")[0].strip().isdigit() else None
NL = 'area["ISO3166-1"="NL"][admin_level=2]->.a;'

# ---- flitspalen, roodlichtcamera's en trajectcontroles: [id, soort, lat, lon, koers, limiet, lijn?]
el = overpass("flits.json", f'[out:json][timeout:250];{NL}(node(area.a)["highway"="speed_camera"];relation(area.a)["type"="enforcement"];);out body geom;')
flits, gehad = [], set()
for r in (e for e in el if e["type"] == "relation"):
    t = r["tags"]; s = t.get("enforcement", ""); lid = lambda rol: [m for m in r["members"] if m.get("role") == rol and "lat" in m]
    van, tot, app = lid("from"), lid("to"), lid("device"); lim = getal(t.get("maxspeed"))
    if "average_speed" in s:
        # de stukken weg liggen niet altijd op volgorde: begin bij 'from' en plak steeds het dichtstbijzijnde stuk aan
        st = [[(g["lat"], g["lon"]) for g in m["geometry"] if g] for m in r["members"] if m["type"] == "way" and m.get("geometry")]; st = [x for x in st if len(x) > 1]
        if not st: 
            if van and tot: st = [[(van[0]["lat"], van[0]["lon"]), (tot[0]["lat"], tot[0]["lon"])]]
            else: continue
        begin = (van[0]["lat"], van[0]["lon"]) if van else st[0][0]; lijn = [begin]
        while st:
            i, om = min(((i, om) for i in range(len(st)) for om in (0, 1)), key=lambda x: meter(lijn[-1], st[x[0]][-1 if x[1] else 0])); x = st.pop(i); x = x[::-1] if om else x
            if meter(lijn[-1], x[0]) > 400: continue
            # een baan ernaast (hoofd- en parallelbaan): wat achter ons ligt, hebben we al gehad
            if len(lijn) > 1:
                ref = next((q for q in reversed(lijn[:-1]) if meter(q, lijn[-1]) > 25), None)
                if ref: k0 = koers(ref, lijn[-1]); x = x if meter(lijn[-1], x[0]) < 3 and abs((koers(x[0], x[1]) - k0 + 180) % 360 - 180) < 90 else [q for q in x if meter(lijn[-1], q) > 3 and abs((koers(lijn[-1], q) - k0 + 180) % 360 - 180) < 60]
                if not x: continue
            lijn += x[1:] if meter(lijn[-1], x[0]) < 3 else x
        # tot de streep: stopt de lijn er net voor, dan het laatste stukje erbij; loopt hij erover, dan eraf
        if tot:
            e = (tot[0]["lat"], tot[0]["lon"]); i = min(range(len(lijn)), key=lambda i: meter(lijn[i], e))
            if i >= len(lijn) - 2 and 3 < meter(lijn[-1], e) < 400: lijn = [q for q in lijn[:-1]] + ([lijn[-1]] if abs((koers(lijn[-2], lijn[-1]) - koers(lijn[-1], e) + 180) % 360 - 180) < 90 else []) + [e]
        m = sum(meter(a, b) for a, b in zip(lijn, lijn[1:]))
        if m < 400: continue
        lijn = dun(lijn, 12); flits.append([f"r{r['id']}", "traject", round(lijn[0][0], 5), round(lijn[0][1], 5), koers(lijn[0], lijn[1]), lim, [[round(a, 5), round(b, 5)] for a, b in lijn]])
        gehad |= {m["ref"] for m in app}; continue
    if "maxspeed" not in s and "traffic_signals" not in s: continue
    p = (tot or app or van)
    if not p: continue
    d = (app or p)[0]; doel = (tot or app)[0] if (tot or app) else None
    k = koers((van[0]["lat"], van[0]["lon"]), (doel["lat"], doel["lon"])) if van and doel and meter((van[0]["lat"], van[0]["lon"]), (doel["lat"], doel["lon"])) > 8 else None
    q = tot[0] if tot else (van[0] if van else d)
    flits.append([f"r{r['id']}", "flitspaal" if "maxspeed" in s else "roodlicht", round(q["lat"], 5), round(q["lon"], 5), k, lim]); gehad |= {m["ref"] for m in app}
for n in (e for e in el if e["type"] == "node" and e["id"] not in gehad):
    t = n.get("tags", {}); s = t.get("enforcement", "")
    if "average_speed" in s or t.get("speed_camera") in ("average", "section") or "access" in s: continue
    if any(x[1] != "traject" and meter((x[2], x[3]), (n["lat"], n["lon"])) < 40 for x in flits): continue
    k = getal(t.get("direction")) ; rood = "traffic_signals" in s and "maxspeed" not in s
    flits.append([f"n{n['id']}", "roodlicht" if rood else "flitspaal", round(n["lat"], 5), round(n["lon"], 5), None, getal(t.get("maxspeed"))])   # 'direction' is de kijkrichting en niet overal hetzelfde ingevuld: dan liever beide kanten
from collections import Counter
print(Counter(x[1] for x in flits)); schrijf("flits_nl.json.gz", {"gemaakt": time.strftime("%Y-%m-%d"), "l": flits})

# ---- verkeerslichten: één punt per kruispunt
el = overpass("lichten.json", f'[out:json][timeout:280];{NL}node(area.a)["highway"="traffic_signals"];out skel;')
vak, uit = {}, []
for e in el:
    if e["lat"] < 50: continue                                        # het Caribisch deel van het koninkrijk
    p = (e["lat"], e["lon"]); a, b = int(p[0] * 1400), int(p[1] * 900)
    if any(meter(q, p) < 45 for i in (a - 1, a, a + 1) for j in (b - 1, b, b + 1) for q in vak.get((i, j), ())): continue
    vak.setdefault((a, b), []).append(p); uit.append([round(p[0], 4), round(p[1], 4)])
uit.sort(); print("lichten", len(el), len(uit)); schrijf("lichten_nl.json.gz", uit)

# ---- parkeergarages en P+R met hun plek; 'd' = er is een live bezetting
l = haal("npr.json", "https://npropendata.rdw.nl/parkingdata/v2/")["ParkingFacilities"]; kies = [x for x in l if "dynamicDataUrl" in x or "garage" in x["name"].lower() or x["name"].startswith("P+R") or "locationForDisplay" in x]
(W / "npr").mkdir(exist_ok=True)
def vast(x):
    try: return x, haal(f"npr/{x['identifier']}.json", x["staticDataUrl"])["parkingFacilityInformation"]
    except Exception: return x, None
gar = []
with concurrent.futures.ThreadPoolExecutor(6) as ex:
    for x, i in ex.map(vast, kies):
        if not i: continue
        p = i.get("locationForDisplay") or {}; q = next((a["accessPointLocation"][0] for a in i.get("accessPoints") or [] if a.get("accessPointLocation") and a.get("isVehicleEntrance", True)), {})
        la, lo = float(q.get("latitude") or p.get("latitude") or 0), float(q.get("longitude") or p.get("longitude") or 0)
        if not (50.6 < la < 53.7 and 3.2 < lo < 7.4): continue
        sp = i.get("specifications") or [{}]; cap = int((sp[0] or {}).get("capacity") or 0); naam = re.sub(r"^[A-Z][A-Z ']{3,}-(?=\w)", "", x["name"].split(" (")[0]).strip()
        if any(meter((g[2], g[3]), (la, lo)) < 40 and (g[1] == naam or bool(g[5])) for g in gar): continue
        gar.append([x["identifier"], naam[:1].upper() + naam[1:], round(la, 5), round(lo, 5), cap, 1 if "dynamicDataUrl" in x and not x.get("limitedAccess") else 0])   # beperkte toegang: de RDW geeft dan 401
print("garages", len(kies), len(gar), sum(g[5] for g in gar)); schrijf("garages_nl.json.gz", gar)

# ---- koffie, toilet, supermarkt en eten: per regel 'soort lat lon naam', van zuid naar noord
el = overpass("plekken.json", f'[out:json][timeout:280];{NL}(nwr(area.a)[amenity~"^(cafe|restaurant|fast_food|toilets|fuel)$"];nwr(area.a)[shop~"^(supermarket|coffee)$"];);out tags center;')
uit = set()
for e in el:
    t = e.get("tags", {}); p = e.get("center") or e; a = t.get("amenity"); w = t.get("shop"); naam = " ".join((t.get("name") or t.get("brand") or "").split())[:60]
    if p.get("lat", 0) < 50 or t.get("access") in ("private", "no") or any(k.startswith("disused") for k in t): continue
    s = ["s"] if w == "supermarket" else ["k"] if a == "cafe" or w == "coffee" else ["e"] if a in ("restaurant", "fast_food") else ["t"] if a == "toilets" and t.get("access") != "customers" else []
    if a == "fuel" and t.get("toilets") == "yes": s = ["t"]
    if a == "fast_food" and "coffee_shop" in t.get("cuisine", ""): s.append("k")
    for x in s:
        n = naam or ("Openbaar toilet" if x == "t" else "")
        if n: uit.add((round(p["lat"], 5), round(p["lon"], 5), x, n))
print("plekken", len(el), Counter(x[2] for x in uit)); b = gzip.compress("\n".join(f"{x} {a:.5f} {o:.5f} {n}" for a, o, x, n in sorted(uit)).encode(), 9, mtime=0); (UIT / "plekken_nl.txt.gz").write_bytes(b); print("plekken_nl.txt.gz", len(b))

# ---- landsgrens, voor alles wat alleen in Nederland mag
j = haal("grens.json", "https://api.pdok.nl/kadaster/bestuurlijkegebieden/ogc/v1/collections/landgebied/items?f=json&limit=5")
g = j["features"][0]["geometry"]; pol = g["coordinates"] if g["type"] == "MultiPolygon" else [g["coordinates"]]
uit = []
for q in pol:
    r = [(y, x) for x, y, *_ in q[0]]; h = len(r) // 2; r = dun(r[:h + 1], 60)[:-1] + dun(r[h:], 60)
    if len(r) > 3: uit.append([[round(a, 4), round(b, 4)] for a, b in r])
print("grens", [len(r) for r in uit][:20]); schrijf("grens_nl.json.gz", uit)
