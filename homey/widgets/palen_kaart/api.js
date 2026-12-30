'use strict';

const getal = v => (v === undefined || v === '' ? NaN : Number(v));

module.exports = {
  async getData({ homey, query }) {
    const q = query || {};
    return homey.app.widgetKaart({ lat: getal(q.lat), lon: getal(q.lon), straal: getal(q.straal) || 0, vrij: q.vrij === '1' });
  },
};
