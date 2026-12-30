'use strict';

const Homey = require('homey');
const { Bron, BronFout, kaartLink, meters } = require('./lib/bron');
const { stil, klok, past, dichtstbij, zakt, leesPlek, kiesLijst } = require('./lib/regels');
const { Volger } = require('./lib/volger');

/** Standaardwaarden van de app-instellingen. */
const STANDAARD = {
  interval: 2, notify_free: false, notify_full: false, notify_fault: false, quiet_from: '', quiet_to: '',
  radius: 500, min_kw: 0, operator: '', own_price: '',
};

module.exports = class LaadvrijApp extends Homey.App {

  async onInit() {
    this.bron = new Bron();
    this.volger = new Volger({
      bron: this.bron, zet: (f, ms) => this.homey.setTimeout(f, ms), wis: t => this.homey.clearTimeout(t), log: (...a) => this.log(...a),
    });
    this.kaarten = {};
    for (const id of ['spot_free', 'charger_full', 'free_changed', 'price_changed', 'fault_reported', 'all_free', 'start_fee_changed', 'minute_fee_changed', 'price_below', 'type_free',
      'full_for', 'group_free', 'group_full', 'area_free', 'area_full', 'area_changed', 'cheapest_changed', 'area_price_below']) this.kaarten[id] = this.homey.flow.getDeviceTriggerCard(id);
    this.kaarten.price_below.registerRunListener((a, s) => zakt(s.oud, s.nieuw, a.price));
    this.kaarten.area_price_below.registerRunListener((a, s) => zakt(s.oud, s.nieuw, a.price));
    this.kaarten.type_free.registerRunListener((a, s) => s.soorten.includes(a.type));
    this.kaarten.full_for.registerRunListener((a, s) => a.minutes > s.van && a.minutes <= s.tot);
    this._flows();
    this._gebied();
    this.homey.dashboards.getWidget('palen_kaart').registerSettingAutocompleteListener('plek', async q => this._adressen(q));
    this.log('Laadvrij gestart');
  }

  async onUninit() { if (this.volger) this.volger.stop(); }

  t(sleutel, tokens) { return this.homey.__(sleutel, tokens); }

  instelling(k) { const v = this.homey.settings.get(k); return v === null || v === undefined ? STANDAARD[k] : v; }

  voorkeur() { return { minKw: Number(this.instelling('min_kw')) || 0, aanbieder: this.instelling('operator') || '' }; }

  straal() { return Math.min(3000, Math.max(200, Number(this.instelling('radius')) || 500)); }

  /** Je eigen tarief gaat voor, als je dat invulde. */
  eigenPrijs() { const v = Number(String(this.instelling('own_price')).replace(',', '.')); return v > 0 && v < 5 ? v : null; }

  nu() { return klok(new Date(), this.homey.clock.getTimezone()); }

  afstand(m) {
    return m < 1000 ? `${Math.max(1, Math.round(m / 10)) * 10} m`
      : `${(m / 1000).toLocaleString(this.homey.i18n.getLanguage(), { minimumFractionDigits: 1, maximumFractionDigits: 1 })} km`;
  }

  /** Melding op de tijdlijn. Een wacht die je zelf aanzette komt altijd door, ook in de stille uren. */
  async meld(soort, tekst, altijd = false) {
    if (!altijd) {
      if (!this.instelling(`notify_${soort}`)) return;
      const k = this.nu();
      if (stil(this.instelling('quiet_from'), this.instelling('quiet_to'), k.uur * 60 + k.minuut)) return;
    }
    await this.homey.notifications.createNotification({ excerpt: tekst }).catch(e => this.error('melding', e.message));
  }

  /** Dichtstbijzijnde vrije paal rond een punt, met prijs. Zoekt verder als er niets dichtbij is. */
  async vrijeBuur(lat, lon, niet, straal = this.straal()) {
    for (const s of straal < 1500 ? [straal, straal * 3] : [straal]) {
      const p = dichtstbij(await this.bron.rond(lat, lon, s), this.voorkeur(), niet);
      if (p) return { ...p, prijs: (await this.bron.prijzen([p]).catch(() => ({})))[p.id] };
    }
    return null;
  }

  buurTokens(p) {
    return {
      name: p.naam, distance: p.afstand, distance_text: this.afstand(p.afstand), free: p.vrij, power: p.kw,
      price: Number.isFinite(p.prijs) ? p.prijs : 0, link: kaartLink(p), operator: p.aanbieder || '-',
    };
  }

  homeyPlek() {
    const lat = this.homey.geolocation.getLatitude();
    const lon = this.homey.geolocation.getLongitude();
    return Number.isFinite(lat) && Number.isFinite(lon) && lat > 50.5 && lat < 53.8 && lon > 3 && lon < 7.5 ? { lat, lon } : null;
  }

  plekNaam(p) { return p.naam || `${p.lat.toFixed(4)}, ${p.lon.toFixed(4)}`; }

  async _adressen(q) {
    const l = await this.bron.adres(q || '').catch(() => []);
    return l.map(a => ({ name: a.naam, lat: a.lat, lon: a.lon }));
  }

  /** Een bron die even niet antwoordt wordt een leesbare melding in plaats van een foutcode. */
  async _net(werk) {
    try { return await werk(); } catch (e) {
      if (!(e instanceof BronFout)) throw e;
      this.error('bron', e.message);
      throw new Error(this.t('errors.offline'));
    }
  }

  _flows() {
    const f = this.homey.flow;
    f.getConditionCard('is_free').registerRunListener(({ device }) => device.isVrij());
    f.getConditionCard('min_free').registerRunListener(({ device, count }) => (device.getCapabilityValue('measure_free_spots') || 0) >= count);
    f.getConditionCard('usually_quiet').registerRunListener(async ({ device }) => {
      const k = this.nu();
      const v = await this._net(() => this.bron.drukteNu(device.getData().id, k.dag, k.uur));
      if (v === null) throw new Error(this.t('errors.no_history'));
      return v < 50;
    });
    f.getConditionCard('all_free').registerRunListener(({ device }) => { const s = device.stand || {}; return s.totaal > 0 && s.vrij === s.totaal; });
    const onder = (kaart, cap) => f.getConditionCard(kaart).registerRunListener(({ device, price }) => {
      const v = device.getCapabilityValue(cap);
      if (!Number.isFinite(v)) throw new Error(this.t('errors.no_price'));
      return v < price;
    });
    onder('price_lower', 'measure_charge_price'); onder('start_fee_lower', 'measure_charge_start'); onder('minute_fee_lower', 'measure_charge_minute');
    f.getConditionCard('price_varies').registerRunListener(({ device }) => Boolean((device.stand || {}).dag));
    f.getConditionCard('type_is_free').registerRunListener(({ device, type }) => (((device.stand || {}).soorten || {})[type] || [0])[0] > 0);
    f.getConditionCard('full_longer').registerRunListener(({ device, minutes }) => device.volMinuten() >= minutes);
    f.getConditionCard('group_is_free').registerRunListener(({ device, count }) => (device.getCapabilityValue('measure_free_chargers') || 0) >= count);
    f.getActionCard('refresh').registerRunListener(({ device }) => device.ververs());
    f.getActionCard('watch').registerRunListener(({ device }) => device.wacht());
    f.getActionCard('stop_watch').registerRunListener(({ device }) => device.stopWacht());
    f.getActionCard('find_nearest').registerRunListener(async ({ device }) => {
      const s = device.getStore();
      const p = await this._net(() => this.vrijeBuur(s.lat, s.lon, device.getData().id));
      if (!p) throw new Error(this.t('errors.none_free'));
      return this.buurTokens(p);
    });
    const snel = f.getActionCard('find_fast');
    snel.registerRunListener(({ address, power }) => this._net(async () => {
      const kw = Number(power);
      const l = (await this.bron.snelladers()).map(p => ({ ...p, afstand: Math.round(meters(address.lat, address.lon, p.lat, p.lon)) }))
        .filter(p => p.kw >= kw && p.afstand <= 40000).sort((a, b) => a.afstand - b.afstand);
      const w = this.voorkeur().aanbieder;
      for (const k of [...l.filter(p => w && p.aanbieder === w), ...l.filter(p => !w || p.aanbieder !== w)].slice(0, 8)) {
        // de lijst is hooguit een half uur oud: vraag de stand van nu op
        const p = (await this.bron.rond(k.lat, k.lon, 80)).find(x => x.id === k.id);
        if (p && p.vrij > 0) return this.buurTokens({ ...p, naam: k.naam, afstand: k.afstand, prijs: (await this.bron.prijzen([p]).catch(() => ({})))[p.id] });
      }
      throw new Error(this.t('errors.none_fast'));
    }));
    snel.registerArgumentAutocompleteListener('address', q => this._adressen(q));
  }

  /** Kaarten van het apparaat Laadpalen in de buurt. */
  _gebied() {
    const f = this.homey.flow;
    f.getConditionCard('area_is_free').registerRunListener(({ device, count }) => (device.getCapabilityValue('measure_free_nearby') || 0) >= count);
    f.getConditionCard('area_price_lower').registerRunListener(({ device, price }) => {
      const v = device.getCapabilityValue('measure_charge_price');
      if (!Number.isFinite(v)) throw new Error(this.t('errors.none_priced'));
      return v < price;
    });
    const plek = f.getActionCard('set_place');
    plek.registerRunListener(({ device, address }) => device.verplaats({ lat: address.lat, lon: address.lon, naam: address.name }));
    plek.registerArgumentAutocompleteListener('address', q => this._adressen(q));
    f.getActionCard('set_coordinates').registerRunListener(({ device, lat, lon }) => {
      const p = leesPlek(lat, lon);
      if (!p) throw new Error(this.t('errors.bad_place'));
      return device.verplaats(p);
    });
    f.getActionCard('set_home').registerRunListener(({ device }) => {
      const p = this.homeyPlek();
      if (!p) throw new Error(this.t('pair.no_location'));
      return device.verplaats({ ...p, naam: 'Homey' });
    });
    f.getActionCard('set_radius').registerRunListener(({ device, radius }) => device.zetStraal(radius));
    f.getActionCard('find_cheapest').registerRunListener(({ device }) => this._net(async () => {
      const s = await device.ververs();
      if (!s.vrijePalen) throw new Error(this.t('errors.none_free'));
      if (!s.goedkoop) throw new Error(this.t('errors.none_priced'));
      return this.buurTokens(s.goedkoop);
    }));
    f.getActionCard('list_free').registerRunListener(({ device, sort, count }) => this._net(async () => {
      const s = await device.ververs();
      return { list: this.lijstTekst(s.lijst, { sorteer: sort, alleenVrij: true, aantal: count }), free_chargers: s.vrijePalen };
    }));
  }

  geld(v) { return new Intl.NumberFormat(this.homey.i18n.getLanguage(), { style: 'currency', currency: 'EUR' }).format(v); }

  /** Vrije palen als leesbare tekst, één per regel; een streepje als er niets vrij is. */
  lijstTekst(palen, keuze) {
    return kiesLijst(palen, keuze).map((p, i) => `${i + 1}. ${[p.naam, Number.isFinite(p.prijs) ? this.geld(p.prijs) : '', this.t('w.of', { free: p.vrij, total: p.totaal }), this.afstand(p.afstand)].filter(Boolean).join(', ')}`).join('\n') || '-';
  }

  // ---------------------------------------------------------------- widgets en instellingen

  paalDevices() { return this.homey.drivers.getDriver('laadpaal').getDevices(); }

  groepen() { return this.homey.drivers.getDriver('groep').getDevices(); }

  /** Eén apparaat voor een widget: het gekozen apparaat, anders het eerste. */
  _een(lijst, id) { return lijst.find(d => d.getId() === id) || lijst[0] || null; }

  gebieden() { return this.homey.drivers.getDriver('gebied').getDevices(); }

  widgetLijst(id, keuze) { const d = this._een(this.gebieden(), id); return d ? d.voorWidget(keuze) : { leeg: true }; }

  widgetGroep(id) { const d = this._een(this.groepen(), id); return d ? d.voorWidget() : { leeg: true }; }

  async widgetDrukte(id) {
    const d = this._een(this.paalDevices(), id);
    if (!d) return { leeg: true };
    const j = await this.bron.drukte(d.getData().id);
    const k = this.nu();
    return { naam: d.getName(), dag: k.dag, uur: k.uur, uren: j.uren, gemeten: j.uren.some(r => r.some(v => v !== null)) };
  }

  widgetPrijs(id) {
    const d = this._een(this.paalDevices(), id);
    if (!d) return { leeg: true };
    const s = d.stand || {};
    return { naam: d.getName(), uur: this.nu().uur, prijs: s.prijs || null, start: s.start, minuut: s.minuut, dag: s.dag || null, bekend: Boolean(s.prijs) };
  }

  widgetPaal(ids) {
    const alle = this.paalDevices();
    const l = (ids && ids.length ? ids.map(i => alle.find(d => d.getId() === i)).filter(Boolean) : alle).slice(0, 4);
    return { palen: l.map(d => d.voorWidget()) };
  }

  async widgetKaart({ lat, lon, straal, vrij = false }) {
    const h = Number.isFinite(lat) && Number.isFinite(lon) ? { lat, lon } : this.homeyPlek();
    if (!h) return { fout: 'plek' };
    const s = Math.min(3000, Math.max(200, straal || this.straal()));
    const w = this.voorkeur();
    const l = (await this.bron.bewaard(`w:${h.lat.toFixed(4)},${h.lon.toFixed(4)},${s}`, 45000, () => this.bron.rond(h.lat, h.lon, s))).filter(p => p.totaal > 0 && past(p, w) && (!vrij || p.vrij > 0)).slice(0, 40);
    const prijs = await this.bron.prijzen(l).catch(() => ({}));
    const eigen = new Set(this.paalDevices().map(d => d.getData().id));
    return {
      plek: h, straal: s, vrij: l.filter(p => p.vrij > 0).length, totaal: l.length,
      palen: l.map(p => ({ id: p.id, naam: p.naam, lat: p.lat, lon: p.lon, vrij: p.vrij, totaal: p.totaal, kw: p.kw, aanbieder: p.aanbieder, afstand: this.afstand(p.afstand), prijs: prijs[p.id] || null, eigen: eigen.has(p.id), link: kaartLink(p) })),
    };
  }

  /** Aanbieders bij jou in de buurt, voor de keuzelijst in de instellingen. */
  async aanbieders() {
    const h = this.homeyPlek() || (this.paalDevices()[0] && this.paalDevices()[0].getStore());
    if (!h || !Number.isFinite(h.lat)) return [];
    const l = await this.bron.bewaard('aanbieders', 3600000, () => this.bron.rond(h.lat, h.lon, 5000)).catch(() => []);
    return [...new Set(l.map(p => p.aanbieder).filter(Boolean))].sort((a, b) => a.localeCompare(b));
  }

};
module.exports.STANDAARD = STANDAARD;
