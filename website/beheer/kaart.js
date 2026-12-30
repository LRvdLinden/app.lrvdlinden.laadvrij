/*
 * © 2026 PixelForges. Alle rechten voorbehouden.
 * Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
 * worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande
 * schriftelijke toestemming.
 * Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl
 *
 * © 2026 PixelForges. All rights reserved.
 * This code (in whole or in part) is the property of PixelForges and may not be
 * copied, reused, modified or distributed without prior written permission.
 * Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
 */
// Kaart van Nederland als SVG, zonder kaartdienst: niemand ziet waar we kijken. De grens komt uit _lib/grens_nl.json.gz (CBS en Kadaster, via PDOK).
const K = Math.cos((52.15 * Math.PI) / 180), W = 1940, H = 2280, NS = "http://www.w3.org/2000/svg";
const px = (lat, lon) => [(lon - 3.29) * K * 800, (53.59 - lat) * 800];
const GRENS = "M1307 1474l0-1 2-3 9-5 2-1 6-5 0-3-4-3 0-4 3-4-1 1-1-2-2 1-1-2-2 1 0-3-1-1 2-3-1-1 2-2-11-10-4-1 0-1-1-2 1-1 2 1 3-2-7-5 9-11 4 3 8 2 7-1 7-4 1-3 6-3 1 2 1-1 1 1 3-4 6-4-1-3 4-1 1-6 13 10 6 3 17 1 15 5-1-10 0-4 1-2-8-4-3-3 0-5-3-8-10-5-7 0 3-2 1-3 2 1 1-3 4 2 15-5 5 5 2-2 6 6 4 2-1 2 1 1-4 1 1 4 7 6 8 5 9-2 14 2 4-5 5 0 9 5 0 1 1 1 3 13 7-2 13 0 6 4 2 6 0 3 2 1 4-1 6 1 7 5 2 0-2-7 3 0-3-7 3-7-10-7-1-2 2-7 1 0 2 3 1-1 2 2 2-2 1 1 2-1 3 3 4 1 1 4 2 1 5-2 2-2 2 0 5 7 5 2 3-2 2-1 9-4 1-2-1-2 1 0 6-5 5 0 7-6 2-3 3 2-1-2 2-1 2 4 2-1 1-1 4-4 8-4 19-7 5 1 1-3 23-10 0 1 3 1 3-1 1 5 3 0-1 3 10 8 5-2 2-5 7-2 2-4 7-3 10-11-2-1 4-3 2-6 0-13 7-2 1-2 7 0 2-6-1-7 0-5-2-6-9-1 2-2-20-16-3-1-1-3-5-5-19-9-13 0-1-12 2-1 3-6 0-3-1-2 20-4 6-6 2-2-3-6 3-3 2 1 3-19 30 0 16-1 6-6 3-2 4-21-1 0 13-11 1-5 21-4 11-19 4-13 2-2 0-1 9-3 8 3 9-2 11-6 2-5-11-12-5-12-2-2 0-3 1-3-2-5 0-4 7-15-1-1 4-2 0-1 1-3-1-3 4-7 1-4 8-12 0-17-4-13-3-5 0-3-2-1-1 1-8-2-7-16-6-5-2-13-7-18-2-2-5 3-8 18-7 6-2 1-40-13-4 1 1-8-39 0-11-3-14-11-3 0-10-7 3-28-11-26 17 4 0-1 2-2 3-9 7 1 6 3 7-2 0-2-24-20 4-21-6-9-2-1 2-2 6-3 8-9 5-2 0 1 3-2 4 1 5-3 6-1 2 1 5-1 2 3 5 1 9-4 7 3 7-1 4-3 3 3 9-1 2 2 6 2 1 4 2 1 4 0 5 2 3-1 4 0 3-2 5 0 3-4 8 4 5-1 2 3 3 2 12 1 2 2 1 0 6-9 8-133 11-23-3-9 8-11 38-62 14-47 4-6-2-3-7-56 2-26-10-6 1-2-2-3-1-9 2-1 3-6 1-11 6-12 5-1 7-2-10-7 5-7 0-14-4-11 1 0-12-83-8-1-29 2-25 6-20 0-7-2-5-4-1-4 0-10-20-36-10-36-8-15-4-3-8-3-9 0-8-3-18-20-76-54-14-12-12 10-90-2-38 21-15 11-66 10-30-8-7 22-30 3-22 0-23 7-59 7-66 3-45-18-29 18-30 10-66 22-89 18-7 18-30 15-7 36-29 7-59 43-33 22-11 15 0 25-50 76-15 32 1 36-37 18 1 15 16 16-8 41 31 4 0 1-18 69-10 27-3 15-3 15-4 35-2 16 0 6-8 57-9 56-7 20-4 9-4-1-5 2-8 6-1 3 1 6 3 5 4 2 4 0 1 7-2 10-21 54-13 30-25 52-30 52-13 19-23 29-14 15-7 3-3 5 1 3-47 55-12 16-4 5-38 1-39 12-7 54 16 8-9 49-46 17-86 76-56 103-42 25-16-34-32 19-39 127 22 44 5 5 6 11-1 8 5 6 1 6-13 15 9 10-6 3 2 5 6 4 0 5-3 1 0 2 2 2 4 1 3 7 5 2 2 4 2 0 2-2 1 2 3 3 1 7 3 0 8 3 39-4-6-33 6-1 3 4 2 0 2-6 6 1 2-1 0-3 2-1 4 3 2 4 2-1 1 1 1-1 0-3 2 0-3-5 4-6 1 1 11 6 4 4 2-1 7 5 2-2 7 0 9 6 0 2 6 0 2 3 9 3 4 1 2-2 14 4 0-1 2 1 3 6 3 1 2-3 6 4 5 2-3 8 0 16 1 10 3 1 1 1 3 1-1-3 1 0 10 4 5-4 7 2 1-2 4 2 14-9 2 3-1 4-7 5 4 3 1 3 4-3 2 2 6-3 2-3 2 1-2-6 2 0 0-2 3 0 2-2 3 6 5-2 6-1 3-6 7-1 4-7 1 0 2-2 3-1 2-3 6-3 3 0 2 3 5-4 2 4 11-3 4-5 47-33 37-49-7-5-2-4-3-7 58-3 3 16 5-1 16 3 7-2 12-6 4 1-3-6 3-3-19-27-4-10 3-2 1-3 2 0-1-3-1 0 0-1 2 1 1-3-1 0 0-5-2-4-3 1-3-1 1-3 1 1 29-16 11-2 5-6 5 1 26-4 5 7-9 19 2 22 20-8 27 5 5 3 5-4 3 2 6-1-1-15 9-5 4 0 5-11 0-2 6-1 0-2 2-2 4-8 9-5 2-4-1-1 2-3 3 0 1-2 6-2 4 1 1 3 4 1 3-1 9 5 3 9 10 1-3 16 4 2-3 2-1-2-4 6-2 2 2 21 3 2 4-2-3 4 0-1-5-2 0-1-2 0-3-3-4 0-1-2-6 0-2-1-1-2-3 0-7 2 2 3 0 2-1 3 1 3 0 1 1 1 2 0 6 4 1-1 1 0 23-4 4 2 1-1 3 1 2-1 0 3 3 1 0-2 1-1 4-2 1 0 2 0 0-1 4 1 3 3 1-3 1 1 1 0-2 3 2 0 0-2 0 2 3 2 0 4 4 2-1 1 1 1 3 0 0 0-3 1-2 1 4 1 3-1-2-3 2-1 1 3 16-21 21-17 0-6 2-1 1-2-2-8 2-6 3-2 2-5 6-5 3 1-1 6 4 6 16 0 13 32-17 30 23 26 1 5 6 6 1 26 14 4 5-5 12-3 2-2 20 14-8 29 6 6 13-4 16 4 9-2 11 1 3-3 1-8 35 11 8-11 3 0 1-5 12-2 5-5 1-3 3-3-1-1 17 4 1 4 5 7 8 8 6 4 0 3-1 14 3 18 45 20 0 3-2 0 4 7 3-1 4 0 2 1 0 2 7-2 3 2 0-1 3 0 0 1 3 0 1 2 5-4 9-1 1 1 0-1 2-3 6 4 0 0 5 1 5 4-2 4 3 2-5 2 0 4 3 0-1-1 2 0-1 2 2-1 0 3-2 4 1 0 0 3 4-1 3-4 4 0 3-4 5 3 0-4 4-3 4 4 0 3 3 1-1 3 9 7-4 3-3 8-8 2-7 8-1 5 1 3 2 1 5-1 2 1 2 3 0 4-1 2-3 3-8-3-4 2-2 2 0 3 5 6-1 2-2 2-2 3 3 6-1 2-3 2-6-3-4 0-1 11-6 11 0 4 7 2 2 3-5 11 0 8-6 7-2 7-7 3-1 5-3 2-4 7 1 4 4 1 4-2 3-3 3 0 3 3 1 5-6 3-3 10-6 8-1 3 0 7-2 3-3 0-5-3-3 1-2 3 0 8-2 3-5 4-1 7-5-1-5 4-1 0-2 2-1-1-3 3 2 2-4 4 2 1-2 3 1 0-1 1 1 1-1 2 1 3-1 0-1 3 2 3-1 1 2 1-1 2 4 4-1 5 1-1 3 3-2 3 7 3 1-1 2 1 2 0 1 3 2-1 5 2 0 12 2 13-1 6-7 10 0 2 3 0 0 1 6 1 1-3 2 0 3-2 2 1 2-4 5 6 4 0 1-3 0-1 2-5 10-11 4-1 2 1 1 7 2 5 5-2 7 11 3 0 4-2 4 0 4-4 3-1 2 9 2-3 5-5 7-1 5-4 1 5 0 6 6 4 2-3 1-1 1 2 2-2 1 1 0 4 3-1 4-5 3 1 12-5 0 1 6 1 1 2 0 2 4 2 7-1 1 1 7-2 4 1-2-8 5-8-10-7-6-4 0-2-3-3-5-1-2-2 0-4 5-6 9 7 3-2 3-5 5-3-2-2 2-3-2-5 2-1-3-2-2-3 1-3-1-1 2-6 4-1 3-2 4-1 6-5 1 2 0 3 9 4 1-12 3-3 3-6-2-3 1-3-2-2-2 0 0-3-2-5 3-13 6-10-2 2-6-3-2 0-2 1-7-1 1-4-3-2-2 2-3-3-11-3-1-10 1-4-6-3 5-5 5-17-20 1-2-1-7 3-5-4-1-3-10 3-8 6-6 2-4 0-2-4 5-6 1-12-5-2 0-5-4-2-2 0-2-3-2-9 1-7-5-7 0-4 12-1 11-12 2 3 4 12 4 6 2 5 6-2 4 2 0-3 0-2 4-2 1-2 0-4 1-2-1-1 1-2 0-3 5-7 0-2 4-2 4-7 6-6 2 0 2-3 1 2 8-3 10-11-1-1 3-4 8-2-1-2 3-1 0-3 1 2 2-1-1-1 2-1-1-1 2-5 3 0 9-3 3-2 0-1 2-2 4 0 7-3 7 0 0-3 6-5-18-12 21-10-8-7-21 11-5 6-6 3-2-1-3 1-3-1-5-9-2-30 2-2 6 0-6-16 6-4 19-22 3-9 8-9 4-8 0-3 3-3 0-4 4-8 0-2 13-2-3-4 18-16-5-22 1-1-1-1 6-8-8-1-3 1 5-27-1-10 4 0-1-7 2-16-2-8-3-5 0-9-1-9-6-11-11-9-10-22-5-3-8-9-4-9-15-11 2-7-1-6 2 1 1-2 4-15 2-2-1-2 4-3-1-2 1-2-7-3-2 2-2-2-4 0-1-2-3 1 0-2-2-1-1 1-20-8 1-1-2-2 1-6-2-4 2-2 0-3-2-3-1-7 3-3 5-1 1-3-3-2 0 2-1 0-1-3-2-3-13-7-5-4-10 0-9 1-1-4 0-4Z";
// [naam, lat, lon, vanaf welke vergroting]
const STEDEN = [["Amsterdam", 52.371, 4.896, 1], ["Rotterdam", 51.922, 4.479, 1], ["Utrecht", 52.091, 5.122, 1], ["Eindhoven", 51.441, 5.47, 1], ["Groningen", 53.219, 6.567, 1], ["Apeldoorn", 52.211, 5.97, 1], ["Maastricht", 50.851, 5.691, 1], ["Leeuwarden", 53.201, 5.8, 1], ["Middelburg", 51.499, 3.61, 1],
  ["Den Haag", 52.07, 4.301, 2], ["Enschede", 52.221, 6.894, 2], ["Zwolle", 52.517, 6.083, 2], ["Arnhem", 51.985, 5.899, 2], ["Breda", 51.589, 4.776, 2], ["Assen", 52.993, 6.564, 2], ["Den Helder", 52.957, 4.76, 2], ["Lelystad", 52.518, 5.471, 2], ["Venlo", 51.37, 6.172, 2],
  ["Haarlem", 52.387, 4.646, 4], ["Almere", 52.351, 5.265, 4], ["Amersfoort", 52.156, 5.388, 4], ["Nijmegen", 51.842, 5.853, 4], ["Tilburg", 51.556, 5.091, 4], ["Den Bosch", 51.69, 5.304, 4], ["Leiden", 52.16, 4.497, 4], ["Dordrecht", 51.813, 4.69, 4], ["Alkmaar", 52.632, 4.749, 4], ["Emmen", 52.785, 6.898, 4], ["Deventer", 52.255, 6.164, 4], ["Gouda", 52.012, 4.71, 4], ["Roermond", 51.194, 5.987, 4], ["Heerlen", 50.888, 5.979, 4], ["Goes", 51.504, 3.889, 4], ["Terneuzen", 51.335, 3.828, 4], ["Hoorn", 52.642, 5.06, 4], ["Sneek", 53.033, 5.656, 4], ["Heerenveen", 52.96, 5.92, 4], ["Hoogeveen", 52.723, 6.476, 4], ["Ede", 52.04, 5.665, 4], ["Doetinchem", 51.965, 6.289, 4], ["Hilversum", 52.229, 5.167, 4], ["Oss", 51.765, 5.518, 4], ["Hengelo", 52.266, 6.793, 4], ["Zutphen", 52.139, 6.196, 4], ["Harderwijk", 52.342, 5.62, 4], ["Tiel", 51.886, 5.431, 4], ["Weert", 51.251, 5.706, 4], ["Bergen op Zoom", 51.494, 4.287, 4]];

/**
 * Tekent punten [{id, lat, lon, naam, kleur: "aan"|"uit"|"blok"}] in `el`. Klik op een punt roept kies(id) aan, klik op een groep zoomt in.
 * Bediening: knoppen, slepen, dubbelklikken, twee vingers, en toetsen + - en pijltjes.
 */
export function kaart(el, punten, { kies, teksten }) {
  let z = 1, cx = W / 2, cy = H / 2, gekozen = null;
  el.innerHTML = `<div class="kaart"><svg role="group" tabindex="0"><path class="land"></path><g class="steden"></g><g class="punten"></g></svg>
    <div class="kaart-knop"><button type="button" class="btn" data-z="in">+</button><button type="button" class="btn" data-z="uit">−</button><button type="button" class="btn" data-z="nl">NL</button></div></div>`;
  const svg = el.querySelector("svg"), gP = el.querySelector(".punten"), gS = el.querySelector(".steden");
  svg.setAttribute("aria-label", teksten.kaart); el.querySelector(".land").setAttribute("d", GRENS);
  for (const [k, t] of [["in", teksten.in], ["uit", teksten.uit], ["nl", teksten.nl]]) el.querySelector(`[data-z="${k}"]`).setAttribute("aria-label", t);
  const maat = () => { const r = svg.getBoundingClientRect(); return [r.width || 600, r.height || 480, r]; };
  // eenheden per beeldpunt: bij vergroting 1 past heel Nederland erin
  const per = () => { const [b, h] = maat(); return Math.max(W * 1.06 / b, H * 1.04 / h) / z; };
  const maak = (naam, attr, ouder) => { const e = document.createElementNS(NS, naam); for (const k in attr) e.setAttribute(k, attr[k]); ouder.append(e); return e; };
  function teken() {
    const [b, h] = maat(), p = per(); cx = Math.max(0, Math.min(W, cx)); cy = Math.max(0, Math.min(H, cy)); if (z <= 1) { cx = W / 2; cy = H / 2; }
    const x0 = cx - (b * p) / 2, y0 = cy - (h * p) / 2; svg.setAttribute("viewBox", `${x0} ${y0} ${b * p} ${h * p}`); svg.classList.toggle("dicht", z > 1);
    const focus = gP.contains(document.activeElement) ? document.activeElement.dataset.id : null; gS.replaceChildren(); gP.replaceChildren();
    const bezet = [];
    for (const [n, la, lo, v] of STEDEN) {
      if (z < v) continue; const [x, y] = px(la, lo), sx = (x - x0) / p, sy = (y - y0) / p; if (sx < 0 || sy < 0 || sx > b || sy > h) continue;
      const af = punten.some((q) => { const [u, v] = px(q.lat, q.lon); return Math.hypot(u - x, v - y) < 16 * p; }) ? 15 : 5, l = sx + af + 3 + n.length * 6.2 > b ? -1 : 1, vak = [l > 0 ? sx : sx - n.length * 6.2 - af - 3, sy - 8, n.length * 6.2 + af + 3]; if (bezet.some((q) => vak[0] < q[0] + q[2] && q[0] < vak[0] + vak[2] && Math.abs(q[1] - vak[1]) < 14)) continue;
      bezet.push(vak); maak("circle", { cx: x, cy: y, r: 1.6 * p }, gS); maak("text", { x: x + af * p * l, y: y + 3.5 * p, "font-size": 10.5 * p, "text-anchor": l > 0 ? "start" : "end" }, gS).textContent = n;
    }
    // punten die op dit scherm over elkaar vallen worden één groep; helemaal ingezoomd liggen ze los
    const groep = []; const ver = z >= 200 ? 0 : 22 * p;
    for (const q of [...punten].sort((a, b) => (b.id === gekozen) - (a.id === gekozen))) { const [x, y] = px(q.lat, q.lon); const g = groep.find((g) => Math.hypot(g.x - x, g.y - y) < ver); g ? g.l.push(q) : groep.push({ x, y, l: [q] }); }
    for (const { x, y, l } of groep.reverse()) {
      const een = l.length === 1, q = l[0], sel = l.some((a) => a.id === gekozen), kleur = ["aan", "blok", "uit"].find((k) => l.some((a) => a.kleur === k));
      const naam = een ? q.naam : `${l.length} ${teksten.groep}`, g = maak("g", { class: `punt ${kleur}${sel ? " sel" : ""}`, tabindex: "0", role: "button", "aria-label": naam, "data-id": q.id }, gP);
      maak("title", {}, g).textContent = naam; maak("circle", { class: "raak", cx: x, cy: y, r: 17 * p }, g); maak("circle", { class: "stip", cx: x, cy: y, r: (een ? (sel ? 8.5 : 6.5) : 11) * p, "stroke-width": 2 * p }, g);
      if (!een) maak("text", { x, y: y + 3.8 * p, "text-anchor": "middle", "font-size": 11 * p }, g).textContent = l.length;
      const open = () => { if (een || z >= 200) { gekozen = q.id; teken(); kies(q.id); } else { const xy = l.map((a) => px(a.lat, a.lon)), as = [0, 1].map((k) => xy.map((v) => v[k])), breed = Math.max(...as.map((v) => Math.max(...v) - Math.min(...v))); zoom(Math.max(2.5, (Math.min(b, h) * 0.5 * p) / (breed || 1)), ...as.map((v) => (Math.max(...v) + Math.min(...v)) / 2)); } };
      g.addEventListener("click", () => { if (!gesleept) open(); }); g.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); open(); } });
    }
    if (focus) gP.querySelector(`[data-id="${CSS.escape(focus)}"]`)?.focus();
  }
  function zoom(f, x = cx, y = cy, vast = false) { const oud = z; z = Math.max(1, Math.min(400, z * f)); if (vast) { cx = x + ((cx - x) * oud) / z; cy = y + ((cy - y) * oud) / z; } else { cx = x; cy = y; } teken(); }
  const plek = (e) => { const [b, h, r] = maat(), p = per(); return [cx + (e.clientX - r.left - b / 2) * p, cy + (e.clientY - r.top - h / 2) * p]; };
  el.querySelectorAll("[data-z]").forEach((k) => k.addEventListener("click", () => { if (k.dataset.z === "nl") z = 1; zoom(k.dataset.z === "in" ? 2 : k.dataset.z === "uit" ? 0.5 : 1); }));
  svg.addEventListener("dblclick", (e) => { e.preventDefault(); zoom(2, ...plek(e), true); });
  svg.addEventListener("wheel", (e) => { if (!e.ctrlKey && !e.metaKey) return; e.preventDefault(); zoom(e.deltaY < 0 ? 1.25 : 0.8, ...plek(e), true); }, { passive: false });
  svg.addEventListener("keydown", (e) => { const s = per() * 60, d = { ArrowLeft: [-s, 0], ArrowRight: [s, 0], ArrowUp: [0, -s], ArrowDown: [0, s] }[e.key]; if (e.key === "+" || e.key === "=") zoom(2); else if (e.key === "-") zoom(0.5); else if (d && z > 1) { cx += d[0]; cy += d[1]; teken(); } else return; e.preventDefault(); });
  const vingers = new Map(); let gesleept = false, afstand = 0;
  svg.addEventListener("pointerdown", (e) => { if (!vingers.size) gesleept = false; vingers.set(e.pointerId, [e.clientX, e.clientY]); afstand = 0; });
  svg.addEventListener("pointermove", (e) => {
    const v = vingers.get(e.pointerId); if (!v) return; const p = per();
    if (vingers.size === 1) { if (!gesleept && Math.hypot(e.clientX - v[0], e.clientY - v[1]) < 5) return; gesleept = true; if (z <= 1) return; svg.setPointerCapture(e.pointerId); cx -= (e.clientX - v[0]) * p; cy -= (e.clientY - v[1]) * p; vingers.set(e.pointerId, [e.clientX, e.clientY]); teken(); return; }
    vingers.set(e.pointerId, [e.clientX, e.clientY]); gesleept = true; const [a, b] = [...vingers.values()], d = Math.hypot(a[0] - b[0], a[1] - b[1]); if (afstand) zoom(d / afstand, ...plek({ clientX: (a[0] + b[0]) / 2, clientY: (a[1] + b[1]) / 2 }), true); afstand = d;
  });
  for (const s of ["pointerup", "pointercancel", "pointerleave"]) svg.addEventListener(s, (e) => { vingers.delete(e.pointerId); afstand = 0; });
  new ResizeObserver(() => { if (svg.isConnected) teken(); }).observe(svg);
  teken();
  return { toon(id) { const q = punten.find((x) => x.id === id); if (!q) return; gekozen = id; [cx, cy] = px(q.lat, q.lon); z = Math.max(z, 6); teken(); } };
}
