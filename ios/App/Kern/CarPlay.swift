import CarPlay
import MapKit

/// Laadvrij in de auto: laadpalen om je heen, en je vaste palen en groepen. Alles werkt zonder de iPhone aan te raken;
/// wat daar eerst toestemming vraagt (meldingen), laten we hier weg zolang die er niet is. Zie ios/CARPLAY.md.
@MainActor
final class CarPlayScene: UIResponder, CPTemplateApplicationSceneDelegate, CPPointOfInterestTemplateDelegate {
    private var regelaar: CPInterfaceController?
    private weak var scene: CPTemplateApplicationScene?
    private let kaart = CPPointOfInterestTemplate(title: "Laadpalen", pointsOfInterest: [], selectedIndex: NSNotFound)
    private let vast = CPListTemplate(title: "Vaste palen", sections: [])
    private var taak: Task<Void, Never>?
    private var klok: Task<Void, Never>?
    /// Het stuk kaart dat de bestuurder koos, en waar en wanneer dat was.
    private var gebied: MKCoordinateRegion?
    private var gebiedTijd = Date.distantPast
    private var gebiedPlek: CLLocation?
    private var getoond: [Paal] = []
    private var gezet = Date.distantPast
    private var magMelden = false

    func templateApplicationScene(_ s: CPTemplateApplicationScene, didConnect c: CPInterfaceController) {
        regelaar = c; scene = s
        kaart.tabTitle = "In de buurt"; kaart.tabImage = UIImage(systemName: "ev.charger"); kaart.pointOfInterestDelegate = self
        vast.tabTitle = "Vaste palen"; vast.tabImage = UIImage(systemName: "heart"); vast.emptyViewTitleVariants = ["Nog geen vaste paal"]; vast.emptyViewSubtitleVariants = ["Je vaste palen komen hier te staan."]
        toonVast()
        // zonder completion gooit CarPlay een exception als er iets misgaat
        c.setRootTemplate(CPTabBarTemplate(templates: [kaart, vast]), animated: false) { _, _ in }
        Staat.shared.locatie.inAuto = true; Staat.shared.locatie.start()
        klok?.cancel()
        klok = Task { [weak self] in
            while !Task.isCancelled {
                self?.magMelden = await Push.mag()
                self?.volgAuto(); self?.zoek()
                await Staat.shared.ververs()
                guard !Task.isCancelled else { return }
                self?.toonVast()
                try? await Task.sleep(for: .seconds(60))
            }
        }
    }
    // Een route die iOS of Siri aan je standaard navigatie-app geeft terwijl CarPlay aan staat.
    func scene(_ s: UIScene, willConnectTo sessie: UISceneSession, options o: UIScene.ConnectionOptions) { o.urlContexts.forEach { Staat.shared.open(url: $0.url) } }
    func scene(_ s: UIScene, openURLContexts c: Set<UIOpenURLContext>) { c.forEach { Staat.shared.open(url: $0.url) } }
    // Alleen met het navigatierecht van Apple: dan krijgen we een eigen kaartvenster.
    private var navi: CarPlayNavi?
    func templateApplicationScene(_ s: CPTemplateApplicationScene, didConnect c: CPInterfaceController, to w: CPWindow) {
        scene = s; Staat.shared.locatie.inAuto = true; Staat.shared.locatie.start(); navi = CarPlayNavi(c, w)
    }
    func templateApplicationScene(_ s: CPTemplateApplicationScene, didDisconnect c: CPInterfaceController, from w: CPWindow) {
        navi?.weg(); navi = nil; Staat.shared.locatie.inAuto = false
        if UIApplication.shared.applicationState != .active { Staat.shared.locatie.stop() }
    }
    func templateApplicationScene(_ s: CPTemplateApplicationScene, didDisconnectInterfaceController c: CPInterfaceController) {
        klok?.cancel(); taak?.cancel(); regelaar = nil
        Staat.shared.locatie.inAuto = false
        if UIApplication.shared.applicationState != .active { Staat.shared.locatie.stop() }
    }

    // MARK: In de buurt

    func pointOfInterestTemplate(_ t: CPPointOfInterestTemplate, didChangeMapRegion r: MKCoordinateRegion) {
        gebied = r; gebiedTijd = .now; gebiedPlek = Staat.shared.locatie.plek
        zoek()
    }
    private var gekozen: String? { getoond.indices.contains(kaart.selectedIndex) ? getoond[kaart.selectedIndex].id : nil }

    /// Rijdt de auto door en is de kaart al een tijd niet aangeraakt, dan zoeken we weer rond de auto.
    private func volgAuto() {
        guard gebied != nil, gekozen == nil, Date.now.timeIntervalSince(gebiedTijd) > 300, let nu = Staat.shared.locatie.plek else { return }
        if (gebiedPlek?.distance(from: nu) ?? .infinity) > 2000 { gebied = nil }
    }

    private func zoek() {
        taak?.cancel()
        taak = Task {
            let s = Staat.shared
            try? await Task.sleep(for: .milliseconds(400))
            for _ in 0..<15 where gebied == nil && s.locatie.plek == nil && !Task.isCancelled { try? await Task.sleep(for: .milliseconds(400)) }
            // geen locatie: dan de buurt van je eerste vaste paal of groep
            let thuis = (s.favorieten.first ?? s.groepen.first?.palen.first).map { CLLocationCoordinate2D(latitude: $0.lat, longitude: $0.lon) }
            guard !Task.isCancelled, let m = gebied?.center ?? s.locatie.plek?.coordinate ?? thuis else { return }
            let straal = min(6000, max(800, (gebied?.span.latitudeDelta ?? 0.03) * 111_320 / 2))
            guard var l = try? await Net.rond(m.latitude, m.longitude, straal: straal), !Task.isCancelled else { return }
            let keuze = s.filter
            func past() -> [Paal] { l.filter { $0.totaal > 0 && keuze.past($0) } }
            if gebied == nil, past().isEmpty, let ruim = try? await Net.rond(m.latitude, m.longitude, straal: 6000) { l = ruim }
            // CarPlay toont er hooguit 12: eerst de vrije, dichtbij eerst
            var toon = Array((past().filter(\.isVrij) + past().filter { !$0.isVrij }).prefix(12))
            await s.haalTarieven(toon.flatMap(\.tarieven))
            guard !Task.isCancelled else { return }
            // de paal die openstaat blijft open bij het verversen
            let open = gekozen
            if let p = l.first(where: { $0.id == open }), !toon.contains(where: { $0.id == p.id }) { toon = Array(toon.prefix(11)) + [p] }
            if toon == getoond, Date.now.timeIntervalSince(gezet) < 50 { return }
            getoond = toon; gezet = .now
            kaart.setPointsOfInterest(toon.map(punt), selectedIndex: toon.firstIndex { $0.id == open } ?? NSNotFound)
        }
    }
    private func punt(_ p: Paal) -> CPPointOfInterest {
        let plek = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: p.lat, longitude: p.lon))); plek.name = p.naam
        let ver = Staat.shared.locatie.meters(p.lat, p.lon).map(afstand), stand = standTekst(p.vrij, p.totaal)
        let prijs = Staat.shared.effectief(p).map { "\(euro($0)) per kWh" }
        let x = CPPointOfInterest(location: plek, title: p.naam, subtitle: stand, summary: [ver, "\(p.maxKw) kW"].compactMap { $0 }.joined(separator: ", "),
                                  detailTitle: p.naam, detailSubtitle: stand, detailSummary: [p.aanbieder, "\(p.maxKw) kW", prijs, geleden(p.gewijzigd)].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: "\n"), pinImage: nil)
        x.primaryButton = CPTextButton(title: "Navigeer", textStyle: .confirm) { [weak self] _ in self?.navigeer(p.plek) }
        if !p.isVrij, magMelden { x.secondaryButton = CPTextButton(title: "Waarschuw mij", textStyle: .normal) { [weak self] _ in self?.wacht(p) } }
        return x
    }

    // MARK: Vaste palen en groepen

    private func toonVast() {
        let s = Staat.shared
        let groepen = s.groepen.prefix(CPListTemplate.maximumItemCount).map { g in rij(g.naam, g.samen(s.status)) { [weak self] in self?.toon(g) } }
        let palen = s.favorieten.prefix(max(0, CPListTemplate.maximumItemCount - groepen.count)).map { f in rij(f.naam, s.status[f.id]) { [weak self] in self?.toon(f) } }
        var delen: [CPListSection] = []
        if !groepen.isEmpty { delen.append(CPListSection(items: groepen, header: "Groepen", sectionIndexTitle: nil)) }
        if !palen.isEmpty { delen.append(groepen.isEmpty ? CPListSection(items: palen) : CPListSection(items: palen, header: "Palen", sectionIndexTitle: nil)) }
        vast.updateSections(delen)
    }
    private func rij(_ naam: String, _ p: Paal?, kies: @escaping () -> Void) -> CPListItem {
        let i = CPListItem(text: naam, detailText: p.map { standTekst($0.vrij, $0.totaal) } ?? "Status onbekend", image: UIImage(systemName: p?.isVrij == true ? "checkmark.circle.fill" : "ev.charger"))
        i.handler = { _, klaar in kies(); klaar() }
        return i
    }
    private func toon(_ f: Plek) { blad(f.naam, Staat.shared.status[f.id], naar: f, groep: nil) }
    private func toon(_ g: PaalGroep) {
        guard let naar = g.opVrij(Staat.shared.status).first else { return }
        blad(g.naam, g.samen(Staat.shared.status), naar: naar, groep: g)
    }
    private func blad(_ naam: String, _ p: Paal?, naar: Plek, groep: PaalGroep?) {
        guard let regelaar, !(regelaar.topTemplate is CPInformationTemplate) else { return }   // twee keer tikken opent er één
        var regels = [CPInformationItem(title: "Stand", detail: p.map { standTekst($0.vrij, $0.totaal) } ?? "Status onbekend")]
        if let p {
            if groep != nil, p.isVrij { regels.append(CPInformationItem(title: "Vrije paal", detail: naar.naam)) }
            regels += [CPInformationItem(title: "Laatste wijziging", detail: geleden(p.gewijzigd)), CPInformationItem(title: "Vermogen", detail: "\(p.maxKw) kW")]
        }
        var knoppen = [CPTextButton(title: "Navigeer", textStyle: .confirm) { [weak self] _ in self?.navigeer(naar) }]
        if let p, !p.isVrij, magMelden { knoppen.append(CPTextButton(title: "Waarschuw mij", textStyle: .normal) { [weak self] _ in self?.wacht(p, groep) }) }
        regelaar.pushTemplate(CPInformationTemplate(title: naam, layout: .leading, items: regels, actions: knoppen), animated: true) { _, _ in }
    }

    private func navigeer(_ p: Plek) {
        guard let u = URL(string: "maps://?daddr=\(p.lat),\(p.lon)&dirflg=d") else { return }
        scene?.open(u, options: nil, completionHandler: nil)
    }
    private func wacht(_ p: Paal, _ groep: PaalGroep? = nil) {
        Task {
            await Staat.shared.wachtOp(p, groep: groep)
            let gelukt = Staat.shared.wacht?.plek.id == p.id
            guard let regelaar, regelaar.presentedTemplate == nil else { return }
            let ok = CPAlertAction(title: "Oké", style: .default) { [weak self] _ in self?.regelaar?.dismissTemplate(animated: true) { _, _ in } }
            let tekst = gelukt ? ["Je krijgt een melding zodra er een plek vrij is.", "Melding staat aan"] : ["Dit lukt nu niet. Meldingen staan uit voor Laadvrij.", "Meldingen staan uit"]
            regelaar.presentTemplate(CPAlertTemplate(titleVariants: tekst, actions: [ok]), animated: true) { _, _ in }
        }
    }
}
