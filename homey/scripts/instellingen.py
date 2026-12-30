#!/usr/bin/env python3
"""Maakt settings/index.html (met het App Store-badge en het LR-logo ingebouwd).  python3 scripts/instellingen.py"""
import base64, pathlib, sys
H = pathlib.Path(__file__).resolve().parent.parent
badge = base64.b64encode((H.parent / "website/assets/app-store-badge.svg").read_bytes()).decode()
LOGO = '<svg viewBox="0 0 512 512" width="46" height="46" aria-hidden="true"><rect width="512" height="512" rx="133" fill="#121726"/><path d="M132 146V370H232M292 370V146H340A62 62 0 0 1 340 270H292M338 270L390 370" fill="none" stroke="#fff" stroke-width="46" stroke-linecap="round" stroke-linejoin="round"/><circle cx="404" cy="126" r="34" fill="#4C6BFF"/></svg>'
PAAL = '<svg viewBox="0 0 512 512" width="{0}" height="{0}" aria-hidden="true"><clipPath id="{1}"><rect width="512" height="512" rx="115"/></clipPath><g clip-path="url(#{1})"><rect width="512" height="512" fill="#5B2CC9"/><path d="M156 512V152a48 48 0 0 1 48-48h104a48 48 0 0 1 48 48v360z" fill="#fff"/><rect x="196" y="150" width="120" height="26" rx="13" fill="#5B2CC9"/><circle cx="256" cy="278" r="62" fill="#5B2CC9"/><circle cx="256" cy="278" r="30" fill="#CDF24E"/></g></svg>'
def schakel(id_): return f'<div class="rij"><label for="{id_}" data-i18n="set.{id_}"></label><span class="sw"><input class="sw-in" type="checkbox" role="switch" id="{id_}"><span class="sw-ui"></span></span></div>'
def veld(id_, sleutel, invoer): return f'<div class="veld"><label for="{id_}" data-i18n="set.{sleutel}"></label>{invoer}</div>'
html = r'''<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script type="text/javascript" src="/homey.js" data-origin="settings"></script>
<style>
:root{--accent:#5B2CC9;--op-accent:#fff;--inkt:#1C1533;--zacht:#655E78;--vlak:#fff;--lijn:#E2DDEE;--grond:#F5F3FA;--veld:#F7F5FC;--uit:#D9D4E6;--aan:#5B2CC9;--ok:#2F5B00;--ok-vlak:#EEF9CB;--fout:#B3261E;--fout-vlak:#FCEBEA;color-scheme:light}
html.homey-dark-mode,body.homey-dark-mode{--accent:#CDF24E;--op-accent:#1C1533;--inkt:#F1EEF8;--zacht:#ABA3C0;--vlak:#261E40;--lijn:#3A3158;--grond:var(--homey-background-color,#171126);--veld:#1C1533;--uit:#4A4168;--aan:#8A5CF0;--ok:#CDF24E;--ok-vlak:#2C3318;--fout:#FF9A92;--fout-vlak:#40201F;color-scheme:dark}
@media (prefers-color-scheme:dark){:root:not(.homey-light-mode){--accent:#CDF24E;--op-accent:#1C1533;--inkt:#F1EEF8;--zacht:#ABA3C0;--vlak:#261E40;--lijn:#3A3158;--grond:var(--homey-background-color,#171126);--veld:#1C1533;--uit:#4A4168;--aan:#8A5CF0;--ok:#CDF24E;--ok-vlak:#2C3318;--fout:#FF9A92;--fout-vlak:#40201F;color-scheme:dark}}
*{box-sizing:border-box}
html,body{background:var(--grond);max-width:100%;overflow-x:hidden}
body{margin:0;padding:0 14px 14px;color:var(--inkt);font:15px/1.45 -apple-system,BlinkMacSystemFont,"SF Pro Text","Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased;overflow-wrap:anywhere}
.kop{display:flex;align-items:center;gap:14px;margin:18px 2px 18px}
.kop svg{flex:none;display:block}
.kop b{display:block;font-size:21px;line-height:1.2;letter-spacing:-.02em}
.kop span{display:block;color:var(--zacht);font-size:13.5px}
.kaart{background:var(--vlak);border:1px solid var(--lijn);border-radius:20px;padding:16px;margin:0 0 12px}
/* Homey's eigen stijl wint op iOS soms van de onze; vandaar !important */
body h2{font-size:17px!important;font-weight:700!important;line-height:1.3!important;margin:0 0 10px!important;color:var(--inkt)!important;letter-spacing:-.01em;text-transform:none!important}
body label{display:block;margin:0!important;color:var(--inkt)!important;font-size:15px!important;font-weight:500!important;line-height:1.35!important;text-transform:none!important;letter-spacing:0!important}
body h3{font-size:15px!important;font-weight:700!important;margin:18px 0 0!important;color:var(--inkt)!important;text-transform:none!important;letter-spacing:0!important}
.hint{color:var(--zacht);font-size:13px;margin:8px 0 0}
.rij{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:11px 0;border-bottom:1px solid var(--lijn)}
.rij label{flex:1;min-width:0}
.veld{margin:0 0 12px}.veld:last-child{margin-bottom:0}
body .veld label{font-size:13px!important;font-weight:600!important;color:var(--zacht)!important;margin:0 0 5px!important}
.twee{display:flex;gap:10px;margin-top:8px}.twee .veld{flex:1;min-width:0;margin:0}
body input[type=text],body input[type=time],body select{display:block;width:100%!important;max-width:100%!important;min-width:0!important;min-height:46px;height:auto!important;margin:0!important;padding:10px 12px!important;border:1px solid var(--lijn)!important;border-radius:12px!important;background-color:var(--veld)!important;color:var(--inkt)!important;-webkit-text-fill-color:var(--inkt)!important;font:16px/1.3 inherit!important;font-family:inherit!important;font-size:16px!important;text-align:start!important;-webkit-appearance:none!important;appearance:none!important;box-shadow:none!important}
body input::-webkit-date-and-time-value{text-align:start;margin:0}
body select{padding-inline-end:38px!important;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%238F86A6' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E")!important;background-repeat:no-repeat!important;background-position:right 12px center!important;background-size:16px 16px!important}
[dir=rtl] body select{background-position:left 12px center!important}
body input:focus,body select:focus{outline:2px solid var(--accent)!important;outline-offset:1px}
.sw{position:relative;flex:0 0 51px;width:51px;height:31px}
.sw-ui{position:absolute;inset:0;border-radius:99px;background:var(--uit);transition:background .2s;pointer-events:none}
.sw-ui::after{content:"";position:absolute;top:2px;inset-inline-start:2px;width:27px;height:27px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.25);transition:inset-inline-start .2s}
body .sw-in{position:absolute!important;inset:0!important;width:100%!important;height:100%!important;margin:0!important;padding:0!important;opacity:0!important;z-index:2;cursor:pointer;-webkit-appearance:none!important;appearance:none!important;border:0!important}
.sw-in:checked+.sw-ui{background:var(--aan)}.sw-in:checked+.sw-ui::after{inset-inline-start:22px}
.sw-in:focus-visible+.sw-ui{outline:2px solid var(--accent);outline-offset:2px}
body .bewaar{display:block;width:100%!important;min-height:52px;height:auto!important;margin:4px 0 0!important;padding:12px 18px!important;border:0!important;border-radius:99px!important;background:var(--accent)!important;color:var(--op-accent)!important;-webkit-text-fill-color:var(--op-accent)!important;font:700 16px/1.3 inherit!important;font-family:inherit!important;font-size:16px!important;font-weight:700!important;text-transform:none!important;letter-spacing:0!important;box-shadow:none!important;cursor:pointer;-webkit-appearance:none;appearance:none}
.bewaar:disabled{opacity:.55}
.status{margin:10px 0 0;padding:11px 13px;border-radius:12px;font-size:14px;font-weight:600}
.status.ok{color:var(--ok);background:var(--ok-vlak)}.status.fout{color:var(--fout);background:var(--fout-vlak)}
.sectie{margin:24px 4px 8px;color:var(--zacht);font-size:13px;font-weight:700}
.winkels{display:flex;gap:12px;flex-wrap:wrap;align-items:center;padding-top:12px}
body .winkel{position:relative;display:inline-flex!important;width:auto!important;min-width:0!important;min-height:0!important;height:auto!important;line-height:0;margin:0!important;padding:0!important;border:0!important;border-radius:10px;background:none!important;box-shadow:none!important;cursor:pointer;-webkit-appearance:none;appearance:none}
.winkel img,.winkel svg{display:block;direction:ltr;width:150px;height:50px}
body .winkel.soon{cursor:default}
.soon-pil{position:absolute;top:-10px;left:50%;transform:translateX(-50%);padding:4px 10px;border-radius:99px;background:var(--accent);color:var(--op-accent);font-size:11px;font-weight:700;line-height:1;white-space:nowrap}
body .meer{display:flex!important;align-items:center;gap:12px;width:100%!important;height:auto!important;margin:0!important;padding:14px 16px!important;border:1px solid var(--lijn)!important;border-radius:22px!important;background:var(--vlak)!important;color:var(--inkt)!important;font:inherit!important;text-align:start!important;text-transform:none!important;box-shadow:none!important;cursor:pointer;-webkit-appearance:none;appearance:none}
.meer .logo{flex:none;line-height:0;border-radius:12px;box-shadow:0 0 0 1px var(--lijn)}
.meer .t{flex:1;min-width:0}.meer b{display:block;font-size:15px;line-height:1.3}.meer small{display:block;color:var(--zacht);font-size:13px;line-height:1.35}
.meer .pil{flex:none;padding:7px 14px;border-radius:99px;background:#2747E8;color:#fff;font-size:13px;font-weight:700}
@media (max-width:350px){.meer .pil{display:none}}
.winkel:focus-visible,.meer:focus-visible,.bewaar:focus-visible{outline:2px solid var(--accent)!important;outline-offset:2px}
.voet{margin:28px 0 8px;text-align:center;color:var(--zacht);font-size:12.5px;line-height:1.6}
.voet svg{display:block;margin:0 auto 8px;border-radius:12px}
.bron{margin:0 auto 14px;max-width:44ch}
[hidden]{display:none!important}
</style>
</head>
<body>
<div class="kop">§PAAL1§<div><b>Laadvrij</b><span data-i18n="set.sub"></span><span id="palen"></span></div></div>

<form id="form" novalidate>
  <div class="kaart"><h2 data-i18n="set.refresh_title"></h2>
    §V_INTERVAL§<p class="hint" data-i18n="set.interval_hint"></p></div>
  <div class="kaart"><h2 data-i18n="set.notify_title"></h2>
    §S1§§S2§§S3§
    <h3 data-i18n="set.quiet"></h3>
    <div class="twee">§V_VAN§§V_TOT§</div>
    <p class="hint"><span data-i18n="set.quiet_hint"></span></p></div>
  <div class="kaart"><h2 data-i18n="set.find_title"></h2>
    §V_STRAAL§§V_KW§§V_AANB§</div>
  <div class="kaart"><h2 data-i18n="set.price_title"></h2>
    §V_PRIJS§<p class="hint" data-i18n="set.price_hint"></p></div>
  <button type="submit" class="bewaar" id="bewaar" data-i18n="set.save"></button>
  <p class="status" id="status" role="status" hidden></p>
</form>

<div class="sectie" data-i18n="stores.section"></div>
<div class="winkels">
  <button type="button" class="winkel" id="apple"><img src="data:image/svg+xml;base64,§BADGE§" width="150" height="50" alt=""><span class="soon-pil" id="soon" data-i18n="stores.soon"></span></button>
  <button type="button" class="winkel" id="android" data-i18n-aria="stores.android"><svg viewBox="0 0 246 82" width="150" height="50" aria-hidden="true"><rect x="1" y="1" width="244" height="80" rx="11" fill="#1C1533" stroke="#8F86A6" stroke-width="1.5"/><g transform="translate(10 7) scale(1.3)" fill="#CDF24E"><path d="M18 22.5C18 15 23.4 9.5 30.5 9.5S43 15 43 22.5Z"/><rect x="18" y="24.5" width="25" height="18" rx="2"/><rect x="11.5" y="24.5" width="5" height="17" rx="2.5"/><rect x="44.5" y="24.5" width="5" height="17" rx="2.5"/><rect x="22" y="39" width="5.5" height="9" rx="2.5"/><rect x="33.5" y="39" width="5.5" height="9" rx="2.5"/><path d="M22.5 11L19.5 5M38.5 11L41.5 5" fill="none" stroke="#CDF24E" stroke-width="2" stroke-linecap="round"/><circle cx="25.5" cy="17" r="1.1" fill="#1C1533"/><circle cx="35.5" cy="17" r="1.1" fill="#1C1533"/></g><text x="85" y="31" fill="#fff" font-family="Arial, Helvetica, sans-serif" font-size="14.5" data-i18n="stores.android_top"></text><text x="85" y="62" fill="#fff" font-family="Arial, Helvetica, sans-serif" font-size="32" font-weight="600" letter-spacing="-0.6">Android</text></svg></button>
</div>
<p class="hint" style="margin-inline:4px" data-i18n="stores.note"></p>

<div class="sectie" data-i18n="more_apps.section"></div>
<button type="button" class="meer" id="meer" data-i18n-aria="more_apps.a11y"><span class="logo">§LOGO§</span><span class="t"><b data-i18n="more_apps.title"></b><small data-i18n="more_apps.subtitle"></small></span><span class="pil" data-i18n="more_apps.action"></span></button>

<footer class="voet"><p class="bron" data-i18n="set.sources"></p>§PAAL2§<div id="versie"></div><div id="jaar"></div></footer>

<script>
/* Zodra de app in de App Store staat: hier de link zetten. Dan verdwijnt "Binnenkort" en werkt de knop. */
var APP_STORE = '';
var ANDROID = 'https://laadvrij.lrvdlinden.app/android/';
var $ = function (i) { return document.getElementById(i); };

function onHomeyReady(H) {
  var t = function (k, x) { var s = H.__(k, x); return s == null || s === k ? '' : s; };
  var taal = t('meta.lang') || 'en';
  document.documentElement.lang = taal; document.documentElement.dir = taal === 'ar' ? 'rtl' : 'ltr';
  document.querySelectorAll('[data-i18n]').forEach(function (e) { e.textContent = t(e.dataset.i18n); });
  document.querySelectorAll('[data-i18n-aria]').forEach(function (e) { e.setAttribute('aria-label', t(e.dataset.i18nAria)); });
  function opties(id, l) { $(id).innerHTML = ''; l.forEach(function (o) { var e = document.createElement('option'); e.value = o[0]; e.textContent = o[1]; $(id).appendChild(e); }); }
  opties('interval', [1, 2, 5, 10, 15, 30].map(function (n) { return [n, t('set.minutes', { n: n })]; }));
  opties('radius', [300, 500, 1000, 2000].map(function (n) { return [n, n < 1000 ? n + ' m' : n / 1000 + ' km']; }));
  opties('min_kw', [[0, t('set.any')]].concat([11, 22, 50, 100, 150].map(function (n) { return [n, n + ' kW']; })));

  if (APP_STORE) { $('soon').hidden = true; $('apple').setAttribute('aria-label', t('stores.apple')); $('apple').onclick = function () { H.openURL(APP_STORE); }; }
  else { $('apple').classList.add('soon'); $('apple').setAttribute('aria-label', t('stores.apple_soon')); $('apple').setAttribute('aria-disabled', 'true'); }
  $('android').onclick = function () { H.openURL(ANDROID); };
  $('meer').onclick = function () { H.openURL('https://lrvdlinden.app'); };
  $('jaar').textContent = '© ' + new Date().getFullYear() + ' Laadvrij';

  function meld(tekst, goed) { var s = $('status'); s.textContent = tekst; s.className = 'status ' + (goed ? 'ok' : 'fout'); s.hidden = false; }
  var velden = ['interval', 'notify_free', 'notify_full', 'notify_fault', 'quiet_from', 'quiet_to', 'radius', 'min_kw', 'operator', 'own_price'];
  var getal = { interval: 1, radius: 1, min_kw: 1 };

  H.api('GET', '/info', null, function (e, info) {
    info = info || { defaults: { interval: 2, radius: 500, min_kw: 0 }, operators: [], version: '' };
    $('versie').textContent = info.version ? t('footer.version', { version: info.version }) : '';
    if (info.chargers) $('palen').textContent = t('set.chargers', { count: info.chargers });
    H.get(function (e2, w) {
      w = w || {};
      var aanb = (info.operators || []).slice();
      if (w.operator && aanb.indexOf(w.operator) < 0) aanb.unshift(w.operator);
      opties('operator', [['', t('set.any')]].concat(aanb.map(function (a) { return [a, a]; })));
      velden.forEach(function (k) {
        var v = w[k] == null ? info.defaults[k] : w[k];
        if ($(k).type === 'checkbox') $(k).checked = !!v; else $(k).value = v == null ? '' : v;
      });
      H.ready();
    });
  });

  $('form').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var prijs = $('own_price').value.trim().replace(',', '.');
    if (prijs && !(Number(prijs) >= 0.01 && Number(prijs) < 5)) { meld(t('set.bad_price'), false); $('own_price').focus(); return; }
    $('bewaar').disabled = true;
    var over = velden.length, mis = null;
    velden.forEach(function (k) {
      var v = $(k).type === 'checkbox' ? $(k).checked : k === 'own_price' ? prijs : getal[k] ? Number($(k).value) : $(k).value;
      H.set(k, v, function (e) { if (e) mis = e; if (--over === 0) { $('bewaar').disabled = false; meld(mis ? (mis.message || String(mis)) : t('set.saved'), !mis); } });
    });
  });
}
</script>
</body>
</html>
'''
sel = lambda i: f'<select id="{i}"></select>'
for a, b in {"§PAAL1§": PAAL.format(56, "k1"), "§PAAL2§": PAAL.format(48, "k2"), "§LOGO§": LOGO, "§BADGE§": badge,
             "§V_INTERVAL§": veld("interval", "interval", sel("interval")), "§S1§": schakel("notify_free"), "§S2§": schakel("notify_full"), "§S3§": schakel("notify_fault"),
             "§V_VAN§": veld("quiet_from", "from", '<input type="time" id="quiet_from">'), "§V_TOT§": veld("quiet_to", "to", '<input type="time" id="quiet_to">'),
             "§V_STRAAL§": veld("radius", "radius", sel("radius")), "§V_KW§": veld("min_kw", "power", sel("min_kw")), "§V_AANB§": veld("operator", "operator", sel("operator")),
             "§V_PRIJS§": veld("own_price", "price", '<input type="text" inputmode="decimal" id="own_price" placeholder="0,25" autocomplete="off">')}.items(): html = html.replace(a, b)
html = html.replace('<div class="twee">', '<div class="twee" role="group">')
assert "§" not in html
(H / "settings/index.html").write_text(html, encoding="utf-8")
