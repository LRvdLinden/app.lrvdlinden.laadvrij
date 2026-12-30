#!/usr/bin/env python3
"""Controleert het voorstel: maten, RGB zonder alfa, aantallen, tekenlimieten en of het tekstdocument gelijk is aan de bestanden.  python3 docs/appstore-build7/controle.py"""
import pathlib, re, sys
from PIL import Image
H = pathlib.Path(__file__).resolve().parent; M = H / "metadata"; fout = []; t = (H.parent / "appstore-voorstel-build7.md").read_text(encoding="utf-8")
MAAT = {"iphone-6.3": (1206, 2622), "iphone-6.1": (1179, 2556), "ipad-13": (2064, 2752)}
for d, m in MAAT.items():
    l = sorted((H / "screenshots/nl-NL" / d).glob("*.png")); print(d, len(l), "beelden")
    if not 1 <= len(l) <= 10: fout.append(f"{d}: {len(l)} beelden")
    for f in l:
        i = Image.open(f)
        if i.size != m or i.mode != "RGB" or "transparency" in i.info: fout.append(f"{f.name}: {i.size} {i.mode}")
l = list((H / "marketing/nl-NL").glob("*.png")); print("marketing", len(l), "beelden")
for f in l:
    i = Image.open(f)
    if f"{i.width}x{i.height}" != f.stem.split("_")[1] or i.mode != "RGB": fout.append(f"{f.name}: {i.size} {i.mode}")
for naam, grens in {"subtitle": 30, "promotional_text": 170, "keywords": 100, "description": 4000, "release_notes": 4000, "notes": 4000}.items():
    for f in M.rglob(naam + ".txt"):
        x = f.read_text(encoding="utf-8").rstrip("\n"); n = len(x.encode()) if naam == "keywords" else len(x); print(f"{f.relative_to(M)}: {n} van {grens}")
        if n > grens: fout.append(f"{f.name}: {n} > {grens}")
        if x not in t and x.replace("\n", "<br>") not in t: fout.append(f"{f.relative_to(M)} wijkt af van het tekstdocument")
        if naam == "keywords" and (", " in x or len(set(x.split(","))) != len(x.split(","))): fout.append(f"{f}: spatie of dubbel woord")
for f in M.rglob("*.txt"):
    if f.name == "notes-nl.txt": continue
    x = f.read_text(encoding="utf-8")
    for w in (r"[—–]", r"!", r"groene golf", r"alle trajectcontroles", r"all average speed", r"ambulance"):
        if re.search(w, x, re.I): fout.append(f"{f.relative_to(M)}: {w}")
print("\n".join(["FOUT"] + fout) if fout else "Alles goed"); sys.exit(bool(fout))
