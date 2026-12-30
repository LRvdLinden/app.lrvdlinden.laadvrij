import ActivityKit
import CoreLocation
import MapKit
import SwiftUI
import UserNotifications
import WatchConnectivity
import WidgetKit

enum Tab: Hashable { case paal, kaart, reis, meldingen, instellingen }

struct Reis { let paal: String; let lijn: MKPolyline; let minuten: Int; let meters: Double }

@MainActor @Observable
final class Staat {
    static let shared = Staat()

    var tab: Tab = .paal
    private(set) var favorieten: [Plek] = Winkel.favorieten
    private(set) var groepen: [PaalGroep] = Winkel.groepen
    /// Wat er op Mijn paal openstaat: het id van een vaste paal of van een groep.
    var mijn: String?
    private(set) var recent: [Plek] = Winkel.lees("palen.recent") ?? []
    private(set) var wacht: Wacht? = Winkel.lees("palen.wacht")
    private(set) var passen: [Pas] = Winkel.passen
    var voorkeuren: Voorkeuren = Winkel.lees("meldingen.voorkeuren") ?? Voorkeuren() { didSet { Winkel.zet("meldingen.voorkeuren", voorkeuren); stuur() } }

    var status: [String: Paal] = [:]
    var tarieven: [String: Tarief] = [:]
    var drukte: [String: Drukte] = [:]
    var storingen: [String: Storing] = [:]
    /// De auto van de gebruiker; blijft op dit toestel.
    var auto: Auto? = Winkel.lees("auto.mijn") { didSet { Winkel.zet("auto.mijn", auto) } }
    var nabij: [Paal] = []
    var fout: String?
    var laden = false

    // Kaart
    var palen: [Paal] = []
    var teVer = true
    var gekozen: Paal?
    var bladOpen = false
    var filter = Filter()
    var prijzen = false { didSet { if prijzen { Task { await haalTarieven(palen.flatMap(\.tarieven)) } } } }
    var doel: MapCameraPosition?
    var regio: MKCoordinateRegion?
    var reis: Reis?
    @ObservationIgnored private var kaartTaak: Task<Void, Never>?
    @ObservationIgnored private var reisTaak: Task<Void, Never>?
    @ObservationIgnored private var stuurTaak: Task<Void, Never>?

    let locatie = Locatie()
    @ObservationIgnored private let horloge = Horloge()

    private init() {
        #if DEBUG
        if let d = Demo.scherm { demo(d); return }
        #endif
        let kvs = NSUbiquitousKeyValueStore.default
        NotificationCenter.default.addObserver(forName: NSUbiquitousKeyValueStore.didChangeExternallyNotification, object: kvs, queue: .main) { _ in
            Task { @MainActor in Staat.shared.uitCloud() }
        }
        kvs.synchronize()
        if favorieten.isEmpty || (groepen.isEmpty && Winkel.cloudGroepen?.isEmpty == false) { uitCloud() } else if Winkel.cloud == nil { Winkel.cloud = favorieten }
        horloge.start()
    }

    #if DEBUG
    private func demo(_ d: String) {
        let l = Demo.vul(self, bezet: d == "bezet" || d == "blad")
        favorieten = [l[0].plek]; recent = []; wacht = nil; nabij = l; palen = l
        voorkeuren.vrij = true; voorkeuren.vol = true; voorkeuren.dagen = "1111100"; voorkeuren.van = 17 * 60; voorkeuren.tot = 22 * 60
        if ["prijzen", "passen", "drukte"].contains(d) { prijzen = true }
        passen = d == "passen" ? [Pas(naam: "Mijn laadpas", vast: true, kwh: 0.34), Pas(naam: "Pas van het werk", kwh: 0.03, start: 0.35)] : []
        if d.hasPrefix("reis") { Demo.reis(self) }
        if d == "storingblad" { storingen["1"] = Storing(n: 2, soort: "kabel", at: Int(Date.now.timeIntervalSince1970) - 7200, defect: 0) }
        tab = d.hasPrefix("reis") ? .reis : ["kaart", "prijzen", "blad", "scan", "filter", "auto", "storing"].contains(d) ? .kaart : d == "meldingen" ? .meldingen : .paal
        teVer = false
        if d.hasPrefix("groep") || d == "prijsdag" {
            groepen = [PaalGroep(id: "g", naam: "Mijn straat", palen: [l[3], l[0], l[1], l[2]].map(\.plek))]
            if d != "prijsdag" { mijn = groepen[0].plek.id }
        }
        if tab == .kaart { doel = .region(.init(center: .init(latitude: 52.2135, longitude: 5.9540), span: .init(latitudeDelta: 0.0105, longitudeDelta: 0.0105))) }
        if d == "blad" { Task { try? await Task.sleep(for: .seconds(3)); kies(l[0], zoom: 0.0105) } }
    }
    #endif

    // MARK: Palen kiezen

    private func uitCloud() {
        if let p = Winkel.cloudPassen, p != passen { passen = p; Winkel.passen = p }
        if let g = Winkel.cloudGroepen, g != groepen { groepen = g; Winkel.groepen = g; na(); Task { await ververs() } }
        guard let c = Winkel.cloud, c != favorieten else { return }
        favorieten = c; Winkel.favorieten = c; na(); Task { await ververs() }
    }
    private func zetFavorieten(_ n: [Plek]) { favorieten = n; Winkel.favorieten = n; Winkel.cloud = n; na() }
    private func na() { horloge.stuur(favorieten, groepen); WidgetCenter.shared.reloadAllTimelines(); stuur() }

    func isFavoriet(_ id: String) -> Bool { favorieten.contains { $0.id == id } }
    func wissel(_ p: Plek) {
        if isFavoriet(p.id) { zetFavorieten(favorieten.filter { $0.id != p.id }) } else { zetFavorieten(Array((favorieten + [p]).prefix(20))) }
        Task { await ververs() }
    }
    func verplaats(_ van: IndexSet, _ naar: Int) { var f = favorieten; f.move(fromOffsets: van, toOffset: naar); zetFavorieten(f); Task { await ververs() } }
    func verwijder(_ i: IndexSet) { var f = favorieten; f.remove(atOffsets: i); zetFavorieten(f) }

    // MARK: Groepen

    func bewaar(_ g: PaalGroep) {
        var l = groepen
        if let i = l.firstIndex(where: { $0.id == g.id }) { l[i] = g } else { l.append(g) }
        mijn = g.plek.id; zetGroepen(Array(l.prefix(10)))
        if var w = wacht, w.groep?.id == g.id { w.groep = g; zetWacht(w); stuur() }
        Task { await ververs() }
    }
    func verwijder(groep id: String) {
        if wacht?.groep?.id == id { Task { await stopWacht() } }
        zetGroepen(groepen.filter { $0.id != id })
    }
    private func zetGroepen(_ l: [PaalGroep]) { groepen = l; Winkel.groepen = l; Winkel.cloudGroepen = l; na() }
    private func verversGroepen() async {
        for g in groepen {
            guard let s = try? await Net.stand(g.palen) else {
                if favorieten.isEmpty, !Task.isCancelled { fout = String(localized: "Geen verbinding met de laadpaaldata. Trek omlaag om het opnieuw te proberen.") }
                continue
            }
            if favorieten.isEmpty { fout = nil }
            status.merge(s) { $1 }
            await haalTarieven(s.values.flatMap(\.tarieven))
        }
    }

    // MARK: Laadpassen

    func bewaar(_ p: Pas) { var l = passen; if let i = l.firstIndex(where: { $0.id == p.id }) { l[i] = p } else { l.append(p) }; zetPassen(l) }
    func verwijder(pas id: String) { zetPassen(passen.filter { $0.id != id }) }
    private func zetPassen(_ l: [Pas]) { passen = l; Winkel.passen = l; Winkel.cloudPassen = l }
    /// Wat een kWh bij deze paal gemiddeld kost in een laadbeurt van 30 kWh, met de voordeligste pas.
    func effectief(_ p: Paal) -> Double? {
        passen.isEmpty ? prijs(p)?.kwh : opties(p, tarief: prijs(p), passen: passen, kWh: 30).first.map { $0.bedrag / 30 }
    }
    func haalDrukte(_ id: String) async {
        #if DEBUG
        if Demo.scherm != nil { return }
        #endif
        if drukte[id] == nil, let d = try? await Net.drukte(id) { drukte[id] = d } }

    // MARK: Storingen

    func haalStoring(_ id: String) async {
        #if DEBUG
        if Demo.scherm != nil { return }
        #endif
        storingen[id] = await Net.storingen([id])[id]
    }
    /// Eigen willekeurig nummer, zodat de server iemand per paal maar één keer telt.
    func meld(_ s: StoringSoort, bij p: Paal) async -> Bool {
        struct Melding: Encodable { let paal, soort, install, naam: String; let lat, lon: Double }
        let k = "storing.nummer", nr = Winkel.d.string(forKey: k) ?? UUID().uuidString.lowercased()
        Winkel.d.set(nr, forKey: k)
        guard await Net.stuur("storing", Melding(paal: p.id, soort: s.rawValue, install: nr, naam: p.naam, lat: p.lat, lon: p.lon)) else { return false }
        await haalStoring(p.id)
        return true
    }

    // MARK: Status

    func prijs(_ p: Paal) -> Tarief? { p.tarieven.compactMap { tarieven[$0] }.min { $0.kwh < $1.kwh } }
    func haalTarieven(_ ids: [String]) async {
        #if DEBUG
        if Demo.scherm != nil { return }
        #endif
        let t = await Net.tarieven(ids); tarieven.merge(t) { $1 } }

    func ververs() async {
        #if DEBUG
        if Demo.scherm != nil { return }
        #endif
        guard !favorieten.isEmpty || !groepen.isEmpty else { return }
        laden = true; defer { laden = false }
        await verversGroepen()
        for (i, f) in favorieten.enumerated() {
            do {
                let l = try await Net.rond(f.lat, f.lon, straal: i == 0 ? 600 : 60)
                if let p = l.first(where: { $0.id == f.id }) { status[f.id] = p }
                if i == 0 { nabij = l; fout = nil; await haalTarieven(status[f.id]?.tarieven ?? []) }
            } catch { if i == 0, !Self.gestopt(error) { fout = String(localized: "Geen verbinding met de laadpaaldata. Trek omlaag om het opnieuw te proberen.") } }
        }
    }
    static func gestopt(_ e: Error) -> Bool { e is CancellationError || (e as? URLError)?.code == .cancelled }

    /// Zolang de app open is: elke minuut verse stand.
    func blijfVers() async {
        while !Task.isCancelled {
            await ververs()
            if tab == .kaart, let r = regio { kaartBewogen(r) }
            await kijkWacht()
            try? await Task.sleep(for: .seconds(60))
        }
    }

    // MARK: Kaart

    func kaartBewogen(_ r: MKCoordinateRegion) {
        regio = r; kaartTaak?.cancel()
        #if DEBUG
        if Demo.scherm != nil { teVer = false; return }
        #endif
        teVer = r.span.latitudeDelta * r.span.longitudeDelta > 0.02
        guard !teVer else { palen = []; return }
        kaartTaak = Task {
            try? await Task.sleep(for: .milliseconds(300))
            guard !Task.isCancelled else { return }
            do {
                let c = r.center, a = r.span.latitudeDelta / 2, o = r.span.longitudeDelta / 2
                let l = try await Net.palen(west: c.longitude - o, zuid: c.latitude - a, oost: c.longitude + o, noord: c.latitude + a)
                guard !Task.isCancelled else { return }
                palen = l; fout = nil
                if let g = gekozen, let n = l.first(where: { $0.id == g.id }) { gekozen = n }
                if prijzen { await haalTarieven(l.flatMap(\.tarieven)) }
            } catch { if !Self.gestopt(error) { fout = error.localizedDescription } }
        }
    }

    func kies(_ p: Paal, zoom: Double? = nil) {
        gekozen = p; bladOpen = true; status[p.id] = p
        recent = Array(([p.plek] + recent.filter { $0.id != p.id }).prefix(10)); Winkel.zet("palen.recent", recent)
        let span = zoom ?? min(regio?.span.latitudeDelta ?? 0.006, 0.02)
        doel = .region(.init(center: .init(latitude: p.lat - span * 0.2, longitude: p.lon), span: .init(latitudeDelta: span, longitudeDelta: span)))
        Task { await haalTarieven(p.tarieven) }
        Task { await haalStoring(p.id) }
        berekenReis(p)
    }
    func sluit() { bladOpen = false; gekozen = nil; reis = nil; reisTaak?.cancel() }

    private func berekenReis(_ p: Paal) {
        reis = nil; reisTaak?.cancel()
        guard let h = locatie.plek else { return }
        reisTaak = Task {
            let r = MKDirections.Request()
            r.source = MKMapItem(placemark: MKPlacemark(coordinate: h.coordinate))
            r.destination = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: p.lat, longitude: p.lon)))
            r.transportType = .automobile
            guard let weg = try? await MKDirections(request: r).calculate().routes.first, !Task.isCancelled, gekozen?.id == p.id else { return }
            reis = Reis(paal: p.id, lijn: weg.polyline, minuten: max(1, Int((weg.expectedTravelTime / 60).rounded())), meters: weg.distance)
        }
    }
    /// Laat de hele route schuin van boven zien.
    func toonReis() {
        guard let r = reis else { return }
        let v = r.lijn.boundingMapRect, m = MKMapPoint(x: v.midX, y: v.midY).coordinate
        let hoog = max(v.width, v.height) * MKMetersPerMapPointAtLatitude(m.latitude)
        doel = .camera(MapCamera(centerCoordinate: m, distance: max(700, hoog * 3.2), heading: 0, pitch: 55))
    }

    func open(_ x: Plek) {
        tab = .kaart
        doel = .region(.init(center: .init(latitude: x.lat - 0.0012, longitude: x.lon), span: .init(latitudeDelta: 0.006, longitudeDelta: 0.006)))
        Task {
            do {
                if let p = try await Net.paal(x) { kies(p, zoom: 0.006) } else { fout = String(localized: "Deze paal geeft op dit moment geen status door.") }
            } catch { fout = error.localizedDescription }
        }
    }
    /// Links uit widgets, meldingen, Siri en het Bedieningspaneel.
    func open(url: URL) {
        guard url.scheme == "laadvrij" else { return }
        switch url.host() {
        case "reis": tab = .reis
        case "naar":
            let p = Plaatsen.shared, werk = url.lastPathComponent == "werk"
            sluit(); if let d = werk ? p.werk : p.thuis { Rit.shared.begin(d) } else { venster = .bestemming }
        case "meerijden": sluit(); Meerijden.shared.start()
        case "melden": sluit(); venster = .melden
        case "auto": sluit(); Rit.shared.terugNaarAuto()
        case "rit": if url.lastPathComponent == "gepland" { sluit(); Vertrek.begin() }
        default: if let p = Plek(url: url) { if p.id.hasPrefix(PaalGroep.voor) { mijn = p.id; tab = .paal } else { open(p) } }
        }
    }
    enum Venster: Identifiable { case bestemming, melden; var id: Self { self } }
    /// Een scherm dat overal vandaan open kan.
    var venster: Venster?

    /// Navigeren gaat altijd in Laadvrij zelf.
    func rijd(_ p: Plek) { sluit(); Rit.shared.begin(p) }

    static func navigeer(_ p: Plek, google: Bool = false) {
        if google { UIApplication.shared.open(URL(string: "https://www.google.com/maps/dir/?api=1&destination=\(p.lat),\(p.lon)&travelmode=driving")!); return }
        let m = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: p.lat, longitude: p.lon))); m.name = String(localized: "Laadpaal \(p.naam)")
        m.openInMaps(launchOptions: [MKLaunchOptionsDirectionsModeKey: MKLaunchOptionsDirectionsModeDriving])
    }

    // MARK: Wachten op een plek

    func wachtOp(_ g: PaalGroep) async { if let p = g.samen(status) { await wachtOp(p, groep: g) } }
    func wachtOp(_ p: Paal, groep: PaalGroep? = nil) async {
        guard await Push.vraag() else { fout = String(localized: "Zet meldingen voor Laadvrij aan bij Instellingen op je iPhone."); return }
        await beeindigActiviteiten()
        zetWacht(Wacht(plek: p.plek, begonnen: .now, liveToken: nil, groep: groep))
        stuur()
        guard ActivityAuthorizationInfo().areActivitiesEnabled else { return }
        let stand = WachtAttributes.ContentState(vrij: p.vrij, totaal: p.totaal, bijgewerkt: Int(Date.now.timeIntervalSince1970))
        guard let a = try? Activity.request(attributes: WachtAttributes(plek: p.plek), content: .init(state: stand, staleDate: .now + Laadvrij.wachtMax), pushType: .token) else { return }
        volg(a)
    }
    /// Geeft het push-token van de Live Activity door aan de server, ook als Apple het vernieuwt.
    private func volg(_ a: Activity<WachtAttributes>) {
        Task {
            for await t in a.pushTokenUpdates {
                guard var w = wacht, w.plek.id == a.attributes.plek.id else { return }
                w.liveToken = t.map { String(format: "%02x", $0) }.joined(); zetWacht(w); stuur()
            }
        }
    }
    func hervatActiviteit() { for a in Activity<WachtAttributes>.activities where a.activityState == .active { volg(a) } }
    func stopWacht() async { zetWacht(nil); stuur(); await beeindigActiviteiten() }
    private func zetWacht(_ w: Wacht?) { wacht = w; Winkel.zet("palen.wacht", w) }
    private func beeindigActiviteiten() async { for a in Activity<WachtAttributes>.activities { await a.end(nil, dismissalPolicy: .immediate) } }

    private func kijkWacht() async {
        guard let w = wacht else { return }
        if Date.now.timeIntervalSince(w.begonnen) > Laadvrij.wachtMax { await stopWacht(); return }
        let vers: Paal?
        if let g = w.groep {
            guard let s = try? await Net.stand(g.palen) else { return }
            status.merge(s) { $1 }; vers = g.samen(s)
        } else { vers = try? await Net.paal(w.plek); if let v = vers { status[v.id] = v } }
        guard let p = vers else { return }
        let stand = ActivityContent(state: WachtAttributes.ContentState(vrij: p.vrij, totaal: p.totaal, bijgewerkt: Int(Date.now.timeIntervalSince1970)), staleDate: nil)
        for a in Activity<WachtAttributes>.activities where a.attributes.plek.id == p.id {
            if p.isVrij { await a.end(stand, dismissalPolicy: .after(.now + 1800)) } else { await a.update(stand) }
        }
        // de server stuurt de melding; daarna meldt hij bij de volgende keer dat het wachten klaar is
        await stuurNu()
    }

    // MARK: Server

    func stuur() { stuurTaak?.cancel(); stuurTaak = Task { try? await Task.sleep(for: .seconds(1)); if !Task.isCancelled { await stuurNu() } } }

    private struct Zending: Encodable {
        struct V: Encodable { let vrij, vol, tip: Bool; let dagen: String; let van, tot: Int }
        struct W: Encodable { let id: String; let lat, lon: Double; let naam: String; let begonnen: Int; let liveToken: String? }
        struct G: Encodable { let begonnen: Int; let liveToken: String?; let palen: [Plek] }
        let token, env: String; let voorkeuren: V; let favorieten: [Plek]; let wachten: [W]; let groepen: [G]
    }
    private struct Klaar: Decodable { let klaar: [String]?; let groepKlaar: [Int]? }

    func stuurNu() async {
        #if DEBUG
        if Demo.scherm != nil { return }
        #endif
        guard let token = Push.token else { return }
        let vast = (voorkeuren.vrij || voorkeuren.vol) && !favorieten.isEmpty
        guard vast || wacht != nil else {
            if Winkel.d.bool(forKey: "push.aangemeld"), await Net.stuur("palen/weg", ["token": token]) { Winkel.d.set(false, forKey: "push.aangemeld") }
            return
        }
        let v = voorkeuren, losse = wacht?.groep == nil ? wacht : nil, samen = wacht?.groep == nil ? nil : wacht
        let z = Zending(token: token, env: Push.omgeving, voorkeuren: .init(vrij: v.vrij, vol: v.vol, tip: v.tip, dagen: v.dagen, van: v.van, tot: v.tot), favorieten: vast ? favorieten : [],
                        wachten: losse.map { [.init(id: $0.plek.id, lat: $0.plek.lat, lon: $0.plek.lon, naam: $0.plek.naam, begonnen: Int($0.begonnen.timeIntervalSince1970), liveToken: $0.liveToken)] } ?? [],
                        groepen: samen.map { w in [.init(begonnen: Int(w.begonnen.timeIntervalSince1970), liveToken: w.liveToken, palen: w.groep?.palen ?? [])] } ?? [])
        var r = URLRequest(url: Laadvrij.api.appending(path: "palen/sync")); r.httpMethod = "POST"; r.setValue("application/json", forHTTPHeaderField: "Content-Type"); r.httpBody = try? JSONEncoder().encode(z)
        guard let d = try? await Net.haal(r) else { return }
        Winkel.d.set(true, forKey: "push.aangemeld")
        if let k = try? JSONDecoder().decode(Klaar.self, from: d), let w = wacht,
           w.groep == nil ? k.klaar?.contains(w.plek.id) == true : k.groepKlaar?.contains(Int(w.begonnen.timeIntervalSince1970)) == true { zetWacht(nil) }
        await Push.meldVersie()
    }
}

/// Locatie alleen tijdens gebruik; blijft op het toestel.
@MainActor @Observable
final class Locatie: NSObject, CLLocationManagerDelegate {
    var plek: CLLocation?
    var toestemming: CLAuthorizationStatus = .notDetermined
    @ObservationIgnored private let m = CLLocationManager()
    @ObservationIgnored var daarna: (() -> Void)?
    /// Met CarPlay aan blijft de locatie lopen als de iPhone op slot gaat.
    @ObservationIgnored var inAuto = false

    override init() { super.init(); m.delegate = self; m.desiredAccuracy = kCLLocationAccuracyHundredMeters; m.distanceFilter = 40; toestemming = m.authorizationStatus }
    var mag: Bool { toestemming == .authorizedWhenInUse || toestemming == .authorizedAlways }
    func vraag(_ f: (() -> Void)? = nil) { daarna = f; if toestemming == .notDetermined { m.requestWhenInUseAuthorization() } else { start(); f?(); daarna = nil } }
    func start() { if mag { m.startUpdatingLocation() } }
    func stop() { if !inAuto { m.stopUpdatingLocation() } }
    func meters(_ lat: Double, _ lon: Double) -> Double? { plek.map { $0.distance(from: CLLocation(latitude: lat, longitude: lon)) } }

    nonisolated func locationManagerDidChangeAuthorization(_ x: CLLocationManager) {
        let s = x.authorizationStatus
        Task { @MainActor in toestemming = s; if s != .notDetermined { start(); daarna?(); daarna = nil } }
    }
    nonisolated func locationManager(_ x: CLLocationManager, didUpdateLocations l: [CLLocation]) { if let p = l.last { Task { @MainActor in plek = p } } }
    nonisolated func locationManager(_ x: CLLocationManager, didFailWithError e: Error) {}
}

/// Geeft de vaste palen door aan de Apple Watch, ook zonder iCloud.
final class Horloge: NSObject, WCSessionDelegate {
    func start() { if WCSession.isSupported() { WCSession.default.delegate = self; WCSession.default.activate() } }
    func stuur(_ f: [Plek], _ g: [PaalGroep]) {
        guard WCSession.isSupported(), WCSession.default.activationState == .activated, let d = try? JSONEncoder().encode(f), let e = try? JSONEncoder().encode(g) else { return }
        try? WCSession.default.updateApplicationContext(["favorieten": d, "groepen": e])
    }
    func session(_ s: WCSession, activationDidCompleteWith a: WCSessionActivationState, error: Error?) { stuur(Winkel.favorieten, Winkel.groepen) }
    func sessionDidBecomeInactive(_ s: WCSession) {}
    func sessionDidDeactivate(_ s: WCSession) { s.activate() }
}
