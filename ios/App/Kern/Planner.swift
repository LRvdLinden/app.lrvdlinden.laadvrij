import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif

/// Een elektrische auto: uit de lijst (Open EV Data) of zelf ingevuld.
struct Auto: Codable, Hashable, Identifiable, Sendable {
    var id: String
    var merk: String
    var naam: String
    var jaar: Int
    var kWh: Double         // bruikbare accu
    var verbruik: Double    // kWh per 100 km
    var ac: Double
    var dc: Double
    var stekker: String     // "ccs" of "chademo"
    var curve: [[Double]]   // [[percentage, kW]]

    enum CodingKeys: String, CodingKey { case id, merk = "m", naam = "n", jaar = "j", kWh = "k", verbruik = "v", ac, dc, stekker = "s", curve = "c" }
    var titel: String { naam.lowercased().hasPrefix(merk.lowercased()) && !merk.isEmpty ? naam : [merk, naam].filter { !$0.isEmpty }.joined(separator: " ") }
    /// Bereik in km met een volle accu.
    var bereik: Double { kWh / max(verbruik, 5) * 100 }

    /// Vermogen dat de auto bij dit accupercentage aankan.
    func kan(_ p: Double) -> Double {
        guard let eerste = curve.first, let laatste = curve.last else { return dc * (p < 60 ? 1 : p < 80 ? 0.7 : 0.35) }
        if p <= eerste[0] { return eerste[1] }
        for (a, b) in zip(curve, curve.dropFirst()) where p <= b[0] { return b[0] == a[0] ? b[1] : a[1] + (b[1] - a[1]) * (p - a[0]) / (b[0] - a[0]) }
        return laatste[1]
    }
    /// Minuten om van het ene naar het andere percentage te laden; 8% gaat verloren als warmte.
    func laadtijd(van a: Double, tot b: Double, kW: Double, snel: Bool = true) -> Double {
        guard b > a, kW > 0 else { return 0 }
        var m = 0.0, p = a
        while p < b {
            let d = min(1, b - p), v = max(1, min(kW, snel ? kan(p + d / 2) : ac))
            m += kWh * d / 100 / (v * 0.92) * 60; p += d
        }
        return m
    }
}

/// Een snellader uit de lijst van de server.
struct Snellader: Codable, Hashable, Identifiable, Sendable {
    let id: String, naam: String, aanbieder: String
    let lat: Double, lon: Double
    let ccs: Int, chademo: Int
    let totaal: Int, vrij: Int
    func kW(_ stekker: String) -> Int { stekker == "chademo" ? chademo : ccs }
}

struct Punt: Hashable, Sendable { let lat: Double; let lon: Double }

struct ReisVraag: Sendable {
    var auto: Auto
    var start = 80.0        // accu bij vertrek, in procent
    var aankomst = 15.0     // minimaal over op de bestemming
    var minKW = 50
    var kou = false         // 20% meer verbruik
    var aanbieders: Set<String> = []
    var verbruik: Double { auto.verbruik * (kou ? 1.2 : 1) }
    /// Kilometers per procent accu.
    var kmPerProcent: Double { auto.kWh / 100 / verbruik * 100 }
}

struct Laadstop: Codable, Hashable, Identifiable, Sendable {
    let lader: Snellader
    let km: Double          // afstand vanaf vertrek
    let van: Double, tot: Double
    let minuten: Double
    var id: String { lader.id }
}

struct Reisplan: Sendable {
    let stops: [Laadstop]
    let km: Double
    let rijden: Double      // minuten
    let over: Double        // accu bij aankomst
    let langs: [(lader: Snellader, km: Double, om: Double)]
    var laden: Double { stops.reduce(0) { $0 + $1.minuten } }
    /// Rijden, laden en per stop 5 minuten om aan te sluiten.
    var totaal: Double { rijden + laden + Double(stops.count) * 5 }
}

enum Planner {
    static let buffer = 10.0        // zoveel procent houden we over bij elke stop
    static let naast = 3.0          // km van de route
    static let vol = 80.0

    /// Laders langs de route met de afstand vanaf vertrek en hoeveel km ernaast.
    static func langs(_ lijn: [Punt], km totaal: Double, laders: [Snellader], vraag q: ReisVraag) -> [(lader: Snellader, km: Double, om: Double)] {
        guard lijn.count > 1 else { return [] }
        var s = [0.0]
        for (a, b) in zip(lijn, lijn.dropFirst()) { s.append(s.last! + meters(a.lat, a.lon, b.lat, b.lon) / 1000) }
        let schaal = s.last! > 0 ? totaal / s.last! : 1
        let n = lijn.map(\.lat).max()! + 0.03, z = lijn.map(\.lat).min()! - 0.03, o = lijn.map(\.lon).max()! + 0.05, w = lijn.map(\.lon).min()! - 0.05
        var u: [(lader: Snellader, km: Double, om: Double)] = []
        for l in laders where l.kW(q.auto.stekker) >= q.minKW && l.totaal > 0 && l.lat < n && l.lat > z && l.lon < o && l.lon > w && (q.aanbieders.isEmpty || q.aanbieders.contains(l.aanbieder)) {
            let kx = 111.32 * cos(l.lat * .pi / 180), ky = 110.57
            var beste = (d: Double.infinity, km: 0.0)
            for i in 1..<lijn.count {
                let ax = (lijn[i - 1].lon - l.lon) * kx, ay = (lijn[i - 1].lat - l.lat) * ky, bx = (lijn[i].lon - l.lon) * kx, by = (lijn[i].lat - l.lat) * ky
                let dx = bx - ax, dy = by - ay, len = dx * dx + dy * dy
                let t = len > 0 ? min(1, max(0, -(ax * dx + ay * dy) / len)) : 0
                let d = ((ax + t * dx) * (ax + t * dx) + (ay + t * dy) * (ay + t * dy)).squareRoot()
                if d < beste.d { beste = (d, s[i - 1] + (s[i] - s[i - 1]) * t) }
            }
            if beste.d <= naast { u.append((l, beste.km * schaal, beste.d)) }
        }
        return u.sorted { ($0.km, $0.lader.id) < ($1.km, $1.lader.id) }
    }

    /// Snelste reeks laadstops, of nil als er een stuk is dat de auto niet haalt.
    static func plan(_ lijn: [Punt], km: Double, minuten: Double, laders: [Snellader], vraag q: ReisVraag) -> Reisplan? {
        let l = langs(lijn, km: km, laders: laders, vraag: q), per = q.kmPerProcent
        let direct = q.start - km / per
        if direct >= q.aankomst { return Reisplan(stops: [], km: km, rijden: minuten, over: direct, langs: l) }

        struct Stand { var kost: Double; var accu: Double; var vorige: Int }      // accu bij aankomst bij deze lader
        var st = [Stand?](repeating: nil, count: l.count), einde: (kost: Double, i: Int, tot: Double)?
        func om(_ i: Int) -> Double { l[i].om * 1.3 }                             // km heen naar de lader
        /// Vaste kosten van een stop in minuten: aansluiten, omrijden en de kans op wachten.
        func stop(_ i: Int) -> Double {
            let x = l[i].lader
            return 5 + om(i) * 2 / 50 * 60 + (x.totaal == 1 ? 8 : x.totaal < 4 ? 3 : 0) + (x.vrij == 0 ? 8 : 0)
        }
        for i in l.indices {
            let a = q.start - (l[i].km + om(i)) / per
            if a >= buffer { st[i] = Stand(kost: stop(i), accu: a, vorige: -1) }
        }
        for i in l.indices {
            guard let s = st[i] else { continue }
            let kw = Double(l[i].lader.kW(q.auto.stekker))
            // in één keer door naar de bestemming
            let nodig = q.aankomst + (km - l[i].km + om(i)) / per
            if nodig <= 100 {
                let tot = max(nodig, s.accu), k = s.kost + q.auto.laadtijd(van: s.accu, tot: tot, kW: kw)
                if einde == nil || k < einde!.kost { einde = (k, i, tot) }
            }
            // of tot 80% en dan naar een volgende lader
            guard s.accu < vol else { continue }
            let k = s.kost + q.auto.laadtijd(van: s.accu, tot: vol, kW: kw)
            for j in l.indices where j > i && l[j].km > l[i].km + 1 {
                let a = vol - (l[j].km - l[i].km + om(i) + om(j)) / per
                if a < buffer { continue }
                let nieuw = k + stop(j)
                if st[j] == nil || nieuw < st[j]!.kost { st[j] = Stand(kost: nieuw, accu: a, vorige: i) }
            }
        }
        guard let e = einde else { return nil }
        var stops: [Laadstop] = [], i = e.i, tot = e.tot
        while i >= 0 {
            let s = st[i]!
            stops.insert(Laadstop(lader: l[i].lader, km: l[i].km, van: s.accu, tot: tot, minuten: q.auto.laadtijd(van: s.accu, tot: tot, kW: Double(l[i].lader.kW(q.auto.stekker)))), at: 0)
            i = s.vorige; tot = vol
        }
        return Reisplan(stops: stops, km: km, rijden: minuten, over: q.aankomst, langs: l)
    }
}

extension Net {
    /// Alle snelladers van Nederland, met de stand van hooguit een half uur oud.
    static func snelladers() async throws -> [Snellader] {
        let d = try await haal(URLRequest(url: Laadvrij.api.appending(path: "snelladers")))
        guard let j = try JSONSerialization.jsonObject(with: d) as? [String: Any], let l = j["palen"] as? [[Any]] else { return [] }
        return l.compactMap(Snellader.init(rij:))
    }
    /// Snelladers langs een route, ook in het buitenland. Daar is de stand onbekend (vrij is -1).
    static func laders(langs p: [Punt], stekker: String) async throws -> [Snellader] {
        struct Body: Encodable { let lijn: String, stekker: String, kw: Int }
        var r = URLRequest(url: Laadvrij.api.appending(path: "navi/laders"), timeoutInterval: 30); r.httpMethod = "POST"; r.setValue("application/json", forHTTPHeaderField: "Content-Type")
        r.httpBody = try JSONEncoder().encode(Body(lijn: Spoor.lijn(p.map { .init(latitude: $0.lat, longitude: $0.lon) }), stekker: stekker, kw: 50))
        guard let j = try JSONSerialization.jsonObject(with: await haal(r)) as? [String: Any], let l = j["palen"] as? [[Any]] else { return [] }
        return l.compactMap(Snellader.init(rij:))
    }
    /// Zoekt de paal bij een gescande QR-code of een getypt paalnummer.
    static func paal(code: String) async throws -> [Gevonden] {
        struct Uit: Decodable { let palen: [Gevonden] }
        let u = Laadvrij.api.appending(path: "paal").appending(queryItems: [.init(name: "code", value: String(code.prefix(500)))])
        return try JSONDecoder().decode(Uit.self, from: await haal(URLRequest(url: u))).palen
    }
    static func storingen(_ ids: [String]) async -> [String: Storing] {
        struct Uit: Decodable { let storingen: [String: Storing] }
        let u = Laadvrij.api.appending(path: "storingen").appending(queryItems: [.init(name: "ids", value: ids.joined(separator: ","))])
        guard let d = try? await haal(URLRequest(url: u)) else { return [:] }
        return (try? JSONDecoder().decode(Uit.self, from: d).storingen) ?? [:]
    }
}

struct Gevonden: Decodable, Hashable, Identifiable, Sendable {
    let id: String, naam: String, lat: Double, lon: Double, aanbieder: String
    var plek: Plek { Plek(id: id, naam: naam, lat: lat, lon: lon) }
}
struct Storing: Decodable, Hashable, Sendable { let n: Int; let soort: String; let at: Int; let defect: Int }

/// Wat je over een paal kunt melden. De server kent alleen deze codes.
enum StoringSoort: String, CaseIterable, Identifiable, Sendable {
    case laadt_niet, scherm, kabel, pas, geblokkeerd, werkt
    var id: String { rawValue }
    var naam: String {
        switch self {
        case .laadt_niet: String(localized: "De paal laadt niet"); case .scherm: String(localized: "Scherm of lampje is stuk")
        case .kabel: String(localized: "Kabel of stekker is stuk"); case .pas: String(localized: "Mijn laadpas werkt niet")
        case .geblokkeerd: String(localized: "De plek is geblokkeerd"); case .werkt: String(localized: "De paal werkt weer")
        }
    }
    var icoon: String {
        switch self { case .laadt_niet: "bolt.slash"; case .scherm: "lightbulb.slash"; case .kabel: "powerplug"; case .pas: "creditcard.trianglebadge.exclamationmark"; case .geblokkeerd: "nosign"; case .werkt: "checkmark.circle" }
    }
}

extension Snellader {
    init?(rij r: [Any]) {
        guard r.count >= 9, let id = r[0] as? String, let naam = r[1] as? String, let lat = (r[3] as? NSNumber)?.doubleValue, let lon = (r[4] as? NSNumber)?.doubleValue else { return nil }
        let s = r[6] as? [String: Any] ?? [:]
        func i(_ x: Any?) -> Int { (x as? NSNumber)?.intValue ?? 0 }
        self.init(id: id, naam: naam, aanbieder: r[2] as? String ?? "", lat: lat, lon: lon, ccs: i(s["ccs"]), chademo: i(s["chademo"]), totaal: i(r[7]), vrij: i(r[8]))
    }
}
