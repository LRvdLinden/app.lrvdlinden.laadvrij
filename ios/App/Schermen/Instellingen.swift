import SwiftUI

struct MeldingenScherm: View {
    @Environment(Staat.self) private var staat
    @State private var geweigerd = false
    private static let dagen: [LocalizedStringKey] = ["Ma", "Di", "Wo", "Do", "Vr", "Za", "Zo"]

    var body: some View {
        @Bindable var staat = staat
        NavigationStack {
            Form {
                Section {
                    Toggle(isOn: metVraag(\.vrij)) { regel("Plek komt vrij", "Als er weer een plek is") }
                    Toggle(isOn: metVraag(\.vol)) { regel("Laatste plek raakt bezet", "Dan weet je dat je niet hoeft te gaan") }
                    Toggle(isOn: $staat.voorkeuren.tip) { regel("Tip een andere paal", "De dichtstbijzijnde vrije paal binnen 500 meter") }.disabled(!staat.voorkeuren.vol)
                } header: { Text(staat.favorieten.isEmpty ? "Kies eerst een vaste paal op de kaart" : staat.favorieten.count == 1 ? "Voor \(staat.favorieten[0].naam)" : "Voor je \(staat.favorieten.count) vaste palen").textCase(nil) }
                .disabled(staat.favorieten.isEmpty)
                Section("Wanneer") {
                    HStack(spacing: 6) {
                        ForEach(0..<7, id: \.self) { i in
                            let aan = staat.voorkeuren.aan(i)
                            Button { staat.voorkeuren.wissel(i) } label: {
                                Text(Self.dagen[i]).font(.subheadline.bold()).frame(maxWidth: .infinity, minHeight: 46).foregroundStyle(aan ? Theme.opKnop : Theme.grijs)
                                    .background(aan ? Theme.knop : Theme.grond, in: RoundedRectangle(cornerRadius: 13, style: .continuous))
                            }.buttonStyle(.plain).accessibilityAddTraits(aan ? .isSelected : [])
                        }
                    }.sensoryFeedback(.selection, trigger: staat.voorkeuren.dagen)
                    Toggle("De hele dag", isOn: Binding(get: { heel }, set: { staat.voorkeuren.van = $0 ? 0 : 17 * 60; staat.voorkeuren.tot = $0 ? 1440 : 22 * 60 }))
                    if !heel {
                        DatePicker("Van", selection: tijd(\.van), displayedComponents: .hourAndMinute)
                        DatePicker("Tot", selection: tijd(\.tot), displayedComponents: .hourAndMinute)
                    }
                }
                Section { Text("Onze server kijkt elke minuut naar je paal. Hoe snel een wijziging binnenkomt, hangt af van de aanbieder van de paal.").font(.subheadline).foregroundStyle(Theme.grijs) }.listRowBackground(Color.clear)
            }
            .tint(Theme.accent).scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Meldingen")
            .alert("Meldingen staan uit", isPresented: $geweigerd) {
                Button("Open Instellingen") { UIApplication.shared.open(URL(string: UIApplication.openNotificationSettingsURLString)!) }
                Button("Niet nu", role: .cancel) {}
            } message: { Text("Zet meldingen voor Laadvrij aan in Instellingen, dan kunnen we je waarschuwen.") }
        }
    }
    private var heel: Bool { staat.voorkeuren.van == 0 && staat.voorkeuren.tot == 1440 }
    private func regel(_ t: LocalizedStringKey, _ o: LocalizedStringKey) -> some View { VStack(alignment: .leading, spacing: 2) { Text(t).font(.headline); Text(o).font(.subheadline).foregroundStyle(Theme.grijs) } }
    private func metVraag(_ k: WritableKeyPath<Voorkeuren, Bool>) -> Binding<Bool> {
        Binding(get: { staat.voorkeuren[keyPath: k] }, set: { aan in
            guard aan else { staat.voorkeuren[keyPath: k] = false; return }
            Task { if await Push.vraag() { staat.voorkeuren[keyPath: k] = true } else { geweigerd = true } }
        })
    }
    private func tijd(_ k: WritableKeyPath<Voorkeuren, Int>) -> Binding<Date> {
        Binding(get: { Calendar.current.startOfDay(for: .now).addingTimeInterval(TimeInterval(staat.voorkeuren[keyPath: k] % 1440) * 60) }, set: { d in
            let c = Calendar.current.dateComponents([.hour, .minute], from: d), m = (c.hour ?? 0) * 60 + (c.minute ?? 0)
            staat.voorkeuren[keyPath: k] = k == \Voorkeuren.tot && m == 0 ? 1440 : m
        })
    }
}

struct Instellingen: View {
    @Environment(Staat.self) private var staat
    @AppStorage("ui.weergave") private var weergave: AppearanceSetting = .system
    @AppStorage("onboarding.done") private var klaar = true
    @State private var nieuw = false
    @State private var bewerk: PaalGroep?

    var body: some View {
        NavigationStack {
            List {
                if !staat.favorieten.isEmpty {
                    Section {
                        ForEach(staat.favorieten) { Label($0.naam, systemImage: "ev.charger") }.onMove { staat.verplaats($0, $1) }.onDelete { staat.verwijder($0) }
                    } header: { HStack { Text("Vaste palen"); Spacer(); EditButton().font(.subheadline).textCase(nil) } } footer: { Text("De bovenste paal staat vooraan en bij Siri. De widget toont hem ook, tenzij je daar zelf een paal of groep kiest.") }
                }
                if !staat.groepen.isEmpty {
                    Section {
                        ForEach(staat.groepen) { g in
                            Button { bewerk = g } label: { Label { HStack { Text(g.naam).foregroundStyle(Theme.tekst); Spacer(); Text("\(g.palen.count) palen").foregroundStyle(.secondary) } } icon: { Image(systemName: "square.stack.3d.up") } }
                        }.onDelete { i in i.map { staat.groepen[$0].id }.forEach { staat.verwijder(groep: $0) } }
                    } header: { Text("Groepen") } footer: { Text("Een groep telt als één plek. Je krijgt één melding zodra er ergens in de groep een plek vrijkomt.") }
                }
                Section {
                    NavigationLink { AutoKeuze() } label: { Label { HStack { Text("Mijn auto"); Spacer(); Text(staat.auto?.titel ?? String(localized: "Kies")).foregroundStyle(.secondary).lineLimit(1) } } icon: { Image(systemName: "car") } }
                    NavigationLink { PassenScherm() } label: { Label { HStack { Text("Laadpassen"); Spacer(); Text(staat.passen.count, format: .number).foregroundStyle(.secondary) } } icon: { Image(systemName: "creditcard") } }
                }
                Section { NavigationLink { NaviInstellingenScherm() } label: { Label { VStack(alignment: .leading, spacing: 2) { Text("Navigatie"); Text("Jouw icoon, routes, stem, waarschuwingen, Thuis en Werk").font(.subheadline).foregroundStyle(Theme.grijs) } } icon: { Image(systemName: "location.north.circle") } } }
                Section("Weergave") { Picker("Weergave", selection: $weergave) { ForEach(AppearanceSetting.allCases) { Text($0.label).tag($0) } }.pickerStyle(.segmented).labelsHidden() }
                Section {
                    Link(destination: Laadvrij.site.appending(path: "privacy/")) { Label("Privacyverklaring", systemImage: "hand.raised") }
                    Link(destination: Laadvrij.site.appending(path: "support/")) { Label("Support", systemImage: "questionmark.circle") }
                    Button { nieuw = true } label: { Label("Wat is nieuw", systemImage: "sparkles") }
                    Button { withAnimation { klaar = false } } label: { Label("Toon het welkomstscherm", systemImage: "hand.wave") }
                } footer: { Text("Status en tarieven komen uit de open data van het Nationaal Dataportaal Wegverkeer (NDW). Kaart: Apple Kaarten. Navigatie: © [OpenStreetMap-bijdragers](https://www.openstreetmap.org/copyright), via FOSSGIS. Autogegevens: [Open EV Data](https://github.com/KilowattApp/open-ev-data).") }
                Section { MoreAppsCard().listRowInsets(EdgeInsets()).listRowBackground(Color.clear) } header: { Text(MoreAppsText.current.section) }
                Section { AppInfoFooter().listRowInsets(EdgeInsets()).listRowBackground(Color.clear) }
            }
            .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Instellingen")
            .sensoryFeedback(.selection, trigger: weergave)
            .sheet(item: $bewerk) { GroepBewerken(groep: $0, rond: $0.palen.first) }
            .sheet(isPresented: $nieuw) {
                VStack(alignment: .leading, spacing: 14) {
                    Text("Wat is nieuw").font(.groot(30, .largeTitle)); Text("Versie 1.0.0").font(.headline)
                    ScrollView { Text("Kies je vaste laadpaal en krijg een melding zodra er een plek vrij is. Zet je de palen in je straat samen in een groep, dan krijg je één melding zodra er ergens een plek vrijkomt.\n\nOp de kaart zie je welke palen vrij zijn, wat laden kost en wanneer het er druk is.\n\nNavigeer in Laadvrij zelf, naar een paal of naar elk ander adres. Een stem vertelt waar je heen moet en je ziet welke rijstrook en afslag je nodig hebt.\n\nStaat er een file op je route? Dan zoeken we een snellere weg. Files, ongevallen en wegwerk zie je live in Nederland en Duitsland.\n\nVul bij vertrek in hoe vol je accu is. Haal je het niet in één keer, dan plannen we laadstops die bij je auto passen.\n\nVoeg zelf stops toe, pauzeer je rit en kies uit drie routes. Je kunt snelwegen, tol en veerponten vermijden, en ook fietsen of lopen.\n\nMeld onderweg met één tik een file, ongeval of iets op de weg. Rijd je zonder route, kies dan Meerijden. Je hoort dan toch wat er op je weg ligt.\n\nBij aankomst onthouden we waar je auto staat en wijzen we je de weg terug.\n\nMet CarPlay navigeer je met Laadvrij op het scherm van je auto. Zeg of typ waar je heen wilt. Je kiest daar ook een vrije paal in de buurt, een vaste paal of een groep, en je meldt wat je onderweg ziet.").frame(maxWidth: .infinity, alignment: .leading) }; Spacer()
                    Button("Sluiten") { nieuw = false }.buttonStyle(Knop())
                }.padding(24).presentationDetents([.medium, .large]).background(Theme.grond.ignoresSafeArea())
            }
        }
    }
}

struct PassenScherm: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    var sluitbaar = false
    @State private var bewerk: Pas?
    var body: some View {
        List {
            Section {
                ForEach(staat.passen) { p in
                    Button { bewerk = p } label: {
                        VStack(alignment: .leading, spacing: 2) { Text(p.naam).font(.headline).foregroundStyle(Theme.tekst); Text(samenvatting(p)).font(.subheadline).foregroundStyle(Theme.grijs) }
                    }
                }.onDelete { i in i.map { staat.passen[$0].id }.forEach { staat.verwijder(pas: $0) } }
                Button { bewerk = Pas() } label: { Label("Laadpas toevoegen", systemImage: "plus") }
            } footer: { Text("Vul het tarief van je eigen contract in. Laadvrij rekent dan per paal uit welke pas het goedkoopst is. Je passen blijven op je toestel en in je eigen iCloud.") }
        }
        .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Laadpassen").navigationBarTitleDisplayMode(.inline)
        .toolbar { if sluitbaar { ToolbarItem(placement: .confirmationAction) { Button("Klaar") { weg() } } } }
        .sheet(item: $bewerk) { PasBewerken(pas: $0) }
    }
    private func samenvatting(_ p: Pas) -> String {
        var u = [p.vast ? String(localized: "\(euro(p.kwh)) per kWh") : p.kwh > 0 ? String(localized: "Paaltarief plus \(euro(p.kwh)) per kWh") : String(localized: "Paaltarief")]
        if p.start > 0 { u.append(String(localized: "\(euro(p.start)) per laadbeurt")) }
        if !p.aanbieder.isEmpty { u.append(String(localized: "alleen bij \(p.aanbieder)")) }
        return u.joined(separator: ", ")
    }
}

struct PasBewerken: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    @State var pas: Pas
    private let namen = ["ANWB", "Eneco", "MKB Brandstof", "Shell Recharge", "Vattenfall"]
    var body: some View {
        NavigationStack {
            Form {
                Section("Naam") {
                    TextField("Naam van je laadpas", text: $pas.naam)
                    ScrollView(.horizontal, showsIndicators: false) { HStack { ForEach(namen, id: \.self) { n in Button(n) { pas.naam = n }.buttonStyle(.bordered) } } }
                }
                Section {
                    Picker("Soort tarief", selection: $pas.vast) { Text("Paaltarief met opslag").tag(false); Text("Vaste prijs").tag(true) }.pickerStyle(.segmented).labelsHidden()
                    bedrag(pas.vast ? "Prijs per kWh" : "Opslag per kWh", $pas.kwh)
                    bedrag("Kosten per laadbeurt", $pas.start)
                } header: { Text("Tarief") } footer: { Text(pas.vast ? "Je betaalt overal dezelfde prijs per kWh." : "Je betaalt wat de paal rekent, plus een eventuele opslag. Vul 0 in als er geen opslag is.") }
                Section { TextField("Bijvoorbeeld Allego", text: $pas.aanbieder) } header: { Text("Alleen bij één aanbieder") } footer: { Text("Laat dit leeg als je tarief bij alle palen geldt.") }
            }
            .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle(pas.naam.isEmpty ? "Laadpas" : pas.naam).navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Annuleer") { weg() } }
                ToolbarItem(placement: .confirmationAction) { Button("Bewaar") { pas.naam = pas.naam.trimmingCharacters(in: .whitespaces); staat.bewaar(pas); weg() }.disabled(pas.naam.trimmingCharacters(in: .whitespaces).isEmpty || (pas.vast && pas.kwh <= 0)) }
            }
        }
    }
    private func bedrag(_ t: LocalizedStringKey, _ w: Binding<Double>) -> some View {
        LabeledContent(t) { TextField("0,00", value: w, format: .currency(code: "EUR").precision(.fractionLength(2...4)).locale(nederlands)).keyboardType(.decimalPad).multilineTextAlignment(.trailing) }
    }
}

struct Welkom: View {
    @Environment(Staat.self) private var staat
    let klaar: () -> Void
    @State private var i = 0
    private let kop: [LocalizedStringKey] = ["Is je laadpaal vrij?", "Bezet? Wij kijken mee", "Vind palen om je heen"]
    private let tekst: [LocalizedStringKey] = ["Kies de openbare paal waar je meestal laadt. Je ziet in één oogopslag of er een plek vrij is.",
        "Tik op “Waarschuw mij” en je krijgt een melding zodra er een plek vrijkomt.",
        "Met je locatie zie je welke palen dichtbij zijn. Je kunt ook zoeken zonder je locatie te delen."]
    var body: some View {
        VStack(spacing: 18) {
            TabView(selection: $i) {
                ForEach(0..<3, id: \.self) { n in
                    VStack(alignment: .leading, spacing: 16) {
                        Toneel(vrij: n == 1 ? 0 : n == 0 ? 1 : 2, totaal: 2).frame(maxHeight: 400)
                        Text(kop[n]).font(.groot(35, .largeTitle)); Text(tekst[n]).font(.title3).foregroundStyle(Theme.grijs).fixedSize(horizontal: false, vertical: true)
                    }.padding(24).frame(maxWidth: 560).tag(n)
                }
            }.tabViewStyle(.page(indexDisplayMode: .never))
            HStack(spacing: 8) { ForEach(0..<3, id: \.self) { n in Capsule().fill(n == i ? Theme.accent : Theme.lijn).frame(width: n == i ? 22 : 8, height: 8) } }.accessibilityHidden(true)
            VStack(spacing: 4) {
                Button(i < 2 ? "Verder" : "Gebruik mijn locatie") { if i < 2 { withAnimation { i += 1 } } else { staat.locatie.vraag { klaar() } } }.buttonStyle(Knop())
                Button(i < 2 ? "Overslaan" : "Nu niet", action: klaar).foregroundStyle(Theme.grijs).frame(minHeight: 48)
            }.padding(.horizontal, 24).frame(maxWidth: 560)
        }
        .foregroundStyle(Theme.tekst).frame(maxWidth: .infinity, maxHeight: .infinity).background(Theme.grond.ignoresSafeArea()).sensoryFeedback(.selection, trigger: i)
    }
}
