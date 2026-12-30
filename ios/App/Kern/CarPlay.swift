import CarPlay
import MapKit

/// Laadvrij in de auto: vrije palen en snelladers om je heen, en je vaste palen. Werkt pas als Apple het
/// CarPlay-recht voor laad-apps heeft gegeven (zie ios/CARPLAY.md); tot die tijd start iOS deze scène nooit.
@MainActor
final class CarPlayScene: UIResponder, CPTemplateApplicationSceneDelegate, CPPointOfInterestTemplateDelegate {
    private var regelaar: CPInterfaceController?
    private weak var scene: CPTemplateApplicationScene?
    private let kaart = CPPointOfInterestTemplate(title: "Vrije laadpalen", pointsOfInterest: [], selectedIndex: NSNotFound)
    private let vast = CPListTemplate(title: "Vaste palen", sections: [])
    private var taak: Task<Void, Never>?
    private var klok: Task<Void, Never>?
    private var gebied: MKCoordinateRegion?

    func templateApplicationScene(_ s: CPTemplateApplicationScene, didConnect c: CPInterfaceController) {
        regelaar = c; scene = s
        kaart.tabTitle = "In de buurt"; kaart.tabImage = UIImage(systemName: "ev.charger"); kaart.pointOfInterestDelegate = self
        vast.tabTitle = "Vaste palen"; vast.tabImage = UIImage(systemName: "heart"); vast.emptyViewTitleVariants = ["Nog geen vaste paal"]; vast.emptyViewSubtitleVariants = ["Je vaste palen komen hier te staan."]
        c.setRootTemplate(CPTabBarTemplate(templates: [kaart, vast]), animated: false, completion: nil)
        Staat.shared.locatie.start()
        klok = Task { [weak self] in
            var eerste = true
            while !Task.isCancelled {
                await self?.werkVast()
                if self?.gebied == nil || !eerste { self?.zoek() }
                eerste = false
                try? await Task.sleep(for: .seconds(60))
            }
        }
    }
    func templateApplicationScene(_ s: CPTemplateApplicationScene, didDisconnectInterfaceController c: CPInterfaceController) {
        klok?.cancel(); taak?.cancel(); regelaar = nil
    }

    // MARK: In de buurt

    func pointOfInterestTemplate(_ t: CPPointOfInterestTemplate, didChangeMapRegion r: MKCoordinateRegion) { gebied = r; zoek() }

    private func zoek() {
        taak?.cancel()
        taak = Task {
            try? await Task.sleep(for: .milliseconds(400))
            for _ in 0..<15 where gebied == nil && Staat.shared.locatie.plek == nil { try? await Task.sleep(for: .milliseconds(400)) }
            guard !Task.isCancelled, let m = gebied?.center ?? Staat.shared.locatie.plek?.coordinate else { return }
            let straal = min(6000, max(800, (gebied?.span.latitudeDelta ?? 0.03) * 111_320 / 2))
            guard let l = try? await Net.rond(m.latitude, m.longitude, straal: straal), !Task.isCancelled else { return }
            // CarPlay toont er hooguit 12: eerst de vrije, dichtbij eerst
            let past = l.filter { $0.totaal > 0 && Staat.shared.filter.past($0) }
            let toon = Array((past.filter(\.isVrij) + past.filter { !$0.isVrij }).prefix(12))
            await Staat.shared.haalTarieven(toon.flatMap(\.tarieven))
            guard !Task.isCancelled else { return }
            kaart.setPointsOfInterest(toon.map(punt), selectedIndex: NSNotFound)
        }
    }
    private func punt(_ p: Paal) -> CPPointOfInterest {
        let plek = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: p.lat, longitude: p.lon))); plek.name = p.naam
        let ver = Staat.shared.locatie.meters(p.lat, p.lon).map(afstand), stand = standTekst(p.vrij, p.totaal)
        let prijs = Staat.shared.effectief(p).map { "\(euro($0)) per kWh" }
        let x = CPPointOfInterest(location: plek, title: p.naam, subtitle: stand, summary: [ver, "\(p.maxKw) kW"].compactMap { $0 }.joined(separator: ", "),
                                  detailTitle: p.naam, detailSubtitle: stand, detailSummary: [p.aanbieder, "\(p.maxKw) kW", prijs, geleden(p.gewijzigd)].compactMap { $0 }.filter { !$0.isEmpty }.joined(separator: "\n"), pinImage: nil)
        x.primaryButton = CPTextButton(title: "Navigeer", textStyle: .confirm) { [weak self] _ in self?.navigeer(p.plek) }
        if !p.isVrij { x.secondaryButton = CPTextButton(title: "Waarschuw mij", textStyle: .normal) { [weak self] _ in self?.wacht(p) } }
        return x
    }

    // MARK: Vaste palen

    private func werkVast() async {
        let s = Staat.shared
        await s.ververs()
        vast.updateSections([CPListSection(items: s.favorieten.prefix(CPListTemplate.maximumItemCount).map { f in
            let p = s.status[f.id]
            let i = CPListItem(text: f.naam, detailText: p.map { standTekst($0.vrij, $0.totaal) } ?? "Status onbekend", image: UIImage(systemName: p?.isVrij == true ? "checkmark.circle.fill" : "ev.charger"))
            i.handler = { [weak self] _, klaar in self?.toon(f); klaar() }
            return i
        })])
    }
    private func toon(_ f: Plek) {
        guard let p = Staat.shared.status[f.id] else { navigeer(f); return }
        var knoppen = [CPTextButton(title: "Navigeer", textStyle: .confirm) { [weak self] _ in self?.navigeer(f) }]
        if !p.isVrij { knoppen.append(CPTextButton(title: "Waarschuw mij", textStyle: .normal) { [weak self] _ in self?.wacht(p) }) }
        let t = CPInformationTemplate(title: p.naam, layout: .leading, items: [
            CPInformationItem(title: "Stand", detail: standTekst(p.vrij, p.totaal)), CPInformationItem(title: "Laatste wijziging", detail: geleden(p.gewijzigd)),
            CPInformationItem(title: "Vermogen", detail: "\(p.maxKw) kW")], actions: knoppen)
        regelaar?.pushTemplate(t, animated: true, completion: nil)
    }

    private func navigeer(_ p: Plek) {
        guard let u = URL(string: "maps://?daddr=\(p.lat),\(p.lon)&dirflg=d") else { return }
        scene?.open(u, options: nil, completionHandler: nil)
    }
    private func wacht(_ p: Paal) {
        Task {
            await Staat.shared.wachtOp(p)
            let gelukt = Staat.shared.wacht?.plek.id == p.id
            let a = CPAlertTemplate(titleVariants: [gelukt ? "Je krijgt een melding zodra er een plek vrij is." : "Dit lukt nu niet. Meldingen staan uit voor Laadvrij."], actions: [CPAlertAction(title: "Oké", style: .default) { [weak self] _ in self?.regelaar?.dismissTemplate(animated: true, completion: nil) }])
            regelaar?.presentTemplate(a, animated: true, completion: nil)
        }
    }
}
