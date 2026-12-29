import Foundation
import Observation
import WatchConnectivity

@MainActor @Observable
final class WatchStaat {
    static let shared = WatchStaat()
    private(set) var favorieten: [Plek] = Winkel.favorieten
    private(set) var status: [String: Paal] = [:]
    private(set) var nabij: [String: [Paal]] = [:]
    private(set) var fout = false
    private(set) var laden = false
    @ObservationIgnored private let telefoon = Telefoon()

    private init() {
        NotificationCenter.default.addObserver(forName: NSUbiquitousKeyValueStore.didChangeExternallyNotification, object: NSUbiquitousKeyValueStore.default, queue: .main) { _ in
            Task { @MainActor in if let c = Winkel.cloud { WatchStaat.shared.neem(c) } }
        }
        NSUbiquitousKeyValueStore.default.synchronize()
        if let c = Winkel.cloud { favorieten = c; Winkel.favorieten = c }
        telefoon.start()
    }

    func neem(_ f: [Plek]) {
        guard f != favorieten else { return }
        favorieten = f; Winkel.favorieten = f
        Task { await verversAlles() }
    }

    func verversAlles() async { for f in favorieten { await ververs(f) } }

    func ververs(_ f: Plek) async {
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
        guard let d = c["favorieten"] as? Data, let f = try? JSONDecoder().decode([Plek].self, from: d) else { return }
        Task { @MainActor in WatchStaat.shared.neem(f) }
    }
    func session(_ s: WCSession, activationDidCompleteWith a: WCSessionActivationState, error: Error?) { lees(s.receivedApplicationContext) }
    func session(_ s: WCSession, didReceiveApplicationContext c: [String: Any]) { lees(c) }
}
