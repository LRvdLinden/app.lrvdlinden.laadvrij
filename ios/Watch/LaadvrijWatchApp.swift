import MapKit
import SwiftUI

@main
struct LaadvrijWatchApp: App {
    @State private var staat = WatchStaat.shared
    var body: some Scene {
        WindowGroup { Begin().environment(staat).tint(Theme.limoen) }
    }
}

struct Begin: View {
    @Environment(WatchStaat.self) private var staat
    @Environment(\.scenePhase) private var fase
    @State private var rit = WatchRit.shared

    var body: some View {
        Group {
            if let b = rit.bericht, !rit.verborgen { RitWatch(bericht: b) } else { palen }
        }
        .alert(rit.fout ?? "", isPresented: Binding(get: { rit.fout != nil }, set: { if !$0 { rit.fout = nil } })) { Button("Oké") {} }
        .task(id: fase) {
            guard fase == .active else { return }
            #if DEBUG
            if UserDefaults.standard.string(forKey: "scherm") != nil { return }
            #endif
            rit.volg(); await rit.vraagStand()
        }
        .task(id: fase) {
            guard fase == .active else { return }
            while !Task.isCancelled {
                await staat.verversAlles()
                try? await Task.sleep(for: .seconds(60))
            }
        }
    }

    private var palen: some View {
        NavigationStack {
            Group {
                #if DEBUG
                if UserDefaults.standard.string(forKey: "scherm") == "ritstart" { NaarScherm() } else { lijst }
                #else
                lijst
                #endif
            }
            .navigationDestination(for: Naar.self) { _ in NaarScherm() }
        }
        .safeAreaInset(edge: .bottom) {
            if rit.bericht != nil { Button { rit.verborgen = false } label: { Label("Terug naar je rit", systemImage: "location.north.fill").frame(maxWidth: .infinity) }.buttonStyle(.borderedProminent).foregroundStyle(Theme.inkt) }
        }
    }
    @ViewBuilder private var lijst: some View {
        if staat.favorieten.isEmpty && staat.groepen.isEmpty {
            ScrollView {
                VStack(alignment: .leading, spacing: 8) {
                    Image(systemName: "ev.charger").font(.title2).foregroundStyle(Theme.limoen).accessibilityHidden(true)
                    Text("Kies je laadpaal").font(.groot(24, .title2))
                    Text("Open Laadvrij op je iPhone, tik op de kaart op je paal en kies het hartje.").foregroundStyle(.secondary)
                    NaarKnop().padding(.top, 6)
                }
                .frame(maxWidth: .infinity, alignment: .leading).padding(.horizontal, 4)
            }
        } else if staat.favorieten.count == 1, staat.groepen.isEmpty, let f = staat.favorieten.first {
            PaalScherm(plek: f, enige: true)
        } else {
            List {
                NavigationLink(value: Naar()) { Label("Navigeren", systemImage: "location.north.fill") }
                ForEach(staat.groepen) { g in NavigationLink(value: g) { Rij(plek: g.plek, paal: g.samen(staat.status)) } }
                ForEach(staat.favorieten) { f in NavigationLink(value: f) { Rij(plek: f, paal: staat.status[f.id]) } }
            }
            .navigationDestination(for: PaalGroep.self) { GroepScherm(groep: $0) }
            .navigationTitle("Mijn palen")
            .navigationDestination(for: Plek.self) { PaalScherm(plek: $0) }
        }
    }
}

/// De palen van een groep, vrije palen bovenaan. Tikken opent de paal.
private struct GroepScherm: View {
    let groep: PaalGroep
    @Environment(WatchStaat.self) private var staat
    var body: some View {
        List(groep.opVrij(staat.status)) { p in
            NavigationLink(value: p) { Rij(plek: p, paal: staat.status[p.id]) }
        }
        .navigationTitle(groep.naam)
        .toolbar { ToolbarItem(placement: .topBarTrailing) {
            Button { Task { await staat.ververs(groep) } } label: { Image(systemName: "arrow.clockwise").foregroundStyle(Theme.inkt) }.disabled(staat.laden).accessibilityLabel("Vernieuwen")
        } }
    }
}

private struct Rij: View {
    let plek: Plek
    let paal: Paal?
    var body: some View {
        HStack(spacing: 10) {
            Bol(vrij: paal?.vrij)
            VStack(alignment: .leading) {
                Text(plek.naam).font(.headline).lineLimit(2)
                Text(paal.map { standTekst($0.vrij, $0.totaal) } ?? String(localized: "Even kijken")).font(.footnote).foregroundStyle(.secondary)
            }
        }
    }
}

private struct Bol: View {
    let vrij: Int?
    var body: some View {
        Text(verbatim: vrij.map(String.init) ?? "?").font(.headline)
            .foregroundStyle((vrij ?? 0) > 0 ? Theme.inkt : Theme.bezetTekst)
            .frame(width: 32, height: 32)
            .background((vrij ?? 0) > 0 ? Theme.limoen : Theme.bezetVlak, in: Circle())
            .accessibilityHidden(true)
    }
}

struct PaalScherm: View {
    let plek: Plek
    /// Staat dit scherm vooraan, dan ga je vanaf hier ook naar huis of werk.
    var enige = false
    @Environment(WatchStaat.self) private var staat
    private var paal: Paal? { staat.status[plek.id] }
    private var vrij: Bool { paal?.isVrij ?? true }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 10) {
                VStack(alignment: .leading, spacing: 4) {
                    Text(kop).font(.groot(38, .largeTitle)).foregroundStyle(vrij ? Theme.limoen : Theme.bezetTekst).lineLimit(1).minimumScaleFactor(0.5)
                    if let p = paal {
                        Text(standTekst(p.vrij, p.totaal)).font(.body)
                        Text(geleden(p.gewijzigd)).font(.footnote).foregroundStyle(.secondary)
                    } else {
                        Text(staat.fout ? String(localized: "Geen verbinding met de laadpaaldata.") : staat.laden ? String(localized: "We halen de stand op.") : String(localized: "Deze paal geeft nu geen status door.")).font(.footnote)
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading).padding(12)
                .background(vrij ? Theme.vrijVlak : Theme.bezetVlak, in: RoundedRectangle(cornerRadius: 20, style: .continuous))
                .accessibilityElement(children: .combine)

                Button { navigeer(plek) } label: { Label("Navigeren", systemImage: "location.north.fill").frame(maxWidth: .infinity) }
                    .buttonStyle(.borderedProminent).foregroundStyle(Theme.inkt)
                if enige { NaarKnop() }

                if let n = staat.nabij[plek.id], !n.isEmpty {
                    Text("Vrij in de buurt").font(.headline).padding(.top, 6)
                    ForEach(n) { p in
                        rij(p)
                    }
                }
            }
            .padding(.horizontal, 2)
        }
        .navigationTitle(plek.naam)
        .toolbar {
            ToolbarItem(placement: .topBarTrailing) { ververs }
        }
        .sensoryFeedback(.success, trigger: paal?.isVrij) { (oud: Bool?, nieuw: Bool?) -> Bool in oud == false && nieuw == true }
    }

    private func rij(_ p: Paal) -> some View {
        let ver: String = afstand(meters(plek.lat, plek.lon, p.lat, p.lon))
        return Button { navigeer(p.plek) } label: {
            HStack(spacing: 10) {
                Bol(vrij: p.vrij)
                VStack(alignment: .leading) {
                    Text(p.naam).font(.headline).lineLimit(1)
                    Text(ver).font(.footnote).foregroundStyle(.secondary)
                }
                Spacer(minLength: 0)
            }
        }
        .accessibilityHint("Begint met navigeren")
    }
    private var ververs: some View {
        Button { Task { await staat.ververs(plek) } } label: { Image(systemName: "arrow.clockwise").foregroundStyle(Theme.inkt) }
            .disabled(staat.laden).accessibilityLabel("Vernieuwen")
    }

    private var kop: String {
        guard let p = paal else { return staat.laden ? String(localized: "Even kijken") : String(localized: "Geen stand") }
        return p.totaal == 0 ? String(localized: "Onbekend") : p.isVrij ? String(localized: "Vrij") : String(localized: "Bezet")
    }
    private func navigeer(_ p: Plek) {
        let m = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: p.lat, longitude: p.lon)))
        m.name = String(localized: "Laadpaal \(p.naam)")
        m.openInMaps(launchOptions: [MKLaunchOptionsDirectionsModeKey: MKLaunchOptionsDirectionsModeDriving])
    }
}
