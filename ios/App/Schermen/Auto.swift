import SwiftUI

/// De lijst uit autos.json (Open EV Data), pas geladen als je hem nodig hebt.
enum Autos {
    static let alle: [Auto] = {
        guard let u = Bundle.main.url(forResource: "autos", withExtension: "json"), let d = try? Data(contentsOf: u) else { return [] }
        return (try? JSONDecoder().decode([Auto].self, from: d)) ?? []
    }()
    static let merken: [(naam: String, autos: [Auto])] = Dictionary(grouping: alle, by: \.merk).map { ($0.key, $0.value) }.sorted { $0.naam.localizedCaseInsensitiveCompare($1.naam) == .orderedAscending }
    static func zoek(_ t: String) -> [Auto] {
        let w = t.split(separator: " ")
        return alle.filter { a in w.allSatisfy { a.titel.localizedStandardContains($0) } }
    }
}

struct AutoKeuze: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    var sluitbaar = false
    @State private var zoek = ""
    @State private var zelf: Auto?

    var body: some View {
        List {
            if zoek.isEmpty {
                if let a = staat.auto {
                    Section("Jouw auto") {
                        AutoRij(auto: a, gekozen: true)
                        Button { zelf = a } label: { Label("Gegevens aanpassen", systemImage: "slider.horizontal.3") }
                        Button(role: .destructive) { staat.auto = nil } label: { Label("Auto verwijderen", systemImage: "trash") }
                    }
                }
                Section("Merk") {
                    ForEach(Autos.merken, id: \.naam) { m in
                        NavigationLink { Modellen(merk: m.naam, autos: m.autos, kies: kies) } label: { LabeledContent(m.naam, value: "\(m.autos.count)") }
                    }
                }
            } else {
                let l = Autos.zoek(zoek)
                if l.isEmpty { Text("Niet gevonden. Vul je auto hieronder zelf in.").foregroundStyle(Theme.grijs) }
                ForEach(l.prefix(80)) { a in Button { kies(a) } label: { AutoRij(auto: a, gekozen: a.id == staat.auto?.id) }.buttonStyle(.plain) }
            }
            Section {
                Button { zelf = Auto(id: "eigen", merk: "", naam: "", jaar: 0, kWh: 60, verbruik: 17, ac: 11, dc: 100, stekker: "ccs", curve: []) } label: { Label("Mijn auto staat er niet bij", systemImage: "plus") }
            } footer: { Text("Autogegevens: [Open EV Data](https://github.com/KilowattApp/open-ev-data). Klopt er iets niet voor jouw auto? Pas de gegevens dan aan.") }
        }
        .searchable(text: $zoek, placement: .navigationBarDrawer(displayMode: .always), prompt: "Merk of model").autocorrectionDisabled()
        .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Mijn auto").navigationBarTitleDisplayMode(.inline)
        .toolbar { if sluitbaar { ToolbarItem(placement: .confirmationAction) { Button("Klaar") { weg() } } } }
        .sheet(item: $zelf) { a in AutoBewerken(auto: a) { kies($0) } }
        .sensoryFeedback(.success, trigger: staat.auto) { _, n in n != nil }
    }
    private func kies(_ a: Auto) { staat.auto = a; zoek = ""; weg() }

    private struct Modellen: View {
        @Environment(Staat.self) private var staat
        @Environment(\.dismiss) private var terug
        let merk: String; let autos: [Auto]; let kies: (Auto) -> Void
        var body: some View {
            List(autos) { a in Button { terug(); kies(a) } label: { AutoRij(auto: a, gekozen: a.id == staat.auto?.id) }.buttonStyle(.plain) }
                .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle(merk).navigationBarTitleDisplayMode(.inline)
        }
    }
}

struct AutoRij: View {
    let auto: Auto; let gekozen: Bool
    var body: some View {
        HStack {
            VStack(alignment: .leading, spacing: 2) {
                Text(auto.titel).font(.headline).foregroundStyle(Theme.tekst)
                Text([auto.jaar > 0 ? String(localized: "vanaf \(String(auto.jaar))") : "", "\(getal(auto.kWh)) kWh", String(localized: "\(Int(auto.bereik)) km bereik")].filter { !$0.isEmpty }.joined(separator: ", ")).font(.subheadline).foregroundStyle(Theme.grijs)
            }
            Spacer()
            if gekozen { Image(systemName: "checkmark").fontWeight(.bold).foregroundStyle(Theme.accent) }
        }.contentShape(Rectangle()).accessibilityElement(children: .combine).accessibilityAddTraits(gekozen ? .isSelected : [])
    }
}
func getal(_ v: Double) -> String { v.formatted(.number.precision(.fractionLength(0...1)).locale(nederlands)) }

struct AutoBewerken: View {
    @Environment(\.dismiss) private var weg
    @State var auto: Auto
    let klaar: (Auto) -> Void
    private var goed: Bool { !auto.naam.trimmingCharacters(in: .whitespaces).isEmpty && (5...250).contains(auto.kWh) && (6...60).contains(auto.verbruik) && auto.dc >= 0 && auto.ac > 0 }
    var body: some View {
        NavigationStack {
            Form {
                Section("Naam") { TextField("Bijvoorbeeld Kia EV3", text: Binding(get: { auto.titel }, set: { auto.merk = ""; auto.naam = $0 })) }
                Section {
                    veld("Accu", "kWh", $auto.kWh); veld("Verbruik", "kWh per 100 km", $auto.verbruik)
                } header: { Text("Rijden") } footer: { if goed { Text("Dat is ongeveer \(Int(auto.bereik)) km met een volle accu. Je echte verbruik vind je in het scherm van je auto.") } }
                Section("Laden") {
                    veld("Gewone paal", "kW", $auto.ac)
                    veld("Snellader", "kW", Binding(get: { auto.dc }, set: { auto.dc = $0; auto.curve = [] }))
                    Picker("Snellaadstekker", selection: $auto.stekker) { Text(verbatim: "CCS").tag("ccs"); Text(verbatim: "CHAdeMO").tag("chademo") }
                }
            }
            .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Auto invullen").navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Annuleer") { weg() } }
                ToolbarItem(placement: .confirmationAction) { Button("Bewaar") { weg(); klaar(auto) }.disabled(!goed) }
            }
        }
    }
    private func veld(_ t: LocalizedStringKey, _ e: LocalizedStringKey, _ w: Binding<Double>) -> some View {
        LabeledContent(t) { HStack(spacing: 6) { TextField("0", value: w, format: .number.precision(.fractionLength(0...1)).locale(nederlands)).keyboardType(.decimalPad).multilineTextAlignment(.trailing).foregroundStyle(Theme.tekst); Text(e) } }
    }
}

/// Hoe lang jouw auto bij deze paal over laden doet.
struct Laadtijd: View {
    @Environment(Staat.self) private var staat
    let paal: Paal
    let kiezen: () -> Void
    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            if let a = staat.auto {
                HStack(alignment: .firstTextBaseline) {
                    Text("Van 20 naar 80%").font(.headline); Spacer()
                    Text(tijd(a).map { duur($0 / 60) } ?? String(localized: "Past niet")).font(.groot(21, .title3)).multilineTextAlignment(.trailing)
                }
                Text(tijd(a) == nil ? "De stekker van deze paal past niet op je \(a.titel)." : "Met je \(a.titel), \(getal(a.kWh * 0.6)) kWh erbij. Bij kou duurt het langer.").font(.subheadline).foregroundStyle(Theme.grijs)
                Button("Andere auto", systemImage: "car", action: kiezen).font(.subheadline.weight(.semibold)).foregroundStyle(Theme.accent).frame(minHeight: 44)
            } else {
                Text("Hoe lang laden met jouw auto?").font(.headline)
                Button("Kies je auto", systemImage: "car", action: kiezen).font(.subheadline.weight(.semibold)).foregroundStyle(Theme.accent).frame(minHeight: 44)
            }
        }.foregroundStyle(Theme.tekst).vak()
    }
    private func tijd(_ a: Auto) -> Double? {
        let snel = paal.aansluitingen.filter { $0.stekker == (a.stekker == "chademo" ? .chademo : .ccs) }.map(\.kw).max() ?? 0
        let gewoon = paal.aansluitingen.filter { $0.stekker == .type2 }.map(\.kw).max() ?? 0
        let l = [snel > 0 && a.dc > 0 ? a.laadtijd(van: 20, tot: 80, kW: Double(snel)) : nil, gewoon > 0 ? a.laadtijd(van: 20, tot: 80, kW: Double(gewoon), snel: false) : nil].compactMap { $0 }
        return l.min()
    }
}
