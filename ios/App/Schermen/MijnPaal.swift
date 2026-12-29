import SwiftUI

struct MijnPaal: View {
    @Environment(Staat.self) private var staat
    @State private var id: String?
    private var plek: Plek? { staat.favorieten.first { $0.id == id } ?? staat.favorieten.first }

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 16) {
                if let f = plek { inhoud(f) } else { leeg }
                let r = staat.recent.filter { $0.id != plek?.id }.prefix(4)
                if !r.isEmpty { recent(Array(r)) }
            }
            .frame(maxWidth: 640).padding(20).frame(maxWidth: .infinity)
        }
        #if DEBUG
        .defaultScrollAnchor(["drukte", "passen"].contains(Demo.scherm ?? "") ? .bottom : .top)
        #endif
        .background(Theme.grond.ignoresSafeArea())
        .refreshable { await staat.ververs() }
    }

    @ViewBuilder private func inhoud(_ f: Plek) -> some View {
        let p = staat.status[f.id], wacht = staat.wacht?.plek.id == f.id
        if staat.favorieten.count > 1 {
            ScrollView(.horizontal, showsIndicators: false) {
                HStack(spacing: 8) { ForEach(staat.favorieten) { x in Pil(tekst: x.naam, aan: x.id == f.id) { withAnimation { id = x.id } } } }
            }
        }
        HStack(alignment: .top) {
            VStack(alignment: .leading, spacing: 3) {
                Text(f.naam).font(.groot(31, .largeTitle)).accessibilityAddTraits(.isHeader)
                Text(onder(f, p)).foregroundStyle(Theme.grijs)
            }
            Spacer()
            Button { staat.open(f) } label: { Image(systemName: "map").font(.title3).frame(width: 44, height: 44) }.accessibilityLabel("Toon op de kaart")
        }
        StandKaart(paal: p, fout: staat.fout)
        if wacht {
            Button { Task { await staat.stopWacht() } } label: { Label("Stop met wachten", systemImage: "bell.slash") }.buttonStyle(Knop(stil: true))
            Text("We kijken elke minuut, tot er een plek vrij is of 8 uur voorbij zijn.").font(.subheadline).foregroundStyle(Theme.grijs)
        } else if let p, p.isVrij {
            Button { Staat.navigeer(f) } label: { Label("Navigeren", systemImage: "location.north.fill") }.buttonStyle(Knop())
        } else {
            Button { if let p { Task { await staat.wachtOp(p) } } } label: { Label("Waarschuw mij als hij vrijkomt", systemImage: "bell") }.buttonStyle(Knop()).disabled(p == nil)
        }
        if let p {
            if !p.isVrij, f.id == staat.favorieten.first?.id, let t = staat.nabij.first(where: { $0.isVrij && $0.id != f.id }) {
                Button { staat.open(t.plek) } label: { PaalRij(paal: t, onder: String(localized: "Wel vrij, \(afstand(meters(f.lat, f.lon, t.lat, t.lon))) verderop")).vak() }.buttonStyle(.plain)
            }
            Cijfers(paal: p, prijs: staat.effectief(p))
            DrukteKaart(paal: p)
            Kosten(paal: p)
        }
    }
    private func onder(_ f: Plek, _ p: Paal?) -> String {
        let d = staat.locatie.meters(f.lat, f.lon).map { String(localized: "\(afstand($0)) hiervandaan") }
        let u = [d, p?.aanbieder].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: ", ")
        return u.isEmpty ? String(localized: "Je vaste laadpaal") : u
    }
    private var leeg: some View {
        VStack(alignment: .leading, spacing: 16) {
            Text("Kies je laadpaal").font(.groot(36, .largeTitle)).padding(.top, 12)
            Text("Zoek je straat op de kaart, tik op de paal waar je meestal laadt en kies het hartje.").font(.title3).foregroundStyle(Theme.grijs)
            Toneel(vrij: 2, totaal: 2).frame(height: 300)
            Button { staat.tab = .kaart; staat.locatie.vraag() } label: { Label("Open de kaart", systemImage: "map") }.buttonStyle(Knop())
        }
    }
    private func recent(_ l: [Plek]) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            Text("Recent bekeken").font(.groot(22, .title2)).padding(.top, 8)
            VStack(spacing: 0) {
                ForEach(l) { x in
                    Button { staat.open(x) } label: {
                        HStack { Label(x.naam, systemImage: "ev.charger").foregroundStyle(Theme.tekst); Spacer(); Image(systemName: "chevron.right").foregroundStyle(Theme.grijs) }.frame(minHeight: 48).contentShape(Rectangle())
                    }.buttonStyle(.plain)
                }
            }.vak(12)
        }
    }
}

struct Pil: View {
    let tekst: String; let aan: Bool; let klik: () -> Void
    var body: some View {
        Button(action: klik) {
            Text(tekst).font(.subheadline.weight(.semibold)).padding(.horizontal, 15).frame(minHeight: 44).foregroundStyle(aan ? Theme.opKnop : Theme.tekst)
                .background(aan ? Theme.knop : Theme.vlak, in: RoundedRectangle(cornerRadius: 14, style: .continuous))
        }.buttonStyle(.plain).accessibilityAddTraits(aan ? .isSelected : []).sensoryFeedback(.selection, trigger: aan)
    }
}

/// De paal op zijn plein, zonder tekst.
struct Toneel: View {
    let vrij: Int; let totaal: Int
    var body: some View {
        ZStack(alignment: .bottom) {
            (vrij > 0 ? Theme.vrijVlak : Theme.bezetVlak)
            (vrij > 0 ? Theme.vrijGrond : Theme.bezetGrond).frame(height: 36)
            PaalBeeld(vrij: vrij, totaal: totaal).aspectRatio(220 / 392, contentMode: .fit)
        }.clipShape(RoundedRectangle(cornerRadius: 30, style: .continuous))
    }
}

struct StandKaart: View {
    let paal: Paal?; let fout: String?
    private var vrij: Bool { paal?.isVrij ?? true }
    var body: some View {
        ZStack(alignment: .topLeading) {
            vrij ? Theme.vrijVlak : Theme.bezetVlak
            VStack { Spacer(); (vrij ? Theme.vrijGrond : Theme.bezetGrond).frame(height: 40) }
            if let p = paal { PaalBeeld(vrij: p.vrij, totaal: p.totaal).frame(width: 212).frame(maxWidth: .infinity, alignment: .trailing) }
            VStack(alignment: .leading, spacing: 10) {
                Text(woord).font(.groot(paal == nil || paal?.totaal == 0 ? 34 : 56, .largeTitle)).foregroundStyle(vrij ? Theme.vrijTekst : Theme.bezetTekst).minimumScaleFactor(0.6).lineLimit(1).contentTransition(.opacity)
                Text(uitleg).foregroundStyle(vrij ? Theme.vrijKlein : Theme.bezetKlein)
                Spacer()
                if let p = paal { Text(geleden(p.gewijzigd)).font(.subheadline).foregroundStyle(vrij ? Theme.vrijKlein : Theme.bezetKlein).padding(.bottom, 34) }
            }
            .frame(maxWidth: paal == nil ? .infinity : 164, alignment: .leading).padding(22)
        }
        .frame(height: 372).clipShape(RoundedRectangle(cornerRadius: 28, style: .continuous))
        .animation(.easeInOut(duration: 0.5), value: vrij).sensoryFeedback(.success, trigger: vrij) { oud, nieuw in !oud && nieuw }
        .accessibilityElement(children: .combine)
    }
    private var woord: LocalizedStringKey {
        guard let p = paal else { return fout == nil ? "Even kijken" : "Geen stand" }
        return p.totaal == 0 ? "Onbekend" : p.isVrij ? "Vrij" : "Bezet"
    }
    private var uitleg: String { paal.map { standTekst($0.vrij, $0.totaal) + "." } ?? fout ?? String(localized: "We halen de stand op.") }
}
