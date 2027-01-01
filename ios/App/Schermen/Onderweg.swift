import SwiftUI

/// Het menu tijdens de rit. Grote vlakken, niets om te typen.
struct RitMenu: View {
    @Environment(\.dismiss) private var dicht
    @Environment(\.dynamicTypeSize) private var letters
    private let rit = Rit.shared
    var body: some View {
        NavigationStack {
            ScrollView {
                LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 12), count: letters.isAccessibilitySize ? 1 : 2), spacing: 12) {
                    Button { rit.pauzeer(); dicht() } label: { tegel("Pauzeren", "pause.fill") }
                    NavigationLink { LangsDeRoute { dicht() } } label: { tegel("Langs de route", "magnifyingglass") }
                    NavigationLink { Stops(los: false) } label: { tegel(rit.halten.isEmpty ? "Stop toevoegen" : "Stops wijzigen", "mappin.and.ellipse") }
                    if let h = rit.halten.first { Button { rit.slaStopOver(); dicht() } label: { tegel("Sla volgende stop over", "forward.end.fill", h.plek.naam) } }
                    if rit.vervoer == .auto {
                        NavigationLink { Garages(los: false) { dicht() } } label: { tegel("Parkeergarages", "parkingsign.circle.fill") }
                        Button { rit.parkeer(); dicht() } label: { tegel("Onthoud waar ik sta", "car.fill") }
                    }
                    if rit.geparkeerd { Button { dicht(); rit.loopNaarDoel() } label: { tegel("Loop naar je bestemming", "figure.walk") } }
                    NavigationLink { WaarBenIk(los: false) } label: { tegel("Waar ben ik?", "signpost.right.fill") }
                    NavigationLink { NaviInstellingenScherm() } label: { tegel("Instellingen", "gearshape.fill") }
                }.buttonStyle(.plain).padding(16)
            }
            .background(Theme.grond.ignoresSafeArea()).navigationTitle("Jouw rit").navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Sluit") { dicht() } } }
        }
    }
    private func tegel(_ t: String, _ icoon: String, _ onder: String = "") -> some View {
        HStack(spacing: 12) {
            Image(systemName: icoon).font(.system(size: 20, weight: .semibold)).foregroundStyle(Theme.vrijTekst).frame(width: 32)
            VStack(alignment: .leading, spacing: 1) { Text(t).font(.headline).multilineTextAlignment(.leading).minimumScaleFactor(0.8); if !onder.isEmpty { Text(onder).font(.footnote).foregroundStyle(Theme.grijs).lineLimit(1) } }
            Spacer(minLength: 0)
        }.padding(.horizontal, 14).frame(maxWidth: .infinity, minHeight: 80).foregroundStyle(Theme.tekst).background(Theme.vlak, in: RoundedRectangle(cornerRadius: 22, style: .continuous)).contentShape(Rectangle())
    }
}

/// Koffie, een toilet of een lader langs het stuk dat nog komt. Kiezen maakt er een tussenstop van.
struct LangsDeRoute: View {
    /// Sluit het hele menu, niet alleen dit scherm.
    let klaar: () -> Void
    @State private var soort: LangsSoort?
    @State private var l: [LangsPlek]?
    @State private var bezig = false
    private let rit = Rit.shared
    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 12) {
                LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 10), count: 3), spacing: 10) {
                    ForEach(LangsSoort.allCases) { s in
                        if s != .snellader || rit.vervoer == .auto {
                            let aan = s == soort
                            Button { soort = s } label: { VStack(spacing: 6) { Image(systemName: s.symbool).font(.system(size: 22, weight: .semibold)).frame(height: 26); Text(s.naam).font(.subheadline.bold()).lineLimit(1).minimumScaleFactor(0.65) }.frame(maxWidth: .infinity, minHeight: 78).padding(.horizontal, 4).foregroundStyle(aan ? Theme.opKnop : Theme.tekst).background(aan ? Theme.knop : Theme.vlak, in: RoundedRectangle(cornerRadius: 20, style: .continuous)).contentShape(Rectangle()) }
                                .buttonStyle(.plain).accessibilityAddTraits(aan ? .isSelected : [])
                        }
                    }
                }
                if bezig { ProgressView().frame(maxWidth: .infinity).padding(30) }
                else if soort != nil {
                    if let l, !l.isEmpty {
                        ForEach(l) { x in
                            Button { klaar(); rit.voegStopToe(x.plek) } label: { PlekRegel(naam: x.plek.naam, icoon: soort?.symbool ?? "mappin", onder: x.extra.isEmpty ? x.naast < 100 ? "Aan de route" : "\(NaviTekst.afstand(x.naast)) van de route" : x.extra, rechts: NaviTekst.afstand(x.over)).padding(12).background(Theme.vlak, in: RoundedRectangle(cornerRadius: 18, style: .continuous)) }
                                .buttonStyle(.plain).accessibilityElement(children: .combine).accessibilityHint("Voegt een tussenstop toe")
                        }
                    } else { Text(l == nil ? "Zoeken lukt nu niet. Controleer je internet." : "Niets gevonden langs de komende \(NaviTekst.afstand(min(120_000, rit.restMeters))).").foregroundStyle(Theme.grijs).padding(.vertical, 12) }
                }
            }.padding(16)
        }
        .background(Theme.grond.ignoresSafeArea()).navigationTitle("Langs de route").navigationBarTitleDisplayMode(.inline)
        .task(id: soort) { guard let soort else { return }; bezig = true; l = nil; let u = await Langs.zoek(soort); if !Task.isCancelled { l = u; bezig = false } }
    }
}
