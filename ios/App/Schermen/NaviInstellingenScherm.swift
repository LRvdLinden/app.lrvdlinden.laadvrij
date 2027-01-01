import SwiftUI
import WatchConnectivity

/// Instellingen > Navigatie. Ook te openen vanuit de routekeuze en het menu onderweg.
struct NaviInstellingenScherm: View {
    var sluitbaar = false
    @Environment(\.dismiss) private var dicht
    @State private var i = NaviInstellingen.shared
    @State private var plaatsen = Plaatsen.shared
    @State private var uitleg = false
    @AppStorage("navi.flitsGelezen") private var gelezen = false

    var body: some View {
        List {
            Section { IcoonKeuze(icoon: $i.icoon).listRowInsets(EdgeInsets(top: 14, leading: 14, bottom: 14, trailing: 14)) } header: { Text("Jouw icoon") }
            routes
            Section("Kaart") {
                Picker("Boven in beeld", selection: $i.noordBoven) { Text("Rijrichting").tag(false); Text("Noorden").tag(true) }
                Toggle("Kaart in 3D", isOn: $i.schuin)
            }
            stem
            InDeAuto()
            waarschuwingen
            borden
            Section {
                Toggle("Flitspalen en trajectcontroles", isOn: Binding(get: { i.flits }, set: { aan in if aan, !gelezen { uitleg = true } else { i.flits = aan } }))
            } footer: { Text("Werkt alleen in Nederland. In Duitsland, Frankrijk en Zwitserland zijn flitswaarschuwingen verboden.") }
            Section {
                Toggle("Meldingen van anderen tonen", isOn: $i.anderen)
                Toggle(isOn: $i.bevestigen) { regel("Vraag mij om te bevestigen", "Kort de vraag of iets er nog is") }.disabled(!i.anderen)
            } header: { Text("Meldingen van anderen") } footer: { Text("Als je iets meldt, bewaren we soort, plek, richting en tijd met een code die niet naar jou te herleiden is. Na 24 uur wissen we dat.") }
            if WCSession.isSupported() {
                Section {
                    Toggle("Tikken op je Watch", isOn: $i.horloge)
                } header: { Text("Apple Watch") } footer: { Text("Je Watch trilt voor elke afslag, voor files en ander gevaar en als je er bent. Open Laadvrij op je Watch als je vertrekt en sta daar je locatie toe. Dan werkt het ook met je pols omlaag.") }
            }
            Section {
                eigen("Thuis", "house.fill", plaatsen.thuisAdres, .thuis, bekend: plaatsen.thuis != nil)
                eigen("Werk", "briefcase.fill", plaatsen.werkAdres, .werk, bekend: plaatsen.werk != nil)
                NavigationLink { RoutesBeheren() } label: { Label { HStack { Text("Opgeslagen routes"); Spacer(); Text(plaatsen.routes.count, format: .number).foregroundStyle(.secondary) } } icon: { Image(systemName: "bookmark.fill") } }
            } header: { Text("Jouw plekken") } footer: { Text("Je plekken, ritten en waar je auto staat blijven op dit toestel.") }
        }
        .tint(Theme.accent).scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Navigatie").navigationBarTitleDisplayMode(.inline)
        .toolbar { if sluitbaar { ToolbarItem(placement: .confirmationAction) { Button("Klaar") { dicht() } } } }
        .alert("Flitspalen en trajectcontroles", isPresented: $uitleg) {
            Button("Aanzetten") { gelezen = true; i.flits = true }
            Button("Laat uit", role: .cancel) {}
        } message: { Text("Werkt alleen in Nederland. In Duitsland, Frankrijk en Zwitserland zijn flitswaarschuwingen verboden. In Zwitserland mag een app die dit kan niet eens op je telefoon staan. Verwijder Laadvrij voordat je Zwitserland in rijdt.") }
    }
    private var routes: some View {
        Section {
            Toggle("Snelwegen vermijden", isOn: $i.geenSnelweg)
            Toggle("Tol vermijden", isOn: $i.geenTol)
            Toggle("Veerponten vermijden", isOn: $i.geenVeer)
            Toggle(isOn: $i.rustig) { regel("Rustige route", "Over wegen waar je hooguit 90 km/u rijdt") }
            Toggle(isOn: $i.omrijden) { regel("Zelf omrijden bij file", "Als een andere route minstens 3 minuten scheelt") }
        } header: { Text("Routes") } footer: { Text("Vermijden lukt niet altijd. Zit er toch tol of een veerpont in de route, dan zie je dat voor je vertrekt.") }
    }
    private var stem: some View {
        Section("Stem") {
            Toggle("Gesproken aanwijzingen", isOn: Binding(get: { !i.stil }, set: { i.stil = !$0 }))
            if !i.stil {
                VStack(alignment: .leading, spacing: 8) { Text("Volume"); Picker("Volume", selection: $i.volume) { ForEach(StemVolume.allCases) { Text($0.naam).tag($0) } }.pickerStyle(.segmented).labelsHidden() }.padding(.vertical, 4)
                Toggle(isOn: $i.alleenWaarschuwen) { regel("Alleen waarschuwingen", "Geen afslagen, wel files en gevaar") }
                Button("Laat de stem horen") { Stem.shared.zeg("Over 300 meter, sla rechtsaf.", waarschuwing: true) }
            }
        }
    }
    private var waarschuwingen: some View {
        Section("Waarschuwingen") {
            Toggle("Files", isOn: $i.files)
            Toggle(isOn: $i.ongevallen) { regel("Ongevallen en pech", "Ook slecht zicht, gladheid en iets op de weg") }
            Toggle("Wegwerk", isOn: $i.wegwerk)
            Toggle("Open bruggen", isOn: $i.bruggen)
            Toggle("Verkeerslichten tonen", isOn: $i.lichten)
            Toggle(isOn: $i.teHard) { regel("Snelheid te hoog", "Kleurt rood als je meer dan 5 km/u te hard rijdt") }
        }
    }
    private var borden: some View {
        Section {
            Picker("Tekstborden boven de weg", selection: $i.borden) { ForEach(BordKeuze.allCases) { Text($0.naam).tag($0) } }.pickerStyle(.navigationLink)
            Toggle(isOn: $i.bordStem) { regel("Borden voorlezen", "Alleen waarschuwingen") }.disabled(i.borden == .uit)
            Toggle("Hectometerpaal tonen", isOn: $i.palen)
        } header: { Text("Borden en palen") } footer: { Text("Belangrijk is een afgesloten weg, een omleiding of werk. Reistijden zie je bij Alle borden. Werkt alleen in Nederland.") }
    }
    private func regel(_ t: String, _ o: String) -> some View { VStack(alignment: .leading, spacing: 2) { Text(t); Text(o).font(.subheadline).foregroundStyle(Theme.grijs) } }
    private func eigen(_ naam: String, _ icoon: String, _ adres: String, _ soort: Bestemming.Soort, bekend: Bool) -> some View {
        NavigationLink { AdresInvoer(werk: soort == .werk) } label: { Label { VStack(alignment: .leading, spacing: 2) { Text(naam); Text(bekend ? adres : "Vul je adres in").font(.subheadline).foregroundStyle(Theme.grijs).lineLimit(1) } } icon: { Image(systemName: icoon) } }
            .swipeActions { if bekend { Button("Wis", role: .destructive) { plaatsen.wis(werk: soort == .werk) } } }
    }
}

/// Eén keer regelen op de iPhone, zodat het in de auto meteen werkt.
private struct InDeAuto: View {
    @State private var mag = Luisteraar.mag
    @State private var gevraagd = Luisteraar.gevraagd
    @Environment(\.openURL) private var open
    var body: some View {
        Section {
            if mag { Label("Inspreken staat aan", systemImage: "checkmark.circle.fill") }
            else if gevraagd { Button("Zet de microfoon en spraak aan") { if let u = URL(string: UIApplication.openSettingsURLString) { open(u) } } }
            else { Button("Inspreken toestaan") { Task { _ = await Luisteraar.toestemming(); mag = Luisteraar.mag; gevraagd = Luisteraar.gevraagd } } }
            if #available(iOS 18.3, *) { Button("Maak Laadvrij je standaard navigatie-app") { if let u = URL(string: UIApplication.openDefaultApplicationsSettingsURLString) { open(u) } } }
        } header: { Text("In de auto") } footer: { Text("Met CarPlay zeg je waar je heen wilt. De microfoon staat alleen dan aan. Kies bij Standaardapps voor Navigatie, dan opent iOS routes in Laadvrij.") }
    }
}

/// Vier iconen met erboven hoe het er op de weg uitziet.
struct IcoonKeuze: View {
    @Binding var icoon: RitIcoon
    var body: some View {
        VStack(spacing: 14) {
            ZStack {
                WegBeeld()
                IcoonBeeld(icoon: icoon, maat: 74).shadow(color: .black.opacity(0.3), radius: 5, y: 4).offset(y: 14).id(icoon).transition(.scale(scale: 0.6).combined(with: .opacity))
            }
            .frame(height: 140).clipShape(RoundedRectangle(cornerRadius: 20, style: .continuous)).animation(.spring(duration: 0.35), value: icoon)
            HStack(spacing: 8) { ForEach(RitIcoon.allCases) { keuze($0) } }
        }.sensoryFeedback(.selection, trigger: icoon)
    }
    private func keuze(_ x: RitIcoon) -> some View {
        let aan = x == icoon
        return Button { icoon = x } label: {
            VStack(spacing: 6) { IcoonBeeld(icoon: x, maat: 44).shadow(color: .black.opacity(0.2), radius: 2, y: 1); Text(x.naam).font(.subheadline.weight(aan ? .bold : .regular)).foregroundStyle(Theme.tekst).lineLimit(1).minimumScaleFactor(0.7) }
                .frame(maxWidth: .infinity).padding(.vertical, 10).background(aan ? Theme.vrijVlak : Theme.grond, in: RoundedRectangle(cornerRadius: 16, style: .continuous))
                .overlay { if aan { RoundedRectangle(cornerRadius: 16, style: .continuous).strokeBorder(Theme.accent, lineWidth: 2.5) } }
        }.buttonStyle(.plain).accessibilityAddTraits(aan ? .isSelected : [])
    }
}
/// Een stukje kaart van bovenaf met jouw route erop.
private struct WegBeeld: View {
    var body: some View {
        Canvas { c, s in
            let m = s.width / 2, straat = Color(light: 0xFFFFFF, dark: 0x3A3355)
            c.fill(Path(CGRect(origin: .zero, size: s)), with: .color(Color(light: 0xE8EFE2, dark: 0x1B2A24)))
            func weg(_ p: Path, _ b: CGFloat, _ k: Color) { c.stroke(p, with: .color(k), style: StrokeStyle(lineWidth: b, lineCap: .round, lineJoin: .round)) }
            func lijn(_ a: CGPoint, _ b: CGPoint) -> Path { var p = Path(); p.move(to: a); p.addLine(to: b); return p }
            weg(lijn(CGPoint(x: -10, y: s.height * 0.3), CGPoint(x: s.width + 10, y: s.height * 0.16)), 16, straat)
            weg(lijn(CGPoint(x: s.width * 0.16, y: -10), CGPoint(x: s.width * 0.22, y: s.height + 10)), 12, straat)
            weg(lijn(CGPoint(x: s.width * 0.84, y: s.height + 10), CGPoint(x: s.width * 0.8, y: s.height * 0.2)), 12, straat)
            var route = Path(); route.move(to: CGPoint(x: m, y: s.height + 20)); route.addLine(to: CGPoint(x: m, y: s.height * 0.42))
            route.addQuadCurve(to: CGPoint(x: m + 26, y: s.height * 0.22), control: CGPoint(x: m, y: s.height * 0.23)); route.addLine(to: CGPoint(x: s.width + 10, y: s.height * 0.16))
            weg(route, 34, straat); weg(route, 15, Color(light: 0x5B2CC9, dark: 0xCDF24E))
        }.accessibilityHidden(true)
    }
}

struct RoutesBeheren: View {
    @State private var plaatsen = Plaatsen.shared
    @State private var hernoem: BewaardeRoute?
    @State private var naam = ""
    var body: some View {
        List {
            ForEach(plaatsen.routes) { r in
                Button { naam = r.naam; hernoem = r } label: { VStack(alignment: .leading, spacing: 2) { Text(r.naam).font(.headline).foregroundStyle(Theme.tekst); Text(r.omschrijving).font(.subheadline).foregroundStyle(Theme.grijs) } }.accessibilityHint("Tik om de naam te wijzigen").disabled(!Rit.shared.magTypen)
            }.onDelete { plaatsen.routes.remove(atOffsets: $0) }.onMove { plaatsen.routes.move(fromOffsets: $0, toOffset: $1) }
        }
        .overlay { if plaatsen.routes.isEmpty { ContentUnavailableView("Nog geen routes", systemImage: "bookmark", description: Text("Kies een route en tik op Bewaar. Je stops gaan mee.")) } }
        .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Opgeslagen routes").navigationBarTitleDisplayMode(.inline)
        .toolbar { if !plaatsen.routes.isEmpty { EditButton() } }
        .alert("Naam van de route", isPresented: Binding(get: { hernoem != nil }, set: { if !$0 { hernoem = nil } }), presenting: hernoem) { r in
            TextField("Naam", text: $naam)
            Button("Bewaar") { let n = naam.trimmingCharacters(in: .whitespaces); if !n.isEmpty, let k = plaatsen.routes.firstIndex(where: { $0.id == r.id }) { plaatsen.routes[k].naam = n } }
            Button("Annuleer", role: .cancel) {}
        }
    }
}
extension BewaardeRoute {
    var omschrijving: String {
        let s = stops.isEmpty ? "" : stops.count == 1 ? "1 stop" : "\(stops.count) stops"
        return [vervoer == .auto ? "" : vervoer.naam, "Naar \(doel.naam)", s].filter { !$0.isEmpty }.joined(separator: ", ")
    }
}
