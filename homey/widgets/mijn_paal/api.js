'use strict';

module.exports = {
  async getData({ homey, query }) { return homey.app.widgetPaal(String((query || {}).ids || '').split(',').filter(Boolean)); },

  /** Zet het seintje aan of uit. */
  async watch({ homey, body }) {
    const d = homey.app.paalDevices().find(x => x.getId() === (body || {}).id);
    if (!d) throw new Error('404');
    if (d.voorWidget().wacht) await d.stopWacht(); else await d.wacht();
    return d.voorWidget();
  },
};
