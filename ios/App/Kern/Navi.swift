import CoreLocation
import Foundation

// Antwoord van de navigatieserver (website/beheer/api/_lib/navi.php) en de rekenregels. Zonder scherm, zodat iPhone en CarPlay ze delen.

struct NaviStrook: Decodable, Hashable, Sendable { let p: [String]; let g: Bool; var k: String? }
struct NaviStap: Decodable, Hashable, Sendable {
    let soort: String, pijl: String, kop: String, sub: String, zin: String, weg: String
    var bord: String?, afrit: String?, rotonde: Int?, stroken: [NaviStrook]?
    let i: Int, m: Int, s: Int
}
struct NaviMelding: Hashable, Identifiable, Sendable {
    let id: String, soort: String, tekst: String, lat: Double, lon: Double
    /// Meters op de route. Zonder route (Meerijden): hoe ver weg het nu is.
    var op = 0, lengte: Int?, vertraging: Int?, kmu: Int?, stroken: [String]?, limiet: Int?, koers: Int?
    /// Van gebruikers: hoeveel mensen het zagen, of het alleen van hen komt en het nummer om op te stemmen.
    var n: Int?, gebruiker: Bool?, mid: String?
}
/// Flitspaal, roodlichtcamera, trajectcontrole of een snelheidscontrole die iemand meldde. Alleen in Nederland en alleen als de gebruiker het aanzet.
struct NaviFlits: Hashable, Identifiable, Sendable {
    let id: String, soort: String
    var op = 0, lengte: Int?, limiet: Int?, n: Int?, mid: String?
    var lat: Double?, lon: Double?, koers: Int?, lijn: String?
    var stemId: String? { mid ?? (soort == "flitser" ? id : nil) }
}
struct NaviRoute: Hashable, Sendable {
    let m: Int, s: Int, lijn: String, stappen: [NaviStap], limiet: [[Int]], wegen: [String], landen: [String], via: String
    var verkeer: [NaviMelding], vertraging: Int
    var kenmerk = "", tol = false, veer = false, snelweg = true, lichten: [Int] = [], flits: [NaviFlits] = []
    var totaal: Int { s + vertraging }
}
struct NaviAntwoord: Decodable, Sendable { let routes: [NaviRoute]; let verkeerIn: [String] }
struct NaviVerkeer: Decodable, Sendable { let verkeer: [NaviMelding]; let vertraging: Int; let verkeerIn: [String]; var flits: [NaviFlits]?; var lichten: [Int]? }
struct NaviRond: Decodable, Sendable { var inNl: Bool?; var verkeerIn: [String]?; let verkeer: [NaviMelding]; var flits: [NaviFlits]? }

// Nieuwe velden mogen ontbreken of anders zijn: dan blijft de rest van de route bruikbaar, ook met een oudere server.
private struct Vak: CodingKey { let stringValue: String; var intValue: Int? { nil }; init(_ s: String) { stringValue = s }; init?(stringValue s: String) { stringValue = s }; init?(intValue: Int) { nil } }
private extension KeyedDecodingContainer where Key == Vak {
    func moet<T: Decodable>(_ k: String) throws -> T { try decode(T.self, forKey: Vak(k)) }
    func mag<T: Decodable>(_ k: String) -> T? { (try? decodeIfPresent(T.self, forKey: Vak(k))) ?? nil }
    /// Meters en graden komen soms als kommagetal.
    func getal(_ k: String) -> Int? { let d: Double? = mag(k); return d.map { Int($0.rounded()) } }
    func woord(_ k: String) -> String? { let s: String? = mag(k); return s ?? getal(k).map(String.init) }
}
extension NaviMelding: Decodable {
    init(from d: Decoder) throws {
        let c = try d.container(keyedBy: Vak.self), s: String = try c.moet("soort"), la: Double = try c.moet("lat"), lo: Double = try c.moet("lon")
        self.init(id: c.woord("id") ?? "\(s)\(la),\(lo)", soort: s, tekst: c.mag("tekst") ?? NaviTekst.standaard(s), lat: la, lon: lo, op: c.getal("op") ?? 0, lengte: c.getal("lengte"), vertraging: c.getal("vertraging"),
                  kmu: c.getal("kmu"), stroken: c.mag("stroken"), limiet: c.getal("limiet"), koers: c.getal("koers"), n: c.getal("n"), gebruiker: c.mag("gebruiker"), mid: c.woord("mid"))
    }
}
extension NaviFlits: Decodable {
    init(from d: Decoder) throws {
        let c = try d.container(keyedBy: Vak.self)
        self.init(id: c.woord("id") ?? UUID().uuidString, soort: try c.moet("soort"), op: c.getal("op") ?? 0, lengte: c.getal("lengte"), limiet: c.getal("limiet"), n: c.getal("n"), mid: c.woord("mid"),
                  lat: c.mag("lat"), lon: c.mag("lon"), koers: c.getal("koers"), lijn: c.mag("lijn"))
    }
}
extension NaviRoute: Decodable {
    init(from d: Decoder) throws {
        let c = try d.container(keyedBy: Vak.self)
        self.init(m: try c.moet("m"), s: try c.moet("s"), lijn: try c.moet("lijn"), stappen: try c.moet("stappen"), limiet: c.mag("limiet") ?? [], wegen: c.mag("wegen") ?? [], landen: c.mag("landen") ?? [], via: c.mag("via") ?? "",
                  verkeer: c.mag("verkeer") ?? [], vertraging: c.getal("vertraging") ?? 0, kenmerk: c.mag("kenmerk") ?? "", tol: c.mag("tol") ?? false, veer: c.mag("veer") ?? false, snelweg: c.mag("snelweg") ?? true,
                  lichten: c.mag("lichten") ?? [], flits: c.mag("flits") ?? [])
    }
}

/// Een route met afstanden per punt: waar ben je, wat komt eraan.
final class Spoor: Sendable {
    let punten: [CLLocationCoordinate2D], af: [Double], stapOp: [Double]
    convenience init(_ r: NaviRoute) { self.init(punten: Self.uit(r.lijn), stappen: r.stappen.map(\.i)) }
    init(punten p: [CLLocationCoordinate2D], stappen: [Int] = []) {
        punten = p
        var a = [0.0]; a.reserveCapacity(p.count)
        for i in p.indices.dropFirst() { a.append(a[i - 1] + Self.meters(p[i - 1], p[i])) }
        af = a; stapOp = stappen.map { a.isEmpty ? 0 : a[min(max(0, $0), a.count - 1)] }
    }
    var lengte: Double { af.last ?? 0 }

    static func uit(_ s: String) -> [CLLocationCoordinate2D] {
        var u: [CLLocationCoordinate2D] = [], la = 0, lo = 0; let b = Array(s.utf8); var i = 0
        func een() -> Int? { var r = 0, sh = 0; while i < b.count { let x = Int(b[i]) - 63; i += 1; r |= (x & 31) << sh; sh += 5; if x < 32 { return r & 1 == 1 ? ~(r >> 1) : r >> 1 } }; return nil }
        while i < b.count, let a = een(), let c = een() { la += a; lo += c; u.append(.init(latitude: Double(la) / 1e5, longitude: Double(lo) / 1e5)) }
        return u
    }
    static func lijn(_ p: some Sequence<CLLocationCoordinate2D>) -> String {
        var s: [UInt8] = [], a = 0, b = 0
        for c in p {
            let x = Int((c.latitude * 1e5).rounded()), y = Int((c.longitude * 1e5).rounded())
            for d in [x - a, y - b] { var v = d < 0 ? ~(d << 1) : d << 1; while v >= 32 { s.append(UInt8((32 | (v & 31)) + 63)); v >>= 5 }; s.append(UInt8(v + 63)) }
            a = x; b = y
        }
        return String(decoding: s, as: UTF8.self)
    }
    static func meters(_ a: CLLocationCoordinate2D, _ b: CLLocationCoordinate2D) -> Double {
        111_194.9 * hypot(b.latitude - a.latitude, (b.longitude - a.longitude) * cos((a.latitude + b.latitude) / 2 * .pi / 180))
    }
    static func koers(_ a: CLLocationCoordinate2D, _ b: CLLocationCoordinate2D) -> Double {
        let k = atan2((b.longitude - a.longitude) * cos((a.latitude + b.latitude) / 2 * .pi / 180), b.latitude - a.latitude) * 180 / .pi
        return k < 0 ? k + 360 : k
    }
    static func hoek(_ a: Double, _ b: Double) -> Double { let d = abs(a - b).truncatingRemainder(dividingBy: 360); return d > 180 ? 360 - d : d }

    struct Raak { let op: Double, naast: Double, punt: CLLocationCoordinate2D, koers: Double }
    /// Zoekt vlak voor en na de vorige plek, zodat een lus of parallelweg je niet laat verspringen.
    func raak(_ c: CLLocationCoordinate2D, koers: Double?, vanaf: Double, venster: Double = 2000) -> Raak? {
        guard punten.count > 1 else { return nil }
        var beste: Raak?, score = Double.infinity
        let k = cos(c.latitude * .pi / 180); var i = max(1, index(vanaf - 120))
        while i < punten.count, af[i - 1] <= vanaf + venster {
            let a = punten[i - 1], b = punten[i], dx = (b.longitude - a.longitude) * k, dy = b.latitude - a.latitude, l = dx * dx + dy * dy
            if l > 0 {
                let t = max(0, min(1, ((c.longitude - a.longitude) * k * dx + (c.latitude - a.latitude) * dy) / l))
                let p = CLLocationCoordinate2D(latitude: a.latitude + t * dy, longitude: a.longitude + t * (b.longitude - a.longitude)), d = Self.meters(c, p), r = Self.koers(a, b)
                let s = d + (koers.map { Self.hoek($0, r) > 70 ? 60 : 0 } ?? 0)
                if s < score { score = s; beste = Raak(op: af[i - 1] + t * (af[i] - af[i - 1]), naast: s, punt: p, koers: r) }
            }
            i += 1
        }
        return beste
    }
    /// Eerste punt op of na deze afstand.
    func index(_ m: Double) -> Int { var a = 0, b = max(0, af.count - 1); while a < b { let k = (a + b) / 2; if af[k] < m { a = k + 1 } else { b = k } }; return a }
    func plek(_ m: Double) -> CLLocationCoordinate2D {
        guard punten.count > 1 else { return punten.first ?? .init() }
        let i = max(1, index(m)), d = af[i] - af[i - 1], t = d > 0 ? max(0, min(1, (m - af[i - 1]) / d)) : 0, a = punten[i - 1], b = punten[i]
        return .init(latitude: a.latitude + t * (b.latitude - a.latitude), longitude: a.longitude + t * (b.longitude - a.longitude))
    }
    func stuk(_ van: Double, _ tot: Double) -> [CLLocationCoordinate2D] {
        guard tot > van, punten.count > 1 else { return [] }
        let i = index(van), j = index(tot); return [plek(van)] + (i < j ? Array(punten[i..<j]) : []) + [plek(tot)]
    }
}

/// Je gemiddelde over een trajectcontrole, vanaf het punt waar je hem in reed.
struct TrajectMeter: Equatable, Sendable {
    let id: String, limiet: Int?, van: Double, tot: Double, begin: Date
    var op: Double, nu: Date
    var rest: Double { max(0, tot - op) }
    var deel: Double { tot > van ? min(1, max(0, (op - van) / (tot - van))) : 0 }
    /// Pas na 100 meter zegt het gemiddelde iets.
    var gemiddeld: Int? { let t = nu.timeIntervalSince(begin); return t > 2 && op - van > 100 ? Int(((op - van) / t * 3.6).rounded()) : nil }
    var teHard: Bool { if let g = gemiddeld, let l = limiet { g > l } else { false } }
}

enum NaviTekst {
    /// Voor een melding zonder eigen tekst van de server.
    static func standaard(_ soort: String) -> String {
        switch soort {
        case "file": "Langzaam verkeer"; case "ongeval": "Ongeval"; case "pech": "Stilstaande auto"; case "obstakel": "Iets op de weg"; case "werk": "Wegwerkzaamheden"; case "dicht": "Weg afgesloten"
        case "brug": "Brug open"; case "zicht": "Slecht zicht"; case "glad": "Gladde weg"; case "hulpdienst": "Er nadert een ambulance. Maak rustig ruimte"
        case "flitspaal": "Flitspaal"; case "roodlicht": "Roodlichtcamera"; case "traject": "Trajectcontrole"; case "flitser": "Snelheidscontrole"
        default: "Melding"
        }
    }
    /// Op het scherm: 12 km, 1,2 km, 800 m, 40 m.
    static func afstand(_ m: Double) -> String {
        if m >= 9950 { return "\(Int((m / 1000).rounded())) km" }
        if m >= 950 { return (m / 1000).formatted(.number.precision(.fractionLength(1)).locale(Locale(identifier: "nl_NL"))) + " km" }
        return "\(max(0, m >= 250 ? Int((m / 50).rounded()) * 50 : Int((m / 10).rounded()) * 10)) m"
    }
    /// Voor de stem: "2 kilometer", "800 meter".
    static func gesproken(_ m: Double) -> String {
        if m >= 1750 { return "\(Int((m / 1000).rounded())) kilometer" }
        if m >= 1250 { return "anderhalve kilometer" }
        if m >= 950 { return "1 kilometer" }
        return "\(m >= 250 ? Int((m / 100).rounded()) * 100 : max(10, Int((m / 10).rounded()) * 10)) meter"
    }
    /// "Kies een van de twee rechter rijstroken", alleen als de goede stroken aaneengesloten aan een kant liggen.
    static func stroken(_ l: [NaviStrook]) -> String? {
        let g = l.map(\.g), n = g.filter { $0 }.count; guard n > 0, n < g.count else { return nil }
        let tel = ["", "", "twee ", "drie ", "vier "]
        for (kant, reeks) in [("rechter", Array(g.reversed())), ("linker", g)] where reeks.prefix(n).allSatisfy({ $0 }) {
            return n == 1 ? "Houd de \(kant)rijstrook aan" : "Kies een van de \(n < tel.count ? tel[n] : "")\(kant) rijstroken"
        }
        return n == 1 ? "Kies de \(["eerste", "tweede", "derde", "vierde", "vijfde", "zesde"][min(5, g.firstIndex(of: true) ?? 0)]) rijstrook van links" : nil
    }
    static func kruis(_ l: [String]) -> String {
        let x = l.indices.filter { l[$0] == "x" }
        if x.count == l.count { return "Alle rijstroken dicht" }
        if x == [l.count - 1] { return "Rechterrijstrook dicht" }
        if x == [0] { return "Linkerrijstrook dicht" }
        return x.count == 1 ? "Rijstrook \(x[0] + 1) dicht" : "\(x.count) rijstroken dicht"
    }
    static func isFlits(_ s: String) -> Bool { ["flitspaal", "roodlicht", "traject", "flitser"].contains(s) }
    static func flits(_ f: NaviFlits, over d: Double) -> String {
        let max = f.limiet.map { " De maximumsnelheid is \($0)." } ?? ""
        return f.soort == "traject" ? "Let op. Over \(gesproken(d)) begint een trajectcontrole.\(max)" : "Let op. Over \(gesproken(d)) \(f.soort == "flitser" ? "is een snelheidscontrole gemeld" : f.soort == "roodlicht" ? "een roodlichtcamera" : "een flitspaal").\(max)"
    }
    static func melding(_ m: NaviMelding) -> String {
        if m.soort == "kruis", let s = m.stroken { return kruis(s) }
        if m.soort == "file", let l = m.lengte, l > 0 { return "\(m.tekst) over \(afstand(Double(l)))" }
        return m.tekst
    }
    /// Wanneer de stem iets zegt: hoe harder je rijdt, hoe eerder.
    static func momenten(_ kmu: Double, _ v: Vervoer = .auto) -> [Double] { v == .lopen ? [100, 15] : kmu >= 80 ? [2000, 800, 250] : kmu >= 45 ? [800, 300, 80] : [250, 90, 25] }
}
