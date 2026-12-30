'use strict';

const { groepeer } = require('./regels');

/* Haalt de stand op voor alle toegevoegde palen: buren in één verzoek, langzamer als de bron hapert. */
class Volger {

  constructor({ bron, zet, wis, nu = () => Date.now(), log = () => {} }) {
    this.bron = bron; this.nu = nu; this.log = log; this._zet = zet; this._wis = wis;
    this.leden = new Map(); this.fouten = 0; this.rustTot = 0; this.bezig = false; this.timer = null;
  }

  erbij(id, lid) { this.leden.set(id, { ...lid, laatst: 0 }); this.plan(1500); }

  weg(id) { this.leden.delete(id); }

  nuMeteen(id) { const l = this.leden.get(id); if (l) { l.laatst = 0; this.plan(200); } }

  stop() { if (this.timer) this._wis(this.timer); this.timer = null; this.leden.clear(); }

  plan(ms) {
    if (this.timer) this._wis(this.timer);
    this.timer = this._zet(() => { this.timer = null; this.ronde().catch(e => this.log('ronde', e.message)); }, ms);
  }

  async ronde() {
    if (this.bezig || !this.leden.size) return;
    this.bezig = true;
    try {
      const nu = this.nu();
      if (nu >= this.rustTot) {
        // wie bijna aan de beurt is gaat mee: dat scheelt een los verzoek
        const beurt = [...this.leden.entries()].filter(([, l]) => nu - l.laatst >= l.interval() * 60000 - 5000).map(([id, l]) => ({ id: l.paal || id, lat: l.lat, lon: l.lon, lid: l }));
        let mis = 0;
        for (const g of groepeer(beurt)) {
          try {
            const palen = new Map((await this.bron.palen(g.west, g.zuid, g.oost, g.noord)).map(p => [p.id, p]));
            for (const p of g.palen) {
              p.lid.laatst = nu;
              await Promise.resolve(p.lid.nieuw(palen.get(p.id) || null)).catch(e => this.log('verwerken', p.id, e.message));
            }
          } catch (e) {
            mis++; this.log('ophalen', e.message);
            for (const p of g.palen) await Promise.resolve(p.lid.fout(e)).catch(() => {});
          }
        }
        if (mis) { this.fouten++; this.rustTot = nu + Math.min(15, 2 ** (this.fouten - 1)) * 60000 + Math.random() * 10000; } else if (beurt.length) this.fouten = 0;
      }
    } finally {
      this.bezig = false;
      if (this.leden.size) this.plan(20000 + Math.random() * 4000);
    }
  }

}

module.exports = { Volger };
