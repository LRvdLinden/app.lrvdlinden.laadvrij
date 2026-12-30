import AppIntents
import CoreLocation
import MapKit
import UIKit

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

// MARK: Navigeren

/// Fouten in gewone taal; Siri leest ze voor.
enum SiriFout: Error, CustomLocalizedStringResourceConvertible {
    case geenThuis, geenWerk, geenRit, geenAuto, geenLocatie, nietGevonden(String), geenPaal, geenVerbinding, nietGemeld, tekst(String)
    var localizedStringResource: LocalizedStringResource {
        switch self {
        case .geenThuis: "Je hebt nog geen thuisadres. Stel het in bij Instellingen, Navigatie."
        case .geenWerk: "Je hebt nog geen werkadres. Stel het in bij Instellingen, Navigatie."
        case .geenRit: "Er loopt nu geen navigatie."
        case .geenAuto: "Ik weet niet waar je auto staat. Bewaar je parkeerplek als je aankomt."
        case .geenLocatie: "Ik weet niet waar je bent. Zet je locatie aan voor Laadvrij."
        case .nietGevonden(let a): "Ik kan \(a) niet vinden."
        case .geenPaal: "Er is nu geen vrije laadpaal bij je in de buurt."
        case .geenVerbinding: "De laadpalen zijn nu niet op te halen. Controleer je internet."
        case .nietGemeld: "Melden lukt nu niet. Probeer het zo nog eens."
        case .tekst(let t): "\(t)"
        }
    }
}

enum VastePlaats: String, AppEnum {
    case huis, werk
    static let typeDisplayRepresentation: TypeDisplayRepresentation = "Plaats"
    static let caseDisplayRepresentations: [VastePlaats: DisplayRepresentation] = [.huis: DisplayRepresentation(title: "huis", synonyms: ["thuis"]), .werk: DisplayRepresentation(title: "werk", synonyms: ["mijn werk"])]
}
enum RitOpdracht: String, AppEnum {
    case stop, pauzeer, hervat
    static let typeDisplayRepresentation: TypeDisplayRepresentation = "Opdracht"
    static let caseDisplayRepresentations: [RitOpdracht: DisplayRepresentation] = [.stop: "Stop", .pauzeer: "Pauzeer", .hervat: "Hervat"]
}
extension MeldSoort: AppEnum {
    static let typeDisplayRepresentation: TypeDisplayRepresentation = "Soort melding"
    static let caseDisplayRepresentations: [MeldSoort: DisplayRepresentation] = [
        .flitser: "flitser", .file: "file", .ongeval: DisplayRepresentation(title: "ongeval", synonyms: ["ongeluk"]), .pech: DisplayRepresentation(title: "stilstaande auto", synonyms: ["auto met pech"]),
        .obstakel: DisplayRepresentation(title: "voorwerp op de weg", synonyms: ["obstakel"]), .zicht: DisplayRepresentation(title: "slecht zicht", synonyms: ["mist"]), .glad: DisplayRepresentation(title: "gladde weg", synonyms: ["gladheid"])]
}

@MainActor enum SiriRit {
    static func klok(_ d: Date) -> String { d.formatted(Date.FormatStyle(date: .omitted, time: .shortened).locale(nederlands)) }

    /// Zoekt de route en vertrekt meteen: wie het aan Siri vraagt, kan meestal niet tikken.
    static func rijd(_ p: Plek) async throws -> Date {
        Staat.shared.rijd(p)
        try await vertrek()
        return Rit.shared.aankomst
    }
    static func vertrek() async throws {
        let r = Rit.shared, tot = Date.now + 22       // Siri geeft een opdracht ongeveer een halve minuut
        while Date.now < tot {
            switch r.fase {
            case .fout(let t): throw SiriFout.tekst(t)
            case .kiezen: if case .rekent? = r.bereik[r.keuze], tot.timeIntervalSinceNow > 8 { break }; r.start()
            case .rijden: return
            case .uit, .er: throw SiriFout.geenRit
            case .zoeken: break
            }
            if r.fase == .rijden { return }
            try await Task.sleep(for: .milliseconds(300))
        }
        throw SiriFout.tekst(String(localized: "De route laat op zich wachten. Kijk in Laadvrij of hij er al is."))
    }
    static func plek() async -> CLLocation? {
        let l = Staat.shared.locatie; l.stop(); l.start()      // opnieuw aanzetten geeft meteen een verse plek
        for _ in 0..<20 where (l.plek?.timestamp.timeIntervalSinceNow ?? -.infinity) < -60 { try? await Task.sleep(for: .milliseconds(300)) }
        return l.plek
    }
    static func zoek(_ t: String) async -> [Plek] {
        let q = MKLocalSearch.Request(); q.naturalLanguageQuery = t; q.resultTypes = [.address, .pointOfInterest]
        if let p = Staat.shared.locatie.plek { q.region = .init(center: p.coordinate, latitudinalMeters: 300_000, longitudinalMeters: 300_000) }
        guard let r = try? await MKLocalSearch(request: q).start() else { return [] }
        var gezien: Set<String> = []
        return r.mapItems.compactMap { m in
            let c = m.placemark.coordinate, n = m.name ?? t, w = m.placemark.locality ?? ""
            let naam = w.isEmpty || n.localizedCaseInsensitiveContains(w) ? n : "\(n), \(w)"
            return gezien.insert(naam).inserted ? Plek.adres(naam, c.latitude, c.longitude) : nil
        }
    }
}

struct NaarPlaatsIntent: AppIntent {
    static let title: LocalizedStringResource = "Navigeer naar huis of werk"
    static let description = IntentDescription("Start de navigatie naar je thuis- of werkadres.")
    static let openAppWhenRun = true
    @Parameter(title: "Plaats", requestValueDialog: "Naar huis of naar werk?") var plaats: VastePlaats
    static var parameterSummary: some ParameterSummary { Summary("Navigeer naar \(\.$plaats)") }

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        guard let p = plaats == .huis ? Plaatsen.shared.thuis : Plaatsen.shared.werk else { throw plaats == .huis ? SiriFout.geenThuis : SiriFout.geenWerk }
        let er = SiriRit.klok(try await SiriRit.rijd(p))
        return .result(dialog: plaats == .huis ? "Op weg naar huis. Je bent er om \(er)." : "Op weg naar je werk. Je bent er om \(er).")
    }
}

struct NaarAdresIntent: AppIntent {
    static let title: LocalizedStringResource = "Navigeer naar een adres"
    static let description = IntentDescription("Zoekt een adres of plaats en start de navigatie.")
    static let openAppWhenRun = true
    @Parameter(title: "Adres", requestValueDialog: "Waar wil je heen?") var adres: String
    static var parameterSummary: some ParameterSummary { Summary("Navigeer naar \(\.$adres)") }

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        let l = Array(await SiriRit.zoek(adres).prefix(4))
        guard var p = l.first else { throw SiriFout.nietGevonden(adres) }
        if l.count > 1 {
            let k = try await $adres.requestDisambiguation(among: l.map(\.naam), dialog: "Welke bedoel je?")
            p = l.first { $0.naam == k } ?? p
        }
        let er = SiriRit.klok(try await SiriRit.rijd(p))
        return .result(dialog: "Op weg naar \(p.naam). Je bent er om \(er).")
    }
}

struct NaarLaadpaalIntent: AppIntent {
    static let title: LocalizedStringResource = "Zoek een vrije laadpaal en rijd erheen"
    static let description = IntentDescription("Zoekt de dichtstbijzijnde vrije laadpaal die bij je filter past en start de navigatie.")
    static let openAppWhenRun = true

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        guard let h = await SiriRit.plek() else { throw SiriFout.geenLocatie }
        let c = h.coordinate, s = Staat.shared
        func vrij(_ straal: Double) async throws -> Paal? {
            guard let l = try? await Net.rond(c.latitude, c.longitude, straal: straal) else { throw SiriFout.geenVerbinding }
            return l.filter { $0.isVrij && s.filter.past($0) }.min { meters(c.latitude, c.longitude, $0.lat, $0.lon) < meters(c.latitude, c.longitude, $1.lat, $1.lon) }
        }
        var paal = try await vrij(1500)
        if paal == nil { paal = try await vrij(6000) }
        guard let p = paal else { throw SiriFout.geenPaal }
        s.status[p.id] = p
        let er = SiriRit.klok(try await SiriRit.rijd(p.plek))
        return .result(dialog: "Op weg naar \(p.naam), daar is \(p.vrij) van \(p.totaal) vrij. Je bent er om \(er).")
    }
}

struct RitOpdrachtIntent: AppIntent, ForegroundContinuableIntent {
    static let title: LocalizedStringResource = "Stop, pauzeer of hervat de navigatie"
    static let description = IntentDescription("Bedient de rit die nu loopt.")
    @Parameter(title: "Opdracht", requestValueDialog: "Stoppen, pauzeren of hervatten?") var opdracht: RitOpdracht
    static var parameterSummary: some ParameterSummary { Summary("\(\.$opdracht) de navigatie") }

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        let r = Rit.shared
        // heeft iOS de app tijdens de pauze gesloten, dan gaat de bewaarde rit verder
        if opdracht == .hervat, !r.bezig, let b = Rit.bewaard {
            if UIApplication.shared.applicationState != .active { try await requestToContinueInForeground("Ik open Laadvrij, dan gaan we verder.") }
            r.verder(b); return .result(dialog: "We gaan verder.")
        }
        guard r.bezig else { throw SiriFout.geenRit }
        switch opdracht {
        case .stop: await SnelStart.doe(.stop); return .result(dialog: "De navigatie is gestopt.")
        case .pauzeer: guard r.fase == .rijden else { throw SiriFout.geenRit }; await SnelStart.doe(.pauzeer); return .result(dialog: "De navigatie staat op pauze.")
        case .hervat:
            guard r.fase == .rijden else { throw SiriFout.geenRit }
            // op de achtergrond geeft iOS geen locatie meer na een pauze
            if UIApplication.shared.applicationState != .active { try await requestToContinueInForeground("Ik open Laadvrij, dan gaan we verder.") }
            r.hervat(); return .result(dialog: "We gaan verder.")
        }
    }
}

struct HoeLaatIntent: AppIntent {
    static let title: LocalizedStringResource = "Hoe laat ben ik er?"
    static let description = IntentDescription("Vertelt hoe laat je aankomt en hoe ver je nog moet.")

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog & ReturnsValue<Date> {
        let r = Rit.shared
        guard r.fase == .rijden else { throw SiriFout.geenRit }
        let duur = SiriTekst.duur(r.restSeconden), ver = NaviTekst.gesproken(r.restMeters)
        return .result(value: r.aankomst, dialog: r.gepauzeerd ? "De navigatie staat op pauze. Je moet nog \(duur) rijden, \(ver)." : "Je bent er om \(SiriRit.klok(r.aankomst)). Dat is nog \(duur), \(ver).")
    }
}
enum SiriTekst {
    static func duur(_ s: Int) -> String {
        let m = max(1, Int((Double(s) / 60).rounded())), u = m / 60, r = m % 60, min = r == 1 ? "1 minuut" : "\(r) minuten"
        return u == 0 ? min : r == 0 ? "\(u) uur" : "\(u) uur en \(min)"
    }
}

struct MeldIntent: AppIntent {
    static let title: LocalizedStringResource = "Meld iets op de weg"
    static let description = IntentDescription("Meldt een file, ongeval, stilstaande auto of iets anders op de plek waar je nu rijdt.")
    @Parameter(title: "Soort", requestValueDialog: "Wat wil je melden?") var soort: MeldSoort
    static var parameterSummary: some ParameterSummary { Summary("Meld \(\.$soort)") }

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        guard await Rit.shared.meld(soort) else { throw Melder.shared.bericht.map { SiriFout.tekst($0) } ?? SiriFout.nietGemeld }
        return .result(dialog: "Dank je, gemeld.")
    }
}

struct NaarAutoIntent: AppIntent {
    static let title: LocalizedStringResource = "Loop terug naar mijn auto"
    static let description = IntentDescription("Wijst je lopend de weg naar je parkeerplek.")
    static let openAppWhenRun = true

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        guard Plaatsen.shared.parkeerplek != nil else { throw SiriFout.geenAuto }
        Rit.shared.terugNaarAuto(); try await SiriRit.vertrek()
        return .result(dialog: "Je auto is \(SiriTekst.duur(Rit.shared.restSeconden)) lopen.")
    }
}

struct MeerijdenIntent: AppIntent {
    static let title: LocalizedStringResource = "Start Meerijden"
    static let description = IntentDescription("Rijdt mee zonder route en waarschuwt je voor verkeer.")
    static let openAppWhenRun = true

    @MainActor func perform() async throws -> some IntentResult & ProvidesDialog {
        if Rit.shared.fase == .rijden { return .result(dialog: "Je rit loopt al. Daarin waarschuw ik je ook.") }
        if Rit.shared.bezig { Rit.shared.stop() }
        Meerijden.shared.start()
        return .result(dialog: "Ik rijd met je mee.")
    }
}

/// Apple staat er tien toe. Stoppen, pauzeren en hervatten delen er daarom een, net als huis en werk.
struct LaadvrijShortcuts: AppShortcutsProvider {
    static var appShortcuts: [AppShortcut] {
        AppShortcut(intent: PaalVrijIntent(), phrases: ["Is mijn laadpaal vrij met \(.applicationName)", "Vraag \(.applicationName) of mijn laadpaal vrij is", "Is er een plek vrij in \(.applicationName)"], shortTitle: "Is mijn paal vrij?", systemImageName: "ev.charger")
        AppShortcut(intent: WachtIntent(), phrases: ["Waarschuw mij met \(.applicationName)", "Houd mijn laadpaal in de gaten met \(.applicationName)"], shortTitle: "Waarschuw mij", systemImageName: "bell")
        AppShortcut(intent: NaarPlaatsIntent(), phrases: ["Navigeer naar \(\.$plaats) met \(.applicationName)", "Breng me naar \(\.$plaats) met \(.applicationName)", "Rijd naar \(\.$plaats) met \(.applicationName)"], shortTitle: "Naar huis of werk", systemImageName: "house")
        AppShortcut(intent: NaarAdresIntent(), phrases: ["Navigeer met \(.applicationName)", "Navigeer naar een adres met \(.applicationName)", "Start navigatie met \(.applicationName)"], shortTitle: "Navigeer naar een adres", systemImageName: "location.north.fill")
        AppShortcut(intent: NaarLaadpaalIntent(), phrases: ["Zoek een vrije laadpaal met \(.applicationName)", "Rijd naar een vrije laadpaal met \(.applicationName)", "Breng me naar een laadpaal met \(.applicationName)"], shortTitle: "Naar een vrije laadpaal", systemImageName: "bolt.car")
        AppShortcut(intent: RitOpdrachtIntent(), phrases: ["\(\.$opdracht) navigatie met \(.applicationName)", "\(\.$opdracht) de navigatie van \(.applicationName)", "\(\.$opdracht) de rit met \(.applicationName)"], shortTitle: "Rit bedienen", systemImageName: "pause.circle")
        AppShortcut(intent: HoeLaatIntent(), phrases: ["Hoe laat ben ik er met \(.applicationName)", "Vraag \(.applicationName) hoe laat ik er ben", "Hoe ver is het nog met \(.applicationName)"], shortTitle: "Hoe laat ben ik er?", systemImageName: "clock")
        AppShortcut(intent: MeldIntent(), phrases: ["Meld een \(\.$soort) met \(.applicationName)", "Meld \(\.$soort) met \(.applicationName)", "Meld iets op de weg met \(.applicationName)"], shortTitle: "Meld iets op de weg", systemImageName: "exclamationmark.bubble")
        AppShortcut(intent: NaarAutoIntent(), phrases: ["Loop terug naar mijn auto met \(.applicationName)", "Waar staat mijn auto met \(.applicationName)"], shortTitle: "Terug naar mijn auto", systemImageName: "figure.walk")
        AppShortcut(intent: MeerijdenIntent(), phrases: ["Rijd mee met \(.applicationName)", "Start meerijden met \(.applicationName)"], shortTitle: "Meerijden", systemImageName: "car")
    }
    static let shortcutTileColor: ShortcutTileColor = .purple
}
