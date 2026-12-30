import MapKit
import SwiftUI

struct Doel: Codable, Hashable, Sendable { let naam: String; let lat: Double; let lon: Double }

struct Weg: Identifiable {
    let id = UUID()
    let lijn: MKPolyline
    let km: Double
    let minuten: Double
    let via: String
    var plan: Reisplan?
}

/// Alles van de routeplanner; blijft staan als je van tabblad wisselt.
@MainActor @Observable
final class Reisplanner {
    static let shared = Reisplanner()
    enum Stand: Equatable { case leeg, bezig, klaar, fout(String) }

    var van: Doel?          // leeg = mijn locatie
    var naar: Doel? { didSet { if naar != oldValue { stand = .leeg } } }
    var start: Double = Winkel.lees("reis.start") ?? 80 { didSet { Winkel.zet("reis.start", start) } }
    var aankomst: Double = Winkel.lees("reis.aankomst") ?? 15 { didSet { Winkel.zet("reis.aankomst", aankomst) } }
    var minKW: Int = Winkel.lees("reis.kw") ?? 100 { didSet { Winkel.zet("reis.kw", minKW) } }
    var kou = { let m = Calendar.current.component(.month, from: .now); return m >= 11 || m <= 3 }()
    var aanbieders: Set<String> = Winkel.lees("reis.aanbieders") ?? [] { didSet { Winkel.zet("reis.aanbieders", aanbieders) } }

    var stand: Stand = .leeg
    var wegen: [Weg] = []
    var gekozen = 0
    private(set) var laders: [Snellader] = []
    private(set) var vers: [String: Paal] = [:]     // stand van nu bij de stops
    @ObservationIgnored private var gehaald = Date.distantPast
    @ObservationIgnored private var taak: Task<Void, Never>?

    var weg: Weg? { wegen.indices.contains(gekozen) ? wegen[gekozen] : nil }
    var telling: [String: Int] { Dictionary(grouping: laders.filter { !$0.aanbieder.isEmpty }, by: \.aanbieder).mapValues(\.count) }

    func haalLaders() async throws {
        guard laders.isEmpty || gehaald.timeIntervalSinceNow < -1500 else { return }
        let l = try await Net.snelladers()
        if !l.isEmpty { laders = l; gehaald = .now }
    }
    func bereken(_ auto: Auto, hier: CLLocation?) {
        guard let naar else { return }
        guard let s = van.map({ CLLocationCoordinate2D(latitude: $0.lat, longitude: $0.lon) }) ?? hier?.coordinate else { stand = .fout(String(localized: "We weten niet waar je bent. Kies een vertrekpunt.")); return }
        taak?.cancel(); stand = .bezig; wegen = []; vers = [:]; gekozen = 0
        taak = Task {
            do {
                async let l: Void = haalLaders()
                let r = MKDirections.Request()
                r.source = MKMapItem(placemark: MKPlacemark(coordinate: s))
                r.destination = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: naar.lat, longitude: naar.lon)))
                r.transportType = .automobile; r.requestsAlternateRoutes = true
                let routes = try await MKDirections(request: r).calculate().routes
                try await l
                guard !laders.isEmpty else { throw NetFout(code: 503) }
                let vraag = ReisVraag(auto: auto, start: start, aankomst: aankomst, minKW: minKW, kou: kou, aanbieders: aanbieders)
                var uit: [Weg] = []
                for x in routes.prefix(3) {
                    var w = Weg(lijn: x.polyline, km: x.distance / 1000, minuten: x.expectedTravelTime / 60, via: x.name)
                    w.plan = await reken(x.polyline, w.km, w.minuten, vraag)
                    uit.append(w)
                }
                guard !Task.isCancelled else { return }
                wegen = uit.sorted { ($0.plan?.totaal ?? 1e6 + $0.minuten) < ($1.plan?.totaal ?? 1e6 + $1.minuten) }
                stand = wegen.isEmpty ? .fout(String(localized: "Er is geen autoroute gevonden.")) : .klaar
                await ververs()
            } catch {
                guard !Task.isCancelled else { return }
                stand = .fout((error as? NetFout)?.code == 503 ? String(localized: "De lijst met snelladers wordt nog gemaakt. Probeer het over een paar minuten opnieuw.") : (error as? MKError)?.code == .directionsNotFound ? String(localized: "Er is geen autoroute gevonden.") : String(localized: "De route is niet opgehaald. Controleer je verbinding en probeer het opnieuw."))
            }
        }
    }
    private nonisolated func reken(_ p: MKPolyline, _ km: Double, _ min: Double, _ q: ReisVraag) async -> Reisplan? {
        let l = await laders
        return Planner.plan(punten(p), km: km, minuten: min, laders: l, vraag: q)
    }
    /// De stand van dit moment bij de laadstops, rechtstreeks van NDW.
    func ververs() async {
        #if DEBUG
        if Demo.scherm != nil { return }
        #endif
        for s in weg?.plan?.stops ?? [] where vers[s.id] == nil {
            if let p = try? await Net.paal(Plek(id: s.id, naam: s.lader.naam, lat: s.lader.lat, lon: s.lader.lon)) { vers[s.id] = p }
        }
    }
    func vrij(_ s: Snellader) -> (vrij: Int, totaal: Int) {
        guard let p = vers[s.id] else { return (s.vrij, s.totaal) }
        let a = p.aansluitingen.filter { $0.kw >= 50 }
        return a.isEmpty ? (s.vrij, s.totaal) : (a.map(\.vrij).max() ?? 0, max(s.totaal, a.map(\.totaal).max() ?? 0))
    }
    #if DEBUG
    func demo(laders l: [Snellader]) { laders = l; gehaald = .now }
    #endif

    // MARK: Openen in een navigatie-app

    func open(google: Bool) {
        guard let naar, let w = weg else { return }
        if !google, let eerste = w.plan?.stops.first {      // meerdere stops kan in Apple Kaarten vanaf iOS 18.4
            if #available(iOS 18.4, *) {} else { Staat.navigeer(Plek(id: eerste.id, naam: eerste.lader.naam, lat: eerste.lader.lat, lon: eerste.lader.lon)); return }
        }
        let stops = w.plan?.stops.map { "\($0.lader.lat),\($0.lader.lon)" } ?? [], doel = "\(naar.lat),\(naar.lon)"
        var c = URLComponents(string: google ? "https://www.google.com/maps/dir/" : "https://maps.apple.com/directions")!
        if google {
            c.queryItems = [.init(name: "api", value: "1"), .init(name: "destination", value: doel), .init(name: "travelmode", value: "driving")]
            if let van { c.queryItems!.append(.init(name: "origin", value: "\(van.lat),\(van.lon)")) }
            if !stops.isEmpty { c.queryItems!.append(.init(name: "waypoints", value: stops.joined(separator: "|"))) }
        } else {
            c.queryItems = [.init(name: "destination", value: doel), .init(name: "mode", value: "driving")] + stops.map { .init(name: "waypoint", value: $0) }
            if let van { c.queryItems!.append(.init(name: "source", value: "\(van.lat),\(van.lon)")) }
        }
        if let u = c.url { UIApplication.shared.open(u) }
    }
}

func punten(_ p: MKPolyline) -> [Punt] {
    var c = [CLLocationCoordinate2D](repeating: .init(), count: p.pointCount)
    p.getCoordinates(&c, range: NSRange(location: 0, length: p.pointCount))
    return c.map { Punt(lat: $0.latitude, lon: $0.longitude) }
}
func reistijd(_ m: Double) -> String { let n = Int(m.rounded()); return n < 60 ? String(localized: "\(n) min") : n % 60 == 0 ? String(localized: "\(n / 60) u") : String(localized: "\(n / 60) u \(n % 60) min") }

struct ReisScherm: View {
    @Environment(Staat.self) private var staat
    @State private var reis = Reisplanner.shared
    @State private var zoek: Kant?
    @State private var autoKiezen = false
    @State private var langs = false
    private enum Kant: Identifiable { case van, naar; var id: Self { self } }

    var body: some View {
        @Bindable var reis = reis
        NavigationStack {
            ScrollViewReader { lezer in
                ScrollView {
                    VStack(spacing: 14) {
                        plekken; accu; wensen
                        Button { knop() } label: { if reis.stand == .bezig { ProgressView().tint(Theme.opKnop) } else { Label(staat.auto == nil ? "Kies eerst je auto" : reis.naar == nil ? "Kies een bestemming" : "Bereken de route", systemImage: staat.auto == nil ? "car" : "bolt.car") } }
                            .buttonStyle(Knop()).disabled(reis.stand == .bezig)
                        if case .fout(let t) = reis.stand { Text(t).foregroundStyle(Theme.bezetTekst).padding(14).frame(maxWidth: .infinity, alignment: .leading).background(Theme.bezetVlak, in: RoundedRectangle(cornerRadius: 18, style: .continuous)) }
                        if reis.stand == .klaar { uitkomst.padding(.top, ruimte).id("uitkomst").transition(.opacity) }
                    }.padding(16).frame(maxWidth: 680).frame(maxWidth: .infinity)
                }
                .onChange(of: reis.stand) { _, s in if s == .klaar { withAnimation(.easeInOut(duration: 0.6)) { lezer.scrollTo("uitkomst", anchor: .top) } } }
                #if DEBUG
                .task { if Demo.scherm == "reisplan" { try? await Task.sleep(for: .seconds(6)); lezer.scrollTo("uitkomst", anchor: .top) } }
                #endif
            }
            .foregroundStyle(Theme.tekst).background(Theme.grond.ignoresSafeArea()).navigationTitle("Op reis")
            .navigationDestination(isPresented: $langs) { LangsRoute(weg: reis.weg) }
            .sheet(item: $zoek) { k in PlekZoeken(titel: k == .van ? "Vertrekpunt" : "Bestemming", hier: k == .van) { d in if k == .van { reis.van = d; reis.stand = .leeg } else { reis.naar = d } } }
            .sheet(isPresented: $autoKiezen) { NavigationStack { AutoKeuze(sluitbaar: true) } }
            .onChange(of: reis.gekozen) { Task { await reis.ververs() } }
            .onChange(of: staat.auto) { reis.stand = .leeg }
            .task { try? await reis.haalLaders() }
            .sensoryFeedback(.success, trigger: reis.stand) { _, n in n == .klaar }
        }
    }
    private func knop() {
        guard let a = staat.auto else { autoKiezen = true; return }
        guard reis.naar != nil else { zoek = .naar; return }
        if reis.van == nil, staat.locatie.plek == nil {
            staat.locatie.vraag { Task { for _ in 0..<20 where staat.locatie.plek == nil { try? await Task.sleep(for: .milliseconds(200)) }; reis.bereken(a, hier: staat.locatie.plek) } }
        } else { reis.bereken(a, hier: staat.locatie.plek) }
    }

    // MARK: Invoer

    private var plekken: some View {
        HStack(spacing: 14) {
            VStack(spacing: 5) {
                Circle().strokeBorder(Theme.accent, lineWidth: 4).frame(width: 16, height: 16)
                ForEach(0..<3, id: \.self) { _ in Circle().fill(Theme.lijn).frame(width: 4, height: 4) }
                Image(systemName: "mappin.circle.fill").foregroundStyle(Theme.accent)
            }.accessibilityHidden(true)
            VStack(spacing: 0) {
                plek("Van", reis.van?.naam ?? String(localized: "Mijn locatie"), leeg: false) { zoek = .van }
                Divider()
                plek("Naar", reis.naar?.naam ?? String(localized: "Kies een bestemming"), leeg: reis.naar == nil) { zoek = .naar }
            }
            Button { let v = reis.van; guard let n = reis.naar else { return }; reis.van = n; reis.naar = v ?? staat.locatie.plek.map { Doel(naam: String(localized: "Mijn vertrekpunt"), lat: $0.coordinate.latitude, lon: $0.coordinate.longitude) } } label: { Image(systemName: "arrow.up.arrow.down").font(.headline).foregroundStyle(Theme.accent).frame(width: 44, height: 44) }
                .disabled(reis.naar == nil).accessibilityLabel("Draai de reis om")
        }.vak()
    }
    private func plek(_ t: LocalizedStringKey, _ n: String, leeg: Bool, _ klik: @escaping () -> Void) -> some View {
        Button(action: klik) {
            VStack(alignment: .leading, spacing: 1) { Text(t).font(.footnote).foregroundStyle(Theme.grijs); Text(n).font(.headline).foregroundStyle(leeg ? Theme.accent : Theme.tekst).lineLimit(1) }
                .frame(maxWidth: .infinity, minHeight: 52, alignment: .leading).contentShape(Rectangle())
        }.buttonStyle(.plain)
    }
    private var accu: some View {
        VStack(alignment: .leading, spacing: 12) {
            Button { autoKiezen = true } label: {
                HStack(spacing: 12) {
                    Image(systemName: "car.fill").font(.title3).foregroundStyle(Theme.opKnop).frame(width: 44, height: 44).background(Theme.knop, in: RoundedRectangle(cornerRadius: 14, style: .continuous))
                    VStack(alignment: .leading, spacing: 1) {
                        Text(staat.auto?.titel ?? String(localized: "Kies je auto")).font(.headline).lineLimit(1)
                        Text(staat.auto.map { String(localized: "\(getal($0.kWh)) kWh, \(getal($0.verbruik)) kWh per 100 km") } ?? String(localized: "Voor je bereik en laadtijden")).font(.subheadline).foregroundStyle(Theme.grijs)
                    }
                    Spacer(); Image(systemName: "chevron.right").foregroundStyle(Theme.grijs)
                }.contentShape(Rectangle())
            }.buttonStyle(.plain)
            HStack(alignment: .firstTextBaseline) {
                Text("Accu bij vertrek").font(.headline); Spacer()
                Text("\(Int(reis.start))%").font(.groot(27, .title2)).contentTransition(.numericText())
            }
            Slider(value: $reis.start, in: 10...100, step: 5) { Text("Accu bij vertrek") }.tint(Theme.accent).sensoryFeedback(.selection, trigger: reis.start)
            if let a = staat.auto {
                let q = ReisVraag(auto: a, start: reis.start, kou: reis.kou)
                Text("Daarmee kom je ongeveer \(Int(reis.start * q.kmPerProcent / 5) * 5) km ver.").font(.subheadline).foregroundStyle(Theme.grijs)
            }
        }.vak()
    }
    private var wensen: some View {
        VStack(alignment: .leading, spacing: 12) {
            Text("Snelladers vanaf").font(.headline)
            Picker("Snelladers vanaf", selection: $reis.minKW) { ForEach([50, 100, 150], id: \.self) { Text(verbatim: "\($0) kW").tag($0) } }.pickerStyle(.segmented)
            Stepper(value: $reis.aankomst, in: 5...50, step: 5) { Text("Minstens \(Int(reis.aankomst))% over bij aankomst") }
            Toggle(isOn: $reis.kou) { VStack(alignment: .leading) { Text("Koud weer"); Text("Rekent met 20% meer verbruik").font(.subheadline).foregroundStyle(Theme.grijs) } }.tint(Theme.accent)
            NavigationLink { AanbiederKeuze(gekozen: $reis.aanbieders, telling: reis.telling) } label: {
                HStack { Text("Aanbieder"); Spacer(); Text(samenvatting(reis.aanbieders)).foregroundStyle(Theme.grijs).lineLimit(1); Image(systemName: "chevron.right").foregroundStyle(Theme.grijs) }.frame(minHeight: 44).contentShape(Rectangle())
            }.buttonStyle(.plain)
        }.vak()
    }

    // MARK: Uitkomst

    /// Alleen voor de schermafbeeldingen: houdt de knop erboven uit beeld.
    private var ruimte: CGFloat {
        #if DEBUG
        if Demo.scherm == "reisplan" { return 64 }
        #endif
        return 0
    }
    @ViewBuilder private var uitkomst: some View {
        VStack(alignment: .leading, spacing: 14) {
            Text("Vergelijk de routes").font(.groot(26, .title)).padding(.top, 10).accessibilityAddTraits(.isHeader)
            ReisKaart(wegen: reis.wegen, gekozen: $reis.gekozen).frame(height: 300).clipShape(RoundedRectangle(cornerRadius: 26, style: .continuous))
            ForEach(Array(reis.wegen.enumerated()), id: \.element.id) { i, w in keuze(i, w) }
            if let w = reis.weg { if let p = w.plan { stops(w, p) } else { nietHaalbaar } }
            HStack(spacing: 10) {
                Button { reis.open(google: false) } label: { Label(appleTekst, systemImage: "map") }.buttonStyle(Knop())
                Button { reis.open(google: true) } label: { Label("Google Maps", systemImage: "globe") }.buttonStyle(Knop(stil: true))
            }
            Text("Dit is een schatting. Je echte verbruik hangt af van je snelheid, het weer en wat je meeneemt. We rekenen erop dat je bij elke stop meteen een plek vindt.").font(.footnote).foregroundStyle(Theme.grijs)
        }
    }
    private func keuze(_ i: Int, _ w: Weg) -> some View {
        let aan = i == reis.gekozen
        return Button { withAnimation(.snappy) { reis.gekozen = i } } label: {
            HStack(spacing: 12) {
                VStack(alignment: .leading, spacing: 3) {
                    HStack(spacing: 8) {
                        Text(w.plan.map { reistijd($0.totaal) } ?? String(localized: "Niet haalbaar")).font(.groot(23, .title2))
                        if i == 0, w.plan != nil, reis.wegen.count > 1 { Text("Snelste").font(.caption.bold()).foregroundStyle(Theme.inkt).padding(.horizontal, 9).padding(.vertical, 4).background(Theme.limoen, in: Capsule()) }
                    }
                    Text(w.via.isEmpty ? "\(Int(w.km)) km" : "\(Int(w.km)) km via \(w.via)").font(.subheadline).foregroundStyle(Theme.grijs).lineLimit(1)
                }
                Spacer(minLength: 4)
                if let p = w.plan {
                    VStack(alignment: .trailing, spacing: 3) {
                        Text(p.stops.isEmpty ? "Geen stop" : p.stops.count == 1 ? "1 stop" : "\(p.stops.count) stops").font(.headline)
                        Text(p.stops.isEmpty ? "\(Int(p.over))% over" : "\(reistijd(p.laden)) laden").font(.subheadline).foregroundStyle(Theme.grijs)
                    }
                }
            }
            .padding(16).background(Theme.vlak, in: RoundedRectangle(cornerRadius: 22, style: .continuous))
            .overlay(RoundedRectangle(cornerRadius: 22, style: .continuous).strokeBorder(aan ? Theme.accent : .clear, lineWidth: 3)).contentShape(Rectangle())
        }.buttonStyle(.plain).accessibilityElement(children: .combine).accessibilityAddTraits(aan ? [.isButton, .isSelected] : .isButton).sensoryFeedback(.selection, trigger: aan)
    }
    private func stops(_ w: Weg, _ p: Reisplan) -> some View {
        VStack(alignment: .leading, spacing: 0) {
            punt("circle.inset.filled", reis.van?.naam ?? String(localized: "Mijn locatie"), "\(Int(reis.start))%", eerste: true) { EmptyView() }
            ForEach(p.stops) { s in
                let v = reis.vrij(s.lader)
                punt("bolt.fill", s.lader.naam, "\(Int(s.van))% → \(Int(s.tot.rounded(.up)))%") {
                    VStack(alignment: .leading, spacing: 7) {
                        Text("Na \(Int(s.km)) km, \(s.lader.aanbieder), \(s.lader.kW(staat.auto?.stekker ?? "ccs")) kW").font(.subheadline).foregroundStyle(Theme.grijs)
                        Accubalk(van: s.van, tot: s.tot)
                        HStack {
                            Text("\(reistijd(max(1, s.minuten))) laden").fontWeight(.semibold); Spacer()
                            Text("\(v.vrij) van \(v.totaal) nu vrij").foregroundStyle(v.vrij > 0 ? Theme.accent : Theme.bezetTekst).fontWeight(.semibold)
                        }.font(.subheadline)
                        Button("Bekijk deze laadplek", systemImage: "arrow.up.right") { staat.open(Plek(id: s.id, naam: s.lader.naam, lat: s.lader.lat, lon: s.lader.lon)) }.font(.subheadline.weight(.semibold)).foregroundStyle(Theme.accent).frame(minHeight: 44)
                    }
                }
            }
            punt("mappin", reis.naar?.naam ?? "", "\(Int(p.over.rounded()))%", laatste: true) {
                Text("Vertrek je nu, dan ben je er rond \(Date.now.addingTimeInterval(p.totaal * 60).formatted(.dateTime.hour().minute().locale(nederlands))).").font(.subheadline).foregroundStyle(Theme.grijs)
            }
            if !p.langs.isEmpty {
                Divider().padding(.top, 12)
                Button { langs = true } label: { HStack { Text("Alle \(p.langs.count) snelladers langs deze route").font(.headline).foregroundStyle(Theme.accent); Spacer(); Image(systemName: "chevron.right").foregroundStyle(Theme.grijs) }.frame(minHeight: 50).contentShape(Rectangle()) }.buttonStyle(.plain)
            }
        }.vak()
    }
    private func punt(_ icoon: String, _ naam: String, _ rechts: String, eerste: Bool = false, laatste: Bool = false, @ViewBuilder _ meer: () -> some View) -> some View {
        HStack(alignment: .top, spacing: 12) {
            VStack(spacing: 4) {
                Image(systemName: icoon).font(.system(size: 15, weight: .bold)).foregroundStyle(icoon == "bolt.fill" ? Theme.inkt : Theme.opKnop).frame(width: 32, height: 32).background(icoon == "bolt.fill" ? Theme.limoen : Theme.knop, in: Circle())
                if !laatste { RoundedRectangle(cornerRadius: 2).fill(Theme.lijn).frame(width: 4).frame(minHeight: 18, maxHeight: .infinity) }
            }.accessibilityHidden(true)
            VStack(alignment: .leading, spacing: 4) {
                HStack(alignment: .firstTextBaseline) { Text(naam).font(.headline).lineLimit(2); Spacer(minLength: 8); Text(rechts).font(.headline).monospacedDigit().foregroundStyle(Theme.accent) }.frame(minHeight: 32)
                meer()
            }.padding(.bottom, laatste ? 0 : 14)
        }.fixedSize(horizontal: false, vertical: true)
    }
    private var appleTekst: String {
        if #available(iOS 18.4, *) { return "Apple Kaarten" }
        return reis.weg?.plan?.stops.isEmpty == false ? String(localized: "Naar de eerste stop") : "Apple Kaarten"
    }
    private var nietHaalbaar: some View {
        VStack(alignment: .leading, spacing: 6) {
            Text("Deze route haal je niet met deze keuzes").font(.headline)
            Text("Langs een deel van de weg staan te weinig passende snelladers. Laadvrij kent alleen laders in Nederland, dus een route over de grens valt al snel af. Begin met een vollere accu, kies laders vanaf 50 kW of laat de keuze voor een aanbieder los.").font(.subheadline)
        }.foregroundStyle(Theme.bezetTekst).padding(16).frame(maxWidth: .infinity, alignment: .leading).background(Theme.bezetVlak, in: RoundedRectangle(cornerRadius: 22, style: .continuous))
    }
}

/// Een liggende accu: het lichte deel had je al, het limoen deel laad je bij.
struct Accubalk: View {
    let van: Double; let tot: Double
    var body: some View {
        GeometryReader { g in
            ZStack(alignment: .leading) {
                Capsule().fill(Theme.lijn)
                Capsule().fill(van > 0 ? Theme.limoen : tot > 20 ? Theme.accent : Theme.oranje).frame(width: max(12, g.size.width * tot / 100))
                if van > 0 { Capsule().fill(Theme.accent).frame(width: max(12, g.size.width * van / 100)) }
            }
        }.frame(height: 12).animation(.snappy, value: tot).accessibilityHidden(true)
    }
}

struct ReisKaart: View {
    let wegen: [Weg]
    @Binding var gekozen: Int
    @State private var positie: MapCameraPosition = .automatic
    var body: some View {
        Map(position: $positie, interactionModes: [.pan, .zoom]) {
            ForEach(Array(wegen.enumerated()), id: \.element.id) { i, w in
                if i != gekozen { MapPolyline(w.lijn).stroke(Color(vast: 0x9B8BC4), style: StrokeStyle(lineWidth: 5, lineCap: .round, lineJoin: .round)) }
            }
            if wegen.indices.contains(gekozen) {
                let w = wegen[gekozen], p = punten(w.lijn)
                MapPolyline(w.lijn).stroke(Theme.paars, style: StrokeStyle(lineWidth: 7, lineCap: .round, lineJoin: .round))
                if let a = p.first, let z = p.last {
                    Annotation(coordinate: .init(latitude: a.lat, longitude: a.lon)) { Circle().fill(.white).frame(width: 18, height: 18).overlay(Circle().strokeBorder(Theme.paars, lineWidth: 5)) } label: { EmptyView() }
                    Marker(coordinate: .init(latitude: z.lat, longitude: z.lon)) { Text("Bestemming") }.tint(Theme.paars)
                }
                ForEach(w.plan?.stops ?? []) { s in
                    Annotation(coordinate: .init(latitude: s.lader.lat, longitude: s.lader.lon)) {
                        Image(systemName: "bolt.fill").font(.headline).foregroundStyle(Theme.inkt).frame(width: 36, height: 36).background(Theme.limoen, in: Circle()).overlay(Circle().strokeBorder(Theme.inkt, lineWidth: 2.5)).shadow(radius: 3)
                    } label: { Text(s.lader.naam) }
                }
            }
        }
        .mapStyle(.standard(elevation: .flat, pointsOfInterest: .excludingAll, showsTraffic: false))
        .onAppear(perform: past).onChange(of: gekozen) { withAnimation { past() } }
        .accessibilityLabel("Kaart met de routes en laadstops")
    }
    private func past() {
        guard wegen.indices.contains(gekozen) else { return }
        let r = wegen[gekozen].lijn.boundingMapRect
        positie = .rect(r.insetBy(dx: -r.width * 0.18 - 2000, dy: -r.height * 0.18 - 2000))
    }
}

struct LangsRoute: View {
    @Environment(Staat.self) private var staat
    let weg: Weg?
    var body: some View {
        List(weg?.plan?.langs ?? [], id: \.lader.id) { x in
            Button { staat.open(Plek(id: x.lader.id, naam: x.lader.naam, lat: x.lader.lat, lon: x.lader.lon)) } label: {
                HStack(spacing: 14) {
                    Bol(vrij: x.lader.vrij)
                    VStack(alignment: .leading, spacing: 2) { Text(x.lader.naam).font(.headline).foregroundStyle(Theme.tekst); Text("Na \(Int(x.km)) km, \(x.lader.aanbieder)").font(.subheadline).foregroundStyle(Theme.grijs) }
                    Spacer(); Text(verbatim: "\(x.lader.kW(staat.auto?.stekker ?? "ccs")) kW").font(.headline).foregroundStyle(Theme.tekst)
                }.contentShape(Rectangle()).accessibilityElement(children: .combine)
            }.buttonStyle(.plain).listRowBackground(Theme.vlak)
        }.scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Langs de route").navigationBarTitleDisplayMode(.inline)
    }
}

struct PlekZoeken: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    let titel: LocalizedStringKey
    let hier: Bool
    let kies: (Doel?) -> Void
    @State private var zoek = ""
    @State private var lijst: [MKMapItem]?
    @FocusState private var typt: Bool
    var body: some View {
        NavigationStack {
            List {
                Section { TextField("Adres, plaats of bedrijf", text: $zoek).focused($typt).submitLabel(.search).autocorrectionDisabled().textContentType(.fullStreetAddress).frame(minHeight: 34) }
                if let lijst {
                    if lijst.isEmpty { Text("Niets gevonden in Nederland. Probeer straat en plaats.").foregroundStyle(Theme.grijs) }
                    ForEach(Array(lijst.prefix(8).enumerated()), id: \.offset) { _, m in
                        Button { klaar(.init(naam: m.name ?? "", lat: m.placemark.coordinate.latitude, lon: m.placemark.coordinate.longitude)) } label: {
                            VStack(alignment: .leading) { Text(m.name ?? "").font(.headline).foregroundStyle(Theme.tekst); if let t = m.placemark.title { Text(t).font(.subheadline).foregroundStyle(Theme.grijs).lineLimit(1) } }
                        }
                    }
                } else {
                    if hier { Button { staat.locatie.vraag {}; klaar(nil) } label: { Label("Mijn locatie", systemImage: "location.fill") } }
                    if !staat.favorieten.isEmpty { Section("Vaste palen") { ForEach(staat.favorieten) { f in Button { klaar(.init(naam: f.naam, lat: f.lat, lon: f.lon)) } label: { Label(f.naam, systemImage: "ev.charger").foregroundStyle(Theme.tekst) } } } }
                }
            }
            .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle(titel).navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Annuleer") { weg() } } }
            .onAppear { typt = true }
            .task(id: zoek) {
                guard zoek.count >= 3 else { lijst = nil; return }
                try? await Task.sleep(for: .milliseconds(350)); guard !Task.isCancelled else { return }
                let r = MKLocalSearch.Request(); r.naturalLanguageQuery = zoek; r.resultTypes = [.address, .pointOfInterest]
                r.region = .init(center: .init(latitude: 52.2, longitude: 5.4), span: .init(latitudeDelta: 3.6, longitudeDelta: 4.4))
                let l = try? await MKLocalSearch(request: r).start().mapItems.filter { $0.placemark.isoCountryCode == "NL" }
                if !Task.isCancelled { lijst = l ?? [] }
            }
        }
    }
    private func klaar(_ d: Doel?) { weg(); kies(d) }
}
