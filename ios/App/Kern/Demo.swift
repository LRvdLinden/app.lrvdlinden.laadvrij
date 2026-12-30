#if DEBUG
import MapKit
import SwiftUI

/// Voorbeeldgegevens voor schermafbeeldingen: start de app met `-scherm vrij|bezet|kaart|prijzen|blad|meldingen|drukte|passen|groep|groepmaken|prijsdag|reis|reisplan|auto|scan|storing|filter`.
/// Zit niet in de App Store-versie.
@MainActor
enum Demo {
    static let scherm = UserDefaults.standard.string(forKey: "scherm")

    static func paal(_ id: String, _ naam: String, _ lat: Double, _ lon: Double, _ vrij: Int, _ totaal: Int, kw: Int = 11, wie: String = "Vattenfall") -> Paal {
        Paal(id: id, naam: naam, lat: lat, lon: lon, aanbieder: wie, aansluitingen: [Aansluiting(stekker: .type2, kabel: false, kw: kw, vrij: vrij, totaal: totaal, tarieven: ["t" + id])], gewijzigd: .now - 900)
    }
    /// Echte snelladers tussen Apeldoorn en Maastricht, voor het voorbeeld van de routeplanner.
    static let laders: [Snellader] = [
        ("De Somp A50", "Fastned", 52.16621, 6.02611, 150, 4, 4), ("De Slenk A50", "Fastned", 52.00745, 5.81232, 300, 8, 7), ("Overbroek A15", "Fastned", 51.92169, 5.60329, 150, 4, 3),
        ("Batavierenweg 29", "Fastned", 51.96467, 5.89236, 300, 4, 4), ("Hondsiep A73", "Fastned", 51.68353, 5.89361, 300, 8, 8), ("Arnoud van Gelderweg 71", "Tango electric", 51.76382, 5.73313, 400, 4, 3),
        ("Ekkersrijt 4090", "NXT50Five", 51.49943, 5.46423, 150, 4, 3), ("Floraplein 15", "Shell Recharge", 51.41552, 5.49742, 300, 4, 4), ("Groote Bleek A2", "Fastned", 51.32506, 5.59233, 300, 6, 5),
        ("Roevenpeel A2", "Fastned", 51.25513, 5.76408, 400, 8, 7), ("Ellerbrug A2", "Fastned", 51.22073, 5.80897, 300, 8, 8), ("Het Anker A2", "Fastned", 51.05757, 5.82515, 300, 8, 6)
    ].enumerated().map { Snellader(id: "d\($0.offset)", naam: $0.element.0, aanbieder: $0.element.1, lat: $0.element.2, lon: $0.element.3, ccs: $0.element.4, chademo: 0, totaal: $0.element.5, vrij: $0.element.6) }

    static func reis(_ s: Staat) {
        let r = Reisplanner.shared
        s.auto = Autos.alle.first { $0.merk == "Kia" && $0.naam == "e-Niro 64 kWh" }
        r.demo(laders: laders)
        r.van = Doel(naam: "Apeldoorn", lat: 52.2112, lon: 5.9699); r.naar = Doel(naam: "Maastricht", lat: 50.8514, lon: 5.6909); r.start = 60; r.aankomst = 15; r.minKW = 100; r.kou = true
        if scherm == "reisplan", let a = s.auto { r.bereken(a, hier: nil) }
    }
    static func vul(_ s: Staat, bezet: Bool) -> [Paal] {
        let l = [paal("1", "Lindelaan 12", 52.2150, 5.9530, bezet ? 0 : 1, 2), paal("2", "Beukstraat 3", 52.2130, 5.9566, 2, 2), paal("3", "Esdoornplein", 52.2120, 5.9522, 1, 2),
                 paal("4", "Parkweg 40", 52.2160, 5.9572, 0, 2), paal("5", "Marktstraat 8", 52.2110, 5.9556, 2, 4, kw: 22, wie: "Allego"), paal("6", "Havenkade 21", 52.2139, 5.9505, 1, 2)]
        for (i, p) in zip(l, [0.37, 0.42, 0.35, 0.59, 0.69, 0.45]) { s.tarieven["t" + i.id] = Tarief(kwh: p, start: 0, tijdkosten: false, btwBekend: true); s.status[i.id] = i }
        if scherm == "prijsdag" { s.tarieven["t1"] = Tarief(kwh: 0.49, start: 0, tijdkosten: true, btwBekend: true, minuut: 0.02, dag: (0..<24).map { u in u < 7 ? 0.31 : u < 17 ? 0.49 : u < 21 ? 0.59 : 0.36 }) }
        let dag: [Int?] = [78, 80, 80, 78, 75, 70, 62, 45, 32, 24, 20, 22, 26, 28, 30, 38, 52, 68, 82, 88, 90, 88, 85, 80]
        let week: [Int?] = [70, 72, 72, 70, 70, 68, 66, 60, 52, 46, 44, 48, 55, 58, 56, 54, 58, 64, 70, 74, 76, 75, 74, 72]
        s.drukte["1"] = Drukte(sinds: 1, dagen: 35, uren: Array(repeating: dag, count: 5) + [week, week])
        return l
    }
}
#endif
