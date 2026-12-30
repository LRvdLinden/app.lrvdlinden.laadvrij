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

  // een link naar een vraag klapt die vraag ook open
  function vraag() { var d = location.hash.length > 1 && document.getElementById(location.hash.slice(1)); if (d && d.tagName === "DETAILS") { d.open = true; d.scrollIntoView(); } }
  addEventListener("hashchange", vraag); vraag();
  document.addEventListener("click", function (e) { var a = e.target.closest && e.target.closest('a[href="#flits-buitenland"]'); if (a && location.hash === a.hash) setTimeout(vraag); });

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

  // op reis: route tekenen, rijden, laden en weer door
  var reis = $("#reisbeeld");
  if (reis) (function () {
    var KM = 335, NS = "http://www.w3.org/2000/svg", weg = $(".gekozen", reis), groep = $("#rstops"), auto = $("#rauto"), cel = $(".cel i", reis), pct = $(".accu strong", reis), zeg = $(".accu span", reis), knoppen = [].slice.call(reis.querySelectorAll(".keuze button"));
    var paden = [].slice.call(reis.querySelectorAll(".spook")).map(function (p) { return p.getAttribute("d"); });
    // per route: [km, accu bij aankomst, accu bij vertrek, minuten]; van stop naar stop daalt de accu
    var routes = [[[128, 12, 80, 24], [264, 18, 47, 12]], [[120, 15, 80, 23], [246, 23, 55, 18]], [[96, 26, 72, 16], [187, 31, 74, 17], [272, 35, 44, 14]]];
    var kant = [[[-16, -28, "end"], [-22, -26, "end"]], [[4, 48, "middle"], [28, 30, "start"]], [[32, 8, "start"], [0, 50, "middle"], [4, 48, "middle"]]];
    var nr = 0, len, stops, tijd, t0 = 0, bezig = false, zicht = false, frame;
    function el(n, a, in_) { var e = document.createElementNS(NS, n); for (var k in a) e.setAttribute(k, a[k]); in_.appendChild(e); return e; }
    function kies(i) {
      nr = i; weg.setAttribute("d", paden[i]); len = weg.getTotalLength(); weg.style.strokeDasharray = len; groep.replaceChildren();
      knoppen.forEach(function (k, j) { k.setAttribute("aria-pressed", String(j === i)); });
      stops = routes[i].map(function (s, j) {
        var p = weg.getPointAtLength(len * s[0] / KM), g = el("g", { "class": "halte", transform: "translate(" + p.x + " " + p.y + ")" }, groep), k = kant[i][j];
        el("circle", { r: 17, "class": "golfje" }, g); el("circle", { r: 17 }, g); el("path", { d: "M2-10-6 2h5l-2 8 9-12H1z" }, g);
        el("text", { x: k[0], y: k[1], "text-anchor": k[2] }, g).textContent = s[3] + " min";
        return { km: s[0], van: s[1], tot: s[2], min: s[3], g: g };
      });
      // tijdlijn: [duur in ms, soort, stop]
      tijd = [[1100, "teken"]]; var km = 0;
      stops.forEach(function (s, j) { tijd.push([(s.km - km) * 17, "rij", j], [1900, "laad", j]); km = s.km; });
      tijd.push([(KM - km) * 17, "rij", stops.length], [3200, "klaar"]);
    }
    function zet(km, accu, tekst, teken, weg_) {
      var l = len * km / KM, p = weg.getPointAtLength(l), q = weg.getPointAtLength(Math.min(len, l + 2)), r = weg.getPointAtLength(Math.max(0, l - 2));
      auto.setAttribute("transform", "translate(" + p.x + " " + p.y + ") rotate(" + Math.atan2(q.y - r.y, q.x - r.x) * 180 / Math.PI + ")");
      auto.style.opacity = km >= KM || weg_ ? 0 : 1; weg.style.strokeDashoffset = len * (1 - teken);
      cel.style.width = accu + "%"; cel.className = accu < 20 ? "laag" : ""; pct.textContent = Math.round(accu) + "%"; zeg.textContent = tekst;
    }
    function toon(t) {
      var zacht = function (x) { return x < .5 ? 2 * x * x : 1 - Math.pow(2 - 2 * x, 2) / 2; }, i = 0;
      while (i < tijd.length - 1 && t > tijd[i][0]) t -= tijd[i++][0];
      var s = tijd[i], k = Math.min(1, t / s[0]), bij = s[1] === "teken" ? -1 : s[1] === "klaar" ? stops.length : s[2];
      stops.forEach(function (x, j) { x.g.setAttribute("class", "halte" + (j < bij ? " geweest" : j === bij && s[1] === "laad" ? " laadt" : "")); });
      var vorig = stops[bij - 1], volg = stops[bij], a0 = vorig ? vorig.tot : 70, k0 = vorig ? vorig.km : 0;
      if (s[1] === "teken") zet(0, 70, "Vertrek", zacht(k));
      else if (s[1] === "rij") { var e = zacht(k); zet(k0 + ((volg ? volg.km : KM) - k0) * e, a0 + ((volg ? volg.van : 15) - a0) * e, volg ? "Naar stop " + (bij + 1) : "Laatste stuk", 1); }
      else if (s[1] === "laad") zet(volg.km, volg.van + (volg.tot - volg.van) * (1 - Math.pow(1 - k, 1.6)), volg.min + " min laden", 1, true);
      else zet(KM, 15, "Aangekomen", 1);
    }
    function duur() { return tijd.reduce(function (a, x) { return a + x[0]; }, 0); }
    function loop(nu) { if (!t0) t0 = nu; if (nu - t0 >= duur()) { t0 = nu; } toon(nu - t0); frame = requestAnimationFrame(loop); }
    function ga() {
      var wil = zicht && !document.hidden && !rustig.matches; if (wil === bezig) { if (rustig.matches) toon(1e9); return; }
      bezig = wil; cancelAnimationFrame(frame); if (wil) { t0 = 0; frame = requestAnimationFrame(loop); } else if (rustig.matches) toon(1e9);
    }
    kies(0); toon(rustig.matches ? 1e9 : 0);
    knoppen.forEach(function (k, i) { k.addEventListener("click", function () { kies(i); t0 = 0; toon(rustig.matches ? 1e9 : 0); }); });
    if ("IntersectionObserver" in window) new IntersectionObserver(function (es) { zicht = es[es.length - 1].isIntersecting; ga(); }, { threshold: .3 }).observe(reis); else { zicht = true; ga(); }
    document.addEventListener("visibilitychange", ga); rustig.addEventListener && rustig.addEventListener("change", ga);
  })();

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

  // eigen telling, los van Google (zie consent.js): zonder cookies of IP-adres; niets bij Do Not Track
  if (navigator.doNotTrack !== "1" && !/^(localhost|127\.)/.test(location.hostname)) {
    var stuur = function (b) { try { navigator.sendBeacon(API + "/track", new Blob([JSON.stringify(b)], { type: "text/plain" })); } catch (e) {} };
    stuur({ event: "pageview", platform: "web", page: location.pathname, lang: "nl", ref: document.referrer });
    document.addEventListener("click", function (e) { var a = e.target.closest && e.target.closest("a[data-klik]"); if (a) stuur({ event: a.dataset.klik, platform: a.dataset.pf, page: location.pathname, lang: "nl" }); });
  }
})();
