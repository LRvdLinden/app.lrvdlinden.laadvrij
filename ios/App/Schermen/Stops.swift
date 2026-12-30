import SwiftUI

/// Tussenstops: slepen, verwijderen en toevoegen. Werkt bij het kiezen van de route en onderweg.
struct Stops: View {
    var los = true
    @Environment(\.dismiss) private var dicht
    private let rit = Rit.shared
    var body: some View {
        if los { NavigationStack { lijst.toolbar { ToolbarItem(placement: .confirmationAction) { Button("Klaar") { dicht() } } } } } else { lijst }
    }
    private var lijst: some View {
        List {
            Section {
                rij("Waar je nu bent") { Image(systemName: "location.fill").foregroundStyle(Theme.accent) }.deleteDisabled(true).moveDisabled(true)
                ForEach(rit.halten) { h in
                    rij(h.plek.naam, onder: h.laad.map { "Laadstop, ongeveer \(Int($0.minuten.rounded(.up))) min" } ?? "") { teken(h) }
                }
                .onMove { var l = rit.halten; l.move(fromOffsets: $0, toOffset: $1); rit.zet(halten: l) }
                .onDelete { var l = rit.halten; l.remove(atOffsets: $0); rit.zet(halten: l) }
                rij(rit.doel?.naam ?? "") { Image(uiImage: RitTekening.beeld(CGSize(width: 32, height: 34)) { RitTekening.vlag($0) }) }.deleteDisabled(true).moveDisabled(true)
            } footer: { Text(rit.fase == .kiezen ? "Sleep de stops in de volgorde die je wilt. Laadstops komen er bij de start op de juiste plek tussen." : "Sleep de stops in de volgorde die je wilt. We rekenen de route meteen opnieuw uit.") }
            if rit.eigenStops.count < Rit.maxStops {
                Section { NavigationLink { Bestemming(soort: .stop, los: false) } label: { Label("Stop toevoegen", systemImage: "plus.circle.fill").font(.headline).foregroundStyle(Theme.accent).frame(minHeight: 40) } }
            } else { Text("Meer dan \(Rit.maxStops) stops past niet in één rit.").foregroundStyle(Theme.grijs) }
            if rit.fase == .rijden, let h = rit.halten.first {
                Section { Button { rit.slaStopOver() } label: { Label("Sla \(h.plek.naam) over", systemImage: "forward.end.fill").foregroundStyle(Theme.accent).frame(minHeight: 40) } }
            }
        }
        .environment(\.editMode, .constant(.active))
        .overlay(alignment: .bottom) { if rit.zoekt { HStack(spacing: 10) { ProgressView(); Text("Nieuwe route zoeken").font(.subheadline.weight(.semibold)) }.padding(.horizontal, 18).padding(.vertical, 12).background(Theme.vlak, in: Capsule()).shadow(color: .black.opacity(0.15), radius: 10, y: 4).padding(.bottom, 12) } }
        .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Stops").navigationBarTitleDisplayMode(.inline)
    }
    private func teken(_ h: Halte) -> some View {
        let n = (rit.eigenStops.firstIndex { $0.id == h.id } ?? 0) + 1
        return Image(uiImage: h.laad == nil ? RitTekening.stop(n) : RitTekening.laadstop).resizable().frame(width: 32, height: 32)
    }
    private func rij(_ naam: String, onder: String = "", @ViewBuilder _ t: () -> some View) -> some View {
        HStack(spacing: 14) { t().frame(width: 34, height: 34); VStack(alignment: .leading, spacing: 1) { Text(naam).font(.headline).lineLimit(2); if !onder.isEmpty { Text(onder).font(.subheadline).foregroundStyle(Theme.grijs) } } }.frame(minHeight: 44).accessibilityElement(children: .combine)
    }
}
