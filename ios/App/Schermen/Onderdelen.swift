import SwiftUI

struct Knop: ButtonStyle {
    var stil = false
    @Environment(\.isEnabled) private var aan
    func makeBody(configuration c: Configuration) -> some View {
        c.label.font(.headline).lineLimit(1).minimumScaleFactor(0.75)
            .frame(maxWidth: .infinity, minHeight: 54).padding(.horizontal, 10)
            .foregroundStyle(!aan ? Theme.grijs : stil ? Theme.vrijKlein : Theme.opKnop)
            .background(!aan ? Theme.lijn : stil ? Theme.vrijVlak : Theme.knop, in: RoundedRectangle(cornerRadius: 18, style: .continuous))
            .scaleEffect(c.isPressed ? 0.97 : 1).animation(.spring(duration: 0.25), value: c.isPressed)
    }
}

extension View {
    /// Echt glas op iOS 26, anders doorschijnend materiaal.
    @ViewBuilder func glas<S: Shape>(_ vorm: S) -> some View {
        #if compiler(>=6.2)
        if #available(iOS 26.0, *) { glassEffect(.regular.interactive(), in: vorm) }
        else { background(.regularMaterial, in: vorm).shadow(color: .black.opacity(0.14), radius: 12, y: 4) }
        #else
        background(.regularMaterial, in: vorm).shadow(color: .black.opacity(0.14), radius: 12, y: 4)
        #endif
    }
    func vak(_ ruimte: CGFloat = 16) -> some View { padding(ruimte).frame(maxWidth: .infinity, alignment: .leading).background(Theme.vlak, in: RoundedRectangle(cornerRadius: 22, style: .continuous)) }
}

struct RondeKnop: View {
    let icoon: String; let uitleg: LocalizedStringKey; var actief = false; let klik: () -> Void
    var body: some View {
        Button(action: klik) {
            Image(systemName: icoon).font(.system(size: 18, weight: .semibold)).frame(width: 48, height: 48)
                .foregroundStyle(actief ? Theme.opKnop : Theme.tekst)
                .background { if actief { Circle().fill(Theme.knop) } }
        }
        .buttonStyle(.plain).glas(Circle()).accessibilityLabel(uitleg).accessibilityAddTraits(actief ? .isSelected : [])
    }
}

struct Bol: View {
    let vrij: Int
    var body: some View {
        Text(vrij, format: .number).font(.headline).foregroundStyle(vrij > 0 ? .white : Theme.bezetTekst).frame(width: 40, height: 40)
            .background(vrij > 0 ? Theme.paars : Theme.bezetVlak, in: Circle())
            .overlay(Circle().strokeBorder(vrij > 0 ? Theme.paars : Theme.bezetTekst, lineWidth: 3))
    }
}

struct PaalRij: View {
    let paal: Paal; let onder: String; var rechts: String?
    var body: some View {
        HStack(spacing: 14) {
            Bol(vrij: paal.vrij)
            VStack(alignment: .leading, spacing: 2) { Text(paal.naam).font(.headline).foregroundStyle(Theme.tekst); Text(onder).font(.subheadline).foregroundStyle(Theme.grijs) }
            Spacer(minLength: 6)
            if let rechts { Text(rechts).font(.headline).foregroundStyle(Theme.tekst) } else { Image(systemName: "chevron.right").foregroundStyle(Theme.grijs) }
        }
        .contentShape(Rectangle()).accessibilityElement(children: .combine)
    }
}

/// Vermogen, vrije plekken en prijs naast elkaar.
struct Cijfers: View {
    let paal: Paal; let prijs: Double?
    var body: some View {
        Grid(horizontalSpacing: 10) {
            GridRow {
                vakje(paal.maxKw > 0 ? "\(paal.maxKw) kW" : String(localized: "Onbekend"), "vermogen")
                vakje(String(localized: "\(paal.vrij) van \(paal.totaal)"), "vrij")
                vakje(prijs.map(euro) ?? String(localized: "Onbekend"), prijs == nil ? "prijs" : "per kWh")
            }
        }
    }
    private func vakje(_ groot: String, _ klein: LocalizedStringKey) -> some View {
        VStack(alignment: .leading, spacing: 2) {
            Text(groot).font(.groot(21, .title3)).foregroundStyle(Theme.tekst).lineLimit(1).minimumScaleFactor(0.65)
            Text(klein).font(.subheadline).foregroundStyle(Theme.grijs).lineLimit(1).minimumScaleFactor(0.8)
        }
        .padding(12).frame(maxWidth: .infinity, alignment: .leading).background(Theme.vlak, in: RoundedRectangle(cornerRadius: 18, style: .continuous))
        .accessibilityElement(children: .combine)
    }
}

/// Wat een laadbeurt kost, met de voordeligste laadpas bovenaan.
struct Kosten: View {
    @Environment(Staat.self) private var staat
    let paal: Paal
    @AppStorage("ui.kwh") private var kwh = 30.0
    @State private var passen = false

    var body: some View {
        let t = staat.prijs(paal), l = opties(paal, tarief: t, passen: staat.passen, kWh: kwh)
        VStack(alignment: .leading, spacing: 10) {
            HStack {
                VStack(alignment: .leading, spacing: 2) {
                    Text("Laadbeurt van \(Int(kwh)) kWh").font(.headline)
                    if paal.maxKw > 0 { Text("Minstens \(duur(kwh / Double(paal.maxKw)))").font(.subheadline).foregroundStyle(Theme.grijs) }
                }
                Spacer()
                if let b = l.first { Text(euro(b.bedrag)).font(.groot(27, .title2)).contentTransition(.numericText()) }
            }
            Slider(value: $kwh, in: 5...80, step: 5) { Text("Hoeveelheid stroom") }.tint(Theme.accent)
            if l.count > 1 || !staat.passen.isEmpty {
                ForEach(l) { o in
                    HStack {
                        Text(o.naam)
                        if o.id == l.first?.id, l.count > 1 { Text("Goedkoopst").font(.caption.bold()).padding(.horizontal, 8).padding(.vertical, 3).foregroundStyle(Theme.inkt).background(Theme.limoen, in: Capsule()) }
                        Spacer(); Text(euro(o.bedrag)).monospacedDigit()
                    }.font(.subheadline.weight(o.id == l.first?.id ? .bold : .regular))
                }
            }
            if l.isEmpty { Text("De aanbieder geeft geen tarief door.").font(.subheadline).foregroundStyle(Theme.grijs) }
            Text(uitleg(t)).font(.footnote).foregroundStyle(Theme.grijs)
            Button(staat.passen.isEmpty ? "Voeg je laadpas toe" : "Laadpassen wijzigen", systemImage: "creditcard") { passen = true }.font(.subheadline.weight(.semibold)).foregroundStyle(Theme.accent).frame(minHeight: 44)
        }
        .foregroundStyle(Theme.tekst).vak()
        .sensoryFeedback(.selection, trigger: kwh)
        .sheet(isPresented: $passen) { NavigationStack { PassenScherm(sluitbaar: true) } }
    }
    private func uitleg(_ t: Tarief?) -> String {
        var u: [String] = []
        if let t {
            if t.start > 0 { u.append(String(localized: "Het paaltarief is inclusief \(euro(t.start)) starttarief.")) }
            if let m = t.minuut, m > 0 { u.append(String(localized: "Daar komt \(euroMinuut(m)) per minuut bij. Dat telt niet mee in het bedrag hierboven.")) }
            else if t.tijdkosten { u.append(String(localized: "Er kunnen kosten per minuut bij komen.")) }
            if !t.btwBekend { u.append(String(localized: "De aanbieder geeft niet aan of btw is inbegrepen.")) }
        }
        if staat.passen.isEmpty { u.append(String(localized: "Je laadpas kan een andere prijs rekenen.")) }
        return u.joined(separator: " ")
    }
}

struct AppInfoFooter: View {
    @ScaledMetric(relativeTo: .body) private var maat: CGFloat = 64
    private let info = Bundle.main.infoDictionary ?? [:]
    var body: some View {
        VStack(spacing: 6) {
            Image("AppIconDisplay").resizable().scaledToFit().frame(width: maat, height: maat)
                .clipShape(RoundedRectangle(cornerRadius: maat * 0.2237, style: .continuous)).padding(.bottom, 8).accessibilityHidden(true)
            Text(verbatim: "Versie: \(info["CFBundleShortVersionString"] as? String ?? "–") (\(info["CFBundleVersion"] as? String ?? "–"))")
            Text(verbatim: "© \(String(Calendar.current.component(.year, from: .now))) \(info["CFBundleDisplayName"] as? String ?? "Laadvrij")")
        }
        .font(.subheadline).foregroundStyle(.secondary).frame(maxWidth: .infinity).padding(.vertical, 24).accessibilityElement(children: .combine)
    }
}
