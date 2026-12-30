'use strict';

/* Controleert of elke zichtbare tekst in alle 13 talen van Homey bestaat en of elke gebruikte sleutel er is. */
const fs = require('fs');
const path = require('path');

const W = path.join(__dirname, '..');
const TALEN = ['en', 'nl', 'de', 'fr', 'it', 'sv', 'no', 'es', 'da', 'ru', 'pl', 'ko', 'ar'];
const fout = [];
const lees = f => JSON.parse(fs.readFileSync(path.join(W, f), 'utf8'));
const plat = (o, v = '') => Object.entries(o).reduce((u, [k, x]) => (x && typeof x === 'object' ? { ...u, ...plat(x, `${v}${k}.`) } : { ...u, [v + k]: x }), {});
const gaten = s => (String(s).match(/__\w+__|\[\[\w+\]\]/g) || []).sort().join();

const L = Object.fromEntries(TALEN.map(t => [t, plat(lees(`locales/${t}.json`))]));
for (const t of TALEN) {
  for (const k of new Set([...Object.keys(L.en), ...Object.keys(L[t])])) {
    if (!String(L[t][k] || '').trim() || !(k in L.en)) fout.push(`${t}: ${k} ontbreekt`);
    else if (gaten(L.en[k]) !== gaten(L[t][k])) fout.push(`${t}: ${k} heeft andere invulplekken`);
  }
}
function loop(n, waar) {
  if (!n || typeof n !== 'object') return;
  if (!Array.isArray(n) && 'en' in n) {
    for (const t of TALEN) {
      if (!(t in n)) fout.push(`${waar}: ${t} ontbreekt`);
      else if (typeof n.en === 'string' && gaten(n.en) !== gaten(n[t])) fout.push(`${waar}: invulplekken verschillen (${t})`);
      else if (typeof n.en === 'string' && n.en.includes('!{{') !== n[t].includes('!{{')) fout.push(`${waar}: !{{…}} ontbreekt (${t})`);
    }
    return;
  }
  for (const [k, x] of Object.entries(n)) loop(x, `${waar}.${k}`);
}
const alle = d => fs.readdirSync(path.join(W, d), { withFileTypes: true }).filter(e => e.name !== 'node_modules' && e.name !== '.homeybuild')
  .flatMap(e => (e.isDirectory() ? alle(path.join(d, e.name)) : [path.join(d, e.name)]));
const bestanden = alle('.');
for (const f of bestanden.filter(b => /compose.*\.json$|homeychangelog\.json$/.test(b))) loop(lees(f), f);
for (const t of TALEN) if (!fs.existsSync(path.join(W, t === 'en' ? 'README.txt' : `README.${t}.txt`))) fout.push(`README ${t} ontbreekt`);

const code = bestanden.filter(f => /^(app|api|lib|drivers|widgets|settings)/.test(f) && /\.(js|html)$/.test(f)).map(f => fs.readFileSync(path.join(W, f), 'utf8')).join('\n');
const gebruikt = new Set([...code.matchAll(/['"]((?:meta|errors|notify|fault|pair|set|stores|more_apps|footer|w)\.[a-z0-9_]+)['"]/g)].map(m => m[1]));
for (const k of gebruikt) if (!(k in L.en)) fout.push(`sleutel ${k} wordt gebruikt maar bestaat niet`);
for (const k of Object.keys(L.en)) if (!gebruikt.has(k) && !k.startsWith('fault.')) fout.push(`sleutel ${k} wordt nergens gebruikt`);

if (fout.length) { console.error(fout.join('\n')); process.exit(1); }
console.log(`Teksten in orde: ${Object.keys(L.en).length} sleutels in ${TALEN.length} talen`);
