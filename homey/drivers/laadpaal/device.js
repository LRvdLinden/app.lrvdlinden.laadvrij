'use strict';

const Homey = require('homey');
const { overgang, soortVrij, versVoor, WACHT_MAX } = require('../../lib/regels');
const { kaartLink } = require('../../lib/bron');

const WEG_NA = 30 * 60000;      // pas na een half uur zonder gegevens is het apparaat onbeschikbaar

module.exports = class Laadpaal extends Homey.Device {

  async onInit() {
    const { lat, lon } = this.getStore();
    this.goed = Date.now();
    for (const c of ['measure_charge_start', 'measure_charge_minute']) if (!this.hasCapability(c)) await this.addCapability(c).catch(e => this.error(c, e.message));   // toegevoegd in 1.0.1
    this.homey.app.volger.erbij(this.getData().id, {
      lat, lon,
      interval: () => this.minuten(),
      nieuw: p => this._nieuw(p),
      fout: () => this._fout(),
    });
  }

  minuten() { return Number(this.getSetting('interval')) || Number(this.homey.app.instelling('interval')) || 2; }

  async onUninit() { if (this.homey.app.volger) this.homey.app.volger.weg(this.getData().id); }

  async onDeleted() { this.homey.app.volger.weg(this.getData().id); }

  async onSettings({ changedKeys }) { if (changedKeys.includes('interval')) this.homey.app.volger.nuMeteen(this.getData().id); }

  async ververs() {
    const { lat, lon } = this.getStore();
    const p = (await this.homey.app.bron.rond(lat, lon, 120).catch(() => { throw new Error(this.homey.__('errors.offline')); })).find(x => x.id === this.getData().id);
    await this._nieuw(p || null);
    return true;
  }

  /** Hoe lang is de paal al vol, in minuten (0 = er is plek). */
  volMinuten(nu = Date.now()) { const s = this.getStoreValue('vol_sinds'); return s ? Math.floor((nu - s) / 60000) : 0; }

  isVrij() { return (this.getCapabilityValue('measure_free_spots') || 0) > 0; }

  async _zet(cap, v) { if (this.getCapabilityValue(cap) !== v) await this.setCapabilityValue(cap, v).catch(e => this.error(cap, e.message)); }

  async _fout() {
    if (Date.now() - this.goed > WEG_NA) await this.setUnavailable(this.homey.__('errors.offline'));
  }

  async _nieuw(p) {
    const { app } = this.homey;
    const nu = Date.now();
    if (!p) {                                 // NDW kent deze paal (even) niet
      if (nu - this.goed > WEG_NA) await this.setUnavailable(this.homey.__('errors.gone'));
      return;
    }
    this.goed = nu;
    if (!this.getAvailable()) await this.setAvailable();
    const id = this.getData().id;
    const [prijzen, st] = await Promise.all([app.bron.tarief([p]).catch(() => null), app.bron.storingen([id]).catch(() => null)]);
    const oud = this.getStoreValue('stand');
    const eigen = app.eigenPrijs();                      // met een eigen contract gelden start- en minuuttarief van de paal niet
    const t = eigen ? { prijs: eigen } : prijzen ? prijzen[id] || {} : oud || {};
    const { prijs } = t;
    const getal = v => (Number.isFinite(v) ? v : null);
    const s = st ? st[id] : null;
    const storing = st ? Boolean(s && (s.n > 0 || s.defect > 0)) : Boolean((oud || {}).storing);
    const nieuw = { vrij: p.vrij, totaal: p.totaal, prijs: getal(prijs), start: getal(t.start), minuut: getal(t.minuut), soorten: p.soorten, dag: t.dag || null, storing, at: nu };
    this.stand = { ...nieuw, gewijzigd: p.gewijzigd, kw: p.kw, aanbieder: p.aanbieder, soort: s ? s.soort || 'defect' : '' };

    await this._zet('charge_point_status', p.totaal === 0 ? 'unknown' : p.vrij > 0 ? 'free' : 'occupied');
    await this._zet('measure_free_spots', p.vrij);
    await this._zet('measure_total_spots', p.totaal);
    await this._zet('measure_charge_price', nieuw.prijs);
    await this._zet('measure_charge_start', nieuw.start);
    await this._zet('measure_charge_minute', nieuw.minuut);
    await this._zet('measure_charge_power', p.kw);
    await this._zet('alarm_charge_fault', storing);
    if (p.gewijzigd) await this._zet('last_change', this._tijd(p.gewijzigd));
    await this.setStoreValue('stand', nieuw);
    this.homey.api.realtime('stand', { id });
    await this._gebeurd(overgang(oud, nieuw, nu, versVoor(this.minuten())), p, nieuw, oud);
    await this._vol(nieuw, nu);
  }

  _tijd(iso) {
    const zone = this.homey.clock.getTimezone();
    const taal = this.homey.i18n.getLanguage();
    const d = new Date(iso);
    const vandaag = d.toLocaleDateString('en-CA', { timeZone: zone }) === new Date().toLocaleDateString('en-CA', { timeZone: zone });
    return d.toLocaleString(taal === 'en' ? 'en-GB' : taal, { timeZone: zone, hour: '2-digit', minute: '2-digit', ...(vandaag ? {} : { day: 'numeric', month: 'short' }) });
  }

  /** Houdt bij hoe lang de paal vol is en start de Flows die op een aantal minuten wachten. */
  async _vol(n, nu) {
    if (n.vrij > 0 || !n.totaal) { if (this.getStoreValue('vol_sinds')) { await this.unsetStoreValue('vol_sinds'); await this.unsetStoreValue('vol_gemeld'); } return; }
    if (!this.getStoreValue('vol_sinds')) { await this.setStoreValue('vol_sinds', nu); await this.setStoreValue('vol_gemeld', 0); return; }
    const van = this.getStoreValue('vol_gemeld') || 0;
    const tot = this.volMinuten(nu);
    if (tot <= van) return;
    await this.setStoreValue('vol_gemeld', tot);
    this.homey.app.kaarten.full_for.trigger(this, { charger: this.getName(), duration: tot }, { van, tot }).catch(e => this.error('full_for', e.message));
  }

  async _gebeurd(wat, p, n, oud) {
    const { app } = this.homey;
    const naam = this.getName();
    const basis = { charger: naam, free: n.vrij, total: n.totaal, price: n.prijs || 0, link: kaartLink(p), operator: p.aanbieder || '-' };
    const vuur = (id, tokens, state) => app.kaarten[id].trigger(this, tokens, state).catch(e => this.error(id, e.message));
    const mag = this.getSetting('notifications') !== false;

    const wacht = this.getStoreValue('wacht_tot');
    let gemeld = false;
    if (wacht) {
      if (n.vrij > 0) {
        await this.unsetStoreValue('wacht_tot');
        if (wacht > Date.now()) {
          await app.meld('free', this.homey.__('notify.watch_free', { name: naam }), true);
          if (!wat.includes('vrij')) vuur('spot_free', basis);      // hij was al vrij toen je de wacht aanzette
          gemeld = true;
        }
      } else if (wacht <= Date.now()) {
        await this.unsetStoreValue('wacht_tot');
        await app.meld('free', this.homey.__('notify.watch_over', { name: naam }), true);
      }
    }
    if (wat.includes('vrij')) {
      vuur('spot_free', basis);
      if (mag && !gemeld) await app.meld('free', this.homey.__('notify.free', { name: naam, free: n.vrij, total: n.totaal }));
    }
    if (wat.includes('vol')) {
      const b = await app.vrijeBuur(p.lat, p.lon, p.id).catch(() => null);
      vuur('charger_full', { charger: naam, tip: b ? b.naam : '-', distance: b ? b.afstand : 0, tip_link: b ? kaartLink(b) : kaartLink(p) });
      if (mag) await app.meld('full', this.homey.__(b ? 'notify.full_tip' : 'notify.full', { name: naam, tip: b ? b.naam : '', distance: b ? app.afstand(b.afstand) : '' }));
    }
    if (wat.includes('aantal')) vuur('free_changed', { ...basis, previous_free: oud.vrij });
    if (wat.includes('helemaal')) vuur('all_free', basis);
    if (wat.includes('aantal')) { const s = soortVrij(oud.soorten, n.soorten); if (s.length) vuur('type_free', basis, { soorten: s }); }
    if (wat.includes('prijs')) { vuur('price_changed', { charger: naam, price: n.prijs, previous_price: oud.prijs }); vuur('price_below', { charger: naam, price: n.prijs, previous_price: oud.prijs }, { oud: oud.prijs, nieuw: n.prijs }); }
    if (wat.includes('start')) vuur('start_fee_changed', { charger: naam, start_fee: n.start });
    if (wat.includes('minuut')) vuur('minute_fee_changed', { charger: naam, minute_fee: n.minuut });
    if (wat.includes('storing')) {
      const soort = this.homey.__(`fault.${this.stand.soort || 'defect'}`);
      vuur('fault_reported', { charger: naam, fault: soort });
      if (mag) await app.meld('fault', this.homey.__('notify.fault', { name: naam, fault: soort }));
    }
  }

  /** Eén melding zodra er een plek vrijkomt, hooguit 8 uur lang. */
  async wacht() {
    await this.setStoreValue('wacht_tot', Date.now() + WACHT_MAX);
    this.homey.app.volger.nuMeteen(this.getData().id);
    return true;
  }

  async stopWacht() { await this.unsetStoreValue('wacht_tot'); return true; }

  voorWidget() {
    const s = this.stand || this.getStoreValue('stand') || {};
    const w = this.getStoreValue('wacht_tot');
    const st = this.getStore();
    return {
      id: this.getId(), naam: this.getName(), beschikbaar: this.getAvailable(), vrij: Number.isFinite(s.vrij) ? s.vrij : null, totaal: s.totaal || 0,
      prijs: s.prijs || null, kw: s.kw || this.getCapabilityValue('measure_charge_power') || 0, gewijzigd: s.gewijzigd || null, storing: Boolean(s.storing),
      wacht: Boolean(w && w > Date.now()), link: kaartLink(st),
    };
  }

};
