'use strict';

const Homey = require('homey');

module.exports = class LaadpaalDriver extends Homey.Driver {

  async onPair(session) {
    let gevonden = [];
    const lijst = async palen => {
      const er = new Set(this.getDevices().map(d => d.getData().id));
      gevonden = palen.filter(p => !er.has(p.id)).slice(0, 40);
      return { aantal: gevonden.length, alles: palen.length };
    };
    const { app } = this.homey;

    session.setHandler('suggest', async q => (await app.bron.adres(q)).map(a => a));
    session.setHandler('near', async plek => {
      const h = plek && Number.isFinite(plek.lat) ? plek : app.homeyPlek();
      if (!h) throw new Error(this.homey.__('pair.no_location'));
      return lijst(await this._zoek(() => app.bron.rond(h.lat, h.lon, 700)));
    });
    session.setHandler('number', async code => {
      const l = await this._zoek(() => app.bron.opNummer(String(code || '').trim()));
      return lijst(l.map(p => ({ ...p, vrij: null })));
    });
    session.setHandler('list_devices', async () => gevonden.map(p => ({
      name: p.naam,
      data: { id: p.id },
      store: { lat: p.lat, lon: p.lon, aanbieder: p.aanbieder || '', adres: p.naam },
      settings: { address: p.naam, operator: p.aanbieder || '-', charger_id: p.id },
    })));
  }

  async _zoek(f) {
    try { return await f(); } catch (e) {
      this.error('zoeken', e.message);
      throw new Error(this.homey.__(e.code === 503 ? 'pair.list_pending' : 'errors.offline'));
    }
  }

};
