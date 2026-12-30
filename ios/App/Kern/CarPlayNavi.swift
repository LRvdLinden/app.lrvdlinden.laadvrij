import CarPlay
import MapKit
import SwiftUI

/// Navigeren op het scherm van de auto. CarPlay geeft een app alleen een eigen kaartvenster met het navigatierecht van Apple
/// (com.apple.developer.carplay-maps). Zonder dat recht roept iOS dit nooit aan en blijft CarPlay.swift het laadpaalscherm tonen.
/// Aanzetten: CARPLAY = "navigatie" in maak_project.py. Zie CARPLAY.md.
@MainActor
final class CarPlayNavi: NSObject, CPMapTemplateDelegate {
    private let regelaar: CPInterfaceController, venster: CPWindow, sjabloon = CPMapTemplate(), kaart = RitKaartView(), rit = Rit.shared
    private var sessie: CPNavigationSession?, rijdt = false, stap = -1, versie = -1, stroken: CPManeuver?, voorstel: UUID?, klok: Task<Void, Never>?, manoeuvres: [CPManeuver] = []
    private var fase = Rit.Fase.uit, actief = true

    init(_ c: CPInterfaceController, _ w: CPWindow) {
        regelaar = c; venster = w; super.init()
        let v = UIViewController(); v.view = kaart; kaart.rand = UIEdgeInsets(top: 40, left: 190, bottom: 40, right: 60); w.rootViewController = v
        sjabloon.mapDelegate = self; sjabloon.guidanceBackgroundColor = UIColor(Color(vast: 0x44209A)); sjabloon.automaticallyHidesNavigationBar = true; sjabloon.hidesButtonsWithNavigationBar = false
        c.setRootTemplate(sjabloon, animated: false) { _, _ in }
        if rit.plek == nil { Staat.shared.locatie.start() }
        klok = Task { [weak self] in while !Task.isCancelled { self?.ververs(); try? await Task.sleep(for: .seconds(1)) } }
        knoppen()
    }
    func weg() { klok?.cancel(); sessie?.cancelTrip(); actief = false; venster.rootViewController = nil }

    private func knoppen() {
        let palen = CPBarButton(title: "Laadpalen") { [weak self] _ in self?.toonPalen() }
        let stop = CPBarButton(title: "Stop") { [weak self] _ in self?.rit.stop() }
        let stem = CPBarButton(image: UIImage(systemName: rit.stil ? "speaker.slash.fill" : "speaker.wave.2.fill")!) { [weak self] _ in self?.rit.stil.toggle(); self?.knoppen() }
        sjabloon.leadingNavigationBarButtons = rit.fase == .uit ? [palen] : [stop]
        sjabloon.trailingNavigationBarButtons = rit.fase == .rijden ? [stem] : []
        let heel = CPMapButton { [weak self] _ in guard let self else { return }; self.rit.overzicht.toggle(); if !self.rit.overzicht { self.kaart.terug() } }
        heel.image = UIImage(systemName: "map"); sjabloon.mapButtons = rit.fase == .rijden ? [heel] : []
    }

    // MARK: Bestemming

    private func toonPalen() {
        Task {
            let s = Staat.shared; var l: [Paal] = []
            if let p = s.locatie.plek?.coordinate { l = ((try? await Net.rond(p.latitude, p.longitude, straal: 6000)) ?? []).filter { $0.isVrij && s.filter.past($0) } }
            @MainActor func rij(_ naam: String, _ onder: String, _ p: Plek) -> CPListItem {
                let i = CPListItem(text: naam, detailText: onder, image: UIImage(systemName: "bolt.fill")); i.handler = { [weak self] _, k in self?.regelaar.popToRootTemplate(animated: true) { _, _ in }; Rit.shared.begin(p); k() }; return i
            }
            let vast = s.favorieten.prefix(6).map { rij($0.naam, s.status[$0.id].map { standTekst($0.vrij, $0.totaal) } ?? "Status onbekend", $0) }
            let dicht = l.prefix(max(0, CPListTemplate.maximumItemCount - vast.count)).prefix(12).map { p in rij(p.naam, [s.locatie.meters(p.lat, p.lon).map(afstand), standTekst(p.vrij, p.totaal), "\(p.maxKw) kW"].compactMap { $0 }.joined(separator: ", "), p.plek) }
            var delen: [CPListSection] = []; if !vast.isEmpty { delen.append(CPListSection(items: Array(vast), header: "Vaste palen", sectionIndexTitle: nil)) }; if !dicht.isEmpty { delen.append(CPListSection(items: Array(dicht), header: "Vrij in de buurt", sectionIndexTitle: nil)) }
            let t = CPListTemplate(title: "Laadpalen", sections: delen); t.emptyViewTitleVariants = ["Geen vrije paal gevonden"]
            regelaar.pushTemplate(t, animated: true) { _, _ in }
        }
    }

    // MARK: Volgen

    private func ververs() {
        guard actief else { return }
        if fase != rit.fase { let oud = fase; fase = rit.fase; knoppen(); wissel(oud) }
        guard rit.fase == .rijden, let route = rit.route else { return }
        if versie != rit.versie { versie = rit.versie; stap = -1 }
        if sessie == nil { begin() }
        guard let sessie, let s = rit.huidig else { return }
        if stap != rit.stap {
            stap = rit.stap
            let m = CPManeuver(); m.instructionVariants = [s.sub.isEmpty ? s.kop : "\(s.kop), \(s.sub)", s.kop]; m.symbolImage = beeld(StapPijl(stap: s, maat: 44)); manoeuvres = [m]
            if let l = s.stroken { let x = CPManeuver(); x.instructionVariants = []; x.symbolImage = beeld(StrokenBalk(stroken: l, hoogte: 18).frame(width: 120, height: 18)); stroken = x; manoeuvres.append(x) }
            else { stroken = nil; if route.stappen.indices.contains(rit.stap + 1), let d = rit.daarna { let x = CPManeuver(); x.instructionVariants = [d.kop]; x.symbolImage = beeld(StapPijl(stap: d, maat: 24)); manoeuvres.append(x) } }
            sessie.upcomingManeuvers = manoeuvres
        }
        if let m = manoeuvres.first { sessie.updateEstimates(CPTravelEstimates(distanceRemaining: maat(rit.totStap), timeRemaining: rit.snelheid > 5 ? rit.totStap / (rit.snelheid / 3.6) : 0), for: m) }
        sjabloon.update(CPTravelEstimates(distanceRemaining: maat(rit.restMeters), timeRemaining: Double(rit.restSeconden)), for: sessie.trip, with: rit.vertraagd ? .orange : .green)
        if let v = rit.voorstel, v.id != voorstel { voorstel = v.id; toon(v) }
        if rit.voorstel == nil, voorstel != nil { voorstel = nil; sjabloon.dismissNavigationAlert(animated: true) { _ in } }
    }
    private func maat(_ m: Double) -> Measurement<UnitLength> { m >= 950 ? .init(value: (m / 100).rounded() / 10, unit: .kilometers) : .init(value: (m / 10).rounded() * 10, unit: .meters) }
    private func beeld(_ v: some View) -> UIImage { let r = ImageRenderer(content: v); r.scale = 3; return r.uiImage ?? UIImage() }

    private func reis() -> CPTrip? {
        guard let d = rit.doel, !rit.routes.isEmpty else { return nil }
        let van = MKMapItem(placemark: MKPlacemark(coordinate: rit.plek ?? .init())), naar = MKMapItem(placemark: MKPlacemark(coordinate: .init(latitude: d.lat, longitude: d.lon))); naar.name = d.naam
        let k = rit.routes.enumerated().map { i, r in let c = CPRouteChoice(summaryVariants: [r.via.isEmpty ? "Route \(i + 1)" : "Via \(r.via)"], additionalInformationVariants: [r.vertraging >= 60 ? "\(r.vertraging / 60) min file" : "Geen files"], selectionSummaryVariants: [NaviScherm.duur(r.totaal)]); c.userInfo = i; return c }
        return CPTrip(origin: van, destination: naar, routeChoices: k)
    }
    private func wissel(_ oud: Rit.Fase) {
        switch fase {
        case .kiezen: if let t = reis() { sjabloon.showTripPreviews([t], selectedTrip: t, textConfiguration: CPTripPreviewTextConfiguration(startButtonTitle: "Start", additionalRoutesButtonTitle: "Andere routes", overviewButtonTitle: "Overzicht")); if let r = rit.route { sjabloon.updateEstimates(CPTravelEstimates(distanceRemaining: maat(Double(r.m)), timeRemaining: Double(r.totaal)), for: t) } }
        case .rijden: sjabloon.hideTripPreviews(); begin()
        case .er: sessie?.finishTrip(); sessie = nil; melding("Je bent er")
        case .fout(let t): melding(t)
        case .uit: sjabloon.hideTripPreviews(); if oud != .er { sessie?.cancelTrip() }; sessie = nil; stap = -1
        case .zoeken: break
        }
    }
    private func begin() { guard sessie == nil, let t = reis() else { return }; stap = -1; sessie = sjabloon.startNavigationSession(for: t) }
    private func melding(_ t: String) {
        guard regelaar.presentedTemplate == nil else { return }
        regelaar.presentTemplate(CPAlertTemplate(titleVariants: [t], actions: [CPAlertAction(title: "Oké", style: .default) { [weak self] _ in self?.regelaar.dismissTemplate(animated: true) { _, _ in }; self?.rit.stop() }]), animated: true) { _, _ in }
    }
    private func toon(_ v: Rit.Voorstel) {
        let ja = CPAlertAction(title: v.ja, style: .default) { [weak self] _ in self?.rit.neemVoorstel() }, nee = CPAlertAction(title: "Blijf", style: .cancel) { [weak self] _ in self?.rit.wijsAf() }
        sjabloon.present(navigationAlert: CPNavigationAlert(titleVariants: [v.kop], subtitleVariants: [v.tekst], image: UIImage(systemName: v.soort == .vol ? "bolt.slash.fill" : "arrow.triangle.branch"), primaryAction: ja, secondaryAction: nee, duration: 20), animated: true)
    }

    // MARK: CPMapTemplateDelegate

    nonisolated func mapTemplate(_ t: CPMapTemplate, selectedPreviewFor trip: CPTrip, using r: CPRouteChoice) { let i = r.userInfo as? Int ?? 0; Task { @MainActor in Rit.shared.keuze = i } }
    nonisolated func mapTemplate(_ t: CPMapTemplate, startedTrip trip: CPTrip, using r: CPRouteChoice) { let i = r.userInfo as? Int ?? 0; Task { @MainActor in Rit.shared.keuze = i; Rit.shared.start() } }
    nonisolated func mapTemplateDidCancelNavigation(_ t: CPMapTemplate) { Task { @MainActor in Rit.shared.stop() } }
    nonisolated func mapTemplate(_ t: CPMapTemplate, displayStyleFor m: CPManeuver) -> CPManeuverDisplayStyle { MainActor.assumeIsolated { m === stroken ? .symbolOnly : [] } }
    nonisolated func mapTemplate(_ t: CPMapTemplate, shouldShowNotificationFor m: CPManeuver) -> Bool { true }
}
