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
  // Alles wat pas na toestemming mag laden. Leeg laten als de site niets van derden gebruikt.
  var GATED = [
    // { type: "css", id: "site-fonts", src: "https://fonts.googleapis.com/css2?family=...&display=swap" },
    // { type: "js",  id: "site-analytics", src: "https://..." },
  ];
  // Teksten per taal die de site ondersteunt. Beschrijf eerlijk wat er echt gebeurt na "Accepteren".
  var I18N = {
    nl: {
      title: "Cookies op laadvrij.lrvdlinden.app",
      text: "Geen trackingcookies en geen advertenties. We tellen bezoeken anoniem, zonder cookies en zonder je IP-adres te bewaren. Alleen je keuze hieronder bewaren we, 12 maanden lang.",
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

  function valid(v) { return v && (v.choice === "all" || v.choice === "necessary") && !(Date.now() - Date.parse(v.at) > MAX_MS); }
  function read() {
    try { var v = JSON.parse(localStorage.getItem(KEY)); if (valid(v)) return v; } catch (e) {}
    var m = document.cookie.match(new RegExp("(?:^|; )" + KEY + "=([^;]+)"));
    if (m) { try { var c = JSON.parse(decodeURIComponent(m[1])); if (valid(c)) return c; } catch (e) {} }
    return null;
  }
  function save(choice) {
    var v = { choice: choice, at: new Date().toISOString(), v: 1 };
    try { localStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {}
    try {
      document.cookie = KEY + "=" + encodeURIComponent(JSON.stringify(v)) + "; Max-Age=" + MAX + "; Path=/; SameSite=Lax" +
        (location.protocol === "https:" ? "; Secure" : "");
    } catch (e) {}
    return v;
  }
  function loadGated() {
    GATED.forEach(function (g) {
      if (document.getElementById(g.id)) return;
      var el;
      if (g.type === "css") { el = document.createElement("link"); el.rel = "stylesheet"; el.href = g.src; }
      else { el = document.createElement("script"); el.src = g.src; el.async = true; }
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
      save(choice); if (choice === "all") loadGated();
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
  if (c && c.choice === "all") loadGated();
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
