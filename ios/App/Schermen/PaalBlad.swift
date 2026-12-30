import MapKit
import SwiftUI

/// De kaart van een gekozen paal die je omhoog trekt.
struct PaalBlad: View {
    static let laag: CGFloat = 332
    @Environment(Staat.self) private var staat
    @Binding var detent: PresentationDetent
    var paneel = false      // iPad: vast paneel naast de kaart in plaats van een blad
    @State private var rond: MKLookAroundScene?
    @State private var dichtbij: [MKMapItem] = []
    @State private var meld = false
    @State private var autoKiezen = false

    var body: some View {
        ScrollView { if let p = staat.gekozen { inhoud(p) } }
            .scrollDisabled(!paneel && detent != .large).background(Theme.grond.ignoresSafeArea())
            .task(id: staat.gekozen?.id) { await haal() }
    }

    private func inhoud(_ p: Paal) -> some View {
        VStack(alignment: .leading, spacing: 13) {
            HStack(alignment: .top, spacing: 4) {
                VStack(alignment: .leading, spacing: 2) {
                    Text(p.naam).font(.groot(26, .title)).lineLimit(2).minimumScaleFactor(0.8).accessibilityAddTraits(.isHeader)
                    Text([p.aanbieder, staat.locatie.meters(p.lat, p.lon).map(afstand) ?? ""].filter { !$0.isEmpty }.joined(separator: ", ")).font(.subheadline).foregroundStyle(Theme.grijs)
                }
                Spacer()
                let vast = staat.isFavoriet(p.id)
                Button { staat.wissel(p.plek) } label: { Image(systemName: vast ? "heart.fill" : "heart").font(.title3).frame(width: 44, height: 44).symbolEffect(.bounce, value: vast).foregroundStyle(Theme.accent) }
                    .accessibilityLabel(vast ? "Geen vaste paal meer" : "Maak dit mijn vaste paal").sensoryFeedback(.success, trigger: vast) { _, n in n }
                Button { withAnimation { if paneel { staat.sluit() } else { staat.bladOpen = false } } } label: { Image(systemName: "xmark").font(.headline).foregroundStyle(Theme.grijs).frame(width: 44, height: 44) }.accessibilityLabel("Sluiten")
            }
            HStack {
                Text(p.totaal == 0 ? "Onbekend" : p.isVrij ? "Vrij" : "Bezet").font(.groot(23, .title2)).foregroundStyle(p.isVrij ? Theme.vrijTekst : Theme.bezetTekst)
                Spacer()
                if let s = staat.storingen[p.id] { Label(s.n > 0 ? "Storing gemeld" : "Deels defect", systemImage: "exclamationmark.triangle.fill").font(.subheadline.weight(.semibold)).foregroundStyle(Theme.bezetTekst) }
                else { Text(geleden(p.gewijzigd)).font(.subheadline).foregroundStyle(p.isVrij ? Theme.vrijKlein : Theme.bezetKlein) }
            }
            .padding(.horizontal, 15).padding(.vertical, 11).background(p.isVrij ? Theme.vrijVlak : Theme.bezetVlak, in: RoundedRectangle(cornerRadius: 16, style: .continuous)).accessibilityElement(children: .combine)
            Cijfers(paal: p, prijs: staat.effectief(p))
            knoppen(p)
            if let s = staat.storingen[p.id] { StoringRegel(storing: s).padding(.top, 14) }
            if let r = staat.reis, r.paal == p.id {
                Button { detent = .height(Self.laag); staat.toonReis() } label: { Label("Bekijk de route in 3D, \(afstand(r.meters))", systemImage: "point.topleft.down.to.point.bottomright.curvepath") }.font(.subheadline.weight(.semibold)).foregroundStyle(Theme.accent).frame(minHeight: 44)
            }
            PrijsKaart(tarief: staat.prijs(p))
            DrukteKaart(paal: p)
            Kosten(paal: p)
            Laadtijd(paal: p) { autoKiezen = true }
            aansluitingen(p)
            if let rond { LookAroundPreview(initialScene: rond).frame(height: 190).clipShape(RoundedRectangle(cornerRadius: 22, style: .continuous)).accessibilityLabel("Rondkijken bij de paal") }
            if !dichtbij.isEmpty { omgeving(p) }
            VStack(spacing: 10) {
                Button { Reisplanner.shared.naar = .init(naam: p.naam, lat: p.lat, lon: p.lon); staat.bladOpen = false; staat.tab = .reis } label: { Label("Plan een route hierheen", systemImage: "point.topleft.down.to.point.bottomright.curvepath") }.buttonStyle(Knop(stil: true))
                Button { meld = true } label: { Label("Meld een storing", systemImage: "exclamationmark.bubble") }.buttonStyle(Knop(stil: true))
            }
            .sheet(isPresented: $meld) { StoringMelden(paal: p) }
            .sheet(isPresented: $autoKiezen) { NavigationStack { AutoKeuze(sluitbaar: true) } }
        }
        .foregroundStyle(Theme.tekst).padding(20).padding(.top, 6).frame(maxWidth: 640).frame(maxWidth: .infinity)
    }

    private func knoppen(_ p: Paal) -> some View {
        HStack(spacing: 10) {
            Menu {
                Button("Laadvrij", systemImage: "location.north.fill") { staat.rijd(p.plek) }
                Button("Apple Kaarten", systemImage: "map") { Staat.navigeer(p.plek) }
                Button("Google Maps", systemImage: "globe") { Staat.navigeer(p.plek, google: true) }
            } label: {
                Label(staat.reis.map { $0.paal == p.id ? String(localized: "Ga, \($0.minuten) min") : String(localized: "Navigeren") } ?? String(localized: "Navigeren"), systemImage: "location.north.fill")
                    .font(.headline).frame(maxWidth: .infinity, minHeight: 54).foregroundStyle(p.isVrij ? Theme.opKnop : Theme.vrijKlein)
                    .background(p.isVrij ? Theme.knop : Theme.vrijVlak, in: RoundedRectangle(cornerRadius: 18, style: .continuous))
            } primaryAction: { staat.rijd(p.plek) }
            if staat.wacht?.plek.id == p.id { Button { Task { await staat.stopWacht() } } label: { Label("Stop", systemImage: "bell.slash") }.buttonStyle(Knop(stil: true)) }
            else if !p.isVrij { Button { Task { await staat.wachtOp(p) } } label: { Label("Waarschuw mij", systemImage: "bell") }.buttonStyle(Knop()) }
        }
    }
    private func aansluitingen(_ p: Paal) -> some View {
        VStack(alignment: .leading, spacing: 12) {
            ForEach(Array(p.aansluitingen.enumerated()), id: \.offset) { _, a in
                HStack {
                    VStack(alignment: .leading) { Text("\(a.stekker.naam), \(a.kw) kW").font(.headline); Text(a.kabel ? "Kabel zit aan de paal" : "Eigen kabel nodig").font(.subheadline).foregroundStyle(Theme.grijs) }
                    Spacer(); Text("\(a.vrij) van \(a.totaal) vrij").fontWeight(.semibold)
                }.accessibilityElement(children: .combine)
            }
        }.vak()
    }
    private func omgeving(_ p: Paal) -> some View {
        VStack(alignment: .leading, spacing: 4) {
            Text("Op loopafstand").font(.groot(21, .title3)).padding(.bottom, 4)
            ForEach(dichtbij, id: \.self) { m in
                Button { m.openInMaps() } label: {
                    HStack(spacing: 12) {
                        Image(systemName: icoon(m.pointOfInterestCategory)).foregroundStyle(Theme.accent).frame(width: 26)
                        Text(m.name ?? "").foregroundStyle(Theme.tekst); Spacer()
                        Text(afstand(meters(p.lat, p.lon, m.placemark.coordinate.latitude, m.placemark.coordinate.longitude))).font(.subheadline).foregroundStyle(Theme.grijs)
                    }.frame(minHeight: 44).contentShape(Rectangle())
                }.buttonStyle(.plain)
            }
        }.vak()
    }
    private func icoon(_ c: MKPointOfInterestCategory?) -> String {
        switch c { case .some(.cafe), .some(.bakery): "cup.and.saucer"; case .some(.foodMarket), .some(.store): "cart"; case .some(.restroom): "toilet"; default: "fork.knife" }
    }
    private func haal() async {
        rond = nil; dichtbij = []
        guard let p = staat.gekozen else { return }
        let c = CLLocationCoordinate2D(latitude: p.lat, longitude: p.lon)
        let r = MKLocalPointsOfInterestRequest(center: c, radius: 400); r.pointOfInterestFilter = .init(including: [.cafe, .bakery, .restaurant, .foodMarket, .store, .restroom])
        async let s = try? MKLookAroundSceneRequest(coordinate: c).scene
        async let o = try? MKLocalSearch(request: r).start().mapItems
        let (scene, items) = await (s, o)
        guard !Task.isCancelled else { return }
        rond = scene
        dichtbij = Array((items ?? []).sorted { meters(p.lat, p.lon, $0.placemark.coordinate.latitude, $0.placemark.coordinate.longitude) < meters(p.lat, p.lon, $1.placemark.coordinate.latitude, $1.placemark.coordinate.longitude) }.prefix(6))
    }
}
