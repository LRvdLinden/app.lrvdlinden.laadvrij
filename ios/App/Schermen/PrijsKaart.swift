import Charts
import SwiftUI

/// Prijs per uur van vandaag. Staat er alleen als de aanbieder overdag verschillende prijzen doorgeeft.
struct PrijsKaart: View {
    let tarief: Tarief?
    @State private var gekozen: Int?

    private struct Uur: Identifiable { let id: Int; let prijs: Double }
    private var nu: Int {
        #if DEBUG
        if Demo.scherm != nil { return 10 }
        #endif
        return Drukte.nu().uur
    }

    var body: some View {
        if let dag = tarief?.dag, let m = Prijsmoment(dag, uur: nu) {
            let uren = dag.enumerated().compactMap { u, p in p.map { Uur(id: u, prijs: $0) } }
            let laag = uren.map(\.prijs).min() ?? 0, hoog = uren.map(\.prijs).max() ?? 1
            VStack(alignment: .leading, spacing: 14) {
                HStack(alignment: .top) {
                    VStack(alignment: .leading, spacing: 2) {
                        Text(gekozen.map { String(localized: "\($0):00 tot \($0 + 1):00") } ?? m.kop).font(.groot(21, .title3)).fixedSize(horizontal: false, vertical: true)
                        Text(gekozen == nil ? m.onder : String(localized: "Paaltarief per kWh")).font(.subheadline).foregroundStyle(Theme.grijs)
                    }
                    Spacer(minLength: 12)
                    if let p = dag[gekozen ?? nu] { Text(euro(p)).font(.groot(27, .title2)).foregroundStyle(Theme.accent).contentTransition(.numericText()) }
                }
                .animation(.snappy, value: gekozen).accessibilityElement(children: .combine)
                Chart(uren) { u in
                    RectangleMark(xStart: .value("Uur", Double(u.id) + 0.1), xEnd: .value("Uur", Double(u.id) + 0.9), yStart: .value("Prijs", 0), yEnd: .value("Prijs", u.prijs))
                        .cornerRadius(4)
                        .foregroundStyle(u.prijs <= laag + 0.0001 ? Theme.accent : Color(light: 0xC9BAF3, dark: 0x5A4391))
                        .opacity((gekozen ?? nu) == u.id ? 1 : 0.6)
                        .accessibilityLabel(Text("\(u.id) uur")).accessibilityValue(Text(euro(u.prijs)))
                }
                .chartXScale(domain: 0...24).chartYScale(domain: 0...(hoog * 1.08))
                .chartXAxis { AxisMarks(values: [0, 6, 12, 18, 24]) { v in AxisValueLabel { if let u = v.as(Int.self) { Text(verbatim: "\(u)").font(.caption) } } } }
                .chartYAxis { AxisMarks(position: .leading, values: .automatic(desiredCount: 3)) { v in
                    AxisGridLine(stroke: StrokeStyle(lineWidth: 0.5, dash: [3, 3])).foregroundStyle(Theme.lijn)
                    AxisValueLabel { if let p = v.as(Double.self) { Text(euro(p)).font(.caption2) } }
                } }
                .chartOverlay { proxy in
                    GeometryReader { g in
                        Rectangle().fill(.clear).contentShape(Rectangle())
                            .gesture(DragGesture(minimumDistance: 0).onChanged { e in
                                guard let f = proxy.plotFrame, let x: Double = proxy.value(atX: e.location.x - g[f].origin.x) else { return }
                                gekozen = min(23, max(0, Int(x)))
                            }.onEnded { _ in Task { try? await Task.sleep(for: .seconds(2)); gekozen = nil } })
                    }
                }
                .sensoryFeedback(.selection, trigger: gekozen)
                .frame(height: 130)
                Text("Prijs vandaag volgens de aanbieder van de paal. Je laadpas kan een andere prijs rekenen.").font(.footnote).foregroundStyle(Theme.grijs)
            }
            .foregroundStyle(Theme.tekst).vak()
        }
    }
}
