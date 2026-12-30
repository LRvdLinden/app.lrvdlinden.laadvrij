'use strict';

module.exports = {
  async getData({ homey, query }) {
    const q = query || {};
    return homey.app.widgetLijst(q.id, { sorteer: q.sorteer === 'cheapest' ? 'cheapest' : 'nearest', alleenVrij: q.vrij === '1', aantal: Number(q.aantal) || 5 });
  },
};
