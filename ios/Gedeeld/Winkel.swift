import Foundation

/// Opslag die de app en de widget delen (App Group). De palen gaan ook via de eigen iCloud van de gebruiker mee.
enum Winkel {
    static let d = UserDefaults(suiteName: Laadvrij.groep) ?? .standard
    static func lees<T: Decodable>(_ k: String, _ t: T.Type = T.self) -> T? { d.data(forKey: k).flatMap { try? JSONDecoder().decode(T.self, from: $0) } }
    static func zet<T: Encodable>(_ k: String, _ v: T?) { if let v, let x = try? JSONEncoder().encode(v) { d.set(x, forKey: k) } else { d.removeObject(forKey: k) } }

    static var favorieten: [Plek] {
        get { lees("palen.favorieten") ?? [] }
        set { zet("palen.favorieten", newValue) }
    }
    static var groepen: [PaalGroep] {
        get { lees("palen.groepen") ?? [] }
        set { zet("palen.groepen", newValue) }
    }
    static var cloudGroepen: [PaalGroep]? {
        get { NSUbiquitousKeyValueStore.default.data(forKey: "groepen").flatMap { try? JSONDecoder().decode([PaalGroep].self, from: $0) } }
        set { if let v = newValue, let x = try? JSONEncoder().encode(v) { NSUbiquitousKeyValueStore.default.set(x, forKey: "groepen") } }
    }
    static var passen: [Pas] {
        get { lees("passen") ?? [] }
        set { zet("passen", newValue) }
    }
    static var cloudPassen: [Pas]? {
        get { NSUbiquitousKeyValueStore.default.data(forKey: "passen").flatMap { try? JSONDecoder().decode([Pas].self, from: $0) } }
        set { if let v = newValue, let x = try? JSONEncoder().encode(v) { NSUbiquitousKeyValueStore.default.set(x, forKey: "passen") } }
    }
    static var cloud: [Plek]? {
        get { NSUbiquitousKeyValueStore.default.data(forKey: "favorieten").flatMap { try? JSONDecoder().decode([Plek].self, from: $0) } }
        set { if let v = newValue, let x = try? JSONEncoder().encode(v) { NSUbiquitousKeyValueStore.default.set(x, forKey: "favorieten") } }
    }
}
