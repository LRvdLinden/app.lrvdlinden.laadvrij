'use strict';

const Homey = require('homey');
const { randomUUID } = require('node:crypto');
const { zoeken } = require('../../lib/zoeken');

/** Een plek met een straal eromheen: alle palen in de buurt als één apparaat. */
module.exports = class GebiedDriver extends Homey.Driver {

  async onPair(session) {
    const { app } = this.homey;
    let plek = null;
    zoeken(this, session, { naar: 'list_devices', op: p => { plek = p; } });
    session.setHandler('list_devices', async () => (plek ? [{
      name: plek.naam ? plek.naam.split(',')[0] : this.homey.__('pair.area_name'),
      data: { id: randomUUID() },
      store: { lat: plek.lat, lon: plek.lon },
      settings: { place: app.plekNaam(plek) },
    }] : []));
  }

};
