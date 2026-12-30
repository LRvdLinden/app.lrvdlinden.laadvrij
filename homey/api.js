'use strict';

module.exports = {
  async getInfo({ homey }) {
    return {
      version: homey.manifest.version, defaults: require('./app').STANDAARD, operators: await homey.app.aanbieders(),
      chargers: homey.app.paalDevices().length,
    };
  },
};
