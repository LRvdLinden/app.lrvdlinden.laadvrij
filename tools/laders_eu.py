#!/usr/bin/env python3
"""Snelladers buiten Nederland (CCS, vanaf 100 kW) voor laadstops in de navigatie → website/beheer/api/_lib/laders_eu.json.gz

  python3 tools/laders_eu.py <werkmap>      (haalt de bestanden zelf op; draai dit een paar keer per jaar)

Duitsland: Ladesäulenregister van de Bundesnetzagentur (CC BY 4.0). Frankrijk: Base nationale des IRVE, data.gouv.fr (Licence Ouverte).
Andere landen: OpenStreetMap (ODbL). Dit zijn vaste gegevens: of er een plek vrij is weten we alleen in Nederland."""
import csv, gzip, io, json, math, pathlib, re, sys, time, urllib.parse, urllib.request
W = pathlib.Path(sys.argv[1]); UIT = pathlib.Path(__file__).resolve().parent.parent / "website/beheer/api/_lib/laders_eu.json.gz"
UA = {"User-Agent": "Laadvrij/1.0 (+https://laadvrij.lrvdlinden.app)"}; MIN = 100
csv.field_size_limit(10**8)
def haal(naam, url, data=None):
    p = W / naam
    if not p.exists() or p.stat().st_size < 2000: p.write_bytes(urllib.request.urlopen(urllib.request.Request(url, data, UA), timeout=300).read())
    return p
def getal(s):
    try: return float(str(s).replace(",", ".").strip())
    except ValueError: return 0.0
punten = []   # (lat, lon, naam, wie, kw, aantal, land)

html = haal("de.html", "https://www.bundesnetzagentur.de/DE/Fachthemen/ElektrizitaetundGas/E-Mobilitaet/start.html").read_text("utf-8", "replace")
t = haal("de.csv", re.search(r'https://data\.bundesnetzagentur\.de/[^"]+Ladesaeulenregister[^"]+\.csv', html).group(0)).read_bytes()
t = t.decode("utf-8-sig") if t[:3] == b"\xef\xbb\xbf" else t.decode("latin1")
r = csv.reader(io.StringIO(t), delimiter=";"); kop = next(x for x in r if x and x[0].startswith("Ladeeinrichtungs-ID")); K = {k: i for i, k in enumerate(kop)}
for x in r:
    if len(x) < len(kop) or x[K["Status"]] != "In Betrieb": continue
    kw = [getal(x[K[f"Nennleistung Stecker{n}"]].split(";")[0]) for n in range(1, 7) if f"Steckertypen{n}" in K and re.search("CCS|Combo", x[K[f"Steckertypen{n}"]], re.I)]
    kw = [k for k in kw if MIN <= k <= 1000]
    if kw: punten.append((getal(x[K["Breitengrad"]]), getal(x[K["Längengrad"]]), f'{x[K["Straße"]]} {x[K["Hausnummer"]]}, {x[K["Ort"]]}', x[K["Anzeigename (Karte)"]] or x[K["Betreiber"]], max(kw), len(kw), "DE"))
print("DE", len(punten))

d = json.loads(haal("fr.json", "https://www.data.gouv.fr/api/1/datasets/5448d3e0c751df01f85d0572/").read_text())
n = len(punten); gezien = set()
with open(haal("fr.csv", next(x["url"] for x in d["resources"] if x["format"] == "csv")), encoding="utf-8", errors="replace", newline="") as f:
    for x in csv.DictReader(f):
        kw = getal(x["puissance_nominale"]); kw = kw / 1000 if kw > 2000 else kw
        if kw < MIN or kw > 1000 or x["prise_type_combo_ccs"].lower() not in ("true", "1") or x["condition_acces"].lower().startswith("accès rés") or x["id_pdc_itinerance"] in gezien: continue
        gezien.add(x["id_pdc_itinerance"]); punten.append((getal(x["consolidated_latitude"]), getal(x["consolidated_longitude"]), x["nom_station"] or x["adresse_station"], x["nom_enseigne"] or x["nom_operateur"], kw, 1, "FR"))
print("FR", len(punten) - n)

for land in "BE LU CH AT DK IT CZ SE NO ES PL PT GB SI HR HU SK LI".split():
    q = f'[out:json][timeout:280];area["ISO3166-1"="{land}"][admin_level=2]->.a;nwr(area.a)["amenity"="charging_station"]["socket:type2_combo"];out center tags;'
    for host in ("https://overpass-api.de/api/interpreter", "https://maps.mail.ru/osm/tools/overpass/api/interpreter", "https://overpass.private.coffee/api/interpreter"):
        try:
            l = json.loads(haal(f"osm_{land}.json", host, urllib.parse.urlencode({"data": q}).encode()).read_text())["elements"]
            if l: break
            (W / f"osm_{land}.json").unlink()      # tijd op bij de server: leeg antwoord
        except Exception as e: l = []; (W / f"osm_{land}.json").unlink(missing_ok=True); time.sleep(3)
    n = len(punten)
    for e in l:
        g = e["tags"]; m = re.findall(r"(\d+(?:[.,]\d+)?)\s*(kw|w)?", (g.get("socket:type2_combo:output") or g.get("charging_station:output") or "").lower()); kw = max([getal(a) / (1000 if b == "w" or getal(a) > 2000 else 1) for a, b in m] or [0])
        if kw < MIN or kw > 1000 or g.get("access") in ("private", "no", "customers", "permit") or g.get("motorcar") == "no": continue
        c = e.get("center", e); s = g.get("socket:type2_combo", ""); straat = " ".join(filter(None, (g.get("addr:street"), g.get("addr:housenumber")))); wie = g.get("brand") or g.get("operator") or g.get("network") or ""
        punten.append((c["lat"], c["lon"], g.get("name") or straat or wie or "Snellader", wie, kw, int(s) if s.isdigit() else int(g["capacity"]) if g.get("capacity", "").isdigit() else 2, land))
    print(land, len(punten) - n, "van", len(l))

# palen op hetzelfde terrein samen: binnen 120 meter van dezelfde aanbieder
vak, uit = {}, []
for la, lo, naam, wie, kw, aantal, land in punten:
    if not (35 < la < 72 and -12 < lo < 32): continue
    wie = re.sub(r"\s+(GmbH|AG|SE|SAS|S\.A\.|B\.V\.|mbH|& Co\.? KG|KG|eG)\b.*", "", wie).strip()[:40]; naam = re.sub(r"\s+", " ", naam).strip()[:60]
    a, b = int(la * 400), int(lo * 260); raak = None
    for i in range(a - 1, a + 2):
        for j in range(b - 1, b + 2):
            for s in vak.get((i, j), ()):
                if s["wie"].lower() == wie.lower() and math.hypot((s["la"] - la) * 111320, (s["lo"] - lo) * 111320 * math.cos(math.radians(la))) < 120: raak = s
    if raak: raak["n"] += aantal; raak["kw"] = max(raak["kw"], kw)
    else: s = dict(la=la, lo=lo, naam=naam, wie=wie, kw=kw, n=aantal, land=land); vak.setdefault((a, b), []).append(s); uit.append(s)
uit.sort(key=lambda s: (s["la"], s["lo"]))
rijen = [[f'{s["land"]}{i}', s["naam"], s["wie"], round(s["la"], 5), round(s["lo"], 5), int(s["kw"]), min(s["n"], 99), s["land"]] for i, s in enumerate(uit)]
UIT.write_bytes(gzip.compress(json.dumps({"gemaakt": time.strftime("%Y-%m-%d"), "palen": rijen}, ensure_ascii=False, separators=(",", ":")).encode(), 9, mtime=0))
from collections import Counter
print(len(rijen), Counter(r[7] for r in rijen), UIT.stat().st_size)
