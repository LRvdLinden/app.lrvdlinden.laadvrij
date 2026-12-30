import Foundation

enum Laadvrij {
    static let site = URL(string: "https://laadvrij.lrvdlinden.app")!
    static let api = URL(string: "https://laadvrij.lrvdlinden.app/beheer/api")!
    static let groep = "group.app.lrvdlinden.laadvrij"
    static let wachtMax: TimeInterval = 8 * 3600
}

enum Stekker: String, Codable, CaseIterable, Sendable {
    case type2, ccs, chademo, anders
    init(_ t: String) {
        if t.hasPrefix("IEC_62196_T2_COMBO") { self = .ccs } else if t.hasPrefix("IEC_62196_T2") { self = .type2 }
        else if t.hasPrefix("CHADEMO") { self = .chademo } else { self = .anders }
    }
    var naam: String {
        switch self { case .type2: "Type 2"; case .ccs: "CCS"; case .chademo: "CHAdeMO"; case .anders: String(localized: "Anders") }
    }
}

struct Aansluiting: Hashable, Sendable {
    let stekker: Stekker
    let kabel: Bool
    let kw: Int
    let vrij: Int
    let totaal: Int
    let tarieven: [String]
}

/// Een gekozen paal. De status wordt er steeds vers bij opgehaald.
struct Plek: Codable, Hashable, Identifiable, Sendable {
    let id: String
    let naam: String
    let lat: Double
    let lon: Double

    var url: URL {
        var c = URLComponents(); c.scheme = "laadvrij"; c.host = "paal"
        c.queryItems = [.init(name: "id", value: id), .init(name: "lat", value: "\(lat)"), .init(name: "lon", value: "\(lon)"), .init(name: "naam", value: naam)]
        return c.url!
    }
    init(id: String, naam: String, lat: Double, lon: Double) { self.id = id; self.naam = naam; self.lat = lat; self.lon = lon }
    init?(url: URL) {
        guard url.scheme == "laadvrij", url.host() == "paal", let q = URLComponents(url: url, resolvingAgainstBaseURL: false)?.queryItems else { return nil }
        func w(_ n: String) -> String? { q.first { $0.name == n }?.value }
        guard let id = w("id"), let lat = w("lat").flatMap(Double.init), let lon = w("lon").flatMap(Double.init) else { return nil }
        self.init(id: id, naam: w("naam") ?? String(localized: "Laadpaal"), lat: lat, lon: lon)
    }
}

struct Paal: Hashable, Identifiable, Sendable {
    let id: String
    let naam: String
    let lat: Double
    let lon: Double
    let aanbieder: String
    let aansluitingen: [Aansluiting]
    let gewijzigd: Date?

    var vrij: Int { aansluitingen.reduce(0) { $0 + $1.vrij } }
    var totaal: Int { aansluitingen.reduce(0) { $0 + $1.totaal } }
    var maxKw: Int { aansluitingen.map(\.kw).max() ?? 0 }
    var tarieven: [String] { Array(Set(aansluitingen.flatMap(\.tarieven))).sorted() }
    var isVrij: Bool { vrij > 0 }
    var plek: Plek { Plek(id: id, naam: naam, lat: lat, lon: lon) }
}

struct Tarief: Codable, Hashable, Sendable {
    let kwh: Double
    let start: Double
    let tijdkosten: Bool
    let btwBekend: Bool
    var minuut: Double? = nil      // euro per minuut tijdens het laden
    var dag: [Double?]? = nil       // prijs per kWh per uur van vandaag, alleen als die wisselt
    func kosten(_ n: Double) -> Double { start + kwh * n }
}

struct Filter: Equatable, Sendable {
    var alleenVrij = false
    var stekkers: Set<Stekker> = []
    var minKw = 0
    var aanbieders: Set<String> = []
    var actief: Bool { !stekkers.isEmpty || minKw > 0 || !aanbieders.isEmpty }
    func past(_ p: Paal) -> Bool {
        (aanbieders.isEmpty || aanbieders.contains(p.aanbieder)) && p.aansluitingen.contains { (!alleenVrij || $0.vrij > 0) && (stekkers.isEmpty || stekkers.contains($0.stekker)) && $0.kw >= minKw }
    }
}

enum Prijsklasse: Sendable { case laag, midden, hoog }

/// Verdeelt de prijzen in beeld in drie groepen; bij (bijna) gelijke prijzen is alles 'midden'.
func prijsklassen(_ prijzen: [String: Double]) -> [String: Prijsklasse] {
    guard let lo = prijzen.values.min(), let hi = prijzen.values.max() else { return [:] }
    let span = hi - lo
    guard span >= 0.02 else { return prijzen.mapValues { _ in .midden } }
    return prijzen.mapValues { $0 <= lo + span / 3 ? .laag : $0 <= lo + span * 2 / 3 ? .midden : .hoog }
}

struct Voorkeuren: Codable, Equatable, Sendable {
    var vrij = false
    var vol = false
    var tip = true
    var dagen = "1111111"
    var van = 0
    var tot = 1440
    func aan(_ dag: Int) -> Bool { Array(dagen)[dag] == "1" }
    mutating func wissel(_ dag: Int) { var d = Array(dagen); d[dag] = d[dag] == "1" ? "0" : "1"; dagen = String(d) }
}

struct Wacht: Codable, Equatable, Sendable { let plek: Plek; let begonnen: Date; var liveToken: String?; var groep: PaalGroep? = nil }

func meters(_ a: Double, _ b: Double, _ c: Double, _ d: Double) -> Double {
    let r = Double.pi / 180, x = (d - b) * r * cos((a + c) / 2 * r), y = (c - a) * r
    return 6_371_000 * (x * x + y * y).squareRoot()
}

let nederlands = Locale(identifier: "nl_NL")
func afstand(_ m: Double) -> String {
    m < 1000 ? "\(max(1, Int((m / 10).rounded())) * 10) m" : (m / 1000).formatted(.number.precision(.fractionLength(1)).locale(nederlands)) + " km"
}
func euro(_ v: Double) -> String { "€\u{00A0}" + v.formatted(.number.precision(.fractionLength(2)).locale(nederlands)) }

func geleden(_ d: Date?, nu: Date = .now) -> String {
    guard let d else { return String(localized: "Onbekend wanneer gewijzigd") }
    let m = Int(nu.timeIntervalSince(d) / 60)
    if m < 2 { return String(localized: "Net gewijzigd") }
    if m < 60 { return String(localized: "\(m) min geleden gewijzigd") }
    if m < 48 * 60 { return String(localized: "\(m / 60) uur geleden gewijzigd") }
    return String(localized: "\(m / 1440) dagen geleden gewijzigd")
}
func standTekst(_ vrij: Int, _ totaal: Int) -> String {
    if totaal == 0 { return String(localized: "Status onbekend") }
    if vrij == 0 { return totaal == 1 ? String(localized: "De plek is niet vrij") : String(localized: "Geen van de \(totaal) plekken is vrij") }
    return totaal == 1 ? String(localized: "1 van 1 plek vrij") : String(localized: "\(vrij) van \(totaal) plekken vrij")
}
func duur(_ uren: Double) -> String {
    let m = Int((uren * 12).rounded(.up)) * 5
    if m < 60 { return String(localized: "\(m) minuten") }
    return m % 60 == 0 ? String(localized: "\(m / 60) uur") : String(localized: "\(m / 60) uur en \(m % 60) minuten")
}

/// GeoJSON van NDW (DOT-NL). Een kapotte paal slaan we over, de rest blijft staan.
enum Lezer {
    private struct Heel: Decodable { let features: [Veilig] }
    private struct Veilig: Decodable { let f: Feature?; init(from d: Decoder) throws { f = try? Feature(from: d) } }
    private struct Feature: Decodable { let id: String; let geometry: Punt; let properties: Eigen }
    private struct Punt: Decodable { let coordinates: [Double] }
    private struct Eigen: Decodable { let address: String?; let last_updated: String?; let operator_name: String?; let owner_name: String?; let availabilities: [Soort]? }
    private struct Soort: Decodable { let available: Int?; let total: Int?; let connector_format: String?; let connector_type: String?; let power_max: Double?; let tariff_ids: [String]? }

    static func palen(_ data: Data) throws -> [Paal] {
        try JSONDecoder().decode(Heel.self, from: data).features.compactMap { v in
            guard let f = v.f, f.geometry.coordinates.count >= 2 else { return nil }
            let p = f.properties
            func vol(_ s: String?) -> String? { let t = s?.trimmingCharacters(in: .whitespaces) ?? ""; return t.isEmpty ? nil : t }
            return Paal(id: f.id, naam: vol(p.address) ?? String(localized: "Laadpaal"), lat: f.geometry.coordinates[1], lon: f.geometry.coordinates[0],
                        aanbieder: vol(p.operator_name) ?? vol(p.owner_name) ?? "",
                        aansluitingen: (p.availabilities ?? []).map {
                            Aansluiting(stekker: Stekker($0.connector_type ?? ""), kabel: $0.connector_format == "CABLE", kw: Int((($0.power_max ?? 0) / 1000).rounded()),
                                        vrij: $0.available ?? 0, totaal: $0.total ?? 0, tarieven: $0.tariff_ids ?? [])
                        },
                        gewijzigd: p.last_updated.flatMap(datum))
        }
    }
    static func datum(_ s: String) -> Date? {
        (try? Date.ISO8601FormatStyle().parse(s)) ?? (try? Date.ISO8601FormatStyle(includingFractionalSeconds: true).parse(s))
    }
}
