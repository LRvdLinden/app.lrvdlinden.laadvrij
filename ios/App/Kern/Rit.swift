import AVFoundation
import CoreLocation
import MapKit
import SwiftUI

/// Eén rit: van route kiezen tot aankomst. iPhone en CarPlay kijken naar hetzelfde object.
@MainActor @Observable
final class Rit: NSObject, CLLocationManagerDelegate {
    static let shared = Rit()
    enum Fase: Equatable { case uit, zoeken, kiezen, rijden, er, fout(String) }
    struct Voorstel: Identifiable { enum Soort { case sneller, vol }; let id = UUID(); let soort: Soort; let kop: String, tekst: String, ja: String, nee: String; var route: NaviRoute?; var paal: Paal?; var tot: Date? }

    private(set) var fase: Fase = .uit
    private(set) var doel: Plek?
    private(set) var paal: Paal?
    private(set) var routes: [NaviRoute] = []
    private(set) var verkeerIn: [String] = []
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
    var stil = UserDefaults.standard.bool(forKey: "navi.stil") { didSet { UserDefaults.standard.set(stil, forKey: "navi.stil"); if stil { stem.stop() } } }
    var overzicht = false

    @ObservationIgnored private let gps = CLLocationManager()
    @ObservationIgnored private let stem = Stem()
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
                routes = a.routes; verkeerIn = a.verkeerIn; keuze = 0; zet(0); fase = .kiezen
            } catch { if !Task.isCancelled { fase = .fout("Er is nu geen route te vinden. Controleer je internet en probeer het opnieuw.") } }
        }
    }
    private var vers: Bool { laatsteFix.map { $0.timestamp.timeIntervalSinceNow > -20 && $0.horizontalAccuracy < 150 } ?? false }
    func start() {
        guard fase == .kiezen, route != nil else { return }
        fase = .rijden; overzicht = false; laatsteVerkeer = .now; laatsteAnders = .now
        gps.allowsBackgroundLocationUpdates = true; gps.showsBackgroundLocationIndicator = true
        UIApplication.shared.isIdleTimerDisabled = true
        if let s = huidig, let h = route?.stappen.first { zeg("Rijd \(NaviTekst.gesproken(Double(h.m))) door. \(s.zin).") }
        klok?.cancel(); klok = Task { [weak self] in while !Task.isCancelled { try? await Task.sleep(for: .seconds(5)); await self?.tik() } }
        volg()
    }
    func stop() {
        haal?.cancel(); klok?.cancel(); stem.stop(); gps.stopUpdatingLocation(); gps.allowsBackgroundLocationUpdates = false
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

    private func vraag(_ hier: CLLocation, naar: Plek? = nil) async throws -> NaviAntwoord {
        struct Body: Encodable { let van: [Double], naar: [Double], koers: Int? }
        guard let d = naar ?? doel else { throw CancellationError() }
        return try await stuur("navi", Body(van: [hier.coordinate.latitude, hier.coordinate.longitude], naar: [d.lat, d.lon], koers: hier.speed > 3 && hier.course >= 0 ? Int(hier.course) : nil))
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
        if let p = paal ?? doel.flatMap({ Staat.shared.status[$0.id] }), Date.now.timeIntervalSince(laatstePaal) > 60 { laatstePaal = .now; await controleer(p) }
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
            ernaast = 0; op = max(r.op, op - 60); plek = r.punt; koers = r.koers
        } else {
            plek = p.coordinate; if rijdt { koers = p.course }
            ernaast += 1
            if fase == .rijden, ernaast >= 4, rijdt, Date.now.timeIntervalSince(laatsteZoek) > 10 { herbereken() }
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
        restSeconden = Int(Double(hier.s) * deel + route.stappen.dropFirst(stap).reduce(0) { $0 + Double($1.s) } + files) + appleExtra
        let i = max(0, spoor.index(op) - 1), l = route.limiet.last { $0.first ?? 0 <= i }?.last ?? 0
        // een matrixbord van de laatste 1500 meter gaat voor het vaste bord
        let bord = route.verkeer.last { $0.limiet != nil && Double($0.op) <= op && op - Double($0.op) < 1500 }?.limiet
        limiet = bord ?? (l > 0 ? l : nil)
        straks = komend.first { $0.soort != "snelheid" && Double($0.op) - op < 5000 }
        guard fase == .rijden else { return }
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
            if totStap > (n + 1 < mom.count ? mom[n + 1] * 1.15 : 0) { zeg("Over \(NaviTekst.gesproken(totStap)), \(s.zin.kleineLetter)." + (baan.map { " \($0)." } ?? "")) }
            break
        }
        vorigTot = totStap
        for x in komend where ["file", "ongeval", "pech", "obstakel", "kruis", "dicht"].contains(x.soort) {
            let d = Double(x.op) - op; if d > max(600, snelheid * 15) { break }
            guard d > 100, gezegd.insert("v" + x.id).inserted else { continue }
            zeg("Let op. Over \(NaviTekst.gesproken(d)), \(NaviTekst.melding(x).kleineLetter)."); break
        }
    }
    private func zeg(_ t: String) { if !stil { stem.zeg(t) } }

    #if DEBUG
    /// Voor schermafbeeldingen en de proefrit in de simulator.
    func demo(_ r: [NaviRoute], doel d: Plek, paal p: Paal?, op m: Double, rijden: Bool, kmu: Double = 96) {
        stop(); doel = d; paal = p; routes = r; verkeerIn = ["NL"]; stil = true; fase = .kiezen; laatsteFix = nil; keuze = 0; zet(0); guard rijden, let spoor else { return }
        laatstePaal = .distantFuture; laatsteVerkeer = .distantFuture; fase = .rijden; op = m; plek = spoor.plek(m); koers = Spoor.koers(spoor.plek(m), spoor.plek(m + 15)); snelheid = kmu; stap = 1; reken()
    }
    func demoVoorstel(_ v: Voorstel) { voorstel = v }
    #endif
}

extension String { var kleineLetter: String { prefix(1).lowercased() + dropFirst() } }

/// Leest aanwijzingen voor en zet muziek of een podcast even zachter.
private final class Stem: NSObject, AVSpeechSynthesizerDelegate {
    private let s = AVSpeechSynthesizer()
    private lazy var taal = AVSpeechSynthesisVoice.speechVoices().filter { $0.language == "nl-NL" }.max { $0.quality.rawValue < $1.quality.rawValue } ?? AVSpeechSynthesisVoice(language: "nl-NL")
    override init() { super.init(); s.delegate = self }
    func zeg(_ t: String) {
        let a = AVAudioSession.sharedInstance()
        try? a.setCategory(.playback, mode: .voicePrompt, options: [.duckOthers, .interruptSpokenAudioAndMixWithOthers]); try? a.setActive(true)
        let u = AVSpeechUtterance(string: t); u.voice = taal; u.prefersAssistiveTechnologySettings = false
        if s.isSpeaking { s.stopSpeaking(at: .word) }
        s.speak(u)
    }
    func stop() { s.stopSpeaking(at: .immediate); klaar() }
    private func klaar() { if !s.isSpeaking { try? AVAudioSession.sharedInstance().setActive(false, options: .notifyOthersOnDeactivation) } }
    func speechSynthesizer(_ x: AVSpeechSynthesizer, didFinish u: AVSpeechUtterance) { klaar() }
}
