import AppIntents

struct PaalVrijIntent: AppIntent {
    static let title: LocalizedStringResource = "Is mijn laadpaal vrij?"
    static let description = IntentDescription("Vertelt of er een plek vrij is bij je vaste laadpaal.")

    func perform() async throws -> some IntentResult & ProvidesDialog & ReturnsValue<Int> {
        guard let f = Winkel.favorieten.first else { return .result(value: 0, dialog: "Kies eerst je vaste laadpaal in Laadvrij.") }
        guard let l = try? await Net.rond(f.lat, f.lon, straal: 500), let p = l.first(where: { $0.id == f.id }) else {
            return .result(value: 0, dialog: "Ik kan de stand van \(f.naam) nu niet ophalen.")
        }
        if p.isVrij {
            return .result(value: p.vrij, dialog: p.vrij == 1 ? "Ja, er is 1 plek vrij bij \(f.naam)." : "Ja, er zijn \(p.vrij) plekken vrij bij \(f.naam).")
        }
        if let t = l.first(where: { $0.isVrij }) { return .result(value: 0, dialog: "Nee, \(f.naam) is bezet. \(t.naam) is wel vrij, op \(afstand(meters(f.lat, f.lon, t.lat, t.lon))).") }
        return .result(value: 0, dialog: "Nee, \(f.naam) is bezet.")
    }
}

struct WachtIntent: AppIntent {
    static let title: LocalizedStringResource = "Waarschuw mij als mijn laadpaal vrijkomt"
    static let description = IntentDescription("Begint met kijken naar je vaste laadpaal en stuurt een melding zodra er een plek is.")
    static let openAppWhenRun = true

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        guard let f = Winkel.favorieten.first else { return .result(dialog: "Kies eerst je vaste laadpaal in Laadvrij.") }
        guard let p = try? await Net.paal(f) else { return .result(dialog: "Ik kan de stand van \(f.naam) nu niet ophalen.") }
        if p.isVrij { return .result(dialog: "Er is al een plek vrij bij \(f.naam).") }
        Staat.shared.tab = .paal
        await Staat.shared.wachtOp(p)
        return .result(dialog: "Je krijgt een melding zodra er een plek vrijkomt bij \(f.naam).")
    }
}

struct LaadvrijShortcuts: AppShortcutsProvider {
    static var appShortcuts: [AppShortcut] {
        AppShortcut(intent: PaalVrijIntent(), phrases: ["Is mijn laadpaal vrij met \(.applicationName)", "Vraag \(.applicationName) of mijn laadpaal vrij is", "Is er een plek vrij in \(.applicationName)"], shortTitle: "Is mijn paal vrij?", systemImageName: "ev.charger")
        AppShortcut(intent: WachtIntent(), phrases: ["Waarschuw mij met \(.applicationName)", "Houd mijn laadpaal in de gaten met \(.applicationName)"], shortTitle: "Waarschuw mij", systemImageName: "bell")
    }
    static let shortcutTileColor: ShortcutTileColor = .purple
}
