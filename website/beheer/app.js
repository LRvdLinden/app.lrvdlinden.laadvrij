/*
 * © 2026 PixelForges. Alle rechten voorbehouden.
 * Deze code (geheel of gedeeltelijk) is eigendom van PixelForges en mag niet
 * worden gekopieerd, hergebruikt, aangepast of verspreid zonder voorafgaande
 * schriftelijke toestemming.
 * Toestemming aanvragen: https://pixelforges.nl (contactformulier) of hallo@pixelforges.nl
 *
 * © 2026 PixelForges. All rights reserved.
 * This code (in whole or in part) is the property of PixelForges and may not be
 * copied, reused, modified or distributed without prior written permission.
 * Request permission: https://pixelforges.nl (contact form) or hallo@pixelforges.nl
 */
// Laadvrij-beheer (laadvrij.lrvdlinden.app/beheer): dashboard op de eigen API in /api (zelfde server).
// De API staat naast deze pagina: /beheer/api (location.pathname eindigt op /beheer/).
import { kaart } from "./kaart.js?v=20261230b";
const API = (/^(localhost|127\.)/.test(location.hostname) && new URLSearchParams(location.search).get("api")) || location.pathname.replace(/[^/]*$/, "") + "api";
const EN = !/^nl\b/i.test(navigator.language || "nl");

// Teksten: Nederlands is de sleutel, Engels als het apparaat niet Nederlands is.
const T_EN = {
  "Beheer van Laadvrij": "Laadvrij admin", "Gebruikersnaam": "Username", "Wachtwoord": "Password", "Inloggen": "Sign in",
  "Laadvrij-beheer": "Laadvrij admin", "Update-meldingen": "Update notifications", "Uitloggen": "Sign out", "Vernieuwen": "Refresh",
  "Downloads (App Store)": "Downloads (App Store)", "Android-kliks": "Android clicks", "Android actief": "Android active",
  "Apparaten met update-melding": "Devices with update alerts", "Downloads per platform": "Downloads per platform",
  "Laadpalen": "Charge points", "Apparaten die volgen": "Devices following", "Gevolgde palen": "Followed charge points", "Wachten nu": "Waiting now", "Favorieten": "Favourites",
  "Meldingen per dag": "Notifications per day", "Plek vrij": "Spot free", "Paal vol": "Full", "Mislukt": "Failed", "Controle elke minuut": "Check every minute", "Laatste controle": "Last check", "Tarieven": "Tariffs", "Verwachte drukte": "Expected occupancy", "Meet sinds": "Measuring since", "Laatste meting": "Last measurement", "Palen met metingen": "Charge points measured", "Fouten": "Errors",
  "Downloads per dag": "Downloads per day", "Eerste downloads uit App Store Connect; Android = downloadkliks op laadvrij.lrvdlinden.app":
  "First-time downloads from App Store Connect; Android = download clicks on laadvrij.lrvdlinden.app", "Live in de App Store": "Live in the App Store",
  "Huidige Android-versie": "Current Android version", "Per versie": "Per version", "Versie": "Version", "Downloads": "Downloads",
  "Updates": "Updates", "Opnieuw gedownload": "Redownloads", "Landen": "Countries", "Land": "Country", "Actieve installaties per dag": "Active installs per day",
  "Installaties per versie": "Installs per version", "Actief 7 d": "Active 7 d", "Actief 30 d": "Active 30 d", "Totaal": "Total",
  "Android-versie instellen": "Set Android version", "Opslaan": "Save", "Volg android.json": "Follow android.json", "Bron": "Source",
  "Notities (NL)": "Notes (NL)", "Notities (EN)": "Notes (EN)", "Downloadkliks per dag": "Download clicks per day", "Pagina": "Page", "Taal": "Language",
  "Kliks": "Clicks", "Platform": "Platform", "Automatisch versturen": "Send automatically", "Nu controleren": "Check now",
  "Versturen naar": "Send to", "Testmelding": "Test notification", "Apparaten": "Devices", "Laatst gezien": "Last seen", "Meldingen": "Notifications",
  "Ontvangers": "Recipients", "Gelukt": "Delivered", "Mislukt": "Failed", "Direct vandaag": "Direct today", "Soort": "Kind", "Server": "Server", "Database": "Database",
  "Nooit": "Never", "nog niet": "not yet", "Nu ophalen": "Fetch now", "Opgeslagen": "Saved", "Verstuurd": "Sent", "Klaar": "Done",
  "Geen gegevens in deze periode.": "No data in this period.", "Laatste dag uit App Store Connect": "Last day from App Store Connect",
  "Gemeld": "Notified", "Tijd": "Time", "Wacht op versturen": "Waiting to be sent", "Omgeving": "Environment", "Antwoord van Apple": "Apple's response",
  "TestFlight-feedback": "TestFlight feedback", "Reviews": "Reviews", "TestFlight": "TestFlight", "Weekoverzicht": "Weekly summary",
  "Open feedback": "Open feedback", "Reviews zonder antwoord": "Unanswered reviews", "Op de nieuwste versie": "On the latest version",
  "Overstap naar de nieuwste versie": "Moving to the latest version", "Actieve Apple-apparaten per versie": "Active Apple devices per version",
  "Aflevering van update-meldingen": "Delivery of update notifications", "Homey-wekker": "Homey wake-up", "Opgeruimd": "Cleaned up", "Uitgeschakeld": "Disabled", "Reden": "Reason",
  "Afgehandeld": "Handled", "Openen": "Open", "Crashlog": "Crash log", "Antwoorden": "Reply", "Antwoord": "Response", "Verwijderen": "Delete",
  "Sterren per land": "Ratings per country", "Gemiddeld": "Average", "Aantal": "Count", "Testers": "Testers", "Groepen": "Groups", "Verloopt": "Expires",
  "Openbare link": "Public link", "Paginaweergaven": "Page views", "Weergaven per dag": "Views per day", "Verwijzers": "Referrers", "Direct": "Direct",
  "Conversie": "Conversion", "Minimumversie": "Minimum version", "Dringende tekst (NL)": "Urgent text (NL)", "Dringende tekst (EN)": "Urgent text (EN)",
  "Notities voor deze versie": "Notes for this version", "Exporteren (CSV)": "Export (CSV)", "Deze week": "This week", "Vorige week": "Previous week",
  "Nu versturen": "Send now", "Leeg = live versie uit App Store Connect. Alleen apparaten met een oudere versie of build krijgen de melding.": "Empty = live version from App Store Connect. Only devices on an older version or build get the notification.", "Eerdere weken": "Earlier weeks", "Meldingen aan beheerder": "Notifications to the admin", "Alles": "All",
  "Bronnen": "Sources", "Navigatie": "Navigation", "Paal opzoeken": "Look up charge point", "Schakelaars": "Switches", "Daglimieten": "Daily limits",
  "Goed": "OK", "Traag": "Slow", "Storing": "Failing", "Niet gebruikt": "Not used", "Reactietijd": "Response time", "Laatst gebruikt": "Last used", "Vandaag goed": "OK today", "Vandaag fout": "Errors today",
  "Laatste fout": "Last error", "Routes": "Routes", "Auto": "Car", "Fiets": "Bike", "Lopen": "Walking", "Mislukte vragen": "Failed requests", "Stemmen": "Votes", "Meerijden": "Free driving", "Langs de route": "Along the route", "Parkeren": "Parking",
  "Routes per dag": "Routes per day", "Mislukte vragen per dag": "Failed requests per day", "Meldingen en stemmen per dag": "Reports and votes per day", "Wat ging er mis": "What went wrong", "Vandaag": "Today", "7 dagen": "7 days",
  "Kaart": "Map", "Dag": "Day", "Melding": "Report", "Melder": "Reporter", "Ja": "Yes", "Nee": "No", "Wanneer": "When", "Melders": "Reporters", "Gewist": "Deleted", "Geblokkeerd": "Blocked", "Sinds": "Since", "Tot": "Until", "Wissen": "Delete", "Blokkeren": "Block", "Deblokkeren": "Unblock",
  "Zichtbaar": "Shown", "Verlopen": "Expired", "Alles wissen": "Delete all", "Zoeken": "Search", "Paal": "Charge point", "Aanbieder": "Operator", "Aansluiting": "Connector", "Vrij": "Free", "Prijs per kWh": "Price per kWh", "Start": "Start fee", "Per minuut": "Per minute",
  "Volgers": "Followers", "Storingen": "Faults", "Verwachte drukte vandaag": "Expected occupancy today", "Geen verbinding": "No connection", "Duurde te lang": "Took too long", "Onleesbaar antwoord": "Unreadable response", "Staat stil": "Stopped",
};
const t = (s) => (EN && T_EN[s]) || s;
document.querySelectorAll("[data-t]").forEach((el) => (el.textContent = t(el.textContent.trim())));
document.querySelectorAll("[data-ph]").forEach((el) => (el.placeholder = t(el.dataset.ph)));
if (EN) document.documentElement.lang = "en";

const PF = {
  ios: ["iPhone", "#5B2CC9"], ipados: ["iPad", "#F59E0B"], macos: ["Mac", "#3B82F6"], watchos: ["Apple Watch", "#16A34A"],
  android: ["Android", "#14B8A6"], other: [EN ? "Other" : "Overig", "#9CA3AF"],
};
const VERSION_COLORS = ["#2747E8", "#3B82F6", "#F59E0B", "#14B8A6", "#8B5CF6", "#9CA3AF"];

const $ = (id) => document.getElementById(id);
const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const nf = new Intl.NumberFormat(EN ? "en-GB" : "nl-NL");
const num = (n) => nf.format(n || 0);
const store = {
  get: (k) => { try { return localStorage.getItem(k); } catch { return null; } },
  set: (k, v) => { try { v == null ? localStorage.removeItem(k) : localStorage.setItem(k, v); } catch {} },
};
let token = store.get("btbeheer.token");
let cache = {};

function toast(text) {
  const el = $("toast"); el.textContent = text; el.hidden = false;
  clearTimeout(toast.timer); toast.timer = setTimeout(() => (el.hidden = true), 2600);
}
async function api(method, path, body) {
  const res = await fetch(API + path, {
    method,
    headers: { ...(token ? { authorization: `Bearer ${token}` } : {}), ...(body !== undefined ? { "content-type": "application/json" } : {}) },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });
  let data = null;
  try { data = await res.json(); } catch {}
  if (res.status === 401 && path !== "/beheer/login") { logout(); throw new Error(data?.error || "Niet ingelogd"); }
  if (!res.ok) throw new Error(data?.error || `HTTP ${res.status}`);
  return data;
}
const when = (sec) => {
  if (!sec) return t("Nooit");
  const s = Math.round(Date.now() / 1000 - sec);
  if (s < 60) return EN ? "just now" : "zojuist";
  if (s < 3600) return `${Math.floor(s / 60)} min ${EN ? "ago" : "geleden"}`;
  if (s < 86400) return `${Math.floor(s / 3600)} ${EN ? "h ago" : "uur geleden"}`;
  const d = Math.floor(s / 86400);
  return EN ? `${d} day${d === 1 ? "" : "s"} ago` : `${d} ${d === 1 ? "dag" : "dagen"} geleden`;
};
const dayLabel = (d) => new Date(d + "T12:00:00").toLocaleDateString(EN ? "en-GB" : "nl-NL", { day: "numeric", month: "short" });

// ------------------------------------------------------------------ grafieken (SVG, geen externe bibliotheken)

/** Gestapelde staven per dag. series: [{key,label,color}] */
function barChart(rows, series, { height = 200 } = {}) {
  const W = 760, H = height, pad = { l: 34, r: 6, t: 8, b: 22 };
  const tot = rows.map((r) => series.reduce((s, x) => s + (r[x.key] || 0), 0));
  const max = Math.max(1, ...tot);
  const step = niceStep(max);
  const top = Math.ceil(max / step) * step;
  const bw = (W - pad.l - pad.r) / rows.length;
  const y = (v) => pad.t + (H - pad.t - pad.b) * (1 - v / top);
  let g = "";
  for (let v = 0; v <= top; v += step) g += `<line class="grid-line" x1="${pad.l}" x2="${W - pad.r}" y1="${y(v)}" y2="${y(v)}"/><text class="axis" x="${pad.l - 6}" y="${y(v) + 3}" text-anchor="end">${num(v)}</text>`;
  const every = Math.ceil(rows.length / 8);
  rows.forEach((r, i) => {
    let acc = 0;
    const x = pad.l + i * bw + Math.max(0.5, bw * 0.12);
    const w = Math.max(1, bw * 0.76);
    const tip = `${dayLabel(r.day)}: ` + series.map((s) => `${s.label} ${num(r[s.key] || 0)}`).join(", ");
    series.forEach((s) => {
      const v = r[s.key] || 0;
      if (!v) return;
      g += `<rect x="${x}" y="${y(acc + v)}" width="${w}" height="${Math.max(0, y(acc) - y(acc + v))}" fill="${s.color}" rx="1.5"><title>${esc(tip)}</title></rect>`;
      acc += v;
    });
    if (i % every === 0) g += `<text class="axis" x="${x + w / 2}" y="${H - 6}" text-anchor="middle">${esc(dayLabel(r.day))}</text>`;
  });
  const legend = series.map((s) => `<span><i style="background:${s.color}"></i>${esc(s.label)}</span>`).join("");
  const empty = tot.every((v) => !v) ? `<p class="muted">${t("Geen gegevens in deze periode.")}</p>` : "";
  return `<div class="chart">${empty}<svg viewBox="0 0 ${W} ${H}" role="img">${g}</svg><div class="legend">${legend}</div></div>`;
}
function niceStep(max) {
  const raw = max / 4, p = Math.pow(10, Math.floor(Math.log10(raw)));
  return Math.max(1, [1, 2, 5, 10].map((m) => m * p).find((s) => s >= raw));
}
const tile = (label, value, note = "", color) =>
  `<div class="card tile"><div class="label">${color ? `<span class="dot" style="background:${color}"></span>` : ""}${esc(t(label))}</div><div class="value">${num(value)}</div><div class="note">${note}</div></div>`;
const table = (head, rows) => `<table><thead><tr>${head.map((h) => `<th class="${h[1] || ""}">${esc(t(h[0]))}</th>`).join("")}</tr></thead><tbody>${rows.join("") || `<tr><td colspan="${head.length}" class="muted">${t("Geen gegevens in deze periode.")}</td></tr>`}</tbody></table>`;
const barCell = (v, max) => `<div class="bar-cell"><span style="width:${Math.round((v / Math.max(1, max)) * 120)}px"></span>${num(v)}</div>`;


const ratingNote = (r) => (r && r.length ? r.filter((x) => x.count).map((x) => `${x.country} ★${x.average.toFixed(1)}`).join(" · ") : "") || "–";
function adoptionBars(a) {
  const rows = [["ios", "iPhone / iPad"], ["macos", "Mac"], ["android", "Android"]].map(([k, label]) => {
    const x = a[k] || {};
    const pct = x.share ?? 0;
    return `<div class="adopt"><div class="adopt-head"><b>${label}</b><span class="muted">${x.latest ? esc(x.latest) + (x.build ? ` (${x.build})` : "") : t("nog niet")}</span>
      <span>${x.share == null ? "–" : pct + "%"} <span class="muted">${num(x.onLatest)} / ${num(x.active)}</span></span></div>
      <div class="adopt-bar"><span style="width:${pct}%;background:${PF[k === "macos" ? "macos" : k === "android" ? "android" : "ios"][1]}"></span></div></div>`;
  });
  return rows.join("");
}
const fmtDate = (sec) => (sec ? new Date(sec * 1000).toLocaleString(EN ? "en-GB" : "nl-NL", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }) : "–");

// ------------------------------------------------------------------ login en routing

function showLogin() { $("login").hidden = false; $("app").hidden = true; $("user").focus(); }
function showApp() { $("login").hidden = true; $("app").hidden = false; $("whoami").textContent = store.get("btbeheer.user") || ""; route(); }
function logout() { token = null; store.set("btbeheer.token", null); showLogin(); }
$("loginForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  $("loginBtn").disabled = true; $("loginError").hidden = true;
  try {
    const r = await api("POST", "/beheer/login", { user: $("user").value.trim(), password: $("password").value });
    token = r.token; store.set("btbeheer.token", r.token); store.set("btbeheer.user", r.user);
    $("password").value = ""; showApp();
  } catch (err) { $("loginError").textContent = err.message; $("loginError").hidden = false; }
  finally { $("loginBtn").disabled = false; }
});
$("logout").addEventListener("click", logout);
$("refresh").addEventListener("click", () => { cache = {}; route(); });
$("range").value = store.get("btbeheer.days") || "30";
for (const o of $("range").options) o.textContent = `${o.value} ${EN ? "days" : "dagen"}`;
$("range").addEventListener("change", () => { store.set("btbeheer.days", $("range").value); cache = {}; route(); });
window.addEventListener("hashchange", route);

const VIEWS = { dashboard: viewDashboard, apple: viewApple, android: viewAndroid, palen: viewPalen, bronnen: viewBronnen, navigatie: viewNavigatie, paal: viewPaal, website: viewWebsite, updates: viewUpdates, status: viewStatus,
  feedback: viewFeedback, reviews: viewReviews, testflight: viewTestflight, report: viewReport };
async function route() {
  const name = (location.hash.slice(1) || "dashboard").split("?")[0];
  const view = VIEWS[name] ? name : "dashboard";
  document.querySelectorAll("#nav a").forEach((a) => a.classList.toggle("on", a.dataset.view === view));
  if (matchMedia("(max-width: 820px)").matches) { const a = document.querySelector("#nav a.on"), s = document.querySelector(".side"); s.scrollLeft = a.offsetLeft - (s.clientWidth - a.offsetWidth) / 2; }
  $("title").textContent = document.querySelector(`#nav a[data-view="${view}"]`).textContent;
  $("error").hidden = true;
  try { await VIEWS[view](); $("updated").textContent = new Date().toLocaleTimeString(EN ? "en-GB" : "nl-NL", { hour: "2-digit", minute: "2-digit" }); }
  catch (err) { $("error").textContent = err.message; $("error").hidden = false; }
}
async function overview() {
  const days = $("range").value;
  if (!cache.overview || cache.days !== days) { cache.overview = await api("GET", `/beheer/overview?days=${days}`); cache.days = days; }
  return cache.overview;
}

// ------------------------------------------------------------------ dashboard

async function viewDashboard() {
  const [o, bron] = await Promise.all([overview(), api("GET", "/beheer/bronnen").catch(() => null)]);
  const tt = o.totals;
  const live = (pf) => o.live[pf]?.live?.version ? `${o.live[pf].live.version} (${o.live[pf].live.build ?? "?"})` : t("nog niet");
  const a = o.android;
  $("view").innerHTML = `
    ${bronAlarm(bron)}
    <div class="grid">
      ${tile("Downloads (App Store)", tt.appleDownloads, `${num(tt.appleUpdates)} ${t("Updates").toLowerCase()} · ${num(tt.appleRedownloads)} ${t("Opnieuw gedownload").toLowerCase()}`)}
      ${tile("Android-kliks", tt.androidClicks, `laadvrij.lrvdlinden.app`, PF.android[1])}
      ${tile("Android actief", tt.androidActive30, `${num(tt.androidActive7)} · 7 d · ${num(tt.androidInstalls)} ${t("Totaal").toLowerCase()}`, PF.android[1])}
      ${tile("Apparaten met update-melding", tt.appleDevices, "iPhone · iPad · Mac")}
      ${tile("Open feedback", o.counts.openFeedback, `<a href="#feedback">TestFlight</a>`)}
      ${tile("Reviews zonder antwoord", o.counts.unansweredReviews, ratingNote(o.counts.ratings))}
      ${tile("Paginaweergaven", o.website.views, "laadvrij.lrvdlinden.app")}
    </div>
    <div class="card"><h2>${t("Overstap naar de nieuwste versie")}<small>${EN ? "active in the last 30 days" : "actief in de laatste 30 dagen"}</small></h2>${adoptionBars(o.adoption)}</div>
    <div class="card"><h2>${t("Downloads per platform")}<small>${o.days} ${EN ? "days" : "dagen"}</small></h2>
      <div class="grid" style="margin:0">${o.platforms.map((p) => tile(PF[p.platform][0], p.downloads, p.source === "website" ? (EN ? "download clicks" : "downloadkliks") : "App Store Connect", PF[p.platform][1])).join("")}</div>
    </div>
    <div class="card"><h2>${t("Downloads per dag")}<small>${t("Eerste downloads uit App Store Connect; Android = downloadkliks op laadvrij.lrvdlinden.app")}</small></h2>
      ${barChart(o.perDay, [["ios"], ["ipados"], ["macos"], ["watchos"], ["other"]].map(([k]) => ({ key: k, label: PF[k][0], color: PF[k][1] }))
        .concat([{ key: "androidClicks", label: "Android", color: PF.android[1] }]))}
    </div>
    <div class="cols">
      <div class="card"><h2>${t("Live in de App Store")}</h2><dl class="kv">
        <dt>iPhone / iPad</dt><dd>${esc(live("ios"))}</dd><dt>Mac</dt><dd>${esc(live("macos"))}</dd></dl></div>
      <div class="card"><h2>${t("Huidige Android-versie")}</h2><dl class="kv">
        <dt>${t("Versie")}</dt><dd>${a.versionCode ? `${esc(a.versionName)} (${a.versionCode})` : t("nog niet")}</dd>
        <dt>${t("Bron")}</dt><dd>${esc(a.source)}</dd></dl></div>
    </div>`;
}

// ------------------------------------------------------------------ App Store

async function viewApple() {
  const o = await overview();
  const maxV = Math.max(1, ...o.appleVersions.map((v) => v.downloads + v.updates));
  const maxC = Math.max(1, ...o.countries.map((c) => c.downloads));
  $("view").innerHTML = `
    <div class="grid">
      ${tile("Downloads", o.totals.appleDownloads, "App Store Connect")}
      ${tile("Updates", o.totals.appleUpdates)}
      ${tile("Opnieuw gedownload", o.totals.appleRedownloads)}
    </div>
    <div class="card"><h2>${t("Downloads per dag")}<small>${t("Laatste dag uit App Store Connect")}: ${esc(o.status.salesLastDay || t("nog niet"))}</small></h2>
      ${barChart(o.perDay, ["ios", "ipados", "macos", "watchos", "other"].map((k) => ({ key: k, label: PF[k][0], color: PF[k][1] })))}
    </div>
    <div class="card"><h2>${t("Updates")}</h2>${barChart(o.perDay, [{ key: "updates", label: t("Updates"), color: "#8B5CF6" }], { height: 140 })}</div>
    <div class="cols">
      <div class="card"><h2>${t("Per versie")}</h2>${table([["Versie"], ["Downloads", "num"], ["Updates", "num"]],
        o.appleVersions.map((v) => `<tr><td>${esc(v.version)}</td><td class="num">${barCell(v.downloads, maxV)}</td><td class="num">${num(v.updates)}</td></tr>`))}</div>
      <div class="card"><h2>${t("Landen")}</h2>${table([["Land"], ["Downloads", "num"]],
        o.countries.map((c) => `<tr><td>${esc(c.country)}</td><td class="num">${barCell(c.downloads, maxC)}</td></tr>`))}</div>
    </div>
    <div class="card"><h2>${t("Actieve Apple-apparaten per versie")}<small>${EN ? "devices that registered for update notifications" : "apparaten die zich voor update-meldingen aanmeldden"}</small></h2>
      ${table([["Platform"], ["Versie"], ["Actief 7 d", "num"], ["Actief 30 d", "num"]],
        ["ios", "macos"].flatMap((pf) => (o.adoption[pf]?.versions || []).map((v) => `<tr><td>${pf === "ios" ? "iPhone / iPad" : "Mac"}</td>
          <td>${esc(v.version || "?")} <span class="muted">(${v.build ?? "?"})</span>${o.adoption[pf].build && v.build >= o.adoption[pf].build ? ' <span class="pill on">✓</span>' : ""}</td>
          <td class="num">${num(v.active7)}</td><td class="num">${num(v.active30)}</td></tr>`)))}</div>`;
}

// ------------------------------------------------------------------ Android

async function viewAndroid() {
  const [o, adm] = await Promise.all([overview(), api("GET", "/beheer/android")]);
  const versions = [...new Set(o.androidVersionDays.map((r) => r.versionName))].slice(-6);
  const days = o.perDay.map((d) => {
    const row = { day: d.day };
    o.androidVersionDays.filter((r) => r.day === d.day).forEach((r) => (row["v:" + r.versionName] = r.n));
    return row;
  });
  const c = adm.current;
  const ov = adm.override || {};
  const val = (k) => esc(ov[k] ?? c[k] ?? "");
  $("view").innerHTML = `
    <div class="grid">
      ${tile("Android-kliks", o.totals.androidClicks, "laadvrij.lrvdlinden.app", PF.android[1])}
      ${tile("Android actief", o.totals.androidActive7, "7 d")}
      ${tile("Actief 30 d", o.totals.androidActive30)}
      ${tile("Totaal", o.totals.androidInstalls, EN ? "installs that pinged" : "installaties die zich meldden")}
    </div>
    <div class="card"><h2>${t("Actieve installaties per dag")}</h2>
      ${barChart(days, versions.map((v, i) => ({ key: "v:" + v, label: v, color: VERSION_COLORS[i % VERSION_COLORS.length] })))}</div>
    <div class="card"><h2>${t("Downloadkliks per dag")}</h2>${barChart(o.perDay, [{ key: "androidClicks", label: "Android", color: PF.android[1] }], { height: 140 })}</div>
    <div class="card"><h2>${t("Installaties per versie")}</h2>${table([["Versie"], ["Actief 7 d", "num"], ["Actief 30 d", "num"], ["Totaal", "num"]],
      o.androidVersions.map((v) => `<tr><td>${esc(v.versionName)} <span class="muted">(${v.versionCode ?? "?"})</span></td><td class="num">${num(v.active7)}</td><td class="num">${num(v.active30)}</td><td class="num">${num(v.installs)}</td></tr>`))}</div>
    <div class="card"><h2>${t("Android-versie instellen")}<small>GET /beheer/api/android/latest · ${t("Bron")}: ${esc(c.source)}</small></h2>
      <p class="muted" style="margin-top:0">${EN
        ? "Android users get a notification with a download link as soon as the versionCode is higher than theirs (the app checks every ~6 hours). If android.json on laadvrij.lrvdlinden.app has a higher versionCode, that one wins."
        : "Android-gebruikers krijgen een melding met downloadlink zodra de versionCode hoger is dan die van hun app (de app kijkt elke ~6 uur). Heeft android.json op laadvrij.lrvdlinden.app een hogere versionCode, dan wint die."}</p>
      <form id="andForm" class="form">
        <label>versionName<input name="versionName" value="${val("versionName")}" required pattern="[0-9][0-9A-Za-z.\\-]*"></label>
        <label>versionCode<input name="versionCode" type="number" min="1" value="${val("versionCode")}" required></label>
        <label class="wide">URL<input name="url" value="${val("url") || "https://laadvrij.lrvdlinden.app/download/laadvrij.apk"}" required></label>
        <label>size (bytes)<input name="size" type="number" min="0" value="${val("size")}"></label>
        <label>sha256<input name="sha256" value="${val("sha256")}"></label>
        <label class="wide">${t("Notities (NL)")}<textarea name="nl">${esc((ov.notes || c.notes || {}).nl || "")}</textarea></label>
        <label class="wide">${t("Notities (EN)")}<textarea name="en">${esc((ov.notes || c.notes || {}).en || "")}</textarea></label>
        <div class="row wide"><button class="btn primary" type="submit">${t("Opslaan")}</button>
          <button class="btn" type="button" id="andReset">${t("Volg android.json")}</button>
          <span class="muted">android.json: ${adm.remote ? `${esc(adm.remote.versionName)} (${adm.remote.versionCode})` : t("nog niet")}</span></div>
      </form></div>
    <div class="card"><h2>${t("Minimumversie")}<small>${EN ? "below this, users get an urgent update notification" : "daaronder krijgen gebruikers een dringende update-melding"}</small></h2>
      <form id="minForm" class="form">
        <label>minVersionCode<input name="min" type="number" min="0" value="${adm.extra?.minVersionCode || 0}"></label>
        <label class="wide">${t("Dringende tekst (NL)")}<input name="unl" value="${esc(adm.extra?.urgent?.nl || "")}" placeholder="Deze versie werkt binnenkort niet meer. Werk Laadvrij bij."></label>
        <label class="wide">${t("Dringende tekst (EN)")}<input name="uen" value="${esc(adm.extra?.urgent?.en || "")}" placeholder="This version will stop working soon. Please update Laadvrij."></label>
        <label class="wide">${t("Notities voor deze versie")} (NL · ${c.versionCode || "?"})<textarea name="nnl">${esc(adm.extra?.notes?.versionCode === c.versionCode ? adm.extra.notes.nl : "")}</textarea></label>
        <label class="wide">${t("Notities voor deze versie")} (EN · ${c.versionCode || "?"})<textarea name="nen">${esc(adm.extra?.notes?.versionCode === c.versionCode ? adm.extra.notes.en : "")}</textarea></label>
        <div class="row wide"><button class="btn primary" type="submit">${t("Opslaan")}</button></div>
      </form></div>`;
  $("minForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = new FormData(e.target);
    try {
      await api("POST", "/beheer/android", { minVersionCode: Number(f.get("min")) || 0, urgent: { nl: f.get("unl"), en: f.get("uen") },
        notesFor: { versionCode: c.versionCode, nl: f.get("nnl"), en: f.get("nen") } });
      toast(t("Opgeslagen")); cache = {}; viewAndroid();
    } catch (err) { toast(err.message); }
  });
  $("andForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = new FormData(e.target);
    try {
      await api("POST", "/beheer/android", { versionName: f.get("versionName"), versionCode: Number(f.get("versionCode")), url: f.get("url"),
        size: Number(f.get("size")) || undefined, sha256: f.get("sha256") || undefined, notes: { nl: f.get("nl"), en: f.get("en") } });
      toast(t("Opgeslagen")); cache = {}; viewAndroid();
    } catch (err) { toast(err.message); }
  });
  $("andReset").addEventListener("click", async () => { await api("POST", "/beheer/android", { reset: true }); toast(t("Klaar")); cache = {}; viewAndroid(); });
}

// ------------------------------------------------------------------ laadpalen (volgen, push, tarieven)

async function viewPalen() {
  const tijd = (s) => new Date(s * 1000).toLocaleString(EN ? "en-GB" : "nl-NL", { dateStyle: "medium", timeStyle: "short" });
  const [p, r, w] = await Promise.all([api("GET", "/beheer/palen"), api("GET", "/beheer/storingen"), api("GET", "/beheer/weg")]);
  const soort = STORING;
  const ago = p.laatsteAt ? Math.round((Date.now() / 1000 - p.laatsteAt) / 60) : null;
  const goed = ago !== null && ago <= 3;
  const days = {}; p.meldingen.forEach((m) => { days[m.day] = m; });
  const rows = Array.from({ length: 30 }, (_, i) => { const d = new Date(Date.now() - (29 - i) * 864e5).toLocaleDateString("sv-SE", { timeZone: "Europe/Amsterdam" });
    return days[d] || { day: d, vrij: 0, vol: 0, fout: 0 }; });
  $("view").innerHTML = `
    ${goed ? "" : `<div class="banner">${EN ? "The check has not run in the last 3 minutes. Set the cPanel cron to run every minute:" : "De controle heeft de laatste 3 minuten niet gedraaid. Zet de cPanel-cron op elke minuut:"}
      <br><code>* * * * * /usr/local/bin/php ~/public_html/laadvrij.lrvdlinden.app/beheer/api/cron.php</code></div>`}
    <div class="grid">${tile("Apparaten die volgen", p.apparaten, "iPhone · iPad", "#5B2CC9")}${tile("Gevolgde palen", p.palen)}${tile("Favorieten", p.favorieten)}${tile("Wachten nu", p.wachtNu, "", "#FF8A3D")}</div>
    <div class="card"><h2>${t("Meldingen per dag")}<small>${EN ? "Last 30 days, iPhone and iPad (Android checks on the phone itself)" : "Laatste 30 dagen, iPhone en iPad (Android controleert op de telefoon zelf)"}</small></h2>
      ${barChart(rows, [{ key: "vrij", label: t("Plek vrij"), color: "#5B2CC9" }, { key: "vol", label: t("Paal vol"), color: "#FF8A3D" }, { key: "fout", label: t("Mislukt"), color: "#8A839E" }])}</div>
    <div class="card"><h2>${t("Controle elke minuut")}</h2><dl class="kv">
      <dt>${t("Laatste controle")}</dt><dd>${ago === null ? "–" : ago === 0 ? (EN ? "just now" : "zojuist") : `${ago} min`}</dd>
      <dt>NDW</dt><dd>${p.laatste ? `${num(p.laatste.palen || 0)} ${EN ? "charge points" : "palen"}, ${num(p.laatste.fouten || 0)} ${EN ? "errors" : "fouten"}` : "–"}</dd>
      <dt>${t("Tarieven")}</dt><dd>${num(p.tarieven)}${p.tarievenAt ? ` · ${new Date(p.tarievenAt * 1000).toLocaleString(EN ? "en-GB" : "nl-NL")}` : ""}</dd></dl></div>
    <div class="card"><h2>${t("Verwachte drukte")}<small>${EN ? "Measured every half hour from the national NDW file" : "Elk half uur gemeten uit het landelijke bestand van NDW"}</small></h2><dl class="kv">
      <dt>${t("Meet sinds")}</dt><dd>${p.drukte.sinds ? tijd(p.drukte.sinds) : (EN ? "not started yet" : "nog niet begonnen")}</dd>
      <dt>${t("Palen met metingen")}</dt><dd>${num(p.drukte.palen)} · ${num(p.drukte.mb)} MB</dd>
      <dt>${t("Laatste meting")}</dt><dd>${p.drukte.laatste ? `${tijd(p.drukte.laatsteAt)} · ${num(p.drukte.laatste.palen)} ${EN ? "charge points" : "palen"} · ${num(p.drukte.laatste.seconden)} s` : "–"}</dd>
      <dt>${t("Fouten")}</dt><dd>${num(p.drukte.fouten)}${p.drukte.fout ? ` · ${esc(p.drukte.fout)} (${tijd(p.drukte.foutAt)})` : ""}</dd></dl></div>
    <div class="card"><h2>${EN ? "Route planner and charge point numbers" : "Routeplanner en paalnummers"}</h2><dl class="kv">
      <dt>${EN ? "Charge points with a number" : "Palen met een nummer"}</dt><dd>${num(r.palen)}${r.palenAt ? ` · ${tijd(r.palenAt)}` : ""}</dd>
      <dt>${EN ? "Fast chargers" : "Snelladers"}</dt><dd>${num(r.snelladers)}${r.snelladersAt ? ` · ${tijd(r.snelladersAt)}` : ""}</dd>
      <dt>${EN ? "Android routes today" : "Android-routes vandaag"}</dt><dd>${num(r.routesVandaag)} ${EN ? "of" : "van"} ${num(r.routesMax)}</dd></dl></div>
    <div class="card"><h2>${EN ? "Reported faults" : "Gemelde storingen"}<small>${EN ? "Shown in the app for 72 hours, deleted after 30 days" : "72 uur zichtbaar in de app, na 30 dagen gewist"}</small></h2>
      ${r.storingen.length ? `<div style="overflow-x:auto"><table><thead><tr><th>${EN ? "When" : "Wanneer"}</th><th>${EN ? "Charge point" : "Paal"}</th><th>${EN ? "Report" : "Melding"}</th><th></th></tr></thead><tbody>${r.storingen.map((x, i) => `<tr><td>${tijd(x.at)}</td><td><a href="https://www.google.com/maps?q=${x.lat},${x.lon}" target="_blank" rel="noopener">${esc(x.naam)}</a></td><td>${esc((soort[x.soort] || [x.soort, x.soort])[EN ? 1 : 0])}</td><td><button class="btn" type="button" data-wis="${i}">${EN ? "Delete" : "Wissen"}</button></td></tr>`).join("")}</tbody></table></div>` : `<p>${EN ? "No reports yet." : "Nog geen meldingen."}</p>`}</div>
    <div class="card"><h2>${t("Navigatie")}</h2><p style="margin:0">${EN ? "Reports from drivers" : "Meldingen van gebruikers"}: <a href="#navigatie">${t("Navigatie")}</a>. ${EN ? "Switches" : "Aan- en uitzetten"}: <a href="#bronnen">${t("Bronnen")}</a>.
      ${EN ? "Speed cameras updated" : "Flitspalen bijgewerkt"}: ${w.flitsAt ? esc(dayLabel(w.flitsAt)) : "–"}.</p></div>`;
  $("view").querySelectorAll("[data-wis]").forEach((k) => k.addEventListener("click", async () => {
    const x = r.storingen[+k.dataset.wis]; k.disabled = true;
    await api("POST", "/beheer/storingen/wis", { paal: x.paal, melder: x.melder }); viewPalen();
  }));
}

// ------------------------------------------------------------------ bronnen en schakelaars

const STAND = { goed: ["✓", "Goed", "on"], traag: ["!", "Traag", "warn"], fout: ["✕", "Storing", "stuk"], onbekend: ["–", "Niet gebruikt", ""] };
const BRON_EN = { cron: "Charge point check", "ndw-palen": "NDW charge points", "ndw-verkeer": "NDW traffic", autobahn: "Autobahn traffic (Germany)", routes: "Routes (Valhalla)", planner: "Android route planner (OSRM)", overpass: "Search abroad (Overpass)", parkeren: "Parking garages (RDW)", tarieven: "Tariffs (NDW)", apns: "Notifications via Apple", homey: "Homey app" };
const GRENS_EN = { routes: "Routes today", langs: "Searches abroad", planner: "Android route planner" };
const SCHAKEL_EN = { flits: ["Speed cameras and average speed checks", "Off: no cameras, average speed checks or reported speed checks in the app."], melden: ["Reports from drivers", "Off: reporting and voting is not possible and existing reports are hidden."],
  verkeer: ["Live traffic", "Off: no jams, closures, bridges and matrix signs, and routes ignore them. Reports from drivers have their own switch."], parkeren: ["Parking garages", "Off: the app finds no garages at the destination."], langs: ["Search along the route", "Off: coffee, toilets, food and supermarkets return nothing on Android. The iPhone searches through Apple."] };
const naamVan = (x, en) => (EN && en[x.id]) || x.naam || x.id;
const stand = (s) => { const [i, n, k] = STAND[s] || STAND.onbekend; return `<span class="pill ${k}"><span aria-hidden="true">${i}</span> ${esc(t(n))}</span>`; };
const foutTekst = (s) => (s || "").split(", ").map((x) => t(x)).join(", ");
const duur = (ms) => (!ms ? "–" : ms < 1000 ? `${num(ms)} ms` : `${nf.format(Math.round(ms / 100) / 10)} s`);
const hier = (naam) => (location.hash.slice(1) || "dashboard").split("?")[0] === naam;   // intussen naar een ander scherm? Dan niet meer tekenen
const scrol = (h) => `<div class="scroll">${h}</div>`;
/** Tabel die op een telefoon onder elkaar komt te staan: elk vakje krijgt dan zijn kop ervoor, en de knoppen blijven in beeld. */
const stapel = (kop, rijen) => { const d = document.createElement("div"); d.className = "scroll stapel"; d.innerHTML = table(kop, rijen); d.querySelectorAll("tbody tr").forEach((r) => [...r.children].forEach((c, i) => { if (i && kop[i]?.[0]) c.dataset.l = t(kop[i][0]); })); return d.outerHTML; };
function meter(g) {
  const deel = Math.min(100, Math.round((g.nu / Math.max(1, g.max)) * 100));
  return `<div class="adopt"><div class="adopt-head"><b>${esc(naamVan(g, GRENS_EN))}</b><span>${num(g.nu)} ${EN ? "of" : "van"} ${num(g.max)} <span class="muted">${deel}%</span></span></div>
    <div class="adopt-bar" role="meter" aria-valuemin="0" aria-valuemax="${+g.max}" aria-valuenow="${+g.nu}" aria-label="${esc(naamVan(g, GRENS_EN))}"><span class="${deel >= 100 ? "vol" : deel >= 80 ? "bijna" : ""}" style="width:${deel}%"></span></div></div>`;
}
/** Regel op het dashboard, alleen als er iets op rood staat of een daglimiet op is. */
function bronAlarm(b) {
  if (!b) return "";
  const l = b.bronnen.filter((x) => x.status === "fout").map((x) => `${naamVan(x, BRON_EN)}: ${foutTekst(x.fout) || t("Storing").toLowerCase()}`).concat(b.grenzen.filter((g) => g.nu >= g.max).map((g) => `${naamVan(g, GRENS_EN)}: ${EN ? "limit reached" : "op voor vandaag"}`));
  return l.length ? `<a class="banner stuk" href="#bronnen"><b>${EN ? "Something is failing" : "Er is een storing"}</b> ${esc(l.join(" · "))}</a>` : "";
}
async function viewBronnen() {
  const [b, s] = await Promise.all([api("GET", "/beheer/bronnen"), api("GET", "/beheer/schakelaars")]);
  if (!hier("bronnen")) return;
  const orde = { fout: 0, traag: 1, goed: 2, onbekend: 3 }, l = [...b.bronnen].sort((x, y) => (orde[x.status] ?? 3) - (orde[y.status] ?? 3)), stuk = l.filter((x) => x.status === "fout").length;
  $("view").innerHTML = `
    <div class="card"><h2>${t("Bronnen")}<small>${stuk ? (EN ? `${stuk} failing` : `${stuk} met storing`) : EN ? "No failures" : "Geen storingen"}</small></h2>
      ${stapel([["Bron"], ["Status"], ["Reactietijd", "num"], ["Laatst gebruikt"], ["Vandaag goed", "num"], ["Vandaag fout", "num"], ["Laatste fout"]], l.map((x) => `<tr><td><b>${esc(naamVan(x, BRON_EN))}</b></td><td>${stand(x.status)}</td><td class="num">${duur(x.ms)}</td><td>${when(x.gezien)}</td>
        <td class="num">${num(x.vandaag?.goed)}</td><td class="num">${num(x.vandaag?.fout)}</td><td>${x.fout ? `${esc(foutTekst(x.fout))} <span class="muted">${when(x.foutAt)}</span>` : "–"}</td></tr>`))}
      <p class="muted" style="margin-bottom:0">${EN ? "Measured from real requests; we never send test requests. Failing = 3 errors in a row. Not used = no request today." : "Gemeten met echte vragen, we doen zelf geen proefvragen. Storing = 3 fouten op rij. Niet gebruikt = vandaag nog geen vraag."}</p></div>
    <div class="cols">
      <div class="card"><h2>${t("Daglimieten")}</h2>${b.grenzen.map(meter).join("")}</div>
      <div class="card"><h2>${t("Meldingen")}</h2><label class="schakel"><input type="checkbox" role="switch" id="waarsch" ${b.waarschuwen ? "checked" : ""}><span><b>${EN ? "Notify me about failures" : "Melding bij storingen"}</b>
        <span class="muted">${EN ? "In LRbeheer: when the charge point check stops, a source fails for 10 minutes, or routes reach 80% and 100%. One when it works again. At most 6 a day." : "In LRbeheer: als de controle van de palen stilstaat, een bron 10 minuten stuk is, of de routes op 80% en 100% zitten. En één als het weer werkt. Hooguit 6 per dag."}</span></span></label></div>
    </div>
    <div class="card"><h2>${t("Schakelaars")}<small>${EN ? "Applies to all apps at once, no update needed" : "Geldt meteen voor alle apps, zonder update"}</small></h2>
      ${s.schakelaars.map((x) => { const [n, u] = (EN && SCHAKEL_EN[x.id]) || [x.naam, x.uitleg]; return `<label class="schakel"><input type="checkbox" role="switch" data-schakel="${esc(x.id)}" data-naam="${esc(n)}" ${x.aan ? "checked" : ""}><span><b>${esc(n)}</b> ${x.aan ? "" : `<span class="pill stuk">${EN ? "Off" : "Uit"}</span>`}
        <span class="muted">${esc(u)}${x.at ? ` ${EN ? "Changed" : "Gewijzigd"} ${esc(when(x.at))}.` : ""}</span></span></label>`; }).join("")}</div>`;
  $("waarsch").addEventListener("change", async (e) => { const aan = e.target.checked; try { await api("POST", "/beheer/bronnen", { waarschuwen: aan }); toast(t("Opgeslagen")); } catch (err) { e.target.checked = !aan; toast(err.message); } });
  $("view").querySelectorAll("[data-schakel]").forEach((k) => k.addEventListener("change", async () => {
    const aan = k.checked, naam = k.dataset.naam;
    if (!aan && !confirm(EN ? `Turn off "${naam}" for everyone?` : `"${naam}" uitzetten voor iedereen?`)) { k.checked = true; return; }
    k.disabled = true; try { await api("POST", "/beheer/schakelaars", { id: k.dataset.schakel, aan }); toast(t("Opgeslagen")); viewBronnen(); } catch (err) { k.checked = !aan; k.disabled = false; toast(err.message); }
  }));
}

// ------------------------------------------------------------------ navigatie: dagtotalen, meldingen op de kaart, melders

const WEGSOORT = { flitser: ["Snelheidscontrole", "Speed check"], file: ["File", "Traffic jam"], ongeval: ["Ongeval", "Accident"], pech: ["Stilstaand voertuig", "Stopped vehicle"], obstakel: ["Voorwerp op de weg", "Object on road"], zicht: ["Slecht zicht", "Poor visibility"], glad: ["Gladde weg", "Slippery road"] };
const FOUT_EN = { "geen route": "no route found", "routeserver reageert niet": "route server not responding", "daglimiet bereikt": "daily limit reached", "fout in onze server": "error on our server", "zoeken langs de route mislukt": "search along the route failed", "antwoord mislukt": "request failed" };
const wegNaam = (s) => (WEGSOORT[s] || [s, s])[EN ? 1 : 0];
const maps = (x) => `https://www.google.com/maps?q=${encodeURIComponent(`${+x.lat},${+x.lon}`)}`;
async function viewNavigatie() {
  const dagen = $("range").value, pad = `/beheer/navigatie?dagen=${dagen}`, b = await api("GET", pad);
  if (hier("navigatie")) tekenNavigatie(b, pad);
}
const GEMELD = EN ? "Reports" : "Meldingen";   // onderweg gemeld, dus geen pushmeldingen
function tekenNavigatie(b, pad, kies = null) {
  const d = b.dagen.map((x) => ({ ...x, day: x.dag })), nu = d[d.length - 1] || {}, C = (n) => `var(--s${n})`, somR = d.reduce((s, x) => s + x.routes, 0), msGem = somR ? d.reduce((s, x) => s + x.ms * x.routes, 0) / somR : 0;
  const code = (c, dicht) => (c ? `<code>${esc(c)}</code>${dicht ? ` <span class="pill stuk">${t("Geblokkeerd")}</span>` : ""}` : `<span class="muted">–</span>`);
  $("view").innerHTML = `
    <div class="grid">${tile("Routes", nu.routes, `${EN ? "today" : "vandaag"} · ${num(somR)} ${EN ? "in" : "in"} ${d.length} ${EN ? "days" : "dagen"}`)}
      <div class="card tile"><div class="label">${EN ? "Wait for a route" : "Wachten op een route"}</div><div class="value">${duur(nu.ms)}</div><div class="note">${EN ? "average today" : "gemiddeld vandaag"} · ${duur(Math.round(msGem))} ${EN ? "over the period" : "over de periode"}</div></div>
      ${tile("Mislukte vragen", nu.fouten, EN ? "today" : "vandaag")}${tile(GEMELD, nu.meldingen, `${EN ? "today" : "vandaag"} · ${num(nu.stemmen)} ${t("Stemmen").toLowerCase()}`)}</div>
    <div class="card"><h2>${t("Kaart")}<small>${EN ? "Reports from drivers, last 24 hours" : "Meldingen van gebruikers, laatste 24 uur"}</small></h2>
      <div class="legend" style="margin:0 0 10px"><span><i class="stip aan"></i>${t("Zichtbaar")}</span><span><i class="stip uit"></i>${t("Verlopen")}</span><span><i class="stip blok"></i>${t("Geblokkeerd")}</span></div>
      <div id="kaart"></div><div id="gekozen" class="gekozen" aria-live="polite"></div></div>
    <div class="card"><h2>${GEMELD}<small>${num(b.meldingen.length)}</small></h2>
      ${b.meldingen.length ? stapel([["Melding"], ["Wanneer"], ["Ja", "num"], ["Nee", "num"], ["Status"], ["Melder"], [""]], b.meldingen.map((x) => `<tr data-rij="${esc(x.mid)}"><td><button type="button" class="link lees" data-toon="${esc(x.mid)}">${esc(wegNaam(x.soort))}</button></td><td>${when(x.at)}</td><td class="num">${num(x.bij)}</td><td class="num">${num(x.af)}</td>
        <td>${x.actief ? `<span class="pill on">${t("Zichtbaar")}</span>` : `<span class="muted">${t("Verlopen")}</span>`}</td><td>${code(x.melder, x.geblokkeerd)}</td><td class="acties"><a class="btn" href="${esc(maps(x))}" target="_blank" rel="noopener">Maps</a> <button class="btn" type="button" data-doe="wis" data-w="${esc(x.mid)}">${t("Wissen")}</button></td></tr>`)) : `<p class="muted">${EN ? "No reports in the last 24 hours." : "Geen meldingen in de laatste 24 uur."}</p>`}</div>
    <div class="card"><h2>${t("Melders")}<small>${EN ? "A code per device per day, gone after 24 hours" : "Een code per toestel per dag, na 24 uur weg"}</small></h2>
      ${b.melders.length ? stapel([["Melder"], [GEMELD, "num"], ["Nee", "num"], ["Gewist", "num"], [""]], b.melders.map((x) => `<tr><td>${code(x.melder, x.geblokkeerd)}</td><td class="num">${num(x.aantal)}</td><td class="num">${num(x.nee)}</td><td class="num">${num(x.gewist)}</td>
        <td class="acties"><button class="btn" type="button" data-doe="wisMelder" data-w="${esc(x.melder)}">${t("Alles wissen")}</button>${x.geblokkeerd ? "" : ` <button class="btn" type="button" data-doe="blokkeer" data-w="${esc(x.melder)}">${t("Blokkeren")}</button>`}</td></tr>`)) : `<p class="muted">${EN ? "No reporters in the last 24 hours." : "Geen melders in de laatste 24 uur."}</p>`}
      <p class="muted" style="margin-bottom:0">${EN ? "No = how often others said it was not there. Deleted = voted away or deleted here." : "Nee = zo vaak zeiden anderen dat het er niet was. Gewist = weggestemd of hier gewist."}</p></div>
    <div class="card"><h2>${t("Geblokkeerd")}<small>${EN ? "30 days, only reporting and voting" : "30 dagen, alleen melden en stemmen"}</small></h2>
      ${b.geblokkeerd.length ? stapel([["Melder"], ["Sinds"], ["Tot"], [""]], b.geblokkeerd.map((x) => `<tr><td>${code(x.melder)}</td><td>${fmtDate(x.sinds)}</td><td>${fmtDate(x.tot)}</td><td class="acties"><button class="btn" type="button" data-doe="deblokkeer" data-w="${esc(x.id)}">${t("Deblokkeren")}</button></td></tr>`)) : `<p class="muted">${EN ? "Nobody is blocked." : "Niemand is geblokkeerd."}</p>`}</div>
    <div class="card"><h2>${t("Routes per dag")}</h2>${barChart(d, [{ key: "auto", label: t("Auto"), color: C(1) }, { key: "fiets", label: t("Fiets"), color: C(2) }, { key: "lopen", label: t("Lopen"), color: C(3) }])}</div>
    <div class="cols">
      <div class="card"><h2>${t("Mislukte vragen per dag")}</h2>${barChart(d, [{ key: "fouten", label: t("Mislukte vragen"), color: "var(--red)" }], { height: 160 })}</div>
      <div class="card"><h2>${t("Wat ging er mis")}</h2>${table([["Soort"], ["Vandaag", "num"], ["7 dagen", "num"]], b.fouten.map((x) => `<tr><td>${esc((EN && FOUT_EN[x.soort]) || x.soort)}</td><td class="num">${num(x.vandaag)}</td><td class="num">${num(x.week)}</td></tr>`))}</div>
    </div>
    <div class="card"><h2>${t("Meldingen en stemmen per dag")}</h2>${barChart(d, [{ key: "meldingen", label: GEMELD, color: C(1) }, { key: "stemmen", label: t("Stemmen"), color: C(2) }], { height: 160 })}</div>
    <div class="card"><h2>${EN ? "Per day" : "Per dag"}</h2><div class="scroll hoog">${table([["Dag"], ["Routes", "num"], ["Auto", "num"], ["Fiets", "num"], ["Lopen", "num"], ["Reactietijd", "num"], ["Fouten", "num"], ["Meerijden", "num"], ["Langs de route", "num"], ["Parkeren", "num"], [GEMELD, "num"], ["Stemmen", "num"]],
      [...d].reverse().map((x) => `<tr><td class="acties" style="text-align:left">${esc(dayLabel(x.dag))}</td>${["routes", "auto", "fiets", "lopen"].map((k) => `<td class="num">${num(x[k])}</td>`).join("")}<td class="num">${duur(x.ms)}</td>${["fouten", "rond", "langs", "parkeren", "meldingen", "stemmen"].map((k) => `<td class="num">${num(x[k])}</td>`).join("")}</tr>`))}</div>
      <p class="muted" style="margin-bottom:0">${EN ? "Only totals per day. We keep no place, route, device or IP address." : "Alleen aantallen per dag. We bewaren geen plek, route, toestel of internetadres."}</p></div>`;
  const doe = async (wat, w, knop) => {
    const vraag = { wis: EN ? "Delete this report? It disappears for everyone." : "Deze melding wissen? Hij verdwijnt bij iedereen.", wisMelder: EN ? `Delete all reports of ${w}? They disappear for everyone.` : `Alle meldingen van ${w} wissen? Ze verdwijnen bij iedereen.`,
      blokkeer: EN ? `Block ${w} for 30 days? Reporting and voting then no longer counts. The rest of the app keeps working.` : `${w} 30 dagen blokkeren? Melden en stemmen telt dan niet meer mee. De rest van de app blijft werken.`, deblokkeer: EN ? "Unblock this device?" : "Dit toestel deblokkeren?" }[wat];
    if (!confirm(vraag)) return; knop.disabled = true;
    try { const n = await api("POST", pad, { [wat]: w }); toast(t("Klaar")); if (hier("navigatie")) { const y = scrollY; tekenNavigatie(n, pad, wat === "wis" ? null : gekozen); scrollTo(0, y); } } catch (err) { knop.disabled = false; toast(err.message); }
  };
  const knoppen = (el) => el.querySelectorAll("[data-doe]").forEach((k) => k.addEventListener("click", () => doe(k.dataset.doe, k.dataset.w, k)));
  let gekozen = null;
  const kiesPunt = (mid) => {
    const x = b.meldingen.find((m) => m.mid === mid); if (!x) return; gekozen = mid; $("view").querySelectorAll("[data-rij]").forEach((r) => r.classList.toggle("sel", r.dataset.rij === mid));
    $("gekozen").innerHTML = `<div><b>${esc(wegNaam(x.soort))}</b> <span class="muted">${fmtDate(x.at)}</span><br>${t("Ja")} ${num(x.bij)} · ${t("Nee")} ${num(x.af)} · ${x.actief ? t("Zichtbaar") : t("Verlopen")} · ${t("Melder")} ${code(x.melder, x.geblokkeerd)}</div>
      <div class="row"><a class="btn" href="${esc(maps(x))}" target="_blank" rel="noopener">Google Maps</a><button class="btn" type="button" data-doe="wis" data-w="${esc(x.mid)}">${t("Wissen")}</button>${x.melder && !x.geblokkeerd ? `<button class="btn" type="button" data-doe="blokkeer" data-w="${esc(x.melder)}">${t("Blokkeren")}</button>` : ""}</div>`;
    knoppen($("gekozen"));
  };
  const k = kaart($("kaart"), b.meldingen.map((x) => ({ id: x.mid, lat: +x.lat, lon: +x.lon, naam: `${wegNaam(x.soort)}, ${when(x.at)}`, kleur: x.geblokkeerd ? "blok" : x.actief ? "aan" : "uit" })), { kies: kiesPunt,
    teksten: EN ? { kaart: "Map of reports in the Netherlands", in: "Zoom in", uit: "Zoom out", nl: "Show the whole country", groep: "reports, zoom in" } : { kaart: "Kaart met meldingen in Nederland", in: "Inzoomen", uit: "Uitzoomen", nl: "Heel Nederland", groep: "meldingen, zoom in" } });
  knoppen($("view"));
  $("view").querySelectorAll("[data-toon]").forEach((n) => n.addEventListener("click", () => { k.toon(n.dataset.toon); kiesPunt(n.dataset.toon); $("kaart").scrollIntoView({ block: "center", behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" }); }));
  if (kies) { k.toon(kies); kiesPunt(kies); }
}

// ------------------------------------------------------------------ paal opzoeken

const STORING = { laadt_niet: ["Laadt niet", "Does not charge"], scherm: ["Scherm of lampje stuk", "Screen or light broken"], kabel: ["Kabel of stekker stuk", "Cable or plug broken"], pas: ["Laadpas werkt niet", "Card not accepted"], geblokkeerd: ["Plek geblokkeerd", "Spot blocked"], werkt: ["Werkt weer", "Works again"] };
let paalZoek = { q: "", l: null, id: "" };
async function viewPaal() {
  $("view").innerHTML = `<div class="card"><form id="paalForm" class="zoekrij"><input id="paalQ" type="search" enterkeyhint="search" maxlength="200" value="${esc(paalZoek.q)}" aria-label="${EN ? "Street and town, charge point number or ID" : "Straat en plaats, paalnummer of paal-id"}" placeholder="${EN ? "Street and town, charge point number or ID" : "Straat en plaats, paalnummer of paal-id"}" required minlength="2">
      <button class="btn primary" type="submit">${t("Zoeken")}</button></form><div id="treffers"></div></div><div id="paalUit"></div>`;
  const lijst = () => {
    if (!paalZoek.l) return;
    $("treffers").innerHTML = paalZoek.l.treffers.length ? `<ul class="treffers">${paalZoek.l.treffers.map((x) => `<li><button type="button" data-paal="${esc(x.id)}" ${x.id === paalZoek.id ? 'aria-current="true"' : ""}><b>${esc(x.adres)}</b><span class="muted">${esc(x.aanbieder)}</span></button></li>`).join("")}</ul>${paalZoek.l.treffers.length === 20 ? `<p class="muted">${EN ? "Only the first 20. Add a town or house number." : "Alleen de eerste 20. Zet er een plaats of huisnummer bij."}</p>` : ""}`
      : `<p class="muted">${esc(paalZoek.l.melding || (EN ? "Nothing found. Check the spelling or search by street only." : "Niets gevonden. Controleer de spelling of zoek alleen op straat."))}</p>`;
    $("treffers").querySelectorAll("[data-paal]").forEach((k) => k.addEventListener("click", () => toon(k.dataset.paal)));
  };
  const toon = async (id) => {
    paalZoek.id = id; lijst(); $("paalUit").innerHTML = `<div class="card muted">${EN ? "Loading" : "Bezig met ophalen"}</div>`;
    try { const p = await api("GET", `/beheer/paal?id=${encodeURIComponent(id)}`); if (hier("paal") && paalZoek.id === id) { $("paalUit").innerHTML = paalKaart(p); $("paalVers").addEventListener("click", () => toon(id)); } } catch (err) { if ($("paalUit")) $("paalUit").innerHTML = `<div class="card bad">${esc(err.message)}</div>`; }
  };
  $("paalForm").addEventListener("submit", async (e) => {
    e.preventDefault(); const q = $("paalQ").value.trim(); if (!q) return; const k = e.submitter || e.target.querySelector("button"); k.disabled = true;
    try { const l = await api("GET", `/beheer/paal?zoek=${encodeURIComponent(q)}`); paalZoek = { q, l, id: "" }; if (hier("paal")) { $("paalUit").innerHTML = ""; lijst(); if (l.treffers.length === 1) toon(l.treffers[0].id); } } catch (err) { toast(err.message); } finally { k.disabled = false; }
  });
  if (paalZoek.l) { lijst(); if (paalZoek.id) toon(paalZoek.id); } else $("paalQ").focus();
}
function paalKaart(p) {
  const euro = (v, n = 2) => (v == null ? "–" : v.toLocaleString(EN ? "en-GB" : "nl-NL", { style: "currency", currency: "EUR", minimumFractionDigits: 2, maximumFractionDigits: n }));
  return `<div class="card"><h2>${esc(p.adres)}<small>${esc(p.aanbieder)}</small></h2>
      ${p.melding ? `<div class="banner">${esc(EN ? "The current status could not be fetched from NDW." : p.melding)}</div>` : p.actief === false ? `<div class="banner">${EN ? "NDW no longer lists this charge point." : "NDW kent deze paal niet meer."}</div>` : ""}
      <dl class="kv">${p.vrij != null ? `<dt>${EN ? "Free now" : "Nu vrij"}</dt><dd><b class="${p.vrij ? "ok" : "bad"}">${num(p.vrij)} ${EN ? "of" : "van"} ${num(p.totaal)}</b></dd><dt>${EN ? "Last change" : "Laatst gewijzigd"}</dt><dd>${fmtDate(p.gewijzigd)}</dd>` : ""}
      <dt>${t("Volgers")}</dt><dd>${num(p.volgers)} <span class="muted">${EN ? "iPhone and iPad" : "iPhone en iPad"}</span></dd><dt>${t("Wachten nu")}</dt><dd>${num(p.wachters)}</dd>
      ${p.defect ? `<dt>${EN ? "Out of order" : "Defect"}</dt><dd class="bad">${num(p.defect)} ${EN ? "according to the operator" : "volgens de aanbieder"}</dd>` : ""}
      <dt>ID</dt><dd><code style="word-break:break-all">${esc(p.id)}</code></dd></dl>
      <div class="row" style="margin-top:12px"><a class="btn" href="${esc(maps(p))}" target="_blank" rel="noopener">Google Maps</a><button class="btn" type="button" id="paalVers">${t("Vernieuwen")}</button></div></div>
    <div class="card"><h2>${EN ? "Connectors and price" : "Aansluitingen en prijs"}</h2>${p.aansluitingen.length ? stapel([["Aansluiting"], ["kW", "num"], ["Vrij", "num"], ["Prijs per kWh", "num"], ["Start", "num"], ["Per minuut", "num"]], p.aansluitingen.map((a) => `<tr><td>${esc(a.stekker)}</td><td class="num">${num(a.kw)}</td><td class="num">${num(a.vrij)} / ${num(a.totaal)}</td><td class="num">${euro(a.prijs)}</td><td class="num">${euro(a.start)}</td><td class="num">${euro(a.perMinuut, 3)}</td></tr>`)) : `<p class="muted">${EN ? "Unknown." : "Niet bekend."}</p>`}</div>
    <div class="cols"><div class="card"><h2>${t("Verwachte drukte vandaag")}<small>${EN ? "% occupied per hour" : "% bezet per uur"}</small></h2>${urenChart(p.drukte || [])}</div>
      <div class="card"><h2>${t("Storingen")}<small>${EN ? "Last 30 days" : "Laatste 30 dagen"}</small></h2>${p.storingen.length ? table([["Wanneer"], ["Melding"]], p.storingen.map((x) => `<tr><td>${fmtDate(x.at)}</td><td>${esc((STORING[x.soort] || [x.soort, x.soort])[EN ? 1 : 0])}</td></tr>`)) : `<p class="muted">${EN ? "No reports." : "Geen meldingen."}</p>`}</div></div>`;
}
/** 24 staven van 0 tot 100%. Een uur zonder metingen blijft leeg; het uur van nu is donkerder. */
function urenChart(l) {
  if (!l.some((v) => v != null)) return `<p class="muted">${EN ? "Not enough measurements yet." : "Nog niet genoeg gemeten."}</p>`;
  const B = 480, H = 170, x0 = 34, b = (B - x0 - 4) / 24, y = (v) => 8 + (H - 32) * (1 - v / 100), nu = Number(new Intl.DateTimeFormat("en-GB", { hour: "2-digit", hourCycle: "h23", timeZone: "Europe/Amsterdam" }).format(new Date()));
  let g = [0, 50, 100].map((v) => `<line class="grid-line" x1="${x0}" x2="${B - 4}" y1="${y(v)}" y2="${y(v)}"/><text class="axis" x="${x0 - 6}" y="${y(v) + 3}" text-anchor="end">${v}%</text>`).join("");
  for (let u = 0; u < 24; u++) {
    const v = l[u], x = x0 + u * b, uur = `${String(u).padStart(2, "0")}:00`; if (u % 4 === 0) g += `<text class="axis" x="${x + b / 2}" y="${H - 6}" text-anchor="middle">${uur}</text>`;
    g += `<g><title>${uur}: ${v == null ? (EN ? "not measured" : "niet gemeten") : v + "%"}</title><rect x="${x}" y="8" width="${b}" height="${H - 32}" fill="transparent"/>${v == null ? "" : `<rect x="${x + 1}" y="${y(Math.max(v, 1))}" width="${b - 2}" height="${y(0) - y(Math.max(v, 1))}" rx="3" fill="var(--s1)" opacity="${u === nu ? 1 : 0.5}"/>`}</g>`;
  }
  return `<div class="chart"><svg viewBox="0 0 ${B} ${H}" role="img" aria-label="${esc(l.map((v, u) => `${u}:00 ${v == null ? "–" : v + "%"}`).join(", "))}">${g}</svg></div>`;
}

// ------------------------------------------------------------------ website

async function viewWebsite() {
  const o = await overview();
  const c = o.clicks, w = o.website;
  const max = Math.max(1, ...c.perPage.map((p) => p.n));
  const maxP = Math.max(1, ...w.pages.map((p) => p.views));
  const maxR = Math.max(1, ...w.referrers.map((p) => p.views));
  $("view").innerHTML = `
    <div class="grid">${tile("Paginaweergaven", w.views, "laadvrij.lrvdlinden.app")}${Object.entries(c.perPlatform).map(([pf, n]) => tile(PF[pf]?.[0] || pf, n, t("Kliks"), PF[pf]?.[1])).join("")}</div>
    <div class="card"><h2>${t("Weergaven per dag")}</h2>${barChart(w.perDay, [{ key: "views", label: t("Paginaweergaven"), color: "#6366F1" }])}</div>
    <div class="card"><h2>${t("Downloadkliks per dag")}</h2>${barChart(o.perDay, [{ key: "androidClicks", label: "Android", color: PF.android[1] }], { height: 140 })}</div>
    <div class="cols">
      <div class="card"><h2>${t("Pagina")}</h2>${table([["Pagina"], ["Paginaweergaven", "num"], ["Kliks", "num"], ["Conversie", "num"]],
        w.pages.map((p) => `<tr><td><code>${esc(p.page)}</code></td><td class="num">${barCell(p.views, maxP)}</td><td class="num">${num(p.clicks)}</td><td class="num">${p.rate}%</td></tr>`))}</div>
      <div class="card"><h2>${t("Verwijzers")}</h2>${table([["Bron"], ["Paginaweergaven", "num"]],
        w.referrers.map((r) => `<tr><td>${esc(r.ref || t("Direct"))}</td><td class="num">${barCell(r.views, maxR)}</td></tr>`))}
        <p class="muted">${w.languages.map((l) => `${esc(l.lang)}: ${num(l.views)}`).join(" · ")}</p></div>
    </div>
    <div class="card"><h2>${t("Kliks")}</h2>${table([["Pagina"], ["Taal"], ["Platform"], ["Kliks", "num"]],
      c.perPage.map((p) => `<tr><td><code>${esc(p.page)}</code></td><td>${esc(p.lang)}</td><td>${esc(PF[p.platform]?.[0] || p.platform)}</td><td class="num">${barCell(p.n, max)}</td></tr>`))}
      <p class="muted">POST /beheer/api/track · ${EN ? "no cookies, no IP addresses; referrer = host only" : "geen cookies, geen IP-adressen; verwijzer = alleen de site"}</p></div>`;
}

// ------------------------------------------------------------------ update-meldingen (Apple)

async function viewUpdates() {
  const [a] = await Promise.all([api("GET", "/beheer/apple"), overview()]);
  const name = { ios: "iPhone / iPad", macos: "Mac" };
  const box = (pf) => {
    const l = a.live[pf] || {};
    const v = l.live?.version ? `${l.live.version} (${l.live.build ?? "?"})` : t("nog niet");
    const states = (l.live?.states || []).map((s) => `${esc(s.version)}: ${esc(s.state)}`).join(" · ");
    return `<div class="card"><h2>${name[pf]}</h2><dl class="kv">
      <dt>${t("Live in de App Store")}</dt><dd><b>${esc(v)}</b></dd>
      <dt>${t("Gemeld")}</dt><dd>${esc(l.pushed || "–")}</dd>
      ${l.pending ? `<dt>${t("Wacht op versturen")}</dt><dd><span class="pill warn">${esc(l.pending)}</span></dd>` : ""}
      <dt>App Store Connect</dt><dd class="muted">${states || "–"}</dd></dl>
      <div class="row" style="margin-top:12px">
        <input id="ver-${pf}" inputmode="decimal" size="8" placeholder="${esc(l.live?.version || "1.0.1")}" aria-label="${t("Versie")}">
        <input id="build-${pf}" inputmode="numeric" size="5" placeholder="build" aria-label="Build">
        <button class="btn" data-send="${pf}">${t("Versturen naar")} ${name[pf]}</button></div>
      <p class="muted" style="margin:8px 0 0">${t("Leeg = live versie uit App Store Connect. Alleen apparaten met een oudere versie of build krijgen de melding.")}</p></div>`;
  };
  const counts = a.counts.map((c) => `${PF[c.platform]?.[0] || c.platform} (${c.env}): ${num(c.n)}`).join(" · ") || "–";
  $("view").innerHTML = `
    <div class="card"><h2>${EN ? "How it works" : "Zo werkt het"}</h2>
      <p class="muted" style="margin:0 0 10px">${EN
        ? "Every 15 minutes the server asks App Store Connect for the live version of iOS and macOS separately. Once a new version is READY_FOR_SALE, devices of that platform on an older build get one notification that opens the App Store. You can also send it by hand below, with a version number of your own. Android: set the new version under Android; the app checks a few times a day and shows the notification itself."
        : "Elke 15 minuten vraagt de server App Store Connect naar de live versie van iOS en macOS, elk apart. Zodra een nieuwe versie READY_FOR_SALE is, krijgen de apparaten van dat platform met een oudere build één melding die de App Store opent. Hieronder kun je hem ook met de hand versturen, met een eigen versienummer. Android: zet de nieuwe versie bij Android; de app kijkt een paar keer per dag en toont de melding zelf."}</p>
      <div class="row"><label class="row"><input type="checkbox" id="auto" ${a.autoPush ? "checked" : ""}> ${t("Automatisch versturen")}</label>
        <span class="pill ${a.apns ? "on" : "warn"}">APNs ${a.apns ? "✓" : "✗"}</span>
        <span class="pill ${a.appStoreConnect ? "on" : "warn"}">App Store Connect ${a.appStoreConnect ? "✓" : "✗"}</span>
        <button class="btn" id="check">${t("Nu controleren")}</button>
        ${a.queued ? `<span class="pill warn">${num(a.queued)} in wachtrij</span>` : ""}</div></div>
    <div class="cols">${box("ios")}${box("macos")}</div>
    <div class="card"><h2>${t("Aflevering van update-meldingen")}<small>90 ${EN ? "days" : "dagen"}</small></h2>
      <div class="grid" style="margin:0">${tile("Gelukt", (cache.overview?.delivery || a.delivery || {}).ok ?? 0)}${tile("Mislukt", (cache.overview?.delivery || a.delivery || {}).failed ?? 0)}
      ${tile("Uitgeschakeld", (cache.overview?.delivery || a.delivery || {}).disabled ?? 0, EN ? "app removed / token invalid" : "app verwijderd / token ongeldig")}
      ${tile("Opgeruimd", (cache.overview?.delivery || a.delivery || {}).cleaned ?? 0, EN ? "after 30 days" : "na 30 dagen")}</div>
      ${((cache.overview?.delivery || a.delivery || {}).reasons || []).length ? table([["Reden"], ["Aantal", "num"]], (cache.overview?.delivery || a.delivery).reasons.map((r) => `<tr><td>${esc(r.reason)}</td><td class="num">${num(r.n)}</td></tr>`)) : ""}</div>
    <div class="card"><h2>${t("Meldingen")}</h2>${table([["Soort"], ["Platform"], ["Versie"], ["Ontvangers", "num"], ["Gelukt", "num"], ["Mislukt", "num"]],
      a.runs.map((r) => `<tr><td>${esc(r.kind)} <span class="muted">${new Date(r.at * 1000).toLocaleString(EN ? "en-GB" : "nl-NL", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" })}</span></td>
        <td>${esc(name[r.platform] || r.platform)}</td><td>${esc(r.version)} ${r.build ? `(${r.build})` : ""}</td><td class="num">${num(r.recipients)}</td><td class="num">${num(r.ok)}</td><td class="num">${num(r.failed)}</td></tr>`))}</div>
    <div class="card"><h2>${t("Apparaten")}<small>${esc(counts)}</small></h2>${table([["Platform"], ["Versie"], ["Omgeving"], ["Taal"], ["Laatst gezien"], [""]],
      a.devices.slice(0, 25).map((d) => `<tr><td>${esc(PF[d.platform]?.[0] || d.platform)} <code class="muted">…${esc(d.tokenEnd)}</code>${d.enabled ? "" : ' <span class="pill">uit</span>'}</td>
        <td>${esc(d.version || "?")} (${d.build ?? "?"})</td><td>${esc(d.env)}</td><td>${esc(d.locale || "")}</td><td>${when(d.lastSeen)}</td>
        <td><button class="btn" data-test="${esc(d.tokenEnd)}">${t("Testmelding")}</button></td></tr>`))}</div>
    <div class="card"><h2>${t("Antwoord van Apple")}</h2>${table([["Platform"], ["Omgeving"], ["Tijd"], ["Status"]],
      a.log.slice(0, 40).map((l) => `<tr><td>${esc(PF[l.platform]?.[0] || l.platform || "")} <code class="muted">…${esc(l.tokenEnd)}</code></td><td>${esc(l.env)}</td><td>${when(Number(l.at))}</td>
        <td class="${l.ok ? "ok" : "bad"}">${esc(l.status)} ${esc(l.reason || "")}</td></tr>`))}</div>`;
  $("auto").addEventListener("change", async (e) => { await api("POST", "/beheer/apple", { autoPush: e.target.checked }); toast(t("Opgeslagen")); });
  $("check").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/apple/check", {}); toast(t("Klaar")); } catch (err) { toast(err.message); } viewUpdates(); });
  document.querySelectorAll("[data-send]").forEach((b) => b.addEventListener("click", async () => {
    if (!confirm(`${t("Versturen naar")} ${name[b.dataset.send]}?`)) return;
    const pf = b.dataset.send, version = $(`ver-${pf}`).value.trim(), build = $(`build-${pf}`).value.trim();
    try { const r = await api("POST", "/beheer/apple/send", { platform: pf, ...(version ? { version } : {}), ...(build ? { build: Number(build) } : {}) }); toast(`${t("Verstuurd")}: ${r.drain?.ok ?? 0}/${r.run.recipients}`); } catch (err) { toast(err.message); }
    viewUpdates();
  }));
  document.querySelectorAll("[data-test]").forEach((b) => b.addEventListener("click", async () => {
    try { const r = await api("POST", "/beheer/apple/test", { tokenEnd: b.dataset.test }); toast(r.ok ? t("Verstuurd") : `${r.status} ${r.reason || ""}`); } catch (err) { toast(err.message); }
  }));
}

// ------------------------------------------------------------------ status

async function viewStatus() {
  const o = await overview();
  const s = o.status;
  const flag = (b) => `<span class="${b ? "ok" : "bad"}">${b ? "✓" : "✗"}</span>`;
  $("view").innerHTML = `
    <div class="card"><h2>${t("Server")}</h2><dl class="kv">
      <dt>${t("Database")}</dt><dd>${esc(s.db)}</dd>
      <dt>APNs</dt><dd>${flag(s.apns)} <span class="muted">APN_KEY_ID · APN_P8_CERT · TEAM_ID</span></dd>
      <dt>App Store Connect</dt><dd>${flag(s.appStoreConnect)} ${flag(s.vendor)} <span class="muted">KEY_ID_APPSTORE_CONNECT · ISSUER_ID_APPSTORE_CONNECT · APPSTORE_CONNECT_P8 · VENDOR_APPSTORE_CONNECT</span></dd>
      <dt>${EN ? "Background work" : "Achtergrondwerk"}</dt><dd>${when(s.lastTick)} <span class="muted">(${s.cron === "secret" ? "cron" : EN ? "runs along with requests" : "loopt mee met verzoeken"})</span></dd>
      <dt>Sales &amp; Trends</dt><dd>${when(s.lastSalesSync)} · ${t("Laatste dag uit App Store Connect")}: ${esc(s.salesLastDay || t("nog niet"))}
        ${(s.salesErrors || []).length ? `<br><span class="bad">${esc(s.salesErrors.join(", "))}</span>` : ""}</dd>
      <dt>${t("Live in de App Store")}</dt><dd>${when(s.lastAppleCheck)}</dd>
      <dt>${t("Automatisch versturen")}</dt><dd>${flag(s.autoPush)}</dd></dl>
      <div class="row" style="margin-top:12px"><button class="btn" id="sync">${t("Nu ophalen")}</button>
        <a class="btn" href="${API}/health" target="_blank" rel="noopener">/beheer/api/health</a></div></div>
    <div class="card"><h2>${t("Meldingen aan beheerder")}<small>LRbeheer · WeekBeheer</small></h2>${table([["Tijd"], ["Soort"], ["Meldingen"], ["Gelukt", "num"]],
      (await api("GET", "/beheer/push/notices")).notices.map((n) => `<tr><td>${when(n.at)}</td><td>${esc(n.kind)}</td><td><b>${esc(n.title)}</b><br><span class="muted">${esc(n.body || "")}</span></td><td class="num">${num(n.sent)}${n.failed ? ` <span class="bad">/ ${num(n.failed)}</span>` : ""}</td></tr>`))}</div>`;
  $("sync").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/sync", {}); toast(t("Klaar")); } catch (err) { toast(err.message); } cache = {}; viewStatus(); });
}

// ------------------------------------------------------------------ TestFlight-feedback

async function viewFeedback() {
  const f = await api("GET", "/beheer/feedback");
  const filter = store.get("btbeheer.fbfilter") || "open";
  const items = f.items.filter((x) => filter === "all" || !x.handled);
  $("view").innerHTML = `
    <div class="row" style="margin-bottom:14px"><button class="btn ${filter === "open" ? "primary" : ""}" data-f="open">${t("Open feedback")} (${num(f.open)})</button>
      <button class="btn ${filter === "all" ? "primary" : ""}" data-f="all">${t("Alles")} (${num(f.items.length)})</button>
      <button class="btn" id="fbSync">${t("Nu ophalen")}</button><span class="muted">${when(f.lastSync)}</span>
      ${f.error ? `<span class="bad">${esc(f.error)}</span>` : ""}</div>
    ${items.map((x) => `<div class="card fb ${x.handled ? "done" : ""}">
      <div class="fb-head"><span class="pill ${x.kind === "crash" ? "warn" : "on"}">${x.kind === "crash" ? "Crash" : "Feedback"}</span>
        <b>${esc(x.device || "?")}</b><span class="muted">${esc(x.platform || "")} ${esc(x.os || "")} · build ${esc(x.build || "?")} · ${fmtDate(x.created)}</span></div>
      ${x.comment ? `<p class="fb-text">${esc(x.comment)}</p>` : ""}
      ${x.shots.length ? `<div class="shots">${x.shots.map((s) => `<a href="${esc(s.url)}" target="_blank" rel="noopener"><img src="${esc(s.url)}" alt="" loading="lazy"></a>`).join("")}</div>` : ""}
      <div class="row">${x.email ? `<a class="btn" href="mailto:${esc(x.email)}?subject=Laadvrij">${esc(x.email)}</a>` : ""}
        ${x.kind === "crash" ? `<button class="btn" data-log="${esc(x.id)}">${t("Crashlog")}</button>` : ""}
        <label class="row"><input type="checkbox" data-done="${esc(x.id)}" ${x.handled ? "checked" : ""}> ${t("Afgehandeld")}</label></div>
      <pre class="log" id="log-${esc(x.id)}" hidden></pre></div>`).join("") || `<div class="card muted">${t("Geen gegevens in deze periode.")}</div>`}`;
  document.querySelectorAll("[data-f]").forEach((b) => b.addEventListener("click", () => { store.set("btbeheer.fbfilter", b.dataset.f); viewFeedback(); }));
  $("fbSync").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/feedback/sync", {}); } catch (err) { toast(err.message); } viewFeedback(); });
  document.querySelectorAll("[data-done]").forEach((c) => c.addEventListener("change", async () => {
    try { await api("POST", "/beheer/feedback", { id: c.dataset.done, handled: c.checked }); cache = {}; toast(t("Opgeslagen")); viewFeedback(); } catch (err) { toast(err.message); }
  }));
  document.querySelectorAll("[data-log]").forEach((b) => b.addEventListener("click", async () => {
    const el = $("log-" + b.dataset.log);
    if (!el.hidden) { el.hidden = true; return; }
    try { el.textContent = (await api("GET", `/beheer/feedback/crashlog?id=${encodeURIComponent(b.dataset.log)}`)).log || "–"; el.hidden = false; } catch (err) { toast(err.message); }
  }));
}

// ------------------------------------------------------------------ reviews

async function viewReviews() {
  const r = await api("GET", "/beheer/reviews");
  const total = Object.values(r.distribution).reduce((a, b) => a + b, 0);
  const stars = (n) => "★".repeat(n) + "☆".repeat(5 - n);
  $("view").innerHTML = `
    <div class="cols">
      <div class="card"><h2>${t("Sterren per land")}<small>App Store</small></h2>${table([["Land"], ["Gemiddeld", "num"], ["Aantal", "num"]],
        r.ratings.map((x) => `<tr><td>${esc(x.country)}</td><td class="num">${x.count ? "★ " + x.average.toFixed(1) : "–"}</td><td class="num">${num(x.count)}</td></tr>`))}</div>
      <div class="card"><h2>${t("Reviews")}<small>${num(total)} · ${num(r.unanswered)} ${EN ? "unanswered" : "zonder antwoord"}</small></h2>
        ${[5, 4, 3, 2, 1].map((n) => `<div class="bar-cell"><span class="muted" style="width:70px;background:none">${stars(n)}</span><span style="width:${Math.round(((r.distribution[n] || 0) / Math.max(1, total)) * 160)}px"></span>${num(r.distribution[n] || 0)}</div>`).join("")}
        <div class="row" style="margin-top:12px"><button class="btn" id="rvSync">${t("Nu ophalen")}</button><span class="muted">${when(r.lastSync)}</span></div></div>
    </div>
    ${r.items.map((x) => `<div class="card review">
      <div class="fb-head"><span class="stars">${stars(x.rating)}</span><b>${esc(x.title || "")}</b><span class="muted">${esc(x.nickname || "")} · ${esc(x.territory || "")} · ${fmtDate(x.created)}</span></div>
      <p class="fb-text">${esc(x.body || "")}</p>
      ${x.response ? `<div class="response"><b>${t("Antwoord")}</b> <span class="pill">${esc(x.response.state || "")}</span><p>${esc(x.response.body || "")}</p></div>` : ""}
      <form class="form reply" data-id="${esc(x.id)}"><label class="wide"><textarea name="body" maxlength="5970" placeholder="${t("Antwoorden")}…">${esc(x.response?.body || "")}</textarea></label>
        <div class="row wide"><button class="btn primary" type="submit">${t("Antwoorden")}</button>${x.response ? `<button class="btn" type="button" data-del="${esc(x.id)}">${t("Verwijderen")}</button>` : ""}</div></form>
    </div>`).join("") || `<div class="card muted">${t("Geen gegevens in deze periode.")}</div>`}`;
  $("rvSync").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/reviews/sync", {}); } catch (err) { toast(err.message); } viewReviews(); });
  document.querySelectorAll("form.reply").forEach((f) => f.addEventListener("submit", async (e) => {
    e.preventDefault();
    try { await api("POST", "/beheer/reviews/reply", { id: f.dataset.id, body: new FormData(f).get("body") }); toast(t("Verstuurd")); cache = {}; viewReviews(); } catch (err) { toast(err.message); }
  }));
  document.querySelectorAll("[data-del]").forEach((b) => b.addEventListener("click", async () => {
    if (!confirm(t("Verwijderen") + "?")) return;
    try { await api("POST", "/beheer/reviews/delete", { id: b.dataset.del }); toast(t("Klaar")); viewReviews(); } catch (err) { toast(err.message); }
  }));
}

// ------------------------------------------------------------------ TestFlight

async function viewTestflight() {
  const tf = await api("GET", "/beheer/testflight");
  $("view").innerHTML = `
    ${tf.error ? `<div class="banner">${esc(tf.error)}</div>` : ""}
    <div class="grid">${tile("Testers", tf.testers || 0, "TestFlight")}${tile("Groepen", (tf.groups || []).length)}</div>
    <div class="card"><h2>Builds<small>${when(tf.at)}</small></h2>${table([["Versie"], ["Platform"], ["Status"], ["Verloopt"]],
      (tf.builds || []).map((b) => `<tr><td>${esc(b.version || "?")} <span class="muted">(${esc(b.build || "?")})</span></td><td>${esc(b.platform || "")}</td>
        <td>${esc(b.processing || "")}${b.external ? ` · <span class="muted">${esc(b.external)}</span>` : ""}</td>
        <td class="${b.expired ? "bad" : b.daysLeft != null && b.daysLeft <= 7 ? "bad" : ""}">${b.expired ? (EN ? "expired" : "verlopen") : b.daysLeft != null ? `${b.daysLeft} ${EN ? "days" : "dagen"}` : "–"}</td></tr>`))}</div>
    <div class="card"><h2>${t("Groepen")}</h2>${table([["Groepen"], ["Openbare link"]],
      (tf.groups || []).map((g) => `<tr><td>${esc(g.name)} ${g.internal ? '<span class="pill">intern</span>' : ""}</td><td>${g.publicLink ? `<a href="${esc(g.publicLink)}" target="_blank" rel="noopener">${esc(g.publicLink)}</a>` : "–"}</td></tr>`))}
      <div class="row" style="margin-top:12px"><button class="btn" id="tfSync">${t("Nu ophalen")}</button></div></div>`;
  $("tfSync").addEventListener("click", async (e) => { e.target.disabled = true; await api("GET", "/beheer/testflight?force=1").catch((err) => toast(err.message)); viewTestflight(); });
}

// ------------------------------------------------------------------ weekoverzicht en export

async function viewReport() {
  const r = await api("GET", "/beheer/report");
  const c = r.current.current, p = r.current.previous;
  const row = (label, k) => `<tr><td>${esc(label)}</td><td class="num">${num(c[k])}</td><td class="num muted">${num(p[k])}</td>
    <td class="num ${c[k] > p[k] ? "ok" : c[k] < p[k] ? "bad" : ""}">${c[k] === p[k] ? "–" : (c[k] > p[k] ? "+" : "") + num(c[k] - p[k])}</td></tr>`;
  const days = $("range").value;
  const exp = [["daily", EN ? "Per day" : "Per dag"], ["sales", "App Store Connect"], ["android", "Android"], ["pages", t("Paginaweergaven")], ["reviews", t("Reviews")], ["feedback", t("TestFlight-feedback")]];
  $("view").innerHTML = `
    <div class="card"><h2>${t("Weekoverzicht")} ${esc(r.current.week)}<small>${esc(c.from)} – ${esc(c.to)}</small></h2>
      ${table([["Soort"], ["Deze week", "num"], ["Vorige week", "num"], ["", "num"]], [
        row("Downloads (App Store)", "appleDownloads"), row(t("Updates"), "appleUpdates"), row(t("Android-kliks"), "androidClicks"),
        row(EN ? "New Android installs" : "Nieuwe Android-installaties", "androidNew"), row(t("Paginaweergaven"), "pageviews"),
        row(t("Reviews"), "reviews"), row(t("TestFlight-feedback"), "feedback")])}
      <p class="muted">${t("Open feedback")}: ${num(r.current.openFeedback)} · ${t("Reviews zonder antwoord")}: ${num(r.current.unanswered)}</p>
      <p class="muted">${EN ? "Every Monday from 08:00 as a notification in LRbeheer/WeekBeheer" : "Elke maandag vanaf 8:00 als melding in LRbeheer/WeekBeheer"}${r.email ? (EN ? " and by email" : " en per e-mail") : (EN ? " (email: set REPORT_EMAIL)" : " (e-mail: zet REPORT_EMAIL)")}.</p>
      <div class="row"><button class="btn" id="repSend">${t("Nu versturen")}</button></div></div>
    <div class="card"><h2>${t("Exporteren (CSV)")}<small>${days} ${EN ? "days" : "dagen"}</small></h2>
      <div class="row">${exp.map(([k, l]) => `<button class="btn" data-exp="${k}">${esc(l)}</button>`).join("")}</div></div>
    ${r.history.length ? `<div class="card"><h2>${t("Eerdere weken")}</h2>${table([["Versie"], ["Downloads (App Store)", "num"], ["Android-kliks", "num"], ["Paginaweergaven", "num"]],
      r.history.map((h) => `<tr><td>${esc(h.week)}</td><td class="num">${num(h.current.appleDownloads)}</td><td class="num">${num(h.current.androidClicks)}</td><td class="num">${num(h.current.pageviews)}</td></tr>`))}</div>` : ""}`;
  $("repSend").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/report/send", {}); toast(t("Verstuurd")); } catch (err) { toast(err.message); } viewReport(); });
  document.querySelectorAll("[data-exp]").forEach((b) => b.addEventListener("click", async () => {
    try {
      const res = await fetch(`${API}/beheer/export?type=${b.dataset.exp}&days=${days}`, { headers: { authorization: `Bearer ${token}` } });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const blob = await res.blob();
      const name = (res.headers.get("content-disposition") || "").match(/filename="([^"]+)"/)?.[1] || "laadvrij.csv";
      const a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = name; document.body.append(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    } catch (err) { toast(err.message); }
  }));
}

token ? showApp() : showLogin();
