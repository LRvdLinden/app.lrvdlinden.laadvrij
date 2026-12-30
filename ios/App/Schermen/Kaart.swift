import MapKit
import SwiftUI

struct KaartScherm: View {
    @Environment(Staat.self) private var staat
    @State private var positie: MapCameraPosition = .region(.init(center: .init(latitude: 52.21, longitude: 5.6), span: .init(latitudeDelta: 2.6, longitudeDelta: 2.6)))
    @State private var zoek = ""
    @State private var gevonden: [MKMapItem]?
    @State private var filters = false
    @State private var zoekt = false
    @State private var scan = false
    @State private var lijst = false
    @State private var satelliet = false
    @State private var schuin = false
    @State private var detent: PresentationDetent = .height(PaalBlad.laag)
    @FocusState private var typt: Bool
    @Environment(\.horizontalSizeClass) private var breedte
    private var breed: Bool { breedte == .regular }

    var body: some View {
        @Bindable var staat = staat
        let pinnen = maakPinnen()
        ZStack(alignment: .top) {
            kaart(groepen(pinnen))
            VStack(spacing: 10) { zoekbalk; if gevonden == nil { knoppen } }.padding(.horizontal, 14).padding(.top, 6).frame(maxWidth: 600)
            VStack(spacing: 10) {
                Spacer()
                if let f = staat.fout {
                    Button { staat.fout = nil; if let r = staat.regio { staat.kaartBewogen(r) } } label: { Text("\(f) Tik om opnieuw te proberen.").font(.subheadline).padding(14).frame(maxWidth: .infinity, alignment: .leading) }
                        .buttonStyle(.plain).glas(RoundedRectangle(cornerRadius: 18, style: .continuous))
                }
                nabijPil(pinnen)
            }.padding(.horizontal, 14).padding(.bottom, 14).frame(maxWidth: 600)
        }
        .onAppear {
            if let d = staat.doel { positie = d; staat.doel = nil }
            else if staat.regio == nil { staat.locatie.vraag { naarMij() } }
        }
        .onChange(of: staat.doel == nil) { _, leeg in if !leeg, let d = staat.doel { withAnimation(.easeInOut(duration: 0.7)) { positie = d }; staat.doel = nil } }
        .overlay(alignment: .bottomLeading) {
            if breed, staat.bladOpen {
                PaalBlad(detent: $detent, paneel: true).frame(width: 390).frame(maxHeight: 760)
                    .clipShape(RoundedRectangle(cornerRadius: 30, style: .continuous)).shadow(color: .black.opacity(0.2), radius: 20, y: 8)
                    .padding(20).transition(.move(edge: .leading).combined(with: .opacity))
            }
        }
        .animation(.snappy, value: staat.bladOpen)
        .sheet(isPresented: Binding(get: { staat.bladOpen && !breed }, set: { staat.bladOpen = $0 }), onDismiss: { if !breed { staat.sluit() } }) {
            PaalBlad(detent: $detent)
                .presentationDetents([.height(PaalBlad.laag), .large], selection: $detent)
                .presentationBackgroundInteraction(.enabled(upThrough: .height(PaalBlad.laag)))
                .presentationContentInteraction(.resizes).presentationCornerRadius(32).presentationDragIndicator(.visible)
        }
        .sheet(isPresented: $zoekt) { Bestemming() }
        .sheet(isPresented: $filters) { Filters().presentationDetents([.medium, .large]).presentationCornerRadius(32) }
        .sheet(isPresented: $scan) { ScanScherm() }
        .sheet(isPresented: $lijst) { Lijst(pinnen: pinnen).presentationDetents([.medium, .large]).presentationCornerRadius(32) }
        .task(id: zoek) { await zoekPlek() }
    }

    // MARK: Kaart

    private func kaart(_ g: [Groep]) -> some View {
        Map(position: $positie) {
            UserAnnotation()
            if let r = staat.reis { MapPolyline(r.lijn).stroke(Theme.paars, style: StrokeStyle(lineWidth: 7, lineCap: .round, lineJoin: .round)) }
            ForEach(g) { x in
                Annotation(coordinate: x.plek, anchor: .bottom) {
                    Button { tik(x) } label: { PinBeeld(groep: x, gekozen: x.een != nil && x.een?.paal.id == staat.gekozen?.id) }.buttonStyle(.plain)
                } label: { EmptyView() }
            }
        }
        .mapStyle(satelliet ? .hybrid(elevation: .realistic) : .standard(elevation: .realistic, pointsOfInterest: .excludingAll, showsTraffic: false))
        .mapControls { MapCompass(); MapScaleView() }
        .safeAreaPadding(.top, 118).safeAreaPadding(.bottom, 76)
        .onMapCameraChange(frequency: .onEnd) { staat.kaartBewogen($0.region); schuin = $0.camera.pitch > 20 }
        .sensoryFeedback(.selection, trigger: staat.gekozen?.id)
    }
    private func tik(_ g: Groep) {
        typt = false
        if let p = g.een?.paal { detent = .height(PaalBlad.laag); staat.kies(p) }
        else { let s = (staat.regio?.span.latitudeDelta ?? 0.1) / 3; withAnimation { positie = .region(.init(center: g.plek, span: .init(latitudeDelta: s, longitudeDelta: s))) } }
    }
    private func naarMij() {
        guard staat.locatie.mag else { return }
        withAnimation { positie = .userLocation(fallback: positie) }
        Task {   // op straatniveau, zodra de locatie er is
            for _ in 0..<20 { if let p = staat.locatie.plek { withAnimation { positie = .region(.init(center: p.coordinate, span: .init(latitudeDelta: 0.012, longitudeDelta: 0.012))) }; return }; try? await Task.sleep(for: .milliseconds(200)) }
        }
    }

    struct Pin { let paal: Paal; let prijs: Double?; let klasse: Prijsklasse?; let beste: Bool }
    struct Groep: Identifiable { let id: String; let plek: CLLocationCoordinate2D; let pinnen: [Pin]; let prijsstand: Bool; var een: Pin? { pinnen.count == 1 ? pinnen[0] : nil }; var vrij: Int { pinnen.reduce(0) { $0 + $1.paal.vrij } } }

    private func maakPinnen() -> [Pin] {
        let z = staat.palen.filter { $0.totaal > 0 && staat.filter.past($0) }
        guard staat.prijzen else { return z.map { Pin(paal: $0, prijs: nil, klasse: nil, beste: false) } }
        let pr = Dictionary(z.compactMap { p in staat.effectief(p).map { (p.id, $0) } }, uniquingKeysWith: { a, _ in a }), k = prijsklassen(pr)
        let beste = z.filter { $0.isVrij && k[$0.id] == .laag }.min { pr[$0.id]! < pr[$1.id]! }?.id
        return z.map { Pin(paal: $0, prijs: pr[$0.id], klasse: k[$0.id], beste: $0.id == beste) }
    }
    /// Vanaf wijkniveau elke paal apart, daarboven samengevoegd in een raster.
    private func groepen(_ p: [Pin]) -> [Groep] {
        guard let s = staat.regio?.span.latitudeDelta, s > 0.022 else { return p.map { Groep(id: $0.paal.id, plek: .init(latitude: $0.paal.lat, longitude: $0.paal.lon), pinnen: [$0], prijsstand: staat.prijzen) } }
        let cel: Double = pow(2, log2(s / 9).rounded())
        var vakken: [String: [Pin]] = [:]
        for x in p {
            let rij = Int((x.paal.lat / cel).rounded(.down)), kolom = Int((x.paal.lon / (cel * 1.6)).rounded(.down))
            vakken["\(rij)_\(kolom)", default: []].append(x)
        }
        return vakken.map { (k: String, l: [Pin]) -> Groep in
            let n = Double(l.count)
            let lat = l.reduce(0.0) { $0 + $1.paal.lat } / n
            let lon = l.reduce(0.0) { $0 + $1.paal.lon } / n
            return Groep(id: l.count == 1 ? l[0].paal.id : k, plek: CLLocationCoordinate2D(latitude: lat, longitude: lon), pinnen: l, prijsstand: staat.prijzen)
        }
    }

    // MARK: Zwevende bediening

    private var zoekbalk: some View {
        VStack(spacing: 0) {
            HStack(spacing: 10) {
                Image(systemName: "magnifyingglass").foregroundStyle(Theme.accent)
                TextField("Zoek een straat of plaats", text: $zoek).focused($typt).submitLabel(.search).autocorrectionDisabled().textContentType(.fullStreetAddress).onSubmit { if let e = gevonden?.first { ga(e) } }
                if !zoek.isEmpty { Button { zoek = ""; gevonden = nil } label: { Image(systemName: "xmark.circle.fill").foregroundStyle(Theme.grijs).frame(width: 44, height: 44) }.accessibilityLabel("Wis de zoekopdracht") }
                else {
                    if staat.laden { ProgressView() }
                    Button { typt = false; scan = true } label: { Image(systemName: "qrcode.viewfinder").font(.title3).foregroundStyle(Theme.accent).frame(width: 44, height: 44) }.accessibilityLabel("Scan de paal of vul het paalnummer in")
                }
            }.padding(.leading, 16).padding(.trailing, 8).frame(minHeight: 52)
            if let g = gevonden {
                if g.isEmpty { Text("Niets gevonden. Probeer straat en plaats.").font(.subheadline).foregroundStyle(Theme.grijs).frame(maxWidth: .infinity, alignment: .leading).padding([.horizontal, .bottom], 16) }
                ForEach(Array(g.prefix(5).enumerated()), id: \.offset) { _, m in
                    Button { ga(m) } label: {
                        VStack(alignment: .leading) { Text(m.name ?? "").fontWeight(.semibold); if let t = m.placemark.title { Text(t).font(.subheadline).foregroundStyle(Theme.grijs).lineLimit(1) } }
                            .frame(maxWidth: .infinity, alignment: .leading).padding(.horizontal, 16).padding(.vertical, 9).contentShape(Rectangle())
                    }.buttonStyle(.plain)
                }
            }
        }
        .foregroundStyle(Theme.tekst).glas(RoundedRectangle(cornerRadius: 26, style: .continuous))
    }
    private var knoppen: some View {
        @Bindable var staat = staat
        return HStack(alignment: .top) {
            HStack(spacing: 0) {
                ForEach([false, true], id: \.self) { w in
                    Button { withAnimation(.snappy) { staat.prijzen = w } } label: {
                        Text(w ? "Prijzen" : "Plekken").font(.subheadline.bold()).padding(.horizontal, 15).frame(height: 40)
                            .foregroundStyle(staat.prijzen == w ? Theme.opKnop : Theme.tekst).background { if staat.prijzen == w { Capsule().fill(Theme.knop) } }
                    }.buttonStyle(.plain).accessibilityAddTraits(staat.prijzen == w ? .isSelected : [])
                }
            }.padding(4).glas(Capsule())
            Spacer()
            VStack(spacing: 8) {
                RondeKnop(icoon: "arrow.triangle.turn.up.right.diamond", uitleg: "Navigeren of meerijden") { zoekt = true }
                RondeKnop(icoon: "slider.horizontal.3", uitleg: "Filters", actief: staat.filter.actief) { filters = true }
                RondeKnop(icoon: "checkmark", uitleg: "Alleen palen met een vrije plek", actief: staat.filter.alleenVrij) { withAnimation { staat.filter.alleenVrij.toggle() } }
                RondeKnop(icoon: "square.3.layers.3d", uitleg: "Satellietbeeld", actief: satelliet) { satelliet.toggle() }
                RondeKnop(icoon: "view.3d", uitleg: "Kaart in 3D", actief: schuin) { kantel() }
                RondeKnop(icoon: "location", uitleg: "Naar mijn locatie") { staat.locatie.vraag { naarMij() } }
            }
        }
    }
    private func kantel() {
        guard let r = staat.regio else { return }
        schuin.toggle()
        withAnimation(.easeInOut(duration: 0.8)) { positie = .camera(MapCamera(centerCoordinate: r.center, distance: max(500, r.span.latitudeDelta * 111_320 * 1.4), heading: 0, pitch: schuin ? 60 : 0)) }
    }
    private func nabijPil(_ p: [Pin]) -> some View {
        Button { lijst = true } label: {
            HStack(spacing: 12) {
                Circle().fill(Theme.knop).frame(width: 12, height: 12)
                Text(staat.teVer ? "Zoom in om laadpalen te zien" : p.isEmpty ? "Geen palen in dit gebied" : "\(p.filter { $0.paal.isVrij }.count) van \(p.count) palen vrij").font(.headline)
                Spacer()
                if !staat.teVer { Image(systemName: "chevron.up").foregroundStyle(Theme.grijs) }
            }.foregroundStyle(Theme.tekst).padding(.horizontal, 18).frame(minHeight: 54).contentShape(Rectangle())
        }
        .buttonStyle(.plain).glas(RoundedRectangle(cornerRadius: 26, style: .continuous)).disabled(staat.teVer || p.isEmpty)
    }

    // MARK: Zoeken met Apple Kaarten

    private func zoekPlek() async {
        guard zoek.count >= 3 else { gevonden = nil; return }
        try? await Task.sleep(for: .milliseconds(350)); guard !Task.isCancelled else { return }
        let r = MKLocalSearch.Request(); r.naturalLanguageQuery = zoek; r.resultTypes = [.address, .pointOfInterest]
        r.region = .init(center: .init(latitude: 52.2, longitude: 5.4), span: .init(latitudeDelta: 3.6, longitudeDelta: 4.4))
        let l = try? await MKLocalSearch(request: r).start().mapItems.filter { $0.placemark.isoCountryCode == "NL" }
        if !Task.isCancelled { gevonden = l ?? [] }
    }
    private func ga(_ m: MKMapItem) {
        typt = false; zoek = ""; gevonden = nil
        withAnimation { positie = .region(.init(center: m.placemark.coordinate, span: .init(latitudeDelta: 0.01, longitudeDelta: 0.01))) }
    }
}

struct PinBeeld: View {
    let groep: KaartScherm.Groep; let gekozen: Bool
    var body: some View {
        let vrij = groep.vrij > 0, p = groep.een
        VStack(spacing: 0) {
            if p?.beste == true, !gekozen { Text("Goedkoopst").font(.caption2.bold()).foregroundStyle(Theme.limoen).padding(.horizontal, 7).padding(.vertical, 2).background(Theme.inkt, in: Capsule()).padding(.bottom, 2) }
            Text(p != nil && groep.prijsstand ? p?.prijs.map(euro) ?? "?" : "\(groep.vrij)")
                .font(groep.prijsstand && p != nil ? .footnote.bold() : .headline).monospacedDigit()
                .foregroundStyle(voor(vrij)).padding(.horizontal, 9).frame(minWidth: p == nil ? 44 : 36, minHeight: p == nil ? 44 : 36)
                .background(vlak(vrij), in: Capsule()).overlay(Capsule().strokeBorder(rand(vrij), lineWidth: 2.5))
            if p != nil { Driehoek().fill(rand(vrij)).frame(width: 13, height: 8).offset(y: -1.5) }
        }
        .shadow(color: .black.opacity(0.22), radius: 4, y: 2).scaleEffect(gekozen ? 1.2 : 1, anchor: .bottom).animation(.spring(duration: 0.35, bounce: 0.4), value: gekozen)
        .accessibilityElement(children: .ignore).accessibilityLabel(p.map { "\($0.paal.naam), \(standTekst($0.paal.vrij, $0.paal.totaal))" } ?? String(localized: "\(groep.pinnen.count) palen, \(groep.vrij) plekken vrij"))
        .accessibilityAddTraits(.isButton)
    }
    private var prijs: Prijsklasse?? { groep.prijsstand && groep.een != nil ? .some(groep.een?.klasse) : nil }
    private func vlak(_ v: Bool) -> Color {
        if gekozen { return Theme.inkt }
        if let k = prijs { return k == .laag ? Theme.limoen : k == .hoog ? Theme.oranje : Color(vast: 0xC9BAF3) }
        return v ? Theme.paars : Color(vast: 0xFFE6D1)
    }
    private func voor(_ v: Bool) -> Color { gekozen ? Theme.limoen : prijs != nil ? Theme.inkt : v ? .white : Theme.bruin }
    private func rand(_ v: Bool) -> Color { gekozen ? Theme.limoen : prijs != nil || v ? .white : Theme.bruin }
}
struct Driehoek: Shape { func path(in r: CGRect) -> Path { Path { $0.move(to: .init(x: r.minX, y: r.minY)); $0.addLine(to: .init(x: r.maxX, y: r.minY)); $0.addLine(to: .init(x: r.midX, y: r.maxY)); $0.closeSubpath() } } }

struct Lijst: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    let pinnen: [KaartScherm.Pin]
    var body: some View {
        let m = staat.locatie.plek?.coordinate ?? staat.regio?.center ?? .init(latitude: 52.2, longitude: 5.4)
        let l = pinnen.map { ($0, meters(m.latitude, m.longitude, $0.paal.lat, $0.paal.lon)) }.sorted { a, b in staat.prijzen && a.0.prijs != b.0.prijs ? (a.0.prijs ?? 99) < (b.0.prijs ?? 99) : a.1 < b.1 }
        NavigationStack {
            List(l, id: \.0.paal.id) { x, d in
                Button { weg(); Task { try? await Task.sleep(for: .milliseconds(450)); staat.kies(x.paal, zoom: 0.006) } } label: { PaalRij(paal: x.paal, onder: "\(standTekst(x.paal.vrij, x.paal.totaal)), \(afstand(d))", rechts: x.prijs.map(euro)) }
                    .buttonStyle(.plain).listRowBackground(Theme.vlak)
            }
            .scrollContentBackground(.hidden).background(Theme.grond)
            .refreshable { if let r = staat.regio { staat.kaartBewogen(r) } }
            .navigationTitle(staat.prijzen ? "Goedkoopste eerst" : "In de buurt").navigationBarTitleDisplayMode(.inline)
        }
    }
}

struct Filters: View {
    @Environment(Staat.self) private var staat
    @State private var telling: [String: Int] = [:]
    @Environment(\.dismiss) private var weg
    var body: some View {
        @Bindable var staat = staat
        NavigationStack {
            Form {
                Section { Toggle("Alleen vrije palen", isOn: $staat.filter.alleenVrij) }
                Section("Stekker") {
                    ForEach([Stekker.type2, .ccs, .chademo], id: \.self) { s in
                        Toggle(s.naam, isOn: Binding(get: { staat.filter.stekkers.contains(s) }, set: { if $0 { staat.filter.stekkers.insert(s) } else { staat.filter.stekkers.remove(s) } }))
                    }
                }
                Section {
                    NavigationLink { AanbiederKeuze(gekozen: $staat.filter.aanbieders, telling: telling) } label: {
                        LabeledContent("Aanbieder", value: samenvatting(staat.filter.aanbieders))
                    }
                }
                Section("Minimaal vermogen") {
                    Picker("Minimaal vermogen", selection: $staat.filter.minKw) { Text("Alles").tag(0); ForEach([11, 22, 50, 150, 300], id: \.self) { Text(verbatim: "\($0) kW").tag($0) } }.pickerStyle(.inline).labelsHidden()
                }
            }
            .tint(Theme.accent).scrollContentBackground(.hidden).background(Theme.grond)
            .onAppear { telling = Dictionary(grouping: staat.palen.filter { !$0.aanbieder.isEmpty }, by: \.aanbieder).mapValues(\.count) }
            .navigationTitle("Filters").navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Wissen") { staat.filter = Filter() } }; ToolbarItem(placement: .confirmationAction) { Button("Klaar") { weg() } } }
        }
    }
}

func samenvatting(_ s: Set<String>) -> String { s.isEmpty ? String(localized: "Alle") : s.count == 1 ? s.first! : String(localized: "\(s.count) gekozen") }

/// Kies een of meer aanbieders. Niets gekozen betekent alle aanbieders.
struct AanbiederKeuze: View {
    @Binding var gekozen: Set<String>
    let telling: [String: Int]
    @State private var zoek = ""
    var body: some View {
        let namen = Set(telling.keys).union(gekozen).filter { zoek.isEmpty || $0.localizedCaseInsensitiveContains(zoek) }
            .sorted { (telling[$0] ?? 0, $1.lowercased()) > (telling[$1] ?? 0, $0.lowercased()) }
        List {
            Section {
                Button { gekozen = [] } label: { rij(String(localized: "Alle aanbieders"), nil, gekozen.isEmpty) }
                ForEach(namen, id: \.self) { n in
                    Button { if gekozen.contains(n) { gekozen.remove(n) } else { gekozen.insert(n) } } label: { rij(n, telling[n], gekozen.contains(n)) }
                }
            } footer: { Text(namen.isEmpty ? "Zoom in op de kaart om de aanbieders in dat gebied te zien." : "De aantallen gelden voor het gebied dat je nu bekijkt.") }
        }
        .searchable(text: $zoek, prompt: "Zoek een aanbieder").scrollContentBackground(.hidden).background(Theme.grond)
        .navigationTitle("Aanbieder").navigationBarTitleDisplayMode(.inline).sensoryFeedback(.selection, trigger: gekozen)
    }
    private func rij(_ t: String, _ n: Int?, _ aan: Bool) -> some View {
        HStack {
            Text(t).foregroundStyle(Theme.tekst); Spacer()
            if let n { Text(n, format: .number).foregroundStyle(Theme.grijs) }
            Image(systemName: "checkmark").fontWeight(.bold).foregroundStyle(Theme.accent).opacity(aan ? 1 : 0)
        }.contentShape(Rectangle()).accessibilityElement(children: .combine).accessibilityAddTraits(aan ? .isSelected : [])
    }
}
