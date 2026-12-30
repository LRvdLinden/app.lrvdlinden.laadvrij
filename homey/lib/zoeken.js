'use strict';

/** Zoeken bij het toevoegen: in de buurt, op adres of op paalnummer. Gedeeld door de laadpaal en de laadpleingroep. */
function zoeken(driver, session, { naar, houd = l => l, op = () => {} }) {
  const { homey } = driver;
  const { app } = homey;
  let gevonden = [];
  const zoek = async f => {
    try { return await f(); } catch (e) {
      driver.error('zoeken', e.message);
      throw new Error(homey.__(e.code === 503 ? 'pair.list_pending' : 'errors.offline'));
    }
  };
  const lijst = palen => { gevonden = houd(palen).slice(0, 40); return { aantal: gevonden.length, alles: palen.length, naar }; };

  session.setHandler('suggest', q => app.bron.adres(q));
  session.setHandler('near', async plek => {
    const h = plek && Number.isFinite(plek.lat) ? plek : app.homeyPlek();
    if (!h) throw new Error(homey.__('pair.no_location'));
    op(h);
    return lijst(await zoek(() => app.bron.rond(h.lat, h.lon, 700)));
  });
  session.setHandler('number', async code => lijst(await zoek(async () => {
    const l = await app.bron.opNummer(String(code || '').trim());
    if (naar !== 'kies' || !l.length) return l;
    return app.bron.rond(l[0].lat, l[0].lon, 300);      // voor een groep: de paal en zijn buren
  })));
  return () => gevonden;
}

module.exports = { zoeken };
