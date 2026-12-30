'use strict';

const Homey = require('homey');
const { randomUUID } = require('node:crypto');
const { zoeken } = require('../../lib/zoeken');

const HOOGUIT = 20;

module.exports = class GroepDriver extends Homey.Driver {

  async onPair(session) {
    const { app } = this.homey;
    const gevonden = zoeken(this, session, { naar: 'kies' });
    session.setHandler('found', async () => gevonden().map(p => ({ id: p.id, naam: p.naam, vrij: p.vrij, totaal: p.totaal, kw: p.kw, afstand: app.afstand(p.afstand) })));
    session.setHandler('make', async ({ naam, ids }) => {
      const l = gevonden().filter(p => ids.includes(p.id)).slice(0, HOOGUIT);
      if (l.length < 2) throw new Error(this.homey.__('pair.group_min'));
      return {
        name: String(naam || '').trim().slice(0, 60) || l[0].naam,
        data: { id: randomUUID() },
        store: { palen: l.map(p => ({ id: p.id, naam: p.naam, lat: p.lat, lon: p.lon })) },
        settings: { members: l.map(p => p.naam).join(', ') },
      };
    });
  }

};
