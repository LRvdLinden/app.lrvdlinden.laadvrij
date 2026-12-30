import SwiftUI

/// Je bent er: de vlag, de cijfers van je rit en wat je nu kunt doen.
struct Aankomst: View {
    @Environment(Staat.self) private var staat
    @State private var plaatsen = Plaatsen.shared
    let garages: () -> Void
    private let rit = Rit.shared
    private var bijAuto: Bool { rit.doel?.id == Plek.autoId }

    var body: some View {
        HStack(spacing: 14) {
            FinishVlag(maat: 92)
            VStack(alignment: .leading, spacing: 2) { Text(bijAuto ? "Je auto" : "Je bent er").font(.groot(34, .largeTitle)); if !bijAuto, let d = rit.doel { Text(d.naam).font(.headline).foregroundStyle(Theme.grijs).lineLimit(2) } }
            Spacer(minLength: 0)
        }.accessibilityElement(children: .combine)
        if let v = rit.verslag {
            HStack(spacing: 8) {
                cijfer(NaviScherm.duur(v.seconden), "onderweg"); cijfer(NaviTekst.afstand(v.meters), "afgelegd"); cijfer("\(v.kmu) km/u", "gemiddeld")
            }
        }
        if let p = rit.paal { HStack(spacing: 7) { Image(systemName: "bolt.fill"); Text("\(standTekst(p.vrij, p.totaal)), \(p.maxKw) kW") }.font(.subheadline.weight(.semibold)).foregroundStyle(p.isVrij ? Theme.vrijTekst : Theme.bezetTekst) }
        if rit.geparkeerd { Label("We onthouden waar je auto staat", systemImage: "checkmark.circle.fill").font(.subheadline.weight(.semibold)).foregroundStyle(Theme.vrijTekst) }
        knoppen
    }
    @ViewBuilder private var knoppen: some View {
        if let p = rit.paal, !p.isVrij { Button { Task { await staat.wachtOp(p) }; rit.stop() } label: { Label("Waarschuw mij als er plek is", systemImage: "bell") }.buttonStyle(Knop()) }
        if rit.vervoer == .auto, !rit.geparkeerd { Button { withAnimation { rit.parkeer() } } label: { Label("Onthoud waar ik sta", systemImage: "parkingsign.circle.fill") }.buttonStyle(Knop()) }
        if let m = rit.nogLopen { Button { rit.loopNaarDoel() } label: { Label("Loop naar je bestemming, \(NaviTekst.afstand(m))", systemImage: "figure.walk") }.buttonStyle(Knop(stil: !rit.geparkeerd)) }
        if rit.vervoer == .lopen, plaatsen.parkeerplek != nil { Button { rit.terugNaarAuto() } label: { Label("Loop terug naar je auto", systemImage: "car.fill") }.buttonStyle(Knop(stil: true)) }
        HStack(spacing: 10) {
            if rit.vervoer == .auto, !rit.geparkeerd { Button("Garages", action: garages).buttonStyle(Knop(stil: true)) }
            Button("Klaar") { rit.stop() }.buttonStyle(Knop(stil: true))
        }
    }
    private func cijfer(_ t: String, _ o: String) -> some View {
        VStack(alignment: .leading, spacing: 1) { Text(t).font(.groot(20, .title3)).lineLimit(1).minimumScaleFactor(0.6); Text(o).font(.footnote).foregroundStyle(Theme.grijs).lineLimit(1).minimumScaleFactor(0.7) }
            .padding(12).frame(maxWidth: .infinity, alignment: .leading).background(Theme.grond, in: RoundedRectangle(cornerRadius: 16, style: .continuous)).accessibilityElement(children: .combine)
    }
}

/// Garages bij je bestemming, met vrije plekken als de garage die doorgeeft.
struct Garages: View {
    var los = true
    var klaar: (() -> Void)?
    @Environment(\.dismiss) private var dicht
    @State private var l: [Garage]?
    @State private var mislukt = false
    private let rit = Rit.shared
    var body: some View {
        if los { NavigationStack { lijst.toolbar { ToolbarItem(placement: .cancellationAction) { Button("Sluit") { dicht() } } } } } else { lijst }
    }
    private var lijst: some View {
        List {
            if let l, !l.isEmpty {
                Section { ForEach(l) { g in Button { if let klaar { klaar() } else { dicht() }; rit.rijdNaar(garage: g.plek) } label: { rij(g) }.buttonStyle(.plain).disabled(g.open == false) } } footer: { Text("Kies een garage om erheen te rijden. Daarna wijzen we je lopend de weg naar je bestemming.") }
            }
        }
        .overlay {
            if mislukt { ContentUnavailableView("Garages laden lukt niet", systemImage: "wifi.slash", description: Text("Controleer je internet en probeer het opnieuw.")) }
            else if l == nil { ProgressView() }
            else if l?.isEmpty == true { ContentUnavailableView("Geen garages gevonden", systemImage: "parkingsign.circle", description: Text("Binnen anderhalve kilometer van je bestemming kennen we er geen.")) }
        }
        .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Parkeergarages").navigationBarTitleDisplayMode(.inline)
        .task {
            #if DEBUG
            if Demo.scherm != nil { l = DemoRit.garages; return }
            #endif
            guard let d = rit.eind ?? rit.doel else { l = []; return }
            do { l = try await Net.garages(d) } catch { if !Task.isCancelled { mislukt = true } }
        }
    }
    private func rij(_ g: Garage) -> some View {
        let d = rit.eind ?? rit.doel, m = g.m ?? d.map { meters($0.lat, $0.lon, g.lat, g.lon) } ?? 0
        let stand = g.open == false ? "Nu dicht" : g.vrij.map { $0 == 0 ? "Vol" : "\($0) plekken vrij" } ?? g.plekken.map { "\($0) plekken" } ?? ""
        return HStack(spacing: 14) {
            Text("P").font(.system(size: 22, weight: .bold)).foregroundStyle(.white).frame(width: 42, height: 42).background(Color(vast: 0x1F5FBF), in: RoundedRectangle(cornerRadius: 12, style: .continuous))
            VStack(alignment: .leading, spacing: 1) { Text(g.naam).font(.headline).lineLimit(2); Text("\(NaviTekst.afstand(m)) lopen").font(.subheadline).foregroundStyle(Theme.grijs) }
            Spacer(minLength: 4)
            Text(stand).font(.subheadline.weight(.semibold)).foregroundStyle(g.open == false || g.vrij == 0 ? Theme.bezetTekst : g.vrij != nil ? Theme.vrijTekst : Theme.grijs).multilineTextAlignment(.trailing)
        }.foregroundStyle(Theme.tekst).frame(minHeight: 52).contentShape(Rectangle()).accessibilityElement(children: .combine)
    }
}
