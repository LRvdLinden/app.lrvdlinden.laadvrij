import AVFoundation
import CoreLocation
import MapKit
import SwiftUI

/// Eén rit: van route kiezen tot aankomst. iPhone en CarPlay kijken naar hetzelfde object.
@MainActor @Observable
final class Rit: NSObject, CLLocationManagerDelegate {
    static let shared = Rit()
    enum Fase: Equatable { case uit, zoeken, kiezen, rijden, er, fout(String) }
    struct Voorstel: Identifiable { enum Soort { case sneller, vol, laden }; let id = UUID(); let soort: Soort; let kop: String, tekst: String, ja: String, nee: String; var route: NaviRoute?; var paal: Paal?; var tot: Date?; var stops: [Laadstop]? = nil }
    /// Haal je het met je accu, en zo nee: waar laad je bij.
    enum Bereik { case rekent, haalt(Double), stops(Reisplan), niet, geenGegevens }

    private(set) var fase: Fase = .uit
    private(set) var doel: Plek?
    private(set) var paal: Paal?
    private(set) var routes: [NaviRoute] = []
    private(set) var verkeerIn: [String] = []
    /// Per route of je accu het haalt; leeg zonder gekozen auto.
    private(set) var bereik: [Int: Bereik] = [:]
    /// Accu op dit moment in procent, zoals je bij vertrek opgaf.
    var accu: Double = Winkel.lees("reis.start") ?? 80 { didSet { if accu != oldValue { Winkel.zet("reis.start", accu); if fase == .kiezen { plan() } } } }
    /// De laadstops die nog komen.
    private(set) var stops: [Laadstop] = []
    private(set) var bijStop: Laadstop?
    private(set) var accuNu: Double?
    var keuze = 0 { didSet { if fase == .kiezen { zet(keuze) } } }
    private(set) var route: NaviRoute?
    @ObservationIgnored private(set) var spoor: Spoor?
    /// Telt op bij elke nieuwe lijn, zodat de kaart weet wanneer hij opnieuw moet tekenen.
    private(set) var versie = 0
    private(set) var verkeerVersie = 0

    private(set) var op = 0.0                 // meters vanaf het begin van de route
    private(set) var plek: CLLocationCoordinate2D?
    private(set) var koers = 0.0
    private(set) var snelheid = 0.0           // km/u
    private(set) var stap = 1                 // de eerstvolgende handeling
    private(set) var totStap = 0.0
    private(set) var restMeters = 0.0
    private(set) var restSeconden = 0
    private(set) var limiet: Int?
    private(set) var straks: NaviMelding?     // het eerste dat eraan komt
    private(set) var zoekt = false
    private(set) var voorstel: Voorstel?
    /// Stem aan of uit staat bij de instellingen; hier als snelle weg voor de knoppen.
    var stil: Bool { get { NaviInstellingen.shared.stil } set { NaviInstellingen.shared.stil = newValue } }
    private(set) var gepauzeerd = false
    func pauzeer() { gepauzeerd = true }
    func hervat() { gepauzeerd = false }
    func voegStopToe(_ p: Plek) {}
    func slaStopOver() {}
    func meld(_ s: MeldSoort) async -> Bool { false }
    func terugNaarAuto() { if let p = Plaatsen.shared.parkeerplek { begin(p) } }
    var overzicht = false

    @ObservationIgnored private let gps = CLLocationManager()
    @ObservationIgnored private let stem = Stem.shared
    @ObservationIgnored private var klok: Task<Void, Never>?
    @ObservationIgnored private var haal: Task<Void, Never>?
    @ObservationIgnored private var gezegd: Set<String> = []
    @ObservationIgnored private var vorigTot = Double.infinity
    @ObservationIgnored private var ernaast = 0
    @ObservationIgnored private var laatsteZoek = Date.distantPast
    @ObservationIgnored private var laatsteVerkeer = Date.distantPast
    @ObservationIgnored private var laatsteAnders = Date.distantPast
    @ObservationIgnored private var laatstePaal = Date.distantPast
    @ObservationIgnored private var volGemeld: Set<String> = []
    @ObservationIgnored private var appleExtra = 0
    @ObservationIgnored private var laatsteFix: CLLocation?
    @ObservationIgnored private var planTaak: Task<Void, Never>?
    @ObservationIgnored private var laders: [String: [Snellader]] = [:]      // per routelijn
    @ObservationIgnored private var langs: [Snellader] = []
    @ObservationIgnored private var accuTik = Date.distantPast

    override init() {
        super.init(); gps.delegate = self; gps.desiredAccuracy = kCLLocationAccuracyBestForNavigation; gps.activityType = .automotiveNavigation; gps.pausesLocationUpdatesAutomatically = false
    }

    var bezig: Bool { fase != .uit }
    var huidig: NaviStap? { route.flatMap { $0.stappen.indices.contains(stap) ? $0.stappen[stap] : $0.stappen.last } }
    var daarna: NaviStap? { route.flatMap { $0.stappen.indices.contains(stap + 1) ? $0.stappen[stap + 1] : nil } }
    var aankomst: Date { .now.addingTimeInterval(Double(restSeconden)) }
    var vertraagd: Bool { komend.contains { $0.soort == "file" } }
    /// Files en meldingen die nog komen.
    var komend: [NaviMelding] { (route?.verkeer ?? []).filter { Double($0.op + ($0.lengte ?? 0)) > op } }

    // MARK: Beginnen en stoppen

    func begin(_ p: Plek) {
        stop(); doel = p; paal = Staat.shared.status[p.id]; fase = .zoeken
        if gps.authorizationStatus == .notDetermined { gps.requestWhenInUseAuthorization() } else { gps.startUpdatingLocation() }
        haal = Task {
            for _ in 0..<40 where !vers && !Task.isCancelled { try? await Task.sleep(for: .milliseconds(300)); if [.denied, .restricted].contains(gps.authorizationStatus) { fase = .fout("Laadvrij heeft je locatie nodig om te navigeren. Zet die aan bij Instellingen."); return } }
            guard !Task.isCancelled else { return }
            guard let hier = laatsteFix else { fase = .fout("We kunnen je locatie niet vinden. Probeer het buiten nog eens."); return }
            do {
                let a = try await vraag(hier); guard !Task.isCancelled, fase == .zoeken else { return }
                routes = a.routes; verkeerIn = a.verkeerIn; keuze = 0; zet(0); fase = .kiezen; plan()
            } catch { if !Task.isCancelled { fase = .fout("Er is nu geen route te vinden. Controleer je internet en probeer het opnieuw.") } }
        }
    }
    private var vers: Bool { laatsteFix.map { $0.timestamp.timeIntervalSinceNow > -20 && $0.horizontalAccuracy < 150 } ?? false }
    func start() {
        guard fase == .kiezen, route != nil else { return }
        accuNu = Staat.shared.auto == nil ? nil : accu
        if case .stops(let p)? = bereik[keuze], let h = laatsteFix {
            fase = .zoeken
            haal = Task {
                guard let a = try? await vraag(h, via: p.stops), !Task.isCancelled, let r = a.routes.first else { if !Task.isCancelled { fase = .kiezen }; return }
                stops = p.stops; langs = p.langs.map(\.lader); verkeerIn = a.verkeerIn; neem(r); fase = .kiezen; vertrek()
            }
            return
        }
        vertrek()
    }
    private func vertrek() {
        fase = .rijden; overzicht = false; laatsteVerkeer = .now; laatsteAnders = .now
        gps.allowsBackgroundLocationUpdates = true; gps.showsBackgroundLocationIndicator = true
        UIApplication.shared.isIdleTimerDisabled = true
        if let s = huidig, let h = route?.stappen.first { zeg("Rijd \(NaviTekst.gesproken(Double(h.m))) door. \(s.zin).") }
        klok?.cancel(); klok = Task { [weak self] in while !Task.isCancelled { try? await Task.sleep(for: .seconds(5)); await self?.tik() } }
        volg()
    }
    func stop() {
        haal?.cancel(); klok?.cancel(); planTaak?.cancel(); bereik = [:]; stops = []; bijStop = nil; accuNu = nil; laders = [:]; langs = []; stem.stop(); gps.stopUpdatingLocation(); gps.allowsBackgroundLocationUpdates = false
        UIApplication.shared.isIdleTimerDisabled = false
        fase = .uit; routes = []; route = nil; spoor = nil; voorstel = nil; op = 0; stap = 1; gezegd = []; volGemeld = []; ernaast = 0; vorigTot = .infinity; zoekt = false; straks = nil; paal = nil; appleExtra = 0; laatstePaal = .distantPast; snelheid = 0; versie += 1
    }

    private func zet(_ i: Int) { guard routes.indices.contains(i) else { return }; neem(routes[i]) }
    private func neem(_ r: NaviRoute) {
        route = r; spoor = Spoor(r); op = 0; stap = min(1, r.stappen.count - 1); vorigTot = .infinity; ernaast = 0; appleExtra = 0
        gezegd = gezegd.filter { !$0.hasPrefix("s") }; versie += 1; verkeerVersie += 1
        if let p = laatsteFix { verwerk(p) } else { reken() }
    }

    // MARK: Server

    private func vraag(_ hier: CLLocation, naar: Plek? = nil, via: [Laadstop]? = nil) async throws -> NaviAntwoord {
        struct Body: Encodable { let van: [Double], naar: [Double], koers: Int?, via: [[Double]] }
        guard let d = naar ?? doel else { throw CancellationError() }
        return try await stuur("navi", Body(van: [hier.coordinate.latitude, hier.coordinate.longitude], naar: [d.lat, d.lon], koers: hier.speed > 3 && hier.course >= 0 ? Int(hier.course) : nil, via: (via ?? stops).map { [$0.lader.lat, $0.lader.lon] }))
    }
    private func stuur<T: Decodable>(_ pad: String, _ b: some Encodable) async throws -> T {
        var r = URLRequest(url: Laadvrij.api.appending(path: pad), timeoutInterval: 40); r.httpMethod = "POST"
        r.setValue("application/json", forHTTPHeaderField: "Content-Type"); r.httpBody = try JSONEncoder().encode(b)
        return try JSONDecoder().decode(T.self, from: await Net.haal(r))
    }

    /// Elke paar seconden: is er nieuw verkeer, is de paal nog vrij, loopt een voorstel af?
    private func tik() async {
        guard fase == .rijden, let route, let spoor else { return }
        if let v = voorstel, let t = v.tot, t < .now { neemVoorstel() }
        if Date.now.timeIntervalSince(laatsteVerkeer) > 120 {
            laatsteVerkeer = .now
            struct Body: Encodable { let lijn: String, wegen: [String], landen: [String] }
            let van = op, stuk = spoor.stuk(van, min(spoor.lengte, van + 150_000)), n = versie
            if stuk.count > 1, let v: NaviVerkeer = try? await stuur("navi/verkeer", Body(lijn: Spoor.lijn(stuk), wegen: route.wegen, landen: route.landen)), n == versie, fase == .rijden {
                var r = route; r.verkeer = v.verkeer.map { var x = $0; x.op += Int(van); return x }; r.vertraging = v.vertraging
                self.route = r; verkeerIn = v.verkeerIn; verkeerVersie += 1; reken()
                if v.vertraging >= 240 || v.verkeer.contains(where: { $0.soort == "dicht" }) { await zoekSneller() }
            }
            if Set(route.landen).subtracting(verkeerIn).isEmpty == false { await appleTijd() }
        }
        if Date.now.timeIntervalSince(accuTik) > 120 { accuTik = .now; await bewaakAccu() }
        if let s = stops.first { if Date.now.timeIntervalSince(laatstePaal) > 60, s.lader.vrij >= 0 { laatstePaal = .now; await controleer(s) } }
        else if let p = paal ?? doel.flatMap({ Staat.shared.status[$0.id] }), Date.now.timeIntervalSince(laatstePaal) > 60 { laatstePaal = .now; await controleer(p) }
    }

    /// In landen zonder open verkeersgegevens weet Apple Kaarten wel hoe druk het is: dan klopt de aankomsttijd toch.
    private func appleTijd() async {
        guard let h = laatsteFix, let d = doel else { return }
        let q = MKDirections.Request(); q.source = MKMapItem(placemark: MKPlacemark(coordinate: h.coordinate)); q.destination = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: d.lat, longitude: d.lon))); q.transportType = .automobile
        guard let e = try? await MKDirections(request: q).calculateETA() else { return }
        appleExtra = 0; reken(); appleExtra = max(0, min(7200, Int(e.expectedTravelTime) - restSeconden)); reken()
    }

    private func zoekSneller() async {
        guard voorstel == nil, let h = laatsteFix, Date.now.timeIntervalSince(laatsteAnders) > 180 else { return }
        laatsteAnders = .now; let n = versie
        guard let a = try? await vraag(h), n == versie, fase == .rijden, let b = a.routes.first else { return }
        let winst = restSeconden - b.totaal; guard winst >= 180 else { return }
        let min = Int((Double(winst) / 60).rounded()), auto = UserDefaults.standard.object(forKey: "navi.omrijden") as? Bool ?? true
        let via = b.via.isEmpty ? "" : "Via \(b.via). "
        voorstel = Voorstel(soort: .sneller, kop: "\(min) minuten sneller", tekst: via + (auto ? "We rijden zo om, tenzij je blijft." : "Wil je omrijden?"), ja: "Rijd om", nee: "Blijf op deze route", route: b, tot: auto ? .now.addingTimeInterval(20) : nil)
        zeg("Er is een snellere route. Die scheelt \(min) minuten.")
    }
    private func controleer(_ p: Paal) async {
        guard let nu = try? await Net.paal(p.plek), fase == .rijden else { return }
        paal = nu
        guard !nu.isVrij, nu.totaal > 0, voorstel == nil, volGemeld.insert(nu.id).inserted, let l = try? await Net.rond(nu.lat, nu.lon, straal: 1500) else { return }
        let filter = Staat.shared.filter
        guard let a = l.first(where: { $0.isVrij && $0.id != nu.id && filter.past($0) && (nu.maxKw < 50 || $0.maxKw >= 50) }) else { zeg("Je laadpaal is nu vol."); return }
        voorstel = Voorstel(soort: .vol, kop: "\(nu.naam) is nu vol", tekst: "\(a.naam) heeft \(a.vrij) van \(a.totaal) plekken vrij, \(NaviTekst.afstand(meters(nu.lat, nu.lon, a.lat, a.lon))) verderop.", ja: "Rijd erheen", nee: "Blijf bij \(nu.naam)", paal: a)
        zeg("Je laadpaal is nu vol. In de buurt is nog plek bij \(a.naam).")
    }
    func neemVoorstel() {
        guard let v = voorstel else { return }; voorstel = nil
        if let l = v.stops { stops = l; laatstePaal = .now; herbereken(); return }
        if let r = v.route { neem(r); if let s = huidig { zeg("Nieuwe route. Over \(NaviTekst.gesproken(totStap)), \(s.zin.kleineLetter).") } }
        if let p = v.paal { doel = p.plek; paal = p; laatstePaal = .now; herbereken() }
    }
    func wijsAf() { if voorstel?.soort == .sneller { laatsteAnders = .now.addingTimeInterval(600) }; voorstel = nil }

    private func herbereken() {
        guard !zoekt, let h = laatsteFix else { return }
        zoekt = true; laatsteZoek = .now
        haal = Task {
            defer { zoekt = false }
            if let a = try? await vraag(h), !Task.isCancelled, fase == .rijden, let r = a.routes.first {
                verkeerIn = a.verkeerIn; neem(r); laatsteVerkeer = .now
                if let s = huidig { zeg("Over \(NaviTekst.gesproken(totStap)), \(s.zin.kleineLetter).") }
            }
        }
    }

    // MARK: Accu en laadstops

    private func reisvraag(_ start: Double) -> ReisVraag? {
        guard let a = Staat.shared.auto, a.kWh > 0 else { return nil }
        let r = Reisplanner.shared; return ReisVraag(auto: a, start: start, aankomst: r.aankomst, minKW: r.minKW, kou: r.kou, aanbieders: r.aanbieders)
    }
    /// Rekent voor elke route uit of je het haalt en waar je het snelst bijlaadt.
    func plan() {
        planTaak?.cancel(); guard let q = reisvraag(accu) else { bereik = [:]; return }
        for (i, r) in routes.enumerated() { let over = q.start - Double(r.m) / 1000 / q.kmPerProcent; bereik[i] = over >= q.aankomst ? .haalt(over) : .rekent }
        planTaak = Task {
            try? await Task.sleep(for: .milliseconds(250))
            for (i, r) in routes.enumerated() { if case .rekent? = bereik[i] { let b = await reken(r, q); if Task.isCancelled { return }; bereik[i] = b } }
        }
    }
    private func reken(_ r: NaviRoute, _ q: ReisVraag) async -> Bereik {
        let dun = Self.dun(Spoor.uit(r.lijn).map { Punt(lat: $0.latitude, lon: $0.longitude) })
        if laders[r.lijn] == nil { guard let l = try? await Net.laders(langs: dun, stekker: q.auto.stekker) else { return .geenGegevens }; laders[r.lijn] = l }
        let l = laders[r.lijn] ?? [], km = Double(r.m) / 1000, min = Double(r.totaal) / 60
        let p = await Task.detached(priority: .userInitiated) { () -> Reisplan? in
            if let p = Planner.plan(dun, km: km, minuten: min, laders: l, vraag: q) { return p }
            var ruim = q; ruim.minKW = 50; ruim.aanbieders = []      // liever een tragere lader dan stilstaan
            return Planner.plan(dun, km: km, minuten: min, laders: l, vraag: ruim)
        }.value
        return p.map { $0.stops.isEmpty ? .haalt($0.over) : .stops($0) } ?? .niet
    }
    /// Een punt per 250 meter is genoeg om laders te zoeken, ook op een rit van 1500 km.
    nonisolated static func dun(_ p: [Punt]) -> [Punt] {
        guard var v = p.first, let e = p.last else { return p }; var u = [v]
        for x in p where meters(v.lat, v.lon, x.lat, x.lon) > 250 { u.append(x); v = x }
        if u.last != e { u.append(e) }; return u
    }
    /// Percentage bij aankomst op de volgende laadstop of de bestemming.
    var accuStraks: Double? {
        guard let a = accuNu, let q = reisvraag(a) else { return nil }
        let s = route?.stappen.indices.dropFirst(stap).first { route?.stappen[$0].soort == "laadstop" }.flatMap { spoor?.stapOp[$0] }
        return a - max(0, (s ?? spoor?.lengte ?? op) - op) / 1000 / q.kmPerProcent
    }
    /// Omweg, tegenvaller of stop overgeslagen: op tijd zeggen dat er bijgeladen moet worden.
    private func bewaakAccu() async {
        guard voorstel == nil, bijStop == nil, stops.isEmpty, let a = accuNu, let n = accuStraks, n < 7, let r = route, let s = spoor, let q = reisvraag(a), gezegd.insert("accu\(versie)").inserted else { return }
        var rest = r; rest = NaviRoute(m: Int(restMeters), s: restSeconden, lijn: Spoor.lijn(s.stuk(op, s.lengte)), stappen: [], limiet: [], wegen: r.wegen, landen: r.landen, via: r.via, verkeer: [], vertraging: 0)
        guard case .stops(let p) = await reken(rest, q), fase == .rijden, voorstel == nil, let e = p.stops.first else { return }
        langs = p.langs.map(\.lader)
        voorstel = Voorstel(soort: .laden, kop: "Laadstop nodig", tekst: "Met je accu haal je de bestemming niet. Laad \(Int(e.minuten.rounded(.up))) minuten bij \(e.lader.naam).", ja: "Rijd erlangs", nee: "Niet nodig", stops: p.stops)
        zeg("Je accu is niet genoeg voor deze rit. Er is een snellader bij \(e.lader.naam).")
    }
    /// Is de volgende laadstop vol? Dan een andere, die je met je accu ook haalt.
    private func controleer(_ s: Laadstop) async {
        guard let nu = try? await Net.paal(Plek(id: s.id, naam: s.lader.naam, lat: s.lader.lat, lon: s.lader.lon)), fase == .rijden, !nu.isVrij, nu.totaal > 0, voorstel == nil, volGemeld.insert(s.id).inserted, let auto = Staat.shared.auto else { return }
        let l = langs.filter { $0.id != s.id && $0.vrij != 0 && Double($0.kW(auto.stekker)) >= Double(s.lader.kW(auto.stekker)) * 0.5 && meters($0.lat, $0.lon, s.lader.lat, s.lader.lon) < 20_000 }.sorted { meters($0.lat, $0.lon, s.lader.lat, s.lader.lon) < meters($1.lat, $1.lon, s.lader.lat, s.lader.lon) }
        for x in l.prefix(4) {
            if x.vrij >= 0, let p = try? await Net.paal(Plek(id: x.id, naam: x.naam, lat: x.lat, lon: x.lon)), !p.isVrij { continue }
            guard fase == .rijden, voorstel == nil else { return }
            var n = stops; n[0] = Laadstop(lader: x, km: s.km, van: s.van, tot: s.tot, minuten: auto.laadtijd(van: s.van, tot: s.tot, kW: Double(x.kW(auto.stekker))))
            voorstel = Voorstel(soort: .laden, kop: "\(s.lader.naam) is nu vol", tekst: "Laad bij \(x.naam), \(x.aanbieder), \(x.kW(auto.stekker)) kW.", ja: "Rijd erheen", nee: "Blijf bij \(s.lader.naam)", stops: n)
            zeg("Je laadstop is nu vol. We hebben een andere gevonden: \(x.naam)."); return
        }
    }

    // MARK: Volgen

    nonisolated func locationManager(_ m: CLLocationManager, didUpdateLocations l: [CLLocation]) { if let p = l.last { Task { @MainActor in self.verwerk(p) } } }
    nonisolated func locationManager(_ m: CLLocationManager, didFailWithError e: Error) {}
    nonisolated func locationManagerDidChangeAuthorization(_ m: CLLocationManager) { let s = m.authorizationStatus; Task { @MainActor in if self.fase == .zoeken, s == .authorizedWhenInUse || s == .authorizedAlways { self.gps.startUpdatingLocation() } } }

    private func verwerk(_ p: CLLocation) {
        guard p.horizontalAccuracy >= 0, p.horizontalAccuracy < 200 else { return }
        laatsteFix = p; snelheid = max(0, p.speed) * 3.6
        guard let spoor, fase == .rijden || fase == .kiezen else { plek = p.coordinate; return }
        let rijdt = p.speed > 3 && p.course >= 0
        guard let r = spoor.raak(p.coordinate, koers: rijdt ? p.course : nil, vanaf: op, venster: op == 0 ? 5000 : 2000) else { return }
        let marge = max(40, min(90, p.horizontalAccuracy * 1.3))
        if r.naast <= marge {
            ernaast = 0; let vorig = op; op = max(r.op, op - 60)
            if fase == .rijden, op > vorig, op - vorig < 3000, let a = accuNu, let q = reisvraag(a) { accuNu = max(0, a - (op - vorig) / 1000 / q.kmPerProcent) }
            plek = r.punt; koers = r.koers
        } else {
            plek = p.coordinate; if rijdt { koers = p.course }
            ernaast += 1
            if fase == .rijden, bijStop == nil, ernaast >= 4, rijdt, Date.now.timeIntervalSince(laatsteZoek) > 10 { herbereken() }
        }
        reken()
    }
    private func volg() { if let p = laatsteFix { verwerk(p) } }

    private func reken() {
        guard let route, let spoor else { return }
        let vorige = stap
        while stap < route.stappen.count - 1, spoor.stapOp[stap] < op + 8 { stap += 1 }
        if stap != vorige { vorigTot = .infinity }
        totStap = max(0, spoor.stapOp[min(stap, spoor.stapOp.count - 1)] - op)
        restMeters = max(0, spoor.lengte - op)
        let hier = route.stappen[max(0, stap - 1)], deel = hier.m > 0 ? min(1, totStap / Double(hier.m)) : 0
        let files = route.verkeer.reduce(0.0) { t, x in
            guard let v = x.vertraging, let l = x.lengte, l > 0 else { return t }
            return t + Double(v) * max(0, min(1, (Double(x.op + l) - op) / Double(l)))
        }
        restSeconden = Int(Double(hier.s) * deel + route.stappen.dropFirst(stap).reduce(0) { $0 + Double($1.s) } + files) + appleExtra + stops.reduce(0) { $0 + Int($1.minuten * 60) + 300 }
        let i = max(0, spoor.index(op) - 1), l = route.limiet.last { $0.first ?? 0 <= i }?.last ?? 0
        // een matrixbord van de laatste 1500 meter gaat voor het vaste bord
        let bord = route.verkeer.last { $0.limiet != nil && Double($0.op) <= op && op - Double($0.op) < 1500 }?.limiet
        limiet = bord ?? (l > 0 ? l : nil)
        straks = komend.first { $0.soort != "snelheid" && Double($0.op) - op < 5000 }
        guard fase == .rijden else { return }
        if let s = stops.first, let p = laatsteFix, p.distance(from: CLLocation(latitude: s.lader.lat, longitude: s.lader.lon)) < 90, snelheid < 15 {
            bijStop = s; stops.removeFirst(); accuNu = max(accuNu ?? s.van, s.tot); laatstePaal = .now
            zeg("Je bent bij de laadstop. Laad tot \(Int(s.tot.rounded(.up))) procent. Dat duurt ongeveer \(Int(s.minuten.rounded(.up))) minuten.")
        }
        if let s = bijStop, let p = laatsteFix, p.distance(from: CLLocation(latitude: s.lader.lat, longitude: s.lader.lon)) > 250 { bijStop = nil }
        if bijStop != nil { return }
        if restMeters < 35 || (stap == route.stappen.count - 1 && restMeters < 60 && snelheid < 12) { fase = .er; klok?.cancel(); zeg(paal == nil ? "Je bent er." : "Je bent er. De laadpaal is vlakbij."); gps.allowsBackgroundLocationUpdates = false; UIApplication.shared.isIdleTimerDisabled = false; return }
        spreek(route)
    }

    private func spreek(_ r: NaviRoute) {
        guard let s = huidig else { return }
        let mom = NaviTekst.momenten(snelheid)
        for (n, m) in mom.enumerated() where vorigTot > m && totStap <= m {
            let k = "s\(stap).\(n)"; guard gezegd.insert(k).inserted else { continue }
            if n == mom.count - 1 { zeg(s.zin + "."); break }
            let baan = n == 1 ? s.stroken.flatMap(NaviTekst.stroken) : nil
            if totStap > (n + 1 < mom.count ? mom[n + 1] * (vorigTot == .infinity ? 1.9 : 1.15) : 0) { zeg("Over \(NaviTekst.gesproken(totStap)), \(s.zin.kleineLetter)." + (baan.map { " \($0)." } ?? "")) }
            break
        }
        vorigTot = totStap
        for x in komend where ["file", "ongeval", "pech", "obstakel", "kruis", "dicht"].contains(x.soort) {
            let d = Double(x.op) - op; if d > max(600, snelheid * 15) { break }
            guard d > 100, gezegd.insert("v" + x.id).inserted else { continue }
            zeg("Let op. Over \(NaviTekst.gesproken(d)), \(NaviTekst.melding(x).kleineLetter)."); break
        }
    }
    private func zeg(_ t: String, waarschuwing: Bool = false) { stem.zeg(t, waarschuwing: waarschuwing) }

    #if DEBUG
    /// Voor schermafbeeldingen en de proefrit in de simulator.
    func demo(_ r: [NaviRoute], doel d: Plek, paal p: Paal?, op m: Double, rijden: Bool, kmu: Double = 96) {
        stop(); doel = d; paal = p; routes = r; verkeerIn = ["NL"]; stil = true; fase = .kiezen; laatsteFix = nil; keuze = 0; zet(0); guard rijden, let spoor else { return }
        laatstePaal = .distantFuture; laatsteVerkeer = .distantFuture; fase = .rijden; op = m; plek = spoor.plek(m); koers = Spoor.koers(spoor.plek(m), spoor.plek(m + 15)); snelheid = kmu; stap = 1; reken()
    }
    func demoBereik(_ b: [Int: Bereik]) { planTaak?.cancel(); bereik = b; versie += 1 }
    func demoVoorstel(_ v: Voorstel) { voorstel = v }
    #endif
}

extension String { var kleineLetter: String { prefix(1).lowercased() + dropFirst() } }

/// Leest aanwijzingen voor en zet muziek of een podcast even zachter. De rit en Meerijden delen dezelfde stem.
@MainActor
final class Stem: NSObject {
    static let shared = Stem()
    private let s = AVSpeechSynthesizer()
    private lazy var taal = AVSpeechSynthesisVoice.speechVoices().filter { $0.language == "nl-NL" }.max { $0.quality.rawValue < $1.quality.rawValue } ?? AVSpeechSynthesisVoice(language: "nl-NL")
    override init() { super.init(); s.delegate = self }
    /// Een waarschuwing klinkt ook als je alleen waarschuwingen wilt horen.
    func zeg(_ t: String, waarschuwing: Bool = false) {
        let i = NaviInstellingen.shared
        guard !i.stil, waarschuwing || !i.alleenWaarschuwen else { return }
        let a = AVAudioSession.sharedInstance()
        try? a.setCategory(.playback, mode: .voicePrompt, options: [.duckOthers, .interruptSpokenAudioAndMixWithOthers]); try? a.setActive(true)
        let u = AVSpeechUtterance(string: t); u.voice = taal; u.volume = i.volume.sterkte; u.prefersAssistiveTechnologySettings = false
        if s.isSpeaking { s.stopSpeaking(at: .word) }
        s.speak(u)
    }
    func stop() { s.stopSpeaking(at: .immediate); klaar() }
    private func klaar() { if !s.isSpeaking { try? AVAudioSession.sharedInstance().setActive(false, options: .notifyOthersOnDeactivation) } }
}
extension Stem: AVSpeechSynthesizerDelegate {
    nonisolated func speechSynthesizer(_ x: AVSpeechSynthesizer, didFinish u: AVSpeechUtterance) { Task { @MainActor in self.klaar() } }
}
