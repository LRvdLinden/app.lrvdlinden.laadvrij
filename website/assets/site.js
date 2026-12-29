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
(function () {
  "use strict";
  var API = "/beheer/api", rustig = matchMedia("(prefers-reduced-motion: reduce)");
  var $ = function (s, e) { return (e || document).querySelector(s); }, $$ = function (s) { return [].slice.call(document.querySelectorAll(s)); };

  // verschijnen bij scrollen
  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add("aan"); io.unobserve(e.target); } }); }, { rootMargin: "0px 0px -8% 0px" });
    $$(".r").forEach(function (e) { io.observe(e); });
  } else $$(".r").forEach(function (e) { e.classList.add("aan"); });

  // hero: bezet → vrij → bezet
  var toneel = $("#toneel"), klok;
  function wissel() { if (document.hidden) return; toneel.classList.toggle("terug", !toneel.classList.toggle("vrij")); klok = setTimeout(wissel, toneel.classList.contains("vrij") ? 6400 : 3800); }
  function start() { clearTimeout(klok); if (rustig.matches) toneel.classList.add("vrij"); else klok = setTimeout(wissel, 1500); }
  if (toneel) { start(); document.addEventListener("visibilitychange", function () { if (!document.hidden) start(); }); rustig.addEventListener && rustig.addEventListener("change", start); }

  // prijs loopt mee
  var prijs = $("#prijs");
  if (prijs) {
    var p = [0.37, 0.42, 0.39, 0.36], i = 0;
    setInterval(function () { if (!rustig.matches && !document.hidden) { i = (i + 1) % p.length; tel(prijs, p[i]); } }, 2600);
  }
  function tel(el, naar) {
    var van = parseFloat(el.dataset.v || "0.37"), t0 = performance.now(); el.dataset.v = naar;
    (function f(t) { var k = Math.min(1, (t - t0) / 500); el.textContent = "€ " + (van + (naar - van) * k).toFixed(2).replace(".", ","); if (k < 1) requestAnimationFrame(f); })(t0);
  }

  // live proberen: adres via PDOK (overheid), palen via onze eigen server
  var form = $("#zoek"), lijst = $("#palen"), kop = $("#palenkop");
  function regel(p, i) {
    var li = document.createElement("li"); li.style.setProperty("--i", i);
    var bol = document.createElement("div"); bol.className = "bol" + (p.vrij ? "" : " nul"); bol.textContent = p.vrij;
    var d = document.createElement("div"), b = document.createElement("b"), s = document.createElement("span"), m = document.createElement("em");
    b.textContent = p.naam; s.textContent = p.vrij ? p.vrij + " van " + p.totaal + " vrij" : "Bezet"; m.textContent = p.m + " m";
    d.append(b, s); li.append(bol, d, m); return li;
  }
  if (form) form.addEventListener("submit", function (e) {
    e.preventDefault();
    var q = $("#adres").value.trim(), knop = $("button", form); if (!q) return;
    knop.disabled = true; kop.textContent = "Even kijken…";
    fetch("https://api.pdok.nl/bzk/locatieserver/search/v3_1/free?rows=1&fl=weergavenaam,centroide_ll&q=" + encodeURIComponent(q))
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var d = j.response && j.response.docs[0], m = d && /POINT\(([\d.]+) ([\d.]+)\)/.exec(d.centroide_ll);
        if (!m) throw new Error("Die plek vinden we niet. Probeer een straat met plaatsnaam, of een postcode.");
        return fetch(API + "/palen?lat=" + (+m[2]).toFixed(5) + "&lon=" + (+m[1]).toFixed(5)).then(function (r) { return r.json().then(function (x) { if (!r.ok) throw new Error(x.error); return x; }); });
      })
      .then(function (x) {
        kop.textContent = x.aantal ? x.vrij + " van " + x.aantal + (x.aantal === 1 ? " paal is" : " palen zijn") + " nu vrij" : "Geen openbare palen binnen 600 meter";
        lijst.replaceChildren.apply(lijst, x.palen.map(regel));
        $("#bron").textContent = "Net opgehaald bij NDW, binnen 600 meter.";
      })
      .catch(function (err) { kop.textContent = err.message && !/fetch|JSON|token/i.test(err.message) ? err.message : "Dat lukte even niet. Probeer het zo nog eens."; })
      .finally(function () { knop.disabled = false; });
  });

  // APK: alleen aanbieden als hij er echt staat
  if ($("[data-apk]")) fetch("/download/android.json", { cache: "no-cache" }).then(function (r) { return r.ok ? r.json() : null; }).then(function (a) {
    var klaar = a && a.versionCode > 0;
    $$("[data-apk]").forEach(function (e) { e.hidden = !klaar; }); $$("[data-geen-apk]").forEach(function (e) { e.hidden = klaar; });
    if (!klaar) return;
    var f = { versie: a.versionName + " (" + a.versionCode + ")", grootte: a.size ? (a.size / 1048576).toFixed(1).replace(".", ",") + " MB" : "", datum: a.published ? new Date(a.published).toLocaleDateString("nl-NL", { day: "numeric", month: "long", year: "numeric" }) : "", nieuw: a.notes && a.notes.nl, sha: a.sha256 };
    $$("[data-f]").forEach(function (e) { if (f[e.dataset.f]) e.textContent = f[e.dataset.f]; });
  }).catch(function () {});

  // tellen zonder cookies of IP-adres; niets bij Do Not Track
  if (navigator.doNotTrack !== "1" && !/^(localhost|127\.)/.test(location.hostname)) {
    var stuur = function (b) { try { navigator.sendBeacon(API + "/track", new Blob([JSON.stringify(b)], { type: "text/plain" })); } catch (e) {} };
    stuur({ event: "pageview", platform: "web", page: location.pathname, lang: "nl", ref: document.referrer });
    document.addEventListener("click", function (e) { var a = e.target.closest && e.target.closest("a[data-klik]"); if (a) stuur({ event: a.dataset.klik, platform: a.dataset.pf, page: location.pathname, lang: "nl" }); });
  }
})();
