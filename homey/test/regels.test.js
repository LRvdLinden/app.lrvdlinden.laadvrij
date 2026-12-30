'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const { versVoor, gebiedStand, gebiedOvergang, kiesLijst, leesPlek, overgang, soortVrij, zakt, groepStand, stil, klok, groepeer, dichtstbij } = require('../lib/regels');
const { Bron, leesPaal } = require('../lib/bron');
const { Volger } = require('../lib/volger');

const nu = 1e12;
const s = (vrij, x = {}) => ({ vrij, totaal: 2, prijs: 0.4, storing: false, at: nu - 120000, ...x });
const feat = (id, vrij, lon = 5.96, lat = 52.21) => ({ id, geometry: { coordinates: [lon, lat] }, properties: { address: 'Lindelaan 12', operator_name: 'Vattenfall', last_updated: '2026-12-30T08:00:00Z',
  availabilities: [{ available: vrij, total: 2, connector_type: 'IEC_62196_T2', power_max: 11000, tariff_ids: ['a'] }] } });
const antw = j => async () => ({ ok: true, status: 200, json: async () => j });

test('overgangen: vrij, vol, prijs en storing', () => {
  assert.deepEqual(overgang(s(0), s(1), nu), ['vrij', 'aantal']);
  assert.deepEqual(overgang(s(1), s(0), nu), ['vol', 'aantal']);
  assert.deepEqual(overgang(s(2), s(1), nu), ['aantal']);
  assert.deepEqual(overgang(s(1), s(2), nu), ['aantal', 'helemaal']);
  assert.deepEqual(overgang(s(1, { start: 0, minuut: 0.05 }), s(1, { start: 0.35, minuut: 0.05 }), nu), ['start']);
  assert.deepEqual(overgang(s(1), s(1, { prijs: 0.5, storing: true }), nu), ['prijs', 'storing']);
  assert.deepEqual(overgang(s(1, { prijs: null }), s(1), nu), []);
});
test('geen melding na een herstart, eerste keer of zonder gegevens', () => {
  assert.deepEqual(overgang(null, s(1), nu), []);
  assert.deepEqual(overgang(s(0, { at: nu - 3600000 }), s(1), nu), []);
  assert.deepEqual(overgang(s(1), s(0, { totaal: 0 }), nu), []);
});
test('stille uren over middernacht', () => {
  assert.equal(stil('22:00', '07:00', 23 * 60), true); assert.equal(stil('22:00', '07:00', 419), true); assert.equal(stil('22:00', '07:00', 420), false);
  assert.equal(stil('', '07:00', 60), false); assert.equal(stil('08:00', '08:00', 480), false); assert.equal(stil('13:00', '14:00', 800), true);
});
test('dag en uur in de tijdzone van Homey', () => assert.deepEqual(klok(new Date('2026-12-27T23:30:00Z'), 'Europe/Amsterdam'), { dag: 0, uur: 0, minuut: 30 }));
test('buren gaan samen in één verzoek', () => {
  const g = groepeer([{ lat: 52.21, lon: 5.96 }, { lat: 52.22, lon: 5.97 }, { lat: 51.92, lon: 4.48 }]);
  assert.deepEqual(g.map(x => x.palen.length), [2, 1]); assert.ok(g[0].west < 5.96 && g[0].noord > 52.22);
});
test('dichtstbijzijnde: eerst je voorkeur, anders gewoon de eerste', () => {
  const l = [{ id: 'a', vrij: 1, kw: 11, aanbieder: 'X' }, { id: 'b', vrij: 1, kw: 50, aanbieder: 'Y' }, { id: 'c', vrij: 0, kw: 300, aanbieder: 'Y' }];
  assert.equal(dichtstbij(l, { minKw: 50 }).id, 'b'); assert.equal(dichtstbij(l, { minKw: 200 }).id, 'a'); assert.equal(dichtstbij(l, {}, 'a').id, 'b'); assert.equal(dichtstbij([l[2]], {}), null);
});
test('NDW-kenmerk lezen', () => {
  const p = leesPaal(feat('x', 1));
  assert.deepEqual([p.naam, p.kw, p.vrij, p.totaal, p.aanbieder], ['Lindelaan 12', 11, 1, 2, 'Vattenfall']); assert.equal(leesPaal({ id: 'x' }), null); assert.equal(leesPaal(null), null);
});
test('prijs: laagste tarief, zonder prijs geen waarde', async () => {
  const b = new Bron({ haal: antw({ tarieven: { a: { kwh: 0.4412 }, b: { kwh: 0.39 } } }) });
  assert.deepEqual(await b.prijzen([{ id: 'p', tarieven: ['a', 'b'] }, { id: 'q', tarieven: ['z'] }]), { p: 0.39 });
});
test('cache geeft het oude antwoord als vernieuwen mislukt', async () => {
  let t = 0; let stuk = false; const b = new Bron({ nu: () => t });
  const f = async () => { if (stuk) throw new Error('weg'); return t; };
  assert.equal(await b.bewaard('k', 10, f), 0); t = 20; stuk = true; assert.equal(await b.bewaard('k', 10, f), 0); t = 9e7; await assert.rejects(b.bewaard('k', 10, f));
});
test('volger: één verzoek voor buren, rust na een fout, paal verdwenen', async () => {
  let t = 1e9; let n = 0; let stuk = false; const kreeg = []; const mis = [];
  const v = new Volger({ bron: { palen: async () => { n++; if (stuk) throw new Error('503'); return [feat('a', 1)].map(leesPaal); } }, zet: () => 1, wis: () => {}, nu: () => t });
  for (const id of ['a', 'b']) v.erbij(id, { lat: 52.21, lon: 5.96, interval: () => 2, nieuw: async p => kreeg.push([id, p && p.vrij]), fout: () => mis.push(id) });
  await v.ronde(); assert.equal(n, 1); assert.deepEqual(kreeg, [['a', 1], ['b', null]]);
  t += 60000; await v.ronde(); assert.equal(n, 1, 'nog niet aan de beurt');
  t += 60000; stuk = true; await v.ronde(); assert.equal(n, 2); assert.deepEqual(mis, ['a', 'b']);
  t += 30000; await v.ronde(); assert.equal(n, 2, 'eerst rust'); t += 60000; stuk = false; await v.ronde(); assert.equal(n, 3);
});
test('stekkertype: alleen als er van dat type net een vrijkwam', () => {
  assert.deepEqual(soortVrij({ ccs: [0, 2], type2: [1, 2] }, { ccs: [1, 2], type2: [2, 2] }), ['ccs']);
  assert.deepEqual(soortVrij(undefined, { ccs: [1, 2] }), []); assert.deepEqual(soortVrij({}, { ccs: [1, 2] }), []);
});
test('prijs zakt onder een grens', () => {
  assert.equal(zakt(0.4, 0.34, 0.35), true); assert.equal(zakt(0.35, 0.34, 0.35), true); assert.equal(zakt(0.34, 0.3, 0.35), false); assert.equal(zakt(null, 0.3, 0.35), false);
});
test('groep: vrije palen, laagste prijs van wat vrij is, palen zonder gegevens tellen niet', () => {
  const g = groepStand([{ naam: 'a', vrij: 0, totaal: 2, prijs: 0.2 }, { naam: 'b', vrij: 1, totaal: 2, prijs: 0.4 }, null, { naam: 'c', vrij: 0, totaal: 0 }]);
  assert.deepEqual([g.palen, g.vrijePalen, g.vrij, g.totaal, g.prijs, g.eerste.naam], [2, 1, 1, 4, 0.4, 'b']); assert.equal(groepStand([]).prijs, null);
});
test('tarief: start, minuut en dagprijzen; een oudere server zonder dagprijzen geeft bekend = false', async () => {
  const dag = Array(24).fill(0.3); const b = new Bron({ haal: antw({ tarieven: { a: { kwh: 0.44, start: 0.35, minuut: 0.05, dag }, b: { kwh: 0.5, start: 0 } } }) });
  const t = await b.tarief([{ id: 'p', tarieven: ['a', 'b'] }, { id: 'q', tarieven: ['b'] }]);
  assert.deepEqual(t.p, { prijs: 0.44, start: 0.35, minuut: 0.05, dag, bekend: true }); assert.deepEqual(t.q, { prijs: 0.5, start: 0, minuut: null, dag: null, bekend: false });
});
test('stekkertypes worden opgeteld uit NDW', () => {
  const f = feat('x', 1); f.properties.availabilities.push({ available: 0, total: 1, connector_type: 'IEC_62196_T2_COMBO', power_max: 150000 }, { available: 1, total: 1, connector_type: 'IEC_62196_T2', power_max: 22000 });
  assert.deepEqual(leesPaal(f).soorten, { type2: [2, 3], ccs: [0, 1] });
});
test('overgang telt ook bij een lang interval', () => {
  const oud = s(0, { at: nu - 30 * 60000 });
  assert.deepEqual(overgang(oud, s(1), nu), []); assert.deepEqual(overgang(oud, s(1), nu, versVoor(30)), ['vrij', 'aantal']);
  assert.equal(versVoor(2), 600000); assert.equal(versVoor('x'), 600000);
});
const gp = (id, vrij, afstand, prijs, x = {}) => ({ id, naam: id, vrij, totaal: 2, afstand, prijs, kw: 11, aanbieder: 'X', ...x });
test('gebied: dichtstbijzijnde en goedkoopste vrije paal, volgens je voorkeuren', () => {
  const l = [gp('a', 0, 50, 0.1), gp('b', 1, 100, 0.5), gp('c', 2, 200, 0.3), gp('d', 1, 300, 0.3), gp('e', 1, 400), gp('f', 1, 10, 0.2, { totaal: 0 })];
  const g = gebiedStand(l, {}); assert.deepEqual([g.palen, g.vrijePalen, g.vrij, g.totaal, g.dichtst.id, g.goedkoop.id, g.prijs], [5, 4, 5, 10, 'b', 'c', 0.3]);
  assert.equal(gebiedStand(l, { minKw: 50 }).palen, 0); const leeg = gebiedStand([l[0]], {}); assert.deepEqual([leeg.dichtst, leeg.goedkoop, leeg.prijs], [null, null, null]);
});
test('gebied: overgangen', () => {
  const o = (vrijePalen, prijs, goedkoop, x = {}) => ({ palen: 5, vrijePalen, prijs, goedkoop, at: nu - 120000, ...x });
  assert.deepEqual(gebiedOvergang(o(0, null, null), o(1, 0.3, 'a'), nu), ['vrij', 'aantal']); assert.deepEqual(gebiedOvergang(o(1, 0.3, 'a'), o(0, null, null), nu), ['vol', 'aantal']);
  assert.deepEqual(gebiedOvergang(o(2, 0.4, 'a'), o(2, 0.3, 'b'), nu), ['goedkoopst', 'prijs']); assert.deepEqual(gebiedOvergang(o(2, 0.3, 'a'), o(2, 0.4, 'b'), nu), ['goedkoopst']);
  assert.deepEqual(gebiedOvergang(null, o(1, 0.3, 'a'), nu), []); assert.deepEqual(gebiedOvergang(o(0, null, null, { palen: 0 }), o(1, 0.3, 'a'), nu), []);
  assert.deepEqual(gebiedOvergang(o(0, null, null, { at: nu - 3600000 }), o(1, 0.3, 'a'), nu), []);
});
test('lijst sorteren, alleen vrij en inkorten', () => {
  const l = [gp('a', 0, 50, 0.1), gp('b', 1, 100, 0.5), gp('c', 2, 200, 0.3), gp('e', 1, 400)]; const ids = k => kiesLijst(l, k).map(p => p.id).join('');
  assert.equal(ids(), 'abce'); assert.equal(ids({ alleenVrij: true, aantal: 2 }), 'bc'); assert.equal(ids({ sorteer: 'cheapest' }), 'cbea'); assert.equal(l[0].id, 'a');
});
test('coördinaten uit een Flow', () => {
  assert.deepEqual(leesPlek('52,21', ' 5.96 '), { lat: 52.21, lon: 5.96 }); assert.deepEqual(leesPlek(52.21, 5.96), { lat: 52.21, lon: 5.96 });
  for (const [a, b] of [['', ''], ['5.96', '52.21'], ['x', '5'], [null, 5], [48.8, 2.3]]) assert.equal(leesPlek(a, b), null);
});
