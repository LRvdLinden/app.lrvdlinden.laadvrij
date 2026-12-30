'use strict';

module.exports = {
  async getData({ homey, query }) { const { id } = query || {}; return homey.app.widgetPaal(id ? [id] : []); },
};
