import MapKit
import SwiftUI

/// Alles wat van buiten de app komt: Bedieningspaneel, knoppen in de Live Activity en links als laadvrij://naar/huis.
@MainActor @Observable
final class SnelStart {
    static let shared = SnelStart()
    var melden = false
    var bericht: String?

    static func start() {
        Bediening.rit = { await doe($0) }
        Bediening.open = { await shared.open($0) }
        RitActiviteit.shared.start()
        LaadvrijShortcuts.updateAppShortcutParameters()
    }
    static func doe(_ a: RitActie) async {
        switch a { case .stop: Rit.shared.stop(); case .pauzeer: Rit.shared.pauzeer() }
        await RitActiviteit.shared.klaar()
    }

    func open(_ s: Snel) async {
        let staat = Staat.shared, rit = Rit.shared
        switch s {
        case .huis: naar(Plaatsen.shared.thuis, .geenThuis)
        case .laden:
            guard !rit.bezig else { return }      // onderweg staan de laadpalen bij het zoeken langs de route
            staat.sluit(); staat.tab = .kaart
            if let p = await SiriRit.plek() { staat.doel = .region(.init(center: p.coordinate, span: .init(latitudeDelta: 0.012, longitudeDelta: 0.012))) }
        case .melden:
            if rit.fase != .rijden, !Meerijden.shared.aan { if rit.bezig { rit.stop() }; Meerijden.shared.start() }
            melden = true
        case .meerijden:
            if rit.fase == .rijden { return }
            if rit.bezig { rit.stop() }
            Meerijden.shared.start()
        case .hervat: if rit.gepauzeerd { rit.hervat() }
        }
    }
    private func naar(_ p: Plek?, _ geen: SiriFout) {
        if let p { Staat.shared.rijd(p) } else { Staat.shared.tab = .instellingen; bericht = String(localized: geen.localizedStringResource) }
    }
    /// laadvrij://naar/huis, naar/werk, laden, melden, meerijden en rit. Geeft nee terug als het een andere link is.
    func open(url u: URL) -> Bool {
        guard u.scheme == "laadvrij" else { return false }
        switch u.host() {
        case "naar": if u.lastPathComponent == "werk" { naar(Plaatsen.shared.werk, .geenWerk) } else { naar(Plaatsen.shared.thuis, .geenThuis) }
        case "laden": Task { await open(.laden) }
        case "melden": Task { await open(.melden) }
        case "meerijden": Task { await open(.meerijden) }
        case "rit": break       // tik op de Live Activity: de rit staat al open
        default: return false
        }
        return true
    }
}

extension View {
    /// Voor Hoofd: vragen en berichten die bij een knop van buiten de app horen.
    func snelStart() -> some View { modifier(SnelStartVragen()) }
}
private struct SnelStartVragen: ViewModifier {
    @Bindable private var snel = SnelStart.shared
    func body(content: Content) -> some View {
        content
            .confirmationDialog("Wat wil je melden?", isPresented: $snel.melden, titleVisibility: .visible) {
                ForEach(MeldSoort.allCases) { s in
                    Button(s.naam) { Task { snel.bericht = await Rit.shared.meld(s) ? String(localized: "Dank je, gemeld.") : String(localized: SiriFout.nietGemeld.localizedStringResource) } }
                }
                Button("Annuleer", role: .cancel) {}
            }
            .alert(snel.bericht ?? "", isPresented: Binding(get: { snel.bericht != nil }, set: { if !$0 { snel.bericht = nil } })) { Button("Oké") {} }
            .onOpenURL { if !snel.open(url: $0) { Staat.shared.open(url: $0) } }
    }
}
