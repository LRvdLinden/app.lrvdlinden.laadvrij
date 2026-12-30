'use strict';

const Homey = require('homey');
const { gebiedStand, gebiedOvergang, versVoor, kiesLijst } = require('../../lib/regels');
const { kaartLink } = require('../../lib/bron');

const WEG_NA = 30 * 60000;
const GROOT = 1500;           // een groot gebied is veel data: dan hooguit elke 5 minuten

/** Alle laadpalen binnen een straal rond een plek: hoeveel zijn er vrij, welke is het dichtst bij en welke het goedkoopst. */
module.exports = class Gebied extends Homey.Device {

  async onInit() {
    this.goed = Date.now();
    this.mis = 0;
    this._plan(1500 + Math.random() * 3000);
  }

  async onUninit() { this._stop(); }

  async onDeleted() { this._stop(); }

  async onSettings({ changedKeys }) {
    if (!changedKeys.some(k => ['radius', 'interval'].includes(k))) return;
    if (changedKeys.includes('radius')) await this._opnieuw();
    this._plan(500);          // na het opslaan, dan geldt de nieuwe waarde
  }

  _stop() { this.weg = true; if (this.timer) this.homey.clearTimeout(this.timer); }

  _plan(ms) {
    if (this.weg) return;
    if (this.timer) this.homey.clearTimeout(this.timer);
    this.timer = this.homey.setTimeout(() => this._ronde(), ms);
  }

  straal() { return Math.min(3000, Math.max(200, Math.round(Number(this.getSetting('radius')) || 1000))); }

  minuten() {
    const m = Number(this.getSetting('interval')) || Number(this.homey.app.instelling('interval')) || 2;
    return this.straal() > GROOT ? Math.max(5, m) : m;
  }

  async _ronde() {
    let rust = this.minuten();
    try { await this.ververs(); this.mis = 0; } catch (e) {
      this.mis++;
      rust = Math.min(15, Math.max(rust, 2 ** (this.mis - 1)));
      this.error('gebied', e.message);
      if (Date.now() - this.goed > WEG_NA) await this.setUnavailable(this.homey.__('errors.offline')).catch(() => {});
    }
    this._plan(rust * 60000 + Math.random() * 5000);
  }

  /** De vorige stand hoort bij een andere plek of straal: niet mee vergelijken. */
  async _opnieuw() { this.beurt = (this.beurt || 0) + 1; this.stand = null; await this.unsetStoreValue('stand').catch(() => {}); }

  /** Haalt de palen op en werkt alles bij. Geeft de nieuwe stand terug, ook voor de Flowkaarten. */
  async ververs() {
    for (;;) {
      const beurt = this.beurt || 0;
      const { lat, lon } = this.getStore();
      const { app } = this.homey;
      const palen = await app.bron.rond(lat, lon, this.straal());
      const eigen = app.eigenPrijs();
      const prijs = eigen ? {} : await app.bron.prijzen(palen).catch(() => ({}));
      if (beurt !== (this.beurt || 0)) continue;                  // intussen verplaatst: opnieuw voor de nieuwe plek
      const s = gebiedStand(palen.map(p => ({ ...p, prijs: eigen || prijs[p.id] })), app.voorkeur());
      await this._verwerk(s);
      return s;
    }
  }

  async _verwerk(s) {
    const nu = Date.now();
    this.goed = nu;
    if (!this.getAvailable()) await this.setAvailable();
    const oud = this.getStoreValue('stand');
    const nieuw = { palen: s.palen, vrijePalen: s.vrijePalen, prijs: s.prijs, goedkoop: s.goedkoop ? s.goedkoop.id : null, at: nu };
    this.stand = s;
    await this.setStoreValue('stand', nieuw);
    const zet = (c, v) => (this.getCapabilityValue(c) !== v ? this.setCapabilityValue(c, v).catch(e => this.error(c, e.message)) : null);
    await zet('charge_point_status', !s.palen ? 'unknown' : s.vrijePalen ? 'free' : 'occupied');
    await zet('measure_free_nearby', s.vrijePalen);
    await zet('measure_free_spots', s.vrij);
    await zet('measure_charge_price', s.prijs);
    await zet('nearest_charger', s.dichtst ? s.dichtst.naam : '-');
    await zet('cheapest_charger', s.goedkoop ? s.goedkoop.naam : '-');
    this.homey.api.realtime('stand', { id: this.getData().id });
    await this._gebeurd(gebiedOvergang(oud, nieuw, nu, versVoor(this.minuten())), s, oud);
  }

  async _gebeurd(wat, s, oud) {
    if (!wat.length) return;
    const { app } = this.homey;
    const area = this.getName();
    const vuur = (id, tokens, state) => app.kaarten[id].trigger(this, tokens, state).catch(e => this.error(id, e.message));
    const mag = this.getSetting('notifications') !== false;
    const basis = { area, free_chargers: s.vrijePalen, free: s.vrij, list: app.lijstTekst(s.lijst, { alleenVrij: true, aantal: 3 }) };
    const paal = p => { const { name, distance, price, link, operator } = app.buurTokens(p); return { charger: name, distance, price, link, operator }; };
    if (wat.includes('vrij')) {
      vuur('area_free', { ...basis, ...paal(s.dichtst) });
      if (mag) await app.meld('free', this.homey.__('notify.group_free', { name: area, charger: s.dichtst.naam }));
    }
    if (wat.includes('vol')) {
      vuur('area_full', { area });
      if (mag) await app.meld('full', this.homey.__('notify.full', { name: area }));
    }
    if (wat.includes('aantal')) vuur('area_changed', { ...basis, previous_free: oud.vrijePalen });
    if (wat.includes('goedkoopst')) vuur('cheapest_changed', { area, ...paal(s.goedkoop) });
    if (wat.includes('prijs')) vuur('area_price_below', { area, ...paal(s.goedkoop), previous_price: oud.prijs }, { oud: oud.prijs, nieuw: s.prijs });
  }

  /** Zoek voortaan rond een andere plek. */
  async verplaats({ lat, lon, naam }) {
    await this.setStoreValue('lat', lat);
    await this.setStoreValue('lon', lon);
    await this._opnieuw();
    await this.setSettings({ place: this.homey.app.plekNaam({ lat, lon, naam }) }).catch(e => this.error('place', e.message));
    this._plan(300);
    return true;
  }

  async zetStraal(m) {
    await this.setSettings({ radius: Math.min(3000, Math.max(200, Math.round(m))) });
    await this._opnieuw();
    this._plan(300);
    return true;
  }

  voorWidget(keuze) {
    const s = this.stand;
    const { app } = this.homey;
    return {
      naam: this.getName(), bekend: Boolean(s), aantal: s ? s.palen : 0, vrijePalen: s ? s.vrijePalen : 0,
      palen: s ? kiesLijst(s.lijst, keuze).map(p => ({ naam: p.naam, vrij: p.vrij, totaal: p.totaal, kw: p.kw, prijs: Number.isFinite(p.prijs) ? p.prijs : null, afstand: app.afstand(p.afstand), link: kaartLink(p) })) : [],
    };
  }

};
