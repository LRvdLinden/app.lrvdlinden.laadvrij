import CoreLocation
import SwiftUI

/// Bij pech met een lege accu: de dichtstbijzijnde vrije laadpaal.
struct WaarExtra: View {
    let plek: CLLocationCoordinate2D
    @State private var paal: Paal?
    @State private var gezocht: CLLocationCoordinate2D?
    @Environment(\.dismiss) private var dicht
    var body: some View {
        Group {
            if let p = paal {
                Button { dicht(); if Rit.shared.fase == .rijden { Rit.shared.voegStopToe(p.plek) } else { Rit.shared.begin(p.plek) } } label: {
                    HStack(spacing: 12) {
                        Image(systemName: "bolt.fill").font(.title2)
                        VStack(alignment: .leading, spacing: 1) { Text("Vrije laadpaal op \(NaviTekst.afstand(Spoor.meters(plek, .init(latitude: p.lat, longitude: p.lon))))").font(.headline); Text("\(p.naam), \(standTekst(p.vrij, p.totaal))").font(.subheadline).lineLimit(2) }
                        Spacer(minLength: 0); Image(systemName: "chevron.right").font(.subheadline.bold())
                    }.padding(16).foregroundStyle(Theme.inkt).background(Theme.limoen, in: RoundedRectangle(cornerRadius: 20, style: .continuous))
                }.buttonStyle(.plain).accessibilityElement(children: .combine).accessibilityHint("Start de route")
            }
        }.task(id: "\(Int(plek.latitude * 500)) \(Int(plek.longitude * 300))") {
            if let g = gezocht, Spoor.meters(g, plek) < 300 { return }; gezocht = plek
            for straal in [3000.0, 10_000] {
                let l = ((try? await Net.rond(plek.latitude, plek.longitude, straal: straal)) ?? []).filter { $0.isVrij && Staat.shared.filter.past($0) }
                if let p = l.min(by: { Spoor.meters(plek, .init(latitude: $0.lat, longitude: $0.lon)) < Spoor.meters(plek, .init(latitude: $1.lat, longitude: $1.lon)) }) { paal = p; return }
            }
        }
    }
}
