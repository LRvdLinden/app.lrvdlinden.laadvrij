'use strict';

const Homey = require('homey');
const { zoeken } = require('../../lib/zoeken');

module.exports = class LaadpaalDriver extends Homey.Driver {

  async onPair(session) {
    const er = new Set(this.getDevices().map(d => d.getData().id));
    const gevonden = zoeken(this, session, { naar: 'list_devices', houd: l => l.filter(p => !er.has(p.id)) });
    session.setHandler('list_devices', async () => gevonden().map(p => ({
      name: p.naam,
      data: { id: p.id },
      store: { lat: p.lat, lon: p.lon, aanbieder: p.aanbieder || '', adres: p.naam },
      settings: { address: p.naam, operator: p.aanbieder || '-', charger_id: p.id },
    })));
  }

};
