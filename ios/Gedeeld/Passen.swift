import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif

/// Een eigen laadpas met het tarief dat de gebruiker zelf invult.
struct Pas: Codable, Hashable, Identifiable, Sendable {
    var id = UUID().uuidString
    var naam = ""
    var vast = false        // true: vaste prijs per kWh; false: opslag bovenop het tarief van de paal
    var kwh = 0.0
    var start = 0.0
    var aanbieder = ""      // leeg = overal

    func geldt(_ p: Paal) -> Bool {
        let a = aanbieder.trimmingCharacters(in: .whitespaces)
        return a.isEmpty || p.aanbieder.localizedCaseInsensitiveContains(a)
    }
    /// Kosten van een laadbeurt; nil als de prijs van de paal nodig is maar onbekend.
    func kosten(_ n: Double, tarief: Tarief?) -> Double? {
        if vast { return start + kwh * n }
        guard let tarief else { return nil }
        return start + tarief.kosten(n) + kwh * n
    }
}

struct Optie: Identifiable, Hashable { let id: String; let naam: String; let bedrag: Double }

/// Alle manieren om bij deze paal te betalen, goedkoopste eerst.
func opties(_ p: Paal, tarief: Tarief?, passen: [Pas], kWh n: Double) -> [Optie] {
    var u = passen.filter { $0.geldt(p) }.compactMap { x in x.kosten(n, tarief: tarief).map { Optie(id: x.id, naam: x.naam, bedrag: $0) } }
    if let tarief { u.append(Optie(id: "paal", naam: String(localized: "Tarief van de paal"), bedrag: tarief.kosten(n))) }
    return u.sorted { $0.bedrag < $1.bedrag }
}

/// Gemeten bezetting per uur (procent bezet), maandag t/m zondag.
struct Drukte: Decodable, Hashable, Sendable {
    let sinds: Int?
    let dagen: Int
    let uren: [[Int?]]

    enum Mate: String { case rustig, gemiddeld, druk
        init(_ p: Int) { self = p < 40 ? .rustig : p < 75 ? .gemiddeld : .druk }
        var naam: String { switch self { case .rustig: String(localized: "rustig"); case .gemiddeld: String(localized: "gemiddeld"); case .druk: String(localized: "druk") } }
    }
    var leeg: Bool { uren.count != 7 || uren.allSatisfy { $0.allSatisfy { $0 == nil } } }

    static func nu(_ d: Date = .now) -> (dag: Int, uur: Int) {
        var c = Calendar(identifier: .gregorian); c.timeZone = TimeZone(identifier: "Europe/Amsterdam")!
        return ((c.component(.weekday, from: d) + 5) % 7, c.component(.hour, from: d))
    }
    /// Het rustigste blok van twee uur tussen 7:00 en 23:00.
    func rustigst(_ dag: Int) -> Int? {
        guard uren.indices.contains(dag), uren[dag].count == 24 else { return nil }
        let l = uren[dag]
        return (7...21).compactMap { u -> (Int, Int)? in if let a = l[u], let b = l[u + 1] { return (u, a + b) }; return nil }.min { $0.1 < $1.1 }?.0
    }
}

extension Net {
    static func drukte(_ id: String) async throws -> Drukte {
        try JSONDecoder().decode(Drukte.self, from: await haal(URLRequest(url: Laadvrij.api.appending(path: "drukte").appending(queryItems: [.init(name: "id", value: id)]))))
    }
}
