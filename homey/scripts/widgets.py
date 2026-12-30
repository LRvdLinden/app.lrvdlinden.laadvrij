#!/usr/bin/env python3
"""Maakt widgets/*/public/index.html uit één gedeelde basis.  python3 scripts/widgets.py"""
import pathlib
H = pathlib.Path(__file__).resolve().parent.parent
BASIS = r'''
*{box-sizing:border-box;margin:0;padding:0}
html,body{-webkit-font-smoothing:antialiased;-webkit-tap-highlight-color:transparent;background:transparent}
body{--inkt:var(--homey-text-color,#1C1533);--zacht:#655E78;--vlak:rgba(91,44,201,.07);--lijn:rgba(91,44,201,.16);--paars:#5B2CC9;--limoen:#CDF24E;--knop:#5B2CC9;--op-knop:#fff;--laken:#fff;--fout:#B3261E;
font:400 14px/1.35 -apple-system,BlinkMacSystemFont,"SF Pro Text","Inter",system-ui,sans-serif;color:var(--inkt);letter-spacing:-.01em}
body.donker{--inkt:var(--homey-text-color,#F1EEF8);--zacht:#ABA3C0;--vlak:rgba(155,107,255,.14);--lijn:rgba(155,107,255,.28);--knop:#CDF24E;--op-knop:#1C1533;--laken:#261E40;--fout:#FF9A92}
button{font:inherit;color:inherit;border:0;background:none;cursor:pointer;-webkit-appearance:none;appearance:none}
button:focus-visible,a:focus-visible{outline:2px solid var(--knop);outline-offset:2px}
.knop{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:8px 15px;border-radius:99px;background:var(--knop);color:var(--op-knop);font-size:14px;font-weight:700;text-align:center}
.knop.stil{background:var(--vlak);color:var(--inkt)}
.leeg{display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:4px;padding:22px 20px;min-height:140px}
.leeg svg{width:44px;height:44px;border-radius:11px;margin-bottom:6px}.leeg b{font-size:15px}.leeg span{color:var(--zacht);font-size:13px}
.stand{flex:none;display:flex;flex-direction:column;align-items:center;justify-content:center;width:62px;height:62px;border-radius:18px;background:var(--vlak);font-family:ui-rounded,"SF Pro Rounded",-apple-system,system-ui,sans-serif;font-variant-numeric:tabular-nums}
.stand b{font-size:27px;font-weight:800;line-height:1}.stand small{direction:ltr;font-size:11px;font-weight:700;line-height:1.2;opacity:.85}
.stand.vrij{background:var(--limoen);color:#1C1533}.stand.bezet{background:var(--paars);color:#fff}
.naam{display:block;font-size:15.5px;font-weight:700;line-height:1.25}.info{display:block;color:var(--zacht);font-size:13px}
.info.fout{color:var(--fout);font-weight:600}
@media (prefers-reduced-motion:no-preference){.op{animation:op .25s ease both}@keyframes op{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}}
'''
JS = r'''
var PAAL = '<svg viewBox="0 0 512 512" aria-hidden="true"><rect width="512" height="512" fill="#5B2CC9"/><path d="M156 512V152a48 48 0 0 1 48-48h104a48 48 0 0 1 48 48v360z" fill="#fff"/><rect x="196" y="150" width="120" height="26" rx="13" fill="#5B2CC9"/><circle cx="256" cy="278" r="62" fill="#5B2CC9"/><circle cx="256" cy="278" r="30" fill="#CDF24E"/></svg>';
var L = { H: null,
  t: function (k, x) { var s = null; try { s = L.H.__(k, x); } catch (e) { /* geen tekst */ } return s == null || s === k ? '' : s; },
  taal: function () { return L.t('meta.lang') || 'en'; },
  esc: function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); },
  rij: function (l) { return l.filter(Boolean).map(function (x) { return '<bdi>' + L.esc(x) + '</bdi>'; }).join(' · '); },
  euro: function (p) { return p ? new Intl.NumberFormat(L.taal(), { style: 'currency', currency: 'EUR' }).format(p) + '/kWh' : ''; },
  geleden: function (iso) {
    var d = (new Date(iso).getTime() - Date.now()) / 1000, a = Math.abs(d), f = new Intl.RelativeTimeFormat(L.taal(), { numeric: 'auto' });
    return a < 3600 ? f.format(Math.min(0, Math.round(d / 60)), 'minute') : a < 86400 ? f.format(Math.round(d / 3600), 'hour') : f.format(Math.round(d / 86400), 'day');
  },
  leeg: function (kop, uitleg) { return '<div class="leeg">' + PAAL + '<b>' + L.esc(kop) + '</b><span>' + L.esc(uitleg || '') + '</span></div>'; },
  stand: function (p) {
    if (p.vrij == null || !p.totaal || p.beschikbaar === false) return '<span class="stand"><b>?</b></span>';
    return '<span class="stand ' + (p.vrij > 0 ? 'vrij' : 'bezet') + '" role="img" aria-label="' + L.esc(L.t('w.of', { free: p.vrij, total: p.totaal })) + '"><b>' + p.vrij + '</b><small>/ ' + p.totaal + '</small></span>';
  },
  donker: function () { var k = 'homey-dark-mode', d = document; return d.documentElement.classList.contains(k) || d.body.classList.contains(k); },
  open: function (url) { try { L.H.hapticFeedback(); } catch (e) { /* oudere Homey */ } if (L.H.popup) L.H.popup(url); else window.open(url, '_blank'); },
  begin: function (H, bij) {
    L.H = H;
    document.documentElement.lang = L.taal(); document.documentElement.dir = L.taal() === 'ar' ? 'rtl' : 'ltr';
    var kleur = function () { document.body.classList.toggle('donker', L.donker()); if (bij) bij(); };
    kleur();
    [document.documentElement, document.body].forEach(function (e) { var was = e.className; new MutationObserver(function () { if (e.className !== was) { was = e.className; kleur(); was = e.className; } }).observe(e, { attributes: true, attributeFilter: ['class'] }); });
  } };
'''
def pagina(css, lijf, js): return f'<!doctype html>\n<html>\n<head>\n<meta charset="utf-8">\n<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">\n<style>{BASIS}{css}</style>\n</head>\n<body>\n{lijf}\n<script>{JS}{js}</script>\n</body>\n</html>\n'

MIJN = pagina(r'''
#root{padding:14px}
.paal{padding:2px 0}.paal+.paal{margin-top:12px;padding-top:14px;border-top:1px solid var(--lijn)}
.boven{display:flex;align-items:center;gap:13px}.boven>div{flex:1;min-width:0}
.knoppen{display:flex;gap:8px;margin-top:12px}.knoppen .knop{flex:1 1 0;min-width:0}
''', '<div id="root"></div>', r'''
function onHomeyReady(Homey) {
  var root = document.getElementById('root'), klaar = false, laatste = null;
  L.begin(Homey);
  var ids = (Homey.getDeviceIds && Homey.getDeviceIds()) || [];
  function hoog() { var h = Math.ceil(root.getBoundingClientRect().height); if (!klaar) { klaar = true; Homey.ready({ height: h }); } else Homey.setHeight(h); }
  function teken() {
    var l = laatste.palen;
    root.innerHTML = l.length ? l.map(function (p) {
      var staat = p.beschikbaar === false || p.vrij == null || !p.totaal ? L.t('w.unknown') : p.vrij > 0 ? L.t('w.free') : L.t('w.occupied');
      return '<div class="paal"><div class="boven">' + L.stand(p) + '<div><b class="naam">' + L.esc(p.naam) + '</b><span class="info">' + L.rij([staat, p.kw ? p.kw + ' kW' : '', L.euro(p.prijs)]) + '</span>'
        + (p.storing ? '<span class="info fout">' + L.esc(L.t('w.fault')) + '</span>' : p.gewijzigd ? '<span class="info">' + L.esc(L.t('w.changed', { ago: L.geleden(p.gewijzigd) })) + '</span>' : '') + '</div></div>'
        + '<div class="knoppen">' + (p.vrij > 0 ? '' : '<button class="knop' + (p.wacht ? ' stil' : '') + '" aria-pressed="' + !!p.wacht + '" data-wacht="' + L.esc(p.id) + '">' + L.esc(L.t(p.wacht ? 'w.watching' : 'w.watch')) + '</button>')
        + '<button class="knop' + (p.vrij > 0 ? '' : ' stil') + '" data-ga="' + L.esc(p.link) + '">' + L.esc(L.t('w.navigate')) + '</button></div></div>';
    }).join('') : L.leeg(L.t('w.empty'), L.t('w.empty_hint'));
    root.querySelectorAll('[data-ga]').forEach(function (b) { b.onclick = function () { L.open(b.dataset.ga); }; });
    root.querySelectorAll('[data-wacht]').forEach(function (b) { b.onclick = function () { b.disabled = true; try { Homey.hapticFeedback(); } catch (e) { /* oudere Homey */ } Homey.api('POST', '/watch', { id: b.dataset.wacht }).then(haal, haal); }; });
    hoog();
  }
  function haal() {
    return Homey.api('GET', '/?ids=' + encodeURIComponent(ids.join(','))).then(function (d) { laatste = d; teken(); })
      .catch(function () { if (!laatste) { root.innerHTML = L.leeg('Laadvrij', L.t('w.error')); hoog(); } });
  }
  haal(); setInterval(haal, 60000);
  if (Homey.on) Homey.on('stand', haal);
  window.addEventListener('resize', function () { if (laatste) hoog(); });
}
''')

KAART = pagina(r'''
html,body{height:100%;overflow:hidden}
#vak{position:relative;height:100%;overflow:hidden;background:var(--vlak)}
iframe{position:absolute;inset:0;width:100%;height:100%;border:0;display:block;opacity:0;transition:opacity .3s}iframe.aan{opacity:1}
#tel{position:absolute;top:12px;inset-inline-start:12px;z-index:2;max-width:calc(100% - 24px);padding:7px 13px;border-radius:99px;background:var(--laken);font-size:13px;font-weight:700;box-shadow:0 2px 8px rgba(28,21,51,.22)}
#tel:empty{display:none}
#blad{position:absolute;inset-inline:10px;bottom:10px;z-index:3;padding:14px;border-radius:20px;background:var(--laken);box-shadow:0 6px 24px rgba(28,21,51,.32)}
#blad .boven,.regel{display:flex;align-items:center;gap:13px;width:100%;text-align:start}#blad .boven>div,.regel>span:last-child{flex:1;min-width:0}
#blad .knoppen{display:flex;gap:8px;margin-top:12px}#blad .knop{flex:1}
#lijst{position:absolute;inset:0;overflow-y:auto;padding:52px 14px 14px;-webkit-overflow-scrolling:touch}
#lijst p{color:var(--zacht);font-size:13px;margin:0 0 6px}
.regel{padding:9px 0;border-bottom:1px solid var(--lijn)}.regel:last-child{border:0}.regel .stand{width:48px;height:48px;border-radius:14px}.regel .stand b{font-size:20px}
#leeg{position:absolute;inset:0;display:flex;align-items:center;justify-content:center}
[hidden]{display:none!important}
''', '<div id="vak"><iframe id="kaart" title="Apple Kaarten" hidden></iframe><div id="tel"></div><div id="lijst" hidden></div><div id="leeg" hidden></div><div id="blad" hidden></div></div>', r'''
/* De kaart (Apple Kaarten) staat op laadvrij.lrvdlinden.app, want de sleutel van Apple werkt alleen op dat domein. */
var KAART = 'https://laadvrij.lrvdlinden.app/homey/kaart/';
function onHomeyReady(Homey) {
  var $ = function (i) { return document.getElementById(i); }, data = null, kaart = 'wacht', gekozen = null, klok;
  var inst = (Homey.getSettings && Homey.getSettings()) || {}, plek = inst.plek && isFinite(inst.plek.lat) ? inst.plek : null;
  L.begin(Homey, function () { stuur(); });
  function stuur() {
    if (!data || !data.palen || !$('kaart').contentWindow || kaart === 'fout') return;
    $('kaart').contentWindow.postMessage({ laadvrij: 1, soort: 'palen', plek: data.plek, straal: data.straal, donker: L.donker(), prijzen: !!inst.prijzen,
      palen: data.palen.map(function (p) { return { id: p.id, naam: p.naam, lat: p.lat, lon: p.lon, vrij: p.vrij, totaal: p.totaal, prijs: p.prijs, eigen: p.eigen }; }) }, new URL(KAART).origin);
  }
  function lijst() {
    $('kaart').hidden = kaart === 'fout'; $('lijst').hidden = kaart !== 'fout' || !data || !!data.fout;
    if ($('lijst').hidden) return;
    $('lijst').innerHTML = '<p>' + L.esc(L.t('w.no_map')) + '</p>' + data.palen.map(function (p) {
      return '<button class="regel" data-id="' + L.esc(p.id) + '">' + L.stand(p) + '<span><b class="naam">' + L.esc(p.naam) + '</b><span class="info">' + L.rij([p.afstand, p.kw ? p.kw + ' kW' : '', L.euro(p.prijs)]) + '</span></span></button>'; }).join('');
    $('lijst').querySelectorAll('.regel').forEach(function (b) { b.onclick = function () { kies(b.dataset.id); }; });
  }
  function kies(id) {
    gekozen = id;
    var p = id && data && data.palen && data.palen.filter(function (x) { return x.id === id; })[0], b = $('blad');
    if (!p) { b.hidden = true; return; }
    b.className = 'op'; b.hidden = false;
    b.innerHTML = '<div class="boven">' + L.stand(p) + '<div><b class="naam">' + L.esc(p.naam) + '</b><span class="info">' + L.rij([p.afstand, p.kw ? p.kw + ' kW' : '', L.euro(p.prijs)]) + '</span><span class="info">' + L.esc(p.aanbieder) + '</span></div></div>'
      + '<div class="knoppen"><button class="knop stil" id="dicht">' + L.esc(L.t('w.close')) + '</button><button class="knop" id="ga">' + L.esc(L.t('w.navigate')) + '</button></div>';
    $('dicht').onclick = function () { kies(null); if ($('kaart').contentWindow) $('kaart').contentWindow.postMessage({ laadvrij: 1, soort: 'dicht' }, new URL(KAART).origin); };
    $('ga').onclick = function () { L.open(p.link); };
  }
  function mis() { if (kaart === 'klaar') return; kaart = 'fout'; clearTimeout(klok); lijst(); }
  window.addEventListener('message', function (e) {
    if (e.source !== $('kaart').contentWindow || !e.data || e.data.laadvrij !== 1) return;
    if (e.data.soort === 'geladen') stuur();
    if (e.data.soort === 'klaar') { kaart = 'klaar'; clearTimeout(klok); $('kaart').classList.add('aan'); lijst(); stuur(); }
    if (e.data.soort === 'fout') mis();
    if (e.data.soort === 'kies') kies(e.data.id);
  });
  function haal() {
    var q = '/?straal=' + encodeURIComponent(inst.straal || 500) + (plek ? '&lat=' + plek.lat + '&lon=' + plek.lon : '') + (inst.alleen_vrij ? '&vrij=1' : '');
    return Homey.api('GET', q).then(function (d) {
      data = d; $('leeg').hidden = !d.fout;
      if (d.fout) { $('leeg').innerHTML = L.leeg('Laadvrij', L.t('w.no_place')); $('tel').textContent = ''; return; }
      if (!$('kaart').src && kaart !== 'fout') { $('kaart').hidden = false; $('kaart').src = KAART + '?l=' + L.taal() + '&d=' + (L.donker() ? 1 : 0); klok = setTimeout(mis, 12000); }
      $('tel').textContent = d.totaal ? L.t('w.nearby', { free: d.vrij, total: d.totaal }) : L.t(inst.alleen_vrij ? 'errors.none_free' : 'pair.nothing');
      stuur(); lijst(); if (gekozen) kies(gekozen);
    }).catch(function () { if (!data) { $('leeg').hidden = false; $('leeg').innerHTML = L.leeg('Laadvrij', L.t('w.error')); } });
  }
  haal().then(function () { Homey.ready(); }); setInterval(haal, 90000);
}
''')

STAAF = r"""
.kop{display:flex;align-items:baseline;justify-content:space-between;gap:10px}.kop .naam{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.staven{display:flex;align-items:flex-end;gap:3px;height:84px;margin-top:12px;direction:ltr;border-bottom:1px solid var(--lijn)}
.staven i{flex:1;min-width:0;height:max(4px,var(--h));border-radius:4px 4px 0 0;background:var(--staaf)}.staven i.nu{background:var(--nu)}.staven i.geen{height:4px;opacity:.35}
.uren{display:flex;justify-content:space-between;margin-top:5px;color:var(--zacht);font-size:12px;direction:ltr;font-variant-numeric:tabular-nums}
body{--staaf:#C9BAF3;--nu:#5B2CC9}body.donker{--staaf:#5E4A94;--nu:#CDF24E}
"""
KLEIN_JS = r"""
function onHomeyReady(Homey) {
  var root = document.getElementById('root'), klaar = false, laatste = null;
  L.begin(Homey);
  var id = ((Homey.getDeviceIds && Homey.getDeviceIds()) || [])[0] || '';
  function hoog() { var h = Math.ceil(root.getBoundingClientRect().height); if (!klaar) { klaar = true; Homey.ready({ height: h }); } else Homey.setHeight(h); }
  function teken() { root.innerHTML = maak(laatste); if (typeof na === 'function') na(root, laatste, teken); hoog(); }
  function haal() {
    return Homey.api('GET', '/?id=' + encodeURIComponent(id) + (typeof extra === 'function' ? extra(Homey) : '')).then(function (d) { laatste = d; teken(); })
      .catch(function () { if (!laatste) { root.innerHTML = L.leeg('Laadvrij', L.t('w.error')); hoog(); } });
  }
  haal(); setInterval(haal, 60000);
  if (Homey.on) Homey.on('stand', haal);
  window.addEventListener('resize', function () { if (laatste) hoog(); });
}
function uur(n) { return ('0' + n % 24).slice(-2) + ':00'; }
function assen() { return '<div class="uren" aria-hidden="true"><span>0</span><span>6</span><span>12</span><span>18</span><span>24</span></div>'; }
"""
TEGEL = pagina("""
#root{padding:10px 12px}.tegel{display:flex;align-items:center;gap:12px;width:100%;text-align:start}.tegel>span:last-child{flex:1;min-width:0}
.tegel .stand{width:54px;height:54px;border-radius:16px}.tegel .stand b{font-size:23px}.tegel .naam,.tegel .info{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.leeg{min-height:0;padding:8px}.leeg svg{display:none}
""", '<div id="root"></div>', KLEIN_JS + r"""
function maak(d) {
  var p = d.palen[0];
  if (!p) return L.leeg(L.t('w.empty'), L.t('w.empty_hint'));
  var staat = p.beschikbaar === false || p.vrij == null || !p.totaal ? L.t('w.unknown') : p.vrij > 0 ? L.t('w.free') : L.t('w.occupied');
  return '<button class="tegel" aria-label="' + L.esc(p.naam + ', ' + staat + ', ' + L.t('w.navigate')) + '">' + L.stand(p) + '<span><b class="naam">' + L.esc(p.naam) + '</b><span class="info">' + L.rij([staat, L.euro(p.prijs)]) + '</span></span></button>';
}
function na(root, d) { var b = root.querySelector('.tegel'); if (b) b.onclick = function () { L.open(d.palen[0].link); }; }
""")
GROEP = pagina("""
#root{padding:14px}.hoofd{display:flex;align-items:center;gap:13px;margin-bottom:6px}.hoofd>span:last-child{flex:1;min-width:0}
.regel{display:flex;align-items:center;gap:11px;width:100%;padding:9px 0;text-align:start;border-top:1px solid var(--lijn)}.regel>span:nth-child(2){flex:1;min-width:0}
.regel .tel{flex:none;min-width:46px;padding:5px 8px;border-radius:99px;text-align:center;font-size:13px;font-weight:700;direction:ltr;font-variant-numeric:tabular-nums;background:var(--paars);color:#fff}.regel .tel.vrij{background:var(--limoen);color:#1C1533}
.regel .naam{font-size:14.5px;font-weight:600}
""", '<div id="root"></div>', KLEIN_JS + r"""
function maak(d) {
  if (d.leeg) return L.leeg(L.t('w.group_empty'), L.t('w.group_hint'));
  if (!d.bekend) return L.leeg(d.naam, L.t('w.loading'));
  return '<div class="hoofd">' + L.stand({ vrij: d.vrijePalen, totaal: d.aantal }) + '<span><b class="naam">' + L.esc(d.naam) + '</b><span class="info">' + L.esc(L.t('w.nearby', { free: d.vrijePalen, total: d.aantal })) + '</span></span></div>'
    + d.palen.map(function (p, i) { return '<button class="regel" data-i="' + i + '"><span class="tel' + (p.vrij > 0 ? ' vrij' : '') + '" aria-label="' + L.esc(L.t('w.of', { free: p.vrij, total: p.totaal })) + '">' + p.vrij + '/' + p.totaal + '</span><span><b class="naam">' + L.esc(p.naam) + '</b></span><span class="info">' + L.rij([L.euro(p.prijs)]) + '</span></button>'; }).join('');
}
function na(root, d) { root.querySelectorAll('.regel').forEach(function (b) { b.onclick = function () { L.open(d.palen[b.dataset.i].link); }; }); }
""")
LIJST = pagina("""
#root{padding:14px}.hoofd{display:flex;align-items:center;gap:13px;margin-bottom:6px}.hoofd>span:last-child{flex:1;min-width:0}
.regel{display:flex;align-items:center;gap:11px;width:100%;padding:9px 0;text-align:start;border-top:1px solid var(--lijn)}.regel>span:nth-child(2){flex:1;min-width:0}
.regel .tel{flex:none;min-width:46px;padding:5px 8px;border-radius:99px;text-align:center;font-size:13px;font-weight:700;direction:ltr;font-variant-numeric:tabular-nums;background:var(--paars);color:#fff}.regel .tel.vrij{background:var(--limoen);color:#1C1533}
.regel .naam{font-size:14.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.regel>.info{flex:none}.geen{padding:12px 0 2px;border-top:1px solid var(--lijn);color:var(--zacht);font-size:13.5px}
""", '<div id="root"></div>', KLEIN_JS + r"""
function extra(H) { var i = (H.getSettings && H.getSettings()) || {}; return '&sorteer=' + encodeURIComponent(i.sorteer || 'nearest') + '&vrij=' + (i.alleen_vrij ? 1 : 0) + '&aantal=' + encodeURIComponent(i.aantal || 5); }
function maak(d) {
  if (d.leeg) return L.leeg(L.t('w.area_empty'), L.t('w.area_hint'));
  if (!d.bekend) return L.leeg(d.naam, L.t('w.loading'));
  return '<div class="hoofd">' + L.stand({ vrij: d.vrijePalen, totaal: d.aantal }) + '<span><b class="naam">' + L.esc(d.naam) + '</b><span class="info">' + L.esc(d.aantal ? L.t('w.nearby', { free: d.vrijePalen, total: d.aantal }) : L.t('pair.nothing')) + '</span></span></div>'
    + (d.palen.length ? d.palen.map(function (p, i) { return '<button class="regel" data-i="' + i + '"><span class="tel' + (p.vrij > 0 ? ' vrij' : '') + '" aria-label="' + L.esc(L.t('w.of', { free: p.vrij, total: p.totaal })) + '">' + p.vrij + '/' + p.totaal + '</span><span><b class="naam">' + L.esc(p.naam) + '</b><span class="info">' + L.rij([p.afstand, p.kw ? p.kw + ' kW' : '']) + '</span></span><span class="info">' + L.rij([L.euro(p.prijs)]) + '</span></button>'; }).join('')
      : d.aantal ? '<p class="geen">' + L.esc(L.t('errors.none_free')) + '</p>' : '');
}
function na(root, d) { root.querySelectorAll('.regel').forEach(function (b) { b.onclick = function () { L.open(d.palen[b.dataset.i].link); }; }); }
""")
DRUKTE = pagina("""
#root{padding:14px}.dagen{display:flex;gap:4px;margin-top:10px}.dagen button{flex:1;min-width:0;min-height:32px;padding:4px 0;border-radius:10px;font-size:13px;font-weight:600;color:var(--zacht)}.dagen button[aria-pressed=true]{background:var(--vlak);color:var(--inkt)}
""" + STAAF, '<div id="root"></div>', KLEIN_JS + r"""
var dag = null;
function maak(d) {
  if (d.leeg) return L.leeg(L.t('w.empty'), L.t('w.empty_hint'));
  if (!d.gemeten) return L.leeg(d.naam, L.t('errors.no_history'));
  if (dag === null) dag = d.dag;
  var r = d.uren[dag], nu = dag === d.dag ? d.uur : -1, heeft = r.some(function (v) { return v !== null; }), piek = r.reduce(function (m, v, i) { return v !== null && (m < 0 || v > r[m]) ? i : m; }, -1);
  var om = nu >= 0 && r[nu] !== null ? nu : piek;
  var kort = new Intl.DateTimeFormat(L.taal(), { weekday: 'short', timeZone: 'UTC' }), lang = new Intl.DateTimeFormat(L.taal(), { weekday: 'long', timeZone: 'UTC' });
  var tekst = heeft ? L.t('w.busy', { pct: r[om], time: uur(om) }) : L.t('w.busy_none');
  return '<b class="naam">' + L.esc(d.naam) + '</b><span class="info">' + L.esc(tekst) + '</span>'
    + '<div class="staven" role="img" aria-label="' + L.esc(tekst) + '">' + r.map(function (v, i) { return '<i class="' + (v === null ? 'geen' : i === nu ? 'nu' : '') + '" style="--h:' + (v || 0) + '%"></i>'; }).join('') + '</div>' + assen()
    + '<div class="dagen">' + [0, 1, 2, 3, 4, 5, 6].map(function (n) { var t = new Date(Date.UTC(2024, 0, 1 + n)); return '<button data-dag="' + n + '" aria-pressed="' + (n === dag) + '" aria-label="' + L.esc(lang.format(t)) + '">' + L.esc(kort.format(t).replace('.', '')) + '</button>'; }).join('') + '</div>';
}
function na(root, d, teken) { root.querySelectorAll('[data-dag]').forEach(function (b) { b.onclick = function () { dag = Number(b.dataset.dag); teken(); }; }); }
""")
PRIJS = pagina("""
#root{padding:14px}.nu-prijs{flex:none;font-size:15.5px;font-weight:700;font-variant-numeric:tabular-nums}.extra{margin-top:8px}
""" + STAAF, '<div id="root"></div>', KLEIN_JS + r"""
function geld(p, n) { return new Intl.NumberFormat(L.taal(), { style: 'currency', currency: 'EUR', maximumFractionDigits: n || 2 }).format(p); }
function maak(d) {
  if (d.leeg) return L.leeg(L.t('w.empty'), L.t('w.empty_hint'));
  if (!d.bekend) return L.leeg(d.naam, L.t('errors.no_price'));
  var r = d.dag, tekst = L.t('w.price_same'), grafiek = '';
  if (r) {
    var g = r.filter(function (v) { return v !== null; }), laag = Math.min.apply(null, g), hoog = Math.max.apply(null, g), van = r.indexOf(laag);
    if (r[0] === laag && r[23] === laag) { van = 23; while (van > 0 && r[van - 1] === laag) van--; }        // loopt door over middernacht
    var tot = van, n = 0; while (n < 24 && r[tot % 24] === laag) { tot++; n++; }
    tekst = L.t('w.price_low', { from: uur(van), to: uur(tot) });
    grafiek = '<div class="staven" role="img" aria-label="' + L.esc(tekst) + '">' + r.map(function (v, i) { return '<i class="' + (v === null ? 'geen' : i === d.uur ? 'nu' : '') + '" style="--h:' + (v === null ? 0 : Math.round(v / hoog * 100)) + '%"></i>'; }).join('') + '</div>' + assen();
  }
  var los = [d.start > 0 ? L.t('w.fee_start', { price: geld(d.start) }) : '', d.minuut > 0 ? L.t('w.fee_minute', { price: geld(d.minuut, 3) }) : ''].filter(Boolean);
  return '<div class="kop"><b class="naam">' + L.esc(d.naam) + '</b><span class="nu-prijs"><bdi>' + L.esc(L.euro(d.prijs)) + '</bdi></span></div><span class="info">' + L.esc(tekst) + '</span>' + grafiek + (los.length ? '<span class="info extra">' + L.rij(los) + '</span>' : '');
}
""")
for n, h in (("mijn_paal", MIJN), ("palen_kaart", KAART), ("tegel", TEGEL), ("groep", GROEP), ("drukte", DRUKTE), ("prijs", PRIJS), ("lijst", LIJST)):
    (H / f"widgets/{n}/public").mkdir(parents=True, exist_ok=True); (H / f"widgets/{n}/public/index.html").write_text(h, encoding="utf-8")
