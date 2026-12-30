import Foundation
import Observation
import WatchConnectivity

@MainActor @Observable
final class WatchStaat {
    static let shared = WatchStaat()
    private(set) var favorieten: [Plek] = Winkel.favorieten
    private(set) var groepen: [PaalGroep] = Winkel.groepen
    private(set) var status: [String: Paal] = [:]
    private(set) var nabij: [String: [Paal]] = [:]
    private(set) var fout = false
    private(set) var laden = false
    @ObservationIgnored private let telefoon = Telefoon()

    private init() {
        #if DEBUG
        if let d = UserDefaults.standard.string(forKey: "scherm") {   // alleen voor schermafbeeldingen
            func p(_ id: String, _ n: String, _ la: Double, _ lo: Double, _ v: Int, _ t: Int) -> Paal {
                Paal(id: id, naam: n, lat: la, lon: lo, aanbieder: "Vattenfall", aansluitingen: [Aansluiting(stekker: .type2, kabel: false, kw: 11, vrij: v, totaal: t, tarieven: [])], gewijzigd: .now - 1500)
            }
            let l = [p("1", "Lindelaan 12", 52.2150, 5.9530, d == "bezet" ? 0 : 1, 2), p("2", "Beukstraat 3", 52.2130, 5.9566, 2, 2), p("3", "Esdoornplein", 52.2120, 5.9522, 1, 2)]
            favorieten = d == "lijst" ? l.map(\.plek) : [l[0].plek]
            for x in l { status[x.id] = x }
            if d == "groep" { groepen = [PaalGroep(id: "g", naam: "Mijn straat", palen: l.map(\.plek))] }
            nabij["1"] = Array(l.dropFirst())
            return
        }
        #endif
        NotificationCenter.default.addObserver(forName: NSUbiquitousKeyValueStore.didChangeExternallyNotification, object: NSUbiquitousKeyValueStore.default, queue: .main) { _ in
            Task { @MainActor in WatchStaat.shared.neem(Winkel.cloud, Winkel.cloudGroepen) }
        }
        NSUbiquitousKeyValueStore.default.synchronize()
        if let c = Winkel.cloud { favorieten = c; Winkel.favorieten = c }
        if let g = Winkel.cloudGroepen { groepen = g; Winkel.groepen = g }
        telefoon.start()
    }

    func neem(_ f: [Plek]?, _ g: [PaalGroep]?) {
        let f = f ?? favorieten, g = g ?? groepen
        guard f != favorieten || g != groepen else { return }
        favorieten = f; Winkel.favorieten = f; groepen = g; Winkel.groepen = g
        Task { await verversAlles() }
    }

    func verversAlles() async {
        for f in favorieten { await ververs(f) }
        for g in groepen { await ververs(g) }
    }
    func ververs(_ g: PaalGroep) async {
        #if DEBUG
        if UserDefaults.standard.string(forKey: "scherm") != nil { return }
        #endif
        laden = true; defer { laden = false }
        do { status.merge(try await Net.stand(g.palen)) { $1 }; fout = false }
        catch { if !(error is CancellationError), (error as? URLError)?.code != .cancelled { fout = true } }
    }

    func ververs(_ f: Plek) async {
        #if DEBUG
        if UserDefaults.standard.string(forKey: "scherm") != nil { return }
        #endif
        laden = true; defer { laden = false }
        do {
            let l = try await Net.rond(f.lat, f.lon, straal: 500)
            status[f.id] = l.first { $0.id == f.id }
            nabij[f.id] = Array(l.filter { $0.id != f.id && $0.isVrij }.prefix(5))
            fout = false
        } catch { if !(error is CancellationError), (error as? URLError)?.code != .cancelled { fout = true } }
    }
}

/// Ontvangt de vaste palen van de iPhone, ook zonder iCloud.
final class Telefoon: NSObject, WCSessionDelegate {
    func start() { if WCSession.isSupported() { WCSession.default.delegate = self; WCSession.default.activate() } }
    private func lees(_ c: [String: Any]) {
        let f = (c["favorieten"] as? Data).flatMap { try? JSONDecoder().decode([Plek].self, from: $0) }, g = (c["groepen"] as? Data).flatMap { try? JSONDecoder().decode([PaalGroep].self, from: $0) }
        Task { @MainActor in WatchStaat.shared.neem(f, g) }
    }
    func session(_ s: WCSession, activationDidCompleteWith a: WCSessionActivationState, error: Error?) { lees(s.receivedApplicationContext) }
    func session(_ s: WCSession, didReceiveApplicationContext c: [String: Any]) { lees(c) }
}
