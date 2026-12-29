import Charts
import SwiftUI

/// Verwachte drukte per uur, gemeten door onze server. Staafgrafiek per dag, met de echte stand van nu eroverheen.
struct DrukteKaart: View {
    @Environment(Staat.self) private var staat
    let paal: Paal
    @State private var dag = DrukteKaart.tijd.dag
    @State private var gekozen: Int?

    private static let dagen: [LocalizedStringKey] = ["Ma", "Di", "Wo", "Do", "Vr", "Za", "Zo"]
    private static let voluit: [LocalizedStringKey] = ["Maandag", "Dinsdag", "Woensdag", "Donderdag", "Vrijdag", "Zaterdag", "Zondag"]
    private var nu: (dag: Int, uur: Int) { Self.tijd }
    private static var tijd: (dag: Int, uur: Int) {
        #if DEBUG
        if Demo.scherm != nil { return (1, 10) }
        #endif
        return Drukte.nu()
    }
    private var live: Int? { paal.totaal > 0 ? 100 * (paal.totaal - paal.vrij) / paal.totaal : nil }

    var body: some View {
        VStack(alignment: .leading, spacing: 14) {
            if let d = staat.drukte[paal.id], !d.leeg {
                kop(d)
                grafiek(d)
                dagKiezer
                Text(d.dagen < 28 ? "Gemeten over \(d.dagen) dagen. Dit wordt elke week nauwkeuriger." : "Gemeten door Laadvrij over \(d.dagen) dagen.").font(.footnote).foregroundStyle(Theme.grijs)
            } else {
                Text("Verwachte drukte").font(.groot(21, .title3))
                Text("We meten deze paal nog. Na een dag zie je hier hoe druk het meestal is.").font(.subheadline).foregroundStyle(Theme.grijs)
            }
        }
        .foregroundStyle(Theme.tekst).vak()
        .task(id: paal.id) { await staat.haalDrukte(paal.id) }
    }

    private func kop(_ d: Drukte) -> some View {
        let u = gekozen ?? (dag == nu.dag ? nu.uur : nil), p = u.flatMap { d.uren[dag][$0] }
        return HStack(alignment: .top) {
            VStack(alignment: .leading, spacing: 2) {
                Text(zin(d)).font(.groot(21, .title3)).fixedSize(horizontal: false, vertical: true)
                Text(ondertitel(u)).font(.subheadline).foregroundStyle(Theme.grijs)
            }
            Spacer(minLength: 12)
            if let p {
                VStack(alignment: .trailing, spacing: 0) {
                    Text("\(p)%").font(.groot(27, .title2)).foregroundStyle(kleur(p, tekst: true)).contentTransition(.numericText())
                    Text("bezet").font(.subheadline).foregroundStyle(Theme.grijs)
                }
            }
        }
        .animation(.snappy, value: gekozen).accessibilityElement(children: .combine)
    }
    private func zin(_ d: Drukte) -> String {
        if dag == nu.dag, let p = d.uren[dag][nu.uur] { return String(localized: "Rond deze tijd meestal \(Drukte.Mate(p).naam)") }
        if let r = d.rustigst(dag) { return String(localized: "Het rustigst tussen \(r):00 en \(r + 2):00") }
        return String(localized: "Verwachte drukte")
    }
    private func ondertitel(_ u: Int?) -> LocalizedStringKey {
        guard let u else { return Self.voluit[dag] }
        return "\(u):00 tot \((u + 1) % 24):00"
    }
    private func kleur(_ p: Int, tekst: Bool = false) -> Color {
        switch Drukte.Mate(p) {
        case .rustig: tekst ? Theme.accent : Color(light: 0xB79CF7, dark: 0x7C5CD6)
        case .gemiddeld: tekst ? Theme.accent : Color(light: 0x5B2CC9, dark: 0xB79CF7)
        case .druk: tekst ? Theme.bezetTekst : Theme.oranje
        }
    }

    private func grafiek(_ d: Drukte) -> some View {
        Chart {
            ForEach(0..<24, id: \.self) { u in
                if let p = d.uren[dag][u] {
                    // RectangleMark: een staaf met een vaste breedte in uren (BarMark kent op een doorlopende as geen breedte)
                    RectangleMark(xStart: .value("Uur", Double(u) + 0.13), xEnd: .value("Uur", Double(u) + 0.87), yStart: .value("Bezet", 0), yEnd: .value("Bezet", max(p, 3)))
                        .cornerRadius(4)
                        .foregroundStyle(kleur(p))
                        .opacity((gekozen ?? (dag == nu.dag ? nu.uur : u)) == u ? 1 : 0.55)
                        .accessibilityLabel(Text("\(u) uur")).accessibilityValue(Text("\(p) procent bezet"))
                }
            }
            if dag == nu.dag, let live {
                PointMark(x: .value("Uur", Double(nu.uur) + 0.5), y: .value("Nu", live)).symbol {
                    Circle().fill(Theme.inkt).frame(width: 12, height: 12).overlay(Circle().strokeBorder(Theme.limoen, lineWidth: 3))
                }
                .accessibilityLabel("Nu").accessibilityValue(Text("\(live) procent bezet"))
            }
        }
        .chartXScale(domain: 0...24).chartYScale(domain: 0...100)
        .chartXAxis { AxisMarks(values: [0, 6, 12, 18, 24]) { v in AxisValueLabel { if let u = v.as(Int.self) { Text(verbatim: "\(u)").font(.caption) } } } }
        .chartYAxis { AxisMarks(position: .leading, values: [0, 50, 100]) { v in
            AxisGridLine(stroke: StrokeStyle(lineWidth: 0.5, dash: [3, 3])).foregroundStyle(Theme.lijn)
            AxisValueLabel { if let p = v.as(Int.self) { Text(verbatim: "\(p)%").font(.caption2) } }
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
        .frame(height: 150).animation(.snappy, value: dag)
    }

    private var dagKiezer: some View {
        HStack(spacing: 4) {
            ForEach(0..<7, id: \.self) { i in
                Button { dag = i; gekozen = nil } label: {
                    Text(Self.dagen[i]).font(.subheadline.weight(.semibold)).frame(maxWidth: .infinity, minHeight: 36)
                        .foregroundStyle(dag == i ? Theme.opKnop : Theme.grijs)
                        .background { if dag == i { Capsule().fill(Theme.knop) } }
                }
                .buttonStyle(.plain).accessibilityLabel(Self.voluit[i]).accessibilityAddTraits(dag == i ? .isSelected : [])
            }
        }
        .padding(3).background(Theme.grond, in: Capsule()).sensoryFeedback(.selection, trigger: dag)
    }
}
