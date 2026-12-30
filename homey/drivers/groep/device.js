'use strict';

const Homey = require('homey');
const { groepStand, versVoor } = require('../../lib/regels');
const { kaartLink } = require('../../lib/bron');

const WEG_NA = 30 * 60000;

/** Meerdere palen als één apparaat: zo weet je of er érgens in je straat plek is. */
module.exports = class Groep extends Homey.Device {

  async onInit() {
    this.palen = this.getStoreValue('palen') || [];
    this.standen = new Map();
    this.begin = Date.now();
    this.goed = Date.now();
    for (const p of this.palen) {
      this.homey.app.volger.erbij(this._sleutel(p), {
        paal: p.id, lat: p.lat, lon: p.lon,
        interval: () => this.minuten(),
        nieuw: x => this._paal(p, x), fout: () => this._fout(),
      });
    }
  }

  minuten() { return Number(this.getSetting('interval')) || Number(this.homey.app.instelling('interval')) || 2; }

  _sleutel(p) { return `${this.getData().id}|${p.id}`; }

  _weg() {
    if (this.timer) this.homey.clearTimeout(this.timer);
    if (this.homey.app.volger) for (const p of this.palen) this.homey.app.volger.weg(this._sleutel(p));
  }

  async onUninit() { this._weg(); }

  async onDeleted() { this._weg(); }

  async onSettings({ changedKeys }) { if (changedKeys.includes('interval')) for (const p of this.palen) this.homey.app.volger.nuMeteen(this._sleutel(p)); }

  async _fout() { if (Date.now() - this.goed > WEG_NA) await this.setUnavailable(this.homey.__('errors.offline')); }

  async _paal(p, x) {
    const oud = this.standen.get(p.id);
    this.standen.set(p.id, x ? { ...p, vrij: x.vrij, totaal: x.totaal, kw: x.kw, tarieven: x.tarieven, prijs: (oud || {}).prijs, at: Date.now() } : null);
    if (x) this.goed = Date.now();
    // even wachten: de palen van een groep komen vlak na elkaar binnen
    if (this.timer) this.homey.clearTimeout(this.timer);
    this.timer = this.homey.setTimeout(() => this._reken().catch(e => this.error('groep', e.message)), 1200);
  }

  async _reken() {
    const { app } = this.homey;
    const nu = Date.now();
    if (this.standen.size < this.palen.length && nu - this.begin < 90000) return;      // na de start eerst alle palen afwachten
    const l = this.palen.map(p => this.standen.get(p.id)).filter(p => p && nu - p.at < Math.max(WEG_NA, versVoor(this.minuten())));
    if (!l.length) { if (nu - this.goed > WEG_NA) await this.setUnavailable(this.homey.__('errors.gone')); return; }
    if (!this.getAvailable()) await this.setAvailable();
    const eigen = app.eigenPrijs();
    const prijzen = eigen ? {} : await app.bron.prijzen(l).catch(() => null);
    for (const p of l) p.prijs = eigen || (prijzen ? prijzen[p.id] : p.prijs);
    const s = groepStand(l);
    const oud = this.getStoreValue('stand');
    this.lijst = l;
    const zet = (c, v) => (this.getCapabilityValue(c) !== v ? this.setCapabilityValue(c, v).catch(e => this.error(c, e.message)) : null);
    await zet('charge_point_status', !s.palen ? 'unknown' : s.vrijePalen ? 'free' : 'occupied');
    await zet('measure_free_chargers', s.vrijePalen);
    await zet('measure_free_spots', s.vrij);
    await zet('measure_total_spots', s.totaal);
    await zet('measure_charge_price', Number.isFinite(s.prijs) ? s.prijs : null);
    await this.setStoreValue('stand', { vrijePalen: s.vrijePalen, palen: s.palen, at: nu });
    this.homey.api.realtime('stand', { id: this.getData().id });
    if (!oud || !oud.palen || !s.palen || nu - oud.at > versVoor(this.minuten())) return;
    const naam = this.getName();
    if (!oud.vrijePalen && s.eerste) {
      app.kaarten.group_free.trigger(this, {
        group: naam, charger: s.eerste.naam, free_chargers: s.vrijePalen, free: s.vrij, price: Number.isFinite(s.eerste.prijs) ? s.eerste.prijs : 0, link: kaartLink(s.eerste),
      }).catch(e => this.error('group_free', e.message));
      if (this.getSetting('notifications') !== false) await app.meld('free', this.homey.__('notify.group_free', { name: naam, charger: s.eerste.naam }));
    } else if (oud.vrijePalen && !s.vrijePalen) {
      app.kaarten.group_full.trigger(this, { group: naam }).catch(e => this.error('group_full', e.message));
      if (this.getSetting('notifications') !== false) await app.meld('full', this.homey.__('notify.full', { name: naam }));
    }
  }

  voorWidget() {
    const l = this.lijst || [];
    return {
      naam: this.getName(), aantal: this.palen.length, vrijePalen: l.filter(p => p.vrij > 0).length, bekend: l.length > 0,
      palen: [...l].sort((a, b) => (b.vrij > 0) - (a.vrij > 0)).slice(0, 8).map(p => ({ naam: p.naam, vrij: p.vrij, totaal: p.totaal, kw: p.kw, prijs: Number.isFinite(p.prijs) ? p.prijs : null, link: kaartLink(p) })),
    };
  }

};
