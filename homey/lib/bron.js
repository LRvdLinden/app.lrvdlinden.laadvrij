'use strict';

/* Alle gegevens van buiten: NDW (stand van de palen), de server van Laadvrij (prijs, drukte, paalnummers, snelladers,
   storingen) en PDOK (adressen). Eén plek voor timeouts, cache en foutafhandeling. */

const NDW = 'https://dotnl.ndw.nu/api/rest/geojson/dynamic-road-status/charge-point-data/v1/features';
const API = 'https://laadvrij.lrvdlinden.app/beheer/api';
const PDOK = 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free';
const AGENT = 'Laadvrij-Homey/1.0 (+https://laadvrij.lrvdlinden.app)';

class BronFout extends Error {
  constructor(code, bron) { super(`${bron}: ${code || 'geen verbinding'}`); this.code = code; this.bron = bron; }
}

function meters(a, b, c, d) {
  const r = Math.PI / 180;
  const x = (d - b) * r * Math.cos(((a + c) / 2) * r);
  const y = (c - a) * r;
  return 6371000 * Math.sqrt(x * x + y * y);
}

const tekst = s => (typeof s === 'string' ? s.trim() : '');
const heel = v => (Number.isFinite(Number(v)) ? Math.max(0, Math.round(Number(v))) : 0);

function stekker(t) {
  const s = tekst(t);
  if (s.startsWith('IEC_62196_T2_COMBO')) return 'ccs';
  if (s.startsWith('IEC_62196_T2')) return 'type2';
  return s.startsWith('CHADEMO') ? 'chademo' : 'anders';
}

/** Eén kenmerk uit de GeoJSON van NDW, of null als er iets essentieels mist. */
function leesPaal(f) {
  const c = f && f.geometry && f.geometry.coordinates;
  if (!f || typeof f.id !== 'string' || !Array.isArray(c) || !Number.isFinite(c[0]) || !Number.isFinite(c[1])) return null;
  const p = f.properties || {};
  const a = (Array.isArray(p.availabilities) ? p.availabilities : []).map(x => ({
    stekker: stekker(x.connector_type), kw: Math.round((Number(x.power_max) || 0) / 1000), vrij: heel(x.available), totaal: heel(x.total),
    tarieven: Array.isArray(x.tariff_ids) ? x.tariff_ids.map(String) : [],
  }));
  return {
    id: f.id, naam: tekst(p.address) || 'Laadpaal', lat: c[1], lon: c[0], aanbieder: tekst(p.operator_name) || tekst(p.owner_name),
    kw: Math.max(0, ...a.map(x => x.kw)), vrij: a.reduce((n, x) => n + x.vrij, 0), totaal: a.reduce((n, x) => n + x.totaal, 0),
    tarieven: [...new Set(a.flatMap(x => x.tarieven))].sort(), stekkers: [...new Set(a.map(x => x.stekker))],
    soorten: a.reduce((u, x) => { const s = u[x.stekker] || [0, 0]; return { ...u, [x.stekker]: [s[0] + x.vrij, s[1] + x.totaal] }; }, {}),
    gewijzigd: Number.isNaN(Date.parse(p.last_updated)) ? null : new Date(p.last_updated).toISOString(),
  };
}

const kaartLink = p => `https://www.google.com/maps/dir/?api=1&destination=${p.lat},${p.lon}`;

class Bron {

  constructor({ haal, nu = () => Date.now() } = {}) {
    this._haal = haal || ((...a) => fetch(...a));
    this._nu = nu;
    this._cache = new Map();
  }

  async json(url, bron) {
    let r;
    try {
      r = await this._haal(url, { headers: { accept: 'application/json', 'user-agent': AGENT }, signal: AbortSignal.timeout(15000) });
    } catch (e) { throw new BronFout(0, bron); }
    if (!r.ok) throw new BronFout(r.status, bron);
    try { return await r.json(); } catch (e) { throw new BronFout(0, bron); }
  }

  /** Onthoudt een antwoord. Lukt vernieuwen niet, dan blijft het oude hooguit een dag bruikbaar. */
  async bewaard(sleutel, ms, maak) {
    const o = this._cache.get(sleutel);
    if (o && this._nu() - o.at < ms) return o.v;
    try {
      const v = await maak();
      this._cache.delete(sleutel);
      this._cache.set(sleutel, { v, at: this._nu() });
      if (this._cache.size > 400) this._cache.delete(this._cache.keys().next().value);
      return v;
    } catch (e) {
      if (o && this._nu() - o.at < 86400000) return o.v;
      throw e;
    }
  }

  async palen(west, zuid, oost, noord) {
    const j = await this.json(`${NDW}?bbox=${[west, zuid, oost, noord].map(v => v.toFixed(5)).join(',')}`, 'NDW');
    if (!j || !Array.isArray(j.features)) throw new BronFout(0, 'NDW');
    return j.features.map(leesPaal).filter(Boolean);
  }

  /** Palen rond een punt, dichtstbijzijnde eerst. */
  async rond(lat, lon, straal) {
    const a = straal / 111320;
    const o = straal / 68000;
    return (await this.palen(lon - o, lat - a, lon + o, lat + a))
      .map(p => ({ ...p, afstand: Math.round(meters(lat, lon, p.lat, p.lon)) }))
      .filter(p => p.afstand <= straal).sort((x, y) => x.afstand - y.afstand);
  }

  /** Laagste tarief per kWh per paal-id. Aanbieders geven dit niet altijd door. */
  async prijzen(palen) {
    const ids = [...new Set(palen.flatMap(p => p.tarieven))].slice(0, 150);
    const t = {};
    for (let i = 0; i < ids.length; i += 50) {
      const deel = ids.slice(i, i + 50);
      const j = await this.bewaard(`t:${deel.join(',')}`, 1800000, () => this.json(`${API}/tarieven?ids=${encodeURIComponent(deel.join(','))}`, 'Laadvrij'));
      Object.assign(t, j.tarieven);
    }
    const uit = {};
    for (const p of palen) {
      const l = p.tarieven.map(id => t[id] && Number(t[id].kwh)).filter(v => Number.isFinite(v) && v > 0);
      if (l.length) uit[p.id] = Math.round(Math.min(...l) * 1000) / 1000;
    }
    return uit;
  }

  /** Volledig tarief per paal: prijs nu, starttarief, minuuttarief en (als de prijs per tijdstip wisselt) 24 uurprijzen. */
  async tarief(palen) {
    const ids = [...new Set(palen.flatMap(p => p.tarieven))].slice(0, 50);
    if (!ids.length) return {};
    const { tarieven: t = {} } = await this.bewaard(`u:${ids.join(',')}`, 600000, () => this.json(`${API}/tarieven?dag=1&ids=${encodeURIComponent(ids.join(','))}`, 'Laadvrij'));
    const uit = {};
    for (const p of palen) {
      const l = p.tarieven.map(id => t[id]).filter(x => x && Number(x.kwh) > 0).sort((a, b) => a.kwh - b.kwh);
      if (!l.length) continue;
      const { kwh, start, minuut, dag } = l[0];
      uit[p.id] = {
        prijs: Math.round(kwh * 1000) / 1000, start: Number.isFinite(start) ? start : null, minuut: Number.isFinite(minuut) ? minuut : null,
        dag: Array.isArray(dag) && dag.length === 24 ? dag : null, bekend: dag !== undefined,
      };
    }
    return uit;
  }

  /** Alle gemeten bezetting: { dagen, uren[7][24] } in procenten, null waar nog niets gemeten is. */
  async drukte(id) { return this.bewaard(`d:${id}`, 3 * 3600000, () => this.json(`${API}/drukte?id=${encodeURIComponent(id)}`, 'Laadvrij')); }

  /** Verwachte bezetting nu in procenten, of null zolang er niet genoeg gemeten is. */
  async drukteNu(id, dag, uur) {
    const j = await this.drukte(id);
    const v = j && Array.isArray(j.uren) && j.uren[dag] ? j.uren[dag][uur] : null;
    return typeof v === 'number' ? v : null;
  }

  async storingen(ids) {
    if (!ids.length) return {};
    const l = ids.slice(0, 60);
    const j = await this.bewaard(`s:${l.join(',')}`, 300000, () => this.json(`${API}/storingen?ids=${encodeURIComponent(l.join(','))}`, 'Laadvrij'));
    return (j && j.storingen) || {};
  }

  async opNummer(code) {
    const j = await this.json(`${API}/paal?code=${encodeURIComponent(code.slice(0, 200))}`, 'Laadvrij');
    return Array.isArray(j.palen) ? j.palen : [];
  }

  /** Snelladers: [id, naam, aanbieder, lat, lon, kW, {ccs, chademo}, totaal, vrij]. */
  async snelladers() {
    const j = await this.bewaard('snel', 1500000, () => this.json(`${API}/snelladers`, 'Laadvrij'));
    return (Array.isArray(j.palen) ? j.palen : []).map(r => ({ id: r[0], naam: r[1], aanbieder: r[2], lat: r[3], lon: r[4], kw: r[5], totaal: r[7], vrij: r[8] }));
  }

  async adres(q, rijen = 5) {
    const t = tekst(q);
    if (t.length < 3) return [];
    const j = await this.bewaard(`a:${rijen}:${t.toLowerCase()}`, 86400000, () => this.json(`${PDOK}?rows=${rijen}&fl=weergavenaam,centroide_ll&q=${encodeURIComponent(t)}`, 'PDOK'));
    return ((j.response && j.response.docs) || []).map(d => {
      const m = /POINT\(([\d.]+) ([\d.]+)\)/.exec(d.centroide_ll || '');
      return m ? { naam: d.weergavenaam, lat: Number(m[2]), lon: Number(m[1]) } : null;
    }).filter(Boolean);
  }

}

module.exports = { Bron, BronFout, leesPaal, meters, kaartLink };
