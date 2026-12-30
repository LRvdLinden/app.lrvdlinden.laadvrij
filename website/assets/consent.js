/*!
© 2026 PixelForges. Alle rechten voorbehouden.
Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande
schriftelijke toestemming.
Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl

© 2026 PixelForges. All rights reserved.
This code (in whole or in part) is the property of PixelForges and may not be
copied, reused, modified or distributed without prior written permission.
Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
*/
// Cookiemelding (AVG/ePrivacy) — referentie-implementatie naar het model van pasr.nl.
// Pas alleen het CONFIG-blok aan per site. Noodzakelijke opslag (alleen deze keuze) staat altijd aan;
// alles van derden (Google Fonts, analytics, embeds) laadt pas na "Accepteren". De keuze blijft 12 maanden.
(function () {
  "use strict";
  // ===== CONFIG (per site invullen) =====
  var SITE = "laadvrij.lrvdlinden.app";                 // domein zoals in de titel
  var KEY = "laadvrij_consent";             // naam van localStorage-sleutel + cookie
  var PRIVACY = { nl: "/privacy/#cookies", en: "/privacy/#cookies" }; // per taal
  // Verhoog VERSIE als de vraag verandert: eerdere keuzes vervallen dan en de melding komt opnieuw.
  // 2 (30-12-2026): Google Tag Manager / Google Analytics erbij. Komen er advertentietags in de container, dan moeten
  // eerst de teksten hieronder en op /privacy/ mee, en daarna pas de ad_-signalen in loadGtm().
  var VERSIE = 2;
  // Alles wat pas na toestemming mag laden. Leeg laten als de site niets van derden gebruikt.
  var GATED = [
    { type: "gtm", id: "site-gtm", src: "https://www.googletagmanager.com/gtm.js?id=GTM-KB2BTLHT" }
  ];
  // Teksten per taal die de site ondersteunt. Beschrijf eerlijk wat er echt gebeurt na "Accepteren".
  var I18N = {
    nl: {
      title: "Cookies op laadvrij.lrvdlinden.app",
      text: "Mogen we met Google Analytics meten hoe deze website wordt gebruikt? Pas als je op Accepteren klikt, laden we Google Tag Manager en Google Analytics. Google plaatst dan cookies en kan gegevens in de VS verwerken. Dit gaat alleen om de website: in de apps zit geen tracking. Je keuze bewaren we 12 maanden. Wijzigen kan altijd onderaan de pagina.",
      more: "Meer in de privacyverklaring", accept: "Accepteren", necessary: "Alleen noodzakelijk", settings: "Cookie-instellingen"
    }
  };
  // ===== EINDE CONFIG =====

  var MAX = 365 * 24 * 3600, MAX_MS = MAX * 1000;
  var lang, T, PRIV;
  function setLang() {
    lang = (document.documentElement.lang || "nl").slice(0, 2).toLowerCase();
    if (!I18N[lang]) lang = "nl";
    T = I18N[lang]; PRIV = PRIVACY[lang] || PRIVACY.nl;
  }
  setLang();

  // Do Not Track of Global Privacy Control: dan laden we niets van derden, ook niet na "Accepteren"
  var DNT = navigator.doNotTrack === "1" || window.doNotTrack === "1" || navigator.globalPrivacyControl === true;

  function valid(v) { return v && v.v === VERSIE && (v.choice === "all" || v.choice === "necessary") && !(Date.now() - Date.parse(v.at) > MAX_MS); }
  function read() {
    try { var v = JSON.parse(localStorage.getItem(KEY)); if (valid(v)) return v; } catch (e) {}
    var m = document.cookie.match(new RegExp("(?:^|; )" + KEY + "=([^;]+)"));
    if (m) { try { var c = JSON.parse(decodeURIComponent(m[1])); if (valid(c)) return c; } catch (e) {} }
    return null;
  }
  function save(choice) {
    var v = { choice: choice, at: new Date().toISOString(), v: VERSIE };
    try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {}
    try {
      document.cookie = KEY + "=" + encodeURIComponent(JSON.stringify(v)) + "; Max-Age=" + MAX + "; Path=/; SameSite=Lax" +
        (location.protocol === "https:" ? "; Secure" : "");
    } catch (e) {}
    return v;
  }
  // Een keuze die niet meer geldt (oudere versie of verlopen) niet laten staan
  function forget() {
    try { localStorage.removeItem(KEY); } catch (e) {}
    if (document.cookie.indexOf(KEY + "=") >= 0) document.cookie = KEY + "=; Max-Age=0; Path=/; SameSite=Lax";
  }
  // Cookies van Google Analytics wissen; Google zet ze meestal op het hoofddomein, dus elk niveau proberen
  function clearGoogle() {
    document.cookie.split("; ").forEach(function (k) {
      var naam = k.split("=")[0];
      if (!/^_(ga|gid|gat|gac|gcl)(_|$)/.test(naam)) return;
      var weg = naam + "=; Max-Age=0; Path=/", deel = location.hostname.split(".");
      document.cookie = weg;
      for (; deel.length > 1; deel.shift()) document.cookie = weg + "; Domain=" + deel.join(".");
    });
  }
  // Google Tag Manager met Consent Mode v2: alles staat uit, alleen het meten van bezoek gaat aan
  function loadGtm() {
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag("consent", "default", { ad_storage: "denied", ad_user_data: "denied", ad_personalization: "denied", analytics_storage: "denied" });
    window.gtag("consent", "update", { analytics_storage: "granted" });
    window.gtag("js", new Date());
    window.dataLayer.push({ "gtm.start": Date.now(), event: "gtm.js" });
  }
  function loadGated() {
    if (DNT) return;
    GATED.forEach(function (g) {
      if (document.getElementById(g.id)) return;
      var el;
      if (g.type === "css") { el = document.createElement("link"); el.rel = "stylesheet"; el.href = g.src; }
      else { if (g.type === "gtm") loadGtm(); el = document.createElement("script"); el.src = g.src; el.async = true; }
      el.id = g.id; document.head.appendChild(el);
    });
  }
  var COOKIE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.3A9 9 0 1 1 11.7 3a3 3 0 0 0 3.8 3.8 3 3 0 0 0 3.7 3.7 3 3 0 0 0 1.8 1.8z"/><circle cx="8.5" cy="10.5" r="1" fill="currentColor"/><circle cx="12" cy="15.5" r="1" fill="currentColor"/><circle cx="16" cy="14" r="1" fill="currentColor"/><circle cx="8" cy="15" r=".6" fill="currentColor"/></svg>';

  function banner() {
    if (document.getElementById("site-consent")) return;
    var prev = document.activeElement;
    var d = document.createElement("div");
    d.id = "site-consent"; d.setAttribute("role", "dialog"); d.setAttribute("aria-modal", "false");
    d.setAttribute("aria-labelledby", "site-consent-t"); d.setAttribute("aria-describedby", "site-consent-p"); d.tabIndex = -1;
    d.innerHTML = '<div class="t" id="site-consent-t">' + T.title + "</div>" +
      '<p id="site-consent-p">' + T.text + ' <a href="' + PRIV + '">' + T.more + "</a></p>" +
      '<div class="b"><button type="button" class="y">' + T.accept + '</button><button type="button" class="n">' + T.necessary + "</button></div>";
    function close(choice) {
      save(choice);
      if (choice === "all") loadGated();
      else {
        clearGoogle();
        // Al geladen op deze pagina? Dan stopt het pas echt na herladen.
        if (document.getElementById("site-gtm")) { window.gtag("consent", "update", { analytics_storage: "denied" }); location.reload(); return; }
      }
      var hadFocus = d.contains(document.activeElement);
      d.remove(); showBubble(true);
      if (hadFocus) {
        var back = prev && prev !== document.body && document.contains(prev) ? prev : document.getElementById("site-cookie-btn");
        if (back && back.focus) try { back.focus({ preventScroll: true }); } catch (e) { back.focus(); }
      }
    }
    d.querySelector(".y").onclick = function () { close("all"); };
    d.querySelector(".n").onclick = function () { close("necessary"); };
    (document.body || document.documentElement).appendChild(d);
    try { d.focus({ preventScroll: true }); } catch (e) { d.focus(); }
  }
  // rond koekje linksonder (als er een keuze is): tik = melding opnieuw
  function bubble() {
    if (document.getElementById("site-cookie-btn")) return;
    var b = document.createElement("button"); b.id = "site-cookie-btn"; b.type = "button";
    b.title = T.settings; b.setAttribute("aria-label", T.settings); b.innerHTML = COOKIE;
    b.onclick = function () { open(); };
    (document.body || document.documentElement).appendChild(b);
  }
  function showBubble(on) { var b = document.getElementById("site-cookie-btn"); if (on) bubble(); else if (b) b.remove(); }
  function open() { var x = document.getElementById("site-consent"); if (x) x.remove(); showBubble(false); banner(); }

  function relang() {
    setLang();
    var x = document.getElementById("site-consent"); if (x) { x.remove(); banner(); }
    var b = document.getElementById("site-cookie-btn"); if (b) { b.title = T.settings; b.setAttribute("aria-label", T.settings); }
  }
  window.SiteConsent = { open: open, get: read, relang: relang };
  var c = read();
  if (!c) forget();
  if (c && c.choice === "all") loadGated();
  if (DNT || (c && c.choice === "necessary")) clearGoogle();
  function start() {
    if (c) bubble(); else banner();
    // voettekst-link "Cookie-instellingen" met data-consent-open (zonder JavaScript: privacypagina #cookies)
    Array.prototype.forEach.call(document.querySelectorAll("[data-consent-open]"), function (a) {
      a.addEventListener("click", function (e) { e.preventDefault(); open(); });
    });
  }
  var started = false;
  function go() { if (!started) { started = true; start(); } }
  if (document.readyState !== "loading") go(); else document.addEventListener("DOMContentLoaded", go);
})();
