import Foundation

/// Een paar palen in dezelfde straat die samen als één plek tellen.
struct PaalGroep: Codable, Hashable, Identifiable, Sendable {
    static let voor = "groep:"
    static let meest = 20
    var id = UUID().uuidString.lowercased()
    var naam = ""
    var palen: [Plek] = []

    /// De groep als plek, zodat widget, Live Activity en links er hetzelfde mee omgaan als met een paal.
    var plek: Plek { Plek(id: Self.voor + id, naam: naam, lat: palen.first?.lat ?? 0, lon: palen.first?.lon ?? 0) }

    /// Alle bekende palen opgeteld; nil zolang er nog geen stand is.
    func samen(_ status: [String: Paal]) -> Paal? {
        let l = palen.compactMap { status[$0.id] }
        guard !l.isEmpty else { return nil }
        return Paal(id: plek.id, naam: naam, lat: plek.lat, lon: plek.lon, aanbieder: "", aansluitingen: l.flatMap(\.aansluitingen), gewijzigd: l.compactMap(\.gewijzigd).max())
    }
    /// Vrije palen vooraan, verder in de eigen volgorde.
    func opVrij(_ status: [String: Paal]) -> [Plek] {
        palen.filter { status[$0.id]?.isVrij == true } + palen.filter { status[$0.id]?.isVrij != true }
    }
}

extension Net {
    /// De stand van meerdere palen. Liggen ze bij elkaar, dan is één verzoek genoeg.
    static func stand(_ l: [Plek]) async throws -> [String: Paal] {
        guard let z = l.map(\.lat).min(), let n = l.map(\.lat).max(), let w = l.map(\.lon).min(), let o = l.map(\.lon).max() else { return [:] }
        var uit: [String: Paal] = [:]
        if (n - z + 0.002) * (o - w + 0.002) < 0.0015 {
            let ids = Set(l.map(\.id))
            for p in try await palen(west: w - 0.001, zuid: z - 0.001, oost: o + 0.001, noord: n + 0.001) where ids.contains(p.id) { uit[p.id] = p }
        } else {
            for x in l { if let p = try await paal(x) { uit[p.id] = p } }
        }
        return uit
    }
}

/// Wat je moet weten over een prijs die in de loop van de dag wisselt.
struct Prijsmoment: Equatable, Sendable {
    let kop: String
    let onder: String

    init?(_ dag: [Double?], uur: Int) {
        guard dag.count == 24, (0..<24).contains(uur), let nu = dag[uur] else { return nil }
        let rest = (uur..<24).compactMap { u in dag[u].map { (u, $0) } }
        guard let beste = rest.min(by: { $0.1 < $1.1 }) else { return nil }
        if beste.1 < nu - 0.0001 {
            kop = String(localized: "Goedkoper vanaf \(beste.0):00")
            onder = String(localized: "Dan betaal je \(euro(beste.1)) in plaats van \(euro(nu)) per kWh.")
        } else if let anders = rest.first(where: { abs($0.1 - nu) > 0.0001 }) {
            kop = String(localized: "Nu het goedkoopst")
            onder = String(localized: "Tot \(anders.0):00 betaal je \(euro(nu)) per kWh, daarna \(euro(anders.1)).")
        } else {
            kop = String(localized: "\(euro(nu)) per kWh")
            onder = String(localized: "Deze prijs geldt de rest van de dag.")
        }
    }
}
/// Bedragen per minuut zijn klein, dus met drie cijfers als dat nodig is.
func euroMinuut(_ v: Double) -> String { "€\u{00A0}" + v.formatted(.number.precision(.fractionLength(2...3)).locale(nederlands)) }
