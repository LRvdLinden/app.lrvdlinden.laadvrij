#if DEBUG
import MapKit
import SwiftUI

/// Voorbeeldgegevens voor schermafbeeldingen: start de app met `-scherm vrij|bezet|kaart|prijzen|blad|meldingen|drukte|passen`.
/// Zit niet in de App Store-versie.
@MainActor
enum Demo {
    static let scherm = UserDefaults.standard.string(forKey: "scherm")

    static func paal(_ id: String, _ naam: String, _ lat: Double, _ lon: Double, _ vrij: Int, _ totaal: Int, kw: Int = 11, wie: String = "Vattenfall") -> Paal {
        Paal(id: id, naam: naam, lat: lat, lon: lon, aanbieder: wie, aansluitingen: [Aansluiting(stekker: .type2, kabel: false, kw: kw, vrij: vrij, totaal: totaal, tarieven: ["t" + id])], gewijzigd: .now - 1500)
    }
    static func vul(_ s: Staat, bezet: Bool) -> [Paal] {
        let l = [paal("1", "Lindelaan 12", 52.2150, 5.9530, bezet ? 0 : 1, 2), paal("2", "Beukstraat 3", 52.2130, 5.9566, 2, 2), paal("3", "Esdoornplein", 52.2120, 5.9522, 1, 2),
                 paal("4", "Parkweg 40", 52.2160, 5.9572, 0, 2), paal("5", "Marktstraat 8", 52.2110, 5.9556, 2, 4, kw: 22, wie: "Allego"), paal("6", "Havenkade 21", 52.2139, 5.9505, 1, 2)]
        for (i, p) in zip(l, [0.37, 0.42, 0.35, 0.59, 0.69, 0.45]) { s.tarieven["t" + i.id] = Tarief(kwh: p, start: 0, tijdkosten: false, btwBekend: true); s.status[i.id] = i }
        let dag: [Int?] = [78, 80, 80, 78, 75, 70, 62, 45, 32, 24, 20, 22, 26, 28, 30, 38, 52, 68, 82, 88, 90, 88, 85, 80]
        let week: [Int?] = [70, 72, 72, 70, 70, 68, 66, 60, 52, 46, 44, 48, 55, 58, 56, 54, 58, 64, 70, 74, 76, 75, 74, 72]
        s.drukte["1"] = Drukte(sinds: 1, dagen: 35, uren: Array(repeating: dag, count: 5) + [week, week])
        return l
    }
}
#endif
