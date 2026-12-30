import Foundation
import UserNotifications

/// Wanneer je weg wilt, of er wilt zijn.
enum Wanneer: String, CaseIterable, Identifiable {
    case nu, vertrek, aankomst
    var id: String { rawValue }
    var naam: String { switch self { case .nu: "Nu"; case .vertrek: "Vertrek om"; case .aankomst: "Aankomst om" } }
}
/// Een rit voor later, met een herinnering op dit toestel.
struct GeplandeRit: Codable, Hashable, Sendable { let doel: Plek; let stops: [Plek]; let vervoer: Vervoer; let vertrek: Date }

@MainActor
enum Vertrek {
    static let vooraf: TimeInterval = 600
    private static let melding = "navi.vertrek", sleutel = "navi.gepland"
    static var gepland: GeplandeRit? {
        get { let g: GeplandeRit? = Winkel.lees(sleutel); return g.flatMap { $0.vertrek.timeIntervalSinceNow > -3 * 3600 ? $0 : nil } }
        set { Winkel.zet(sleutel, newValue) }
    }
    static func tijd(_ d: Date) -> String { d.formatted(.dateTime.hour().minute().locale(nederlands)) }

    /// Zet een lokale melding 10 minuten voor vertrek. False als meldingen uit staan.
    static func herinner(_ g: GeplandeRit, aankomst: Date) async -> Bool {
        guard await Push.vraag() else { return false }
        let i = UNMutableNotificationContent(); i.title = "Bijna tijd om te gaan"; i.body = "Vertrek om \(tijd(g.vertrek)) naar \(g.doel.naam), dan ben je er rond \(tijd(aankomst))."; i.sound = .default; i.userInfo = ["url": "laadvrij://rit/gepland"]
        let t = UNTimeIntervalNotificationTrigger(timeInterval: max(5, g.vertrek.timeIntervalSinceNow - vooraf), repeats: false)
        do { try await UNUserNotificationCenter.current().add(UNNotificationRequest(identifier: melding, content: i, trigger: t)) } catch { return false }
        gepland = g; return true
    }
    static func vergeet() { gepland = nil; UNUserNotificationCenter.current().removePendingNotificationRequests(withIdentifiers: [melding]) }
    static func begin() { guard let g = gepland else { return }; vergeet(); Rit.shared.begin(g.doel, vervoer: g.vervoer, via: g.stops) }
}
