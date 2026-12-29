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
"""Maakt de compacte autolijst voor de apps uit Open EV Data (MIT met naamsvermelding, zie data/AUTOS-LICENTIE.txt).
   git clone https://github.com/KilowattApp/open-ev-data && python3 tools/autos.py open-ev-data"""
import json, pathlib, re, sys
W = pathlib.Path(__file__).resolve().parent.parent
bron = pathlib.Path(sys.argv[1])
MERK = {"Opel / Vauxhall": "Opel", "Skoda": "Škoda", "Mini": "MINI", "Vinfast": "VinFast"}
# Een deel van de bron heeft afgekapte namen ("long range 2wd", "250 4matic"); die auto's staan er ook met hun volle naam in.
GOED = re.compile(r"^(e-tron|e-Niro|e-Soul|e-NV|e-C|e-B|e-J|e-S|e-E|e-P|e-R|e-Tr|e-Go|e-Up|e-up|e-\d|e:N|e TGE|eVito|e$|ë-|i\d|iX|iOn|i-M|i-P|iEV|fortwo E|forfour E|bZ|\d{1,3}[a-zA-Z]*$|\d{1,3}[a-zA-Z]? [A-Z]|\d{3}[eE] )")
NIET = {"Sono", "Lightyear", "Fisker", "Micro", "Carver", "Artega", "Elaris", "Skywell", "Silence", "e.GO Mobile"}   # niet of nauwelijks op de weg, of zonder snelladen
uit, gezien = [], set()
for x in json.loads((bron / "data/ev-data.json").read_text())["data"]:
    if x["vehicle_type"] == "motorbike": continue
    dc, ac = x.get("dc_charger") or {}, x.get("ac_charger") or {}
    merk = MERK.get(x["brand"], x["brand"])
    naam = " ".join(f"{x['model']} {x.get('variant') or ''}".replace("Vauxhall", "").split())
    if merk == "Hyundai" and re.match(r"[56] (long|stand|n)", naam): naam = "IONIQ " + naam.replace("long range", "Long Range").replace("standard range", "Standard Range").replace("2wd", "2WD").replace("awd", "AWD").replace(" n", " N")
    if re.fullmatch(r"[\d. ]+kwh.*|1st|4s|\d\d\dx?|85x|3|250|300e|450e", naam) or (merk == "Maxus" and naam == "9"): continue
    if merk in NIET or naam in ("Twizy", "Roadster") or not (naam[0].isupper() or naam[0] == "#" or GOED.match(naam)) or x["energy_consumption"]["average_consumption"] > 40: continue
    curve = [[round(p["percentage"]), round(p["power"], 1)] for p in dc.get("charging_curve") or []]
    a = {"id": x["id"][:13], "m": merk, "n": naam, "j": x.get("release_year") or 0, "k": x["usable_battery_size"], "v": x["energy_consumption"]["average_consumption"],
         "ac": round(ac["max_power"], 1) if 0 < (ac.get("max_power") or 0) <= 22 or "Zoe" in naam else 11, "dc": round(dc.get("max_power") or 0), "s": "chademo" if "ccs" not in (dc.get("ports") or ["ccs"]) and "chademo" in dc["ports"] else "ccs", "c": curve if dc else []}
    sleutel = (merk, naam.lower(), a["k"])
    if sleutel in gezien or not a["k"] or not a["v"]: continue
    gezien.add(sleutel); uit.append(a)
assert len({a["id"] for a in uit}) == len(uit), "dubbele id"
uit.sort(key=lambda a: (a["m"].lower(), a["n"].lower(), -a["j"]))
tekst = json.dumps(uit, ensure_ascii=False, separators=(",", ":"))
for doel in ("ios/App/autos.json", "android/app/src/main/assets/autos.json"):
    p = W / doel; p.parent.mkdir(parents=True, exist_ok=True); p.write_text(tekst, encoding="utf-8")
(W / "data/AUTOS-LICENTIE.txt").write_text("Autogegevens in autos.json: Open EV Data (https://github.com/KilowattApp/open-ev-data)\n\n" + (bron / "LICENSE").read_text())
print(len(uit), "auto's,", len(tekst) // 1024, "kB")
