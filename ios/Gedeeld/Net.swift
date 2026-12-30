import Foundation
#if canImport(FoundationNetworking)
import FoundationNetworking
#endif

struct NetFout: LocalizedError { let code: Int; var errorDescription: String? { String(localized: "Geen verbinding met de laadpaaldata.") } }

enum Net {
    private static let ndw = "https://dotnl.ndw.nu/api/rest/geojson/dynamic-road-status/charge-point-data/v1/features"
    private static let sessie: URLSession = {
        let c = URLSessionConfiguration.default
        c.timeoutIntervalForRequest = 15; c.requestCachePolicy = .reloadIgnoringLocalCacheData
        return URLSession(configuration: c)
    }()

    static func haal(_ r: URLRequest) async throws -> Data {
        let (d, a) = try await sessie.data(for: r)
        let code = (a as? HTTPURLResponse)?.statusCode ?? 0
        guard (200..<300).contains(code) else { throw NetFout(code: code) }
        return d
    }

    static func palen(west: Double, zuid: Double, oost: Double, noord: Double) async throws -> [Paal] {
        func g(_ v: Double) -> String { v.formatted(.number.precision(.fractionLength(5)).grouping(.never).locale(Locale(identifier: "en_US_POSIX"))) }
        return try Lezer.palen(await haal(URLRequest(url: URL(string: ndw + "?bbox=\(g(west)),\(g(zuid)),\(g(oost)),\(g(noord))")!)))
    }
    static func rond(_ lat: Double, _ lon: Double, straal: Double = 600) async throws -> [Paal] {
        let a = straal / 111_320, o = straal / 68_000
        return try await palen(west: lon - o, zuid: lat - a, oost: lon + o, noord: lat + a).sorted { meters(lat, lon, $0.lat, $0.lon) < meters(lat, lon, $1.lat, $1.lon) }
    }
    static func paal(_ p: Plek) async throws -> Paal? { try await rond(p.lat, p.lon, straal: 60).first { $0.id == p.id } }

    /// Prijzen per tarief-id, 30 minuten onthouden (een tarief kan per tijdstip verschillen).
    static func tarieven(_ ids: [String]) async -> [String: Tarief] {
        let mist = Array(await cache.mist(ids).prefix(300))
        await withTaskGroup(of: ([String], [String: Tarief]?).self) { g in
            for i in stride(from: 0, to: mist.count, by: 50) {
                let deel = Array(mist[i..<min(i + 50, mist.count)])
                g.addTask {
                    struct Uit: Decodable { let tarieven: [String: Tarief] }
                    let u = Laadvrij.api.appending(path: "tarieven").appending(queryItems: [.init(name: "ids", value: deel.joined(separator: ",")), .init(name: "dag", value: "1")])
                    return (deel, try? JSONDecoder().decode(Uit.self, from: await haal(URLRequest(url: u))).tarieven)
                }
            }
            for await (deel, t) in g { if let t { await cache.zet(deel, t) } }
        }
        return await cache.geef(ids)
    }
    private static let cache = TariefCache()

    static func stuur(_ pad: String, _ body: some Encodable) async -> Bool {
        var r = URLRequest(url: Laadvrij.api.appending(path: pad)); r.httpMethod = "POST"
        r.setValue("application/json", forHTTPHeaderField: "Content-Type")
        r.httpBody = try? JSONEncoder().encode(body)
        return (try? await haal(r)) != nil
    }
}

actor TariefCache {
    private var d: [String: (Date, Tarief?)] = [:]
    func mist(_ ids: [String]) -> [String] { Set(ids).filter { (d[$0]?.0 ?? .distantPast).timeIntervalSinceNow < -1800 }.sorted() }
    func zet(_ ids: [String], _ t: [String: Tarief]) { for i in ids { d[i] = (.now, t[i]) } }
    func geef(_ ids: [String]) -> [String: Tarief] { var u: [String: Tarief] = [:]; for i in ids { if let t = d[i]?.1 { u[i] = t } }; return u }
}
