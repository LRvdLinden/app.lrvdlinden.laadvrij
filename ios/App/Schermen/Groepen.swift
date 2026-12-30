import SwiftUI

/// Een groep palen op het scherm Mijn paal.
struct GroepInhoud: View {
    @Environment(Staat.self) private var staat
    let groep: PaalGroep
    let wijzig: () -> Void

    var body: some View {
        let s = groep.samen(staat.status), l = groep.opVrij(staat.status), vrij = l.filter { staat.status[$0.id]?.isVrij == true }
        HStack(alignment: .top) {
            VStack(alignment: .leading, spacing: 3) {
                Text(groep.naam).font(.groot(31, .largeTitle)).accessibilityAddTraits(.isHeader)
                Text(s == nil ? String(localized: "\(groep.palen.count) laadpalen") : String(localized: "\(vrij.count) van \(groep.palen.count) laadpalen vrij")).foregroundStyle(Theme.grijs)
            }
            Spacer()
            Button(action: wijzig) { Image(systemName: "pencil").font(.title3).frame(width: 44, height: 44) }.accessibilityLabel("Groep wijzigen")
        }
        StandKaart(paal: s, fout: staat.fout)
        if staat.wacht?.groep?.id == groep.id {
            Button { Task { await staat.stopWacht() } } label: { Label("Stop met wachten", systemImage: "bell.slash") }.buttonStyle(Knop(stil: true))
            Text("We kijken elke minuut, tot er een plek vrij is of 8 uur voorbij zijn.").font(.subheadline).foregroundStyle(Theme.grijs)
        } else if let v = vrij.first {
            Button { Staat.navigeer(v) } label: { Label("Navigeer naar \(v.naam)", systemImage: "location.north.fill") }.buttonStyle(Knop())
        } else {
            Button { Task { await staat.wachtOp(groep) } } label: { Label("Waarschuw mij zodra er één vrij is", systemImage: "bell") }.buttonStyle(Knop()).disabled(s == nil)
        }
        VStack(spacing: 14) {
            ForEach(l) { x in
                Button { staat.open(x) } label: {
                    if let p = staat.status[x.id] { PaalRij(paal: p, onder: onder(p)) }
                    else { HStack { Label(x.naam, systemImage: "ev.charger").foregroundStyle(Theme.tekst); Spacer(); Text("Geen stand").font(.subheadline).foregroundStyle(Theme.grijs) }.frame(minHeight: 44).contentShape(Rectangle()) }
                }.buttonStyle(.plain)
            }
        }.vak()
    }
    private func onder(_ p: Paal) -> String {
        [standTekst(p.vrij, p.totaal), staat.effectief(p).map { String(localized: "\(euro($0)) per kWh") }].compactMap { $0 }.joined(separator: ", ")
    }
}

/// Groep maken of wijzigen: een naam en de palen die erbij horen.
struct GroepBewerken: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    @State var groep: PaalGroep
    let rond: Plek?
    @State private var buurt: [Paal] = []
    @State private var bezig = true
    @State private var fout = false
    @State private var wis = false

    private var bestaat: Bool { staat.groepen.contains { $0.id == groep.id } }
    private var naam: String { groep.naam.trimmingCharacters(in: .whitespaces) }
    /// Gekozen palen en vaste palen die buiten de buurt liggen, blijven ook kiesbaar.
    private var ver: [Plek] {
        var u: [Plek] = []
        for p in groep.palen + staat.favorieten where !buurt.contains(where: { $0.id == p.id }) && !u.contains(where: { $0.id == p.id }) { u.append(p) }
        return u
    }

    var body: some View {
        NavigationStack {
            Form {
                Section("Naam") { TextField("Bijvoorbeeld Mijn straat", text: $groep.naam) }
                if !ver.isEmpty { Section(buurt.isEmpty ? "Jouw palen" : "Andere palen van jou") { ForEach(ver) { p in rij(p, staat.status[p.id].map { standTekst($0.vrij, $0.totaal) }) } } }
                Section {
                    if bezig { HStack(spacing: 10) { ProgressView(); Text("We zoeken palen in de buurt.").foregroundStyle(Theme.grijs) } }
                    else if fout { Button("Geen verbinding. Probeer opnieuw", systemImage: "arrow.clockwise") { Task { await haal() } } }
                    else if buurt.isEmpty { Text("Er zijn geen andere palen binnen 600 meter.").foregroundStyle(Theme.grijs) }
                    ForEach(buurt) { p in rij(p.plek, onder(p)) }
                } header: { Text("In de buurt") } footer: { Text("Kies minstens 2 en hooguit \(PaalGroep.meest) palen. Staat een paal er niet bij, maak hem dan eerst op de kaart een vaste paal.") }
                if bestaat { Section { Button("Groep verwijderen", role: .destructive) { wis = true } } }
            }
            .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle(bestaat ? "Groep wijzigen" : "Groep maken").navigationBarTitleDisplayMode(.inline)
            .sensoryFeedback(.selection, trigger: groep.palen)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Annuleer") { weg() } }
                ToolbarItem(placement: .confirmationAction) { Button("Bewaar") { groep.naam = naam; staat.bewaar(groep); weg() }.disabled(naam.isEmpty || groep.palen.count < 2) }
            }
            .confirmationDialog("Groep verwijderen?", isPresented: $wis, titleVisibility: .visible) { Button("Verwijderen", role: .destructive) { staat.verwijder(groep: groep.id); weg() } } message: { Text("Je vaste palen blijven staan.") }
            .task { await haal() }
        }
    }
    private func onder(_ p: Paal) -> String {
        let m = rond.map { meters($0.lat, $0.lon, p.lat, p.lon) } ?? 0
        return m < 5 ? standTekst(p.vrij, p.totaal) : String(localized: "Op \(afstand(m)), \(p.aanbieder.isEmpty ? standTekst(p.vrij, p.totaal) : p.aanbieder)")
    }
    private func rij(_ p: Plek, _ onder: String?) -> some View {
        let aan = groep.palen.contains { $0.id == p.id }
        return Button {
            if aan { groep.palen.removeAll { $0.id == p.id } } else if groep.palen.count < PaalGroep.meest { groep.palen.append(p) }
        } label: {
            HStack {
                VStack(alignment: .leading, spacing: 2) { Text(p.naam).font(.headline).foregroundStyle(Theme.tekst); if let onder { Text(onder).font(.subheadline).foregroundStyle(Theme.grijs) } }
                Spacer()
                Image(systemName: aan ? "checkmark.circle.fill" : "circle").font(.title2).foregroundStyle(aan ? Theme.accent : Theme.grijs)
            }.contentShape(Rectangle())
        }.buttonStyle(.plain).accessibilityAddTraits(aan ? .isSelected : [])
    }
    private func haal() async {
        #if DEBUG
        if Demo.scherm != nil { buurt = staat.nabij; bezig = false; return }
        #endif
        guard let c = rond ?? groep.palen.first else { bezig = false; return }
        bezig = true; fout = false; defer { bezig = false }
        do { buurt = Array(try await Net.rond(c.lat, c.lon).prefix(40)) } catch { if !Staat.gestopt(error) { fout = true } }
    }
}
