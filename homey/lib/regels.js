'use strict';

/* Zuivere regels zonder Homey: overgangen, stille uren, groeperen en kiezen. */

const VERS = 10 * 60000;          // een oudere vorige stand telt niet als overgang (na een herstart of storing)
const WACHT_MAX = 8 * 3600000;

/** Hoe oud mag de vorige stand zijn? Wie maar elke 15 of 30 minuten kijkt, moet ook een overgang kunnen zien. */
const versVoor = minuten => Math.max(VERS, (Number(minuten) || 0) * 150000);

/** Welke gebeurtenissen horen bij deze nieuwe stand? `oud` is de vorige stand van dezelfde paal. */
function overgang(oud, nieuw, nu, vers = VERS) {
  const uit = [];
  if (!oud || !Number.isFinite(oud.at) || nu - oud.at > vers) return uit;
  if (nieuw.totaal > 0 && oud.totaal > 0) {
    if (oud.vrij === 0 && nieuw.vrij > 0) uit.push('vrij');
    if (oud.vrij > 0 && nieuw.vrij === 0) uit.push('vol');
    if (oud.vrij !== nieuw.vrij) uit.push('aantal');
    if (nieuw.vrij === nieuw.totaal && oud.vrij < oud.totaal) uit.push('helemaal');
  }
  if (Number.isFinite(oud.prijs) && Number.isFinite(nieuw.prijs) && oud.prijs !== nieuw.prijs) uit.push('prijs');
  for (const k of ['start', 'minuut']) if (Number.isFinite(oud[k]) && Number.isFinite(nieuw[k]) && oud[k] !== nieuw[k]) uit.push(k);
  if (!oud.storing && nieuw.storing) uit.push('storing');
  return uit;
}

/** Stekkertypes waar net een plek bij vrijkwam. */
const soortVrij = (oud, nieuw) => Object.keys(nieuw || {}).filter(k => (oud || {})[k] && oud[k][0] === 0 && nieuw[k][0] > 0);

/** Zakt de prijs onder deze grens? */
const zakt = (oud, nieuw, grens) => Number.isFinite(oud) && Number.isFinite(nieuw) && oud >= grens && nieuw < grens;

/** Stand van een groep palen. `standen` = lijst van { naam, vrij, totaal, prijs } of null. */
function groepStand(standen) {
  const l = standen.filter(p => p && p.totaal > 0);
  const vrij = l.filter(p => p.vrij > 0);
  const prijzen = (vrij.length ? vrij : l).map(p => p.prijs).filter(Number.isFinite);
  return {
    palen: l.length, vrijePalen: vrij.length, vrij: l.reduce((n, p) => n + p.vrij, 0), totaal: l.reduce((n, p) => n + p.totaal, 0),
    prijs: prijzen.length ? Math.min(...prijzen) : null, eerste: vrij[0] || null,
  };
}

/** Stand van een zoekgebied. `palen` staan op afstand; `prijs` per paal mag ontbreken. */
function gebiedStand(palen, w) {
  const l = palen.filter(p => p.totaal > 0 && past(p, w));
  const vrij = l.filter(p => p.vrij > 0);
  const geprijsd = vrij.filter(p => Number.isFinite(p.prijs));
  const goedkoop = geprijsd.reduce((b, p) => (!b || p.prijs < b.prijs ? p : b), null);      // bij gelijke prijs wint de dichtstbijzijnde
  return {
    lijst: l, palen: l.length, vrijePalen: vrij.length, vrij: l.reduce((n, p) => n + p.vrij, 0), totaal: l.reduce((n, p) => n + p.totaal, 0),
    dichtst: vrij[0] || null, goedkoop, prijs: goedkoop ? goedkoop.prijs : null,
  };
}

/** Gebeurtenissen in een gebied. `oud` en `nieuw` = { palen, vrijePalen, prijs, goedkoop (id), at }. */
function gebiedOvergang(oud, nieuw, nu, vers = VERS) {
  const uit = [];
  if (!oud || !Number.isFinite(oud.at) || nu - oud.at > vers || !oud.palen || !nieuw.palen) return uit;
  if (!oud.vrijePalen && nieuw.vrijePalen) uit.push('vrij');
  if (oud.vrijePalen && !nieuw.vrijePalen) uit.push('vol');
  if (oud.vrijePalen !== nieuw.vrijePalen) uit.push('aantal');
  if (oud.goedkoop && nieuw.goedkoop && oud.goedkoop !== nieuw.goedkoop) uit.push('goedkoopst');
  if (Number.isFinite(oud.prijs) && Number.isFinite(nieuw.prijs) && nieuw.prijs < oud.prijs) uit.push('prijs');
  return uit;
}

/** Sorteren en inkorten voor de lijstwidget en de lijst als tekst. */
function kiesLijst(palen, { sorteer = 'nearest', alleenVrij = false, aantal = 5 } = {}) {
  const l = palen.filter(p => !alleenVrij || p.vrij > 0);
  const prijs = p => (Number.isFinite(p.prijs) ? p.prijs : Infinity);
  if (sorteer === 'cheapest') l.sort((a, b) => (b.vrij > 0) - (a.vrij > 0) || (prijs(a) === prijs(b) ? a.afstand - b.afstand : prijs(a) - prijs(b)));
  return l.slice(0, Math.min(20, Math.max(1, aantal)));
}

/** Coördinaten uit een Flow: tekst of getal, met punt of komma. Alleen plekken in Nederland. */
function leesPlek(lat, lon) {
  const g = v => (String(v === null || v === undefined ? '' : v).trim() === '' ? NaN : Number(String(v).trim().replace(',', '.')));
  const p = { lat: g(lat), lon: g(lon) };
  return p.lat > 50.5 && p.lat < 53.8 && p.lon > 3 && p.lon < 7.5 ? p : null;
}

const minuten = s => { const m = /^(\d{1,2}):(\d{2})$/.exec(s || ''); return m && +m[1] < 24 && +m[2] < 60 ? +m[1] * 60 + +m[2] : null; };

/** Valt dit tijdstip (minuten na middernacht) in de stille uren? Mag over middernacht heen; gelijk begin en eind = uit. */
function stil(van, tot, nu) {
  const a = minuten(van);
  const b = minuten(tot);
  if (a === null || b === null || a === b) return false;
  return a < b ? nu >= a && nu < b : nu >= a || nu < b;
}

/** Dag (maandag = 0), uur en minuut in de tijdzone van Homey. */
function klok(datum, zone) {
  const d = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: zone, weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
    .formatToParts(datum).map(p => [p.type, p.value]));
  return { dag: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(d.weekday), uur: +d.hour, minuut: +d.minute };
}

/** Palen die dicht bij elkaar staan gaan samen in één verzoek (vakken van hooguit ongeveer 5 bij 5 km). */
function groepeer(lijst) {
  const g = [];
  for (const p of lijst) {
    const past = g.find(k => {
      const n = Math.max(k.n, p.lat); const z = Math.min(k.z, p.lat); const o = Math.max(k.o, p.lon); const w = Math.min(k.w, p.lon);
      return n - z <= 0.045 && o - w <= 0.07;
    });
    if (past) {
      past.n = Math.max(past.n, p.lat); past.z = Math.min(past.z, p.lat); past.o = Math.max(past.o, p.lon); past.w = Math.min(past.w, p.lon); past.palen.push(p);
    } else g.push({ n: p.lat, z: p.lat, o: p.lon, w: p.lon, palen: [p] });
  }
  return g.map(k => ({ west: k.w - 0.0006, zuid: k.z - 0.0004, oost: k.o + 0.0006, noord: k.n + 0.0004, palen: k.palen }));
}

/** Past de paal bij de voorkeuren uit de app-instellingen? */
const past = (p, w) => p.kw >= (w.minKw || 0) && (!w.aanbieder || p.aanbieder === w.aanbieder);

/** Dichtstbijzijnde vrije paal; eerst volgens de voorkeuren, anders gewoon de dichtstbijzijnde. */
function dichtstbij(palen, w, niet) {
  const vrij = palen.filter(p => p.id !== niet && p.vrij > 0);
  return vrij.find(p => past(p, w)) || vrij[0] || null;
}

module.exports = { versVoor, gebiedStand, gebiedOvergang, kiesLijst, leesPlek, overgang, soortVrij, zakt, groepStand, stil, klok, groepeer, past, dichtstbij, minuten, VERS, WACHT_MAX };
