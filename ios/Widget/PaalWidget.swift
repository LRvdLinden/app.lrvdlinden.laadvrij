import AppIntents
import SwiftUI
import WidgetKit

struct VerversIntent: AppIntent {
    static let title: LocalizedStringResource = "Ververs de stand"
    static let isDiscoverable = false
    func perform() async throws -> some IntentResult { .result() }   // na de intent vraagt WidgetKit zelf een nieuwe tijdlijn
}

struct PaalEntry: TimelineEntry {
    enum Toestand { case leeg, geenStand, stand(vrij: Int, totaal: Int) }
    let date: Date
    let plek: Plek?
    let toestand: Toestand

    static let voorbeeld = PaalEntry(date: .now, plek: Plek(id: "voorbeeld", naam: "Lindelaan 12", lat: 52.215, lon: 5.953), toestand: .stand(vrij: 1, totaal: 2))

    var vrij: Int { if case let .stand(v, _) = toestand { v } else { 0 } }
    var totaal: Int { if case let .stand(_, t) = toestand { t } else { 0 } }
    /// Bezet krijgt de warme kleuren; zonder stand blijft de widget paars.
    var bezet: Bool { if case let .stand(v, t) = toestand { v == 0 && t > 0 } else { false } }
    var kop: String {
        switch toestand {
        case .leeg: String(localized: "Kies je paal")
        case .geenStand: String(localized: "Geen stand")
        case let .stand(v, t): t == 0 ? String(localized: "Onbekend") : v > 0 ? String(localized: "\(v) vrij") : String(localized: "Bezet")
        }
    }
}

/// Een vaste paal of een groep, om in de widget te kiezen.
struct WidgetPaal: AppEntity {
    let id: String
    let naam: String
    let soort: String
    static let typeDisplayRepresentation: TypeDisplayRepresentation = "Laadpaal of groep"
    static let defaultQuery = WidgetPaalLijst()
    var displayRepresentation: DisplayRepresentation { DisplayRepresentation(title: "\(naam)", subtitle: "\(soort)") }

    static var alle: [WidgetPaal] {
        Winkel.groepen.map { WidgetPaal(id: $0.plek.id, naam: $0.naam, soort: String(localized: "Groep van \($0.palen.count) palen")) }
            + Winkel.favorieten.map { WidgetPaal(id: $0.id, naam: $0.naam, soort: String(localized: "Vaste paal")) }
    }
}
struct WidgetPaalLijst: EntityQuery {
    func entities(for ids: [String]) async throws -> [WidgetPaal] { WidgetPaal.alle.filter { ids.contains($0.id) } }
    func suggestedEntities() async throws -> [WidgetPaal] { WidgetPaal.alle }
}
struct KiesPaalIntent: WidgetConfigurationIntent {
    static let title: LocalizedStringResource = "Kies een paal of groep"
    static let description = IntentDescription("Kies welke laadpaal of groep de widget toont. Kies je niets, dan is dat je bovenste vaste paal.")
    @Parameter(title: "Laadpaal of groep") var paal: WidgetPaal?
}

struct PaalBron: AppIntentTimelineProvider {
    func placeholder(in context: Context) -> PaalEntry { .voorbeeld }
    func snapshot(for keuze: KiesPaalIntent, in context: Context) async -> PaalEntry {
        if context.isPreview, Winkel.favorieten.isEmpty, Winkel.groepen.isEmpty { return .voorbeeld }
        return await Self.haal(keuze.paal?.id)
    }
    func timeline(for keuze: KiesPaalIntent, in context: Context) async -> Timeline<PaalEntry> {
        Timeline(entries: [await Self.haal(keuze.paal?.id)], policy: .after(.now + 15 * 60))
    }
    /// Zonder keuze, of als de gekozen paal is verwijderd: de bovenste vaste paal, en anders de eerste groep.
    static func haal(_ id: String?) async -> PaalEntry {
        let fav = Winkel.favorieten, groepen = Winkel.groepen
        let f = fav.first { $0.id == id }
        let g = f == nil ? groepen.first { $0.plek.id == id } ?? (fav.isEmpty ? groepen.first : nil) : nil
        if let g {
            guard let s = try? await Net.stand(g.palen), let p = g.samen(s) else { return PaalEntry(date: .now, plek: g.plek, toestand: .geenStand) }
            return PaalEntry(date: .now, plek: g.plek, toestand: .stand(vrij: p.vrij, totaal: p.totaal))
        }
        guard let f = f ?? fav.first else { return PaalEntry(date: .now, plek: nil, toestand: .leeg) }
        guard let p = try? await Net.paal(f) else { return PaalEntry(date: .now, plek: f, toestand: .geenStand) }
        return PaalEntry(date: .now, plek: f, toestand: .stand(vrij: p.vrij, totaal: p.totaal))
    }
}

struct PaalWidget: Widget {
    var body: some WidgetConfiguration {
        AppIntentConfiguration(kind: "PaalWidget", intent: KiesPaalIntent.self, provider: PaalBron()) { PaalWidgetView(entry: $0) }
            .configurationDisplayName("Mijn paal")
            .description("Zie of er een plek vrij is bij je laadpaal of in je groep.")
            .supportedFamilies([.systemSmall, .systemMedium, .accessoryCircular, .accessoryRectangular, .accessoryInline])
    }
}

struct PaalWidgetView: View {
    let entry: PaalEntry
    @Environment(\.widgetFamily) private var soort

    private var vlak: Color { entry.bezet ? Theme.bezetVlak : Theme.paars }
    private var klein: Color { entry.bezet ? Theme.bezetKlein : Color(vast: 0xE2D8FB) }
    private var groot: Color { entry.bezet ? Theme.bezetTekst : Theme.limoen }
    private var naam: String { entry.plek?.naam ?? "Laadvrij" }

    var body: some View {
        inhoud
            .widgetURL(entry.plek?.url ?? URL(string: "laadvrij://open"))
            .containerBackground(for: .widget) { if Self.opSlot(soort) { Color.clear } else { vlak } }
    }
    private static func opSlot(_ f: WidgetFamily) -> Bool { [.accessoryCircular, .accessoryRectangular, .accessoryInline].contains(f) }

    @ViewBuilder private var inhoud: some View {
        switch soort {
        case .accessoryInline:
            Label("\(naam): \(entry.kop)", systemImage: "ev.charger")
        case .accessoryCircular:
            ZStack {
                AccessoryWidgetBackground()
                VStack(spacing: 0) {
                    Image(systemName: "ev.charger").font(.caption)
                    if case let .stand(v, _) = entry.toestand { Text(verbatim: "\(v)").font(.title2.bold()).widgetAccentable() } else { Text(verbatim: "?").font(.title2.bold()) }
                }
            }
            .accessibilityElement(children: .ignore)
            .accessibilityLabel(Text("\(naam): \(entry.kop)"))
        case .accessoryRectangular:
            VStack(alignment: .leading, spacing: 1) {
                Label(naam, systemImage: "ev.charger").font(.headline).lineLimit(1).widgetAccentable()
                Text(entry.kop).font(.title3.bold()).lineLimit(1)
                if entry.plek != nil { Text(onder).font(.caption).foregroundStyle(.secondary).lineLimit(1) }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
        case .systemMedium:
            HStack(spacing: 8) {
                tekst
                if case let .stand(v, t) = entry.toestand, t > 0 { PaalBeeld(vrij: v, totaal: t).frame(width: 96).padding(.vertical, -14).accessibilityHidden(true) }
            }
        default: tekst
        }
    }

    private var tekst: some View {
        VStack(alignment: .leading, spacing: 2) {
            Text(naam).font(.subheadline.weight(.semibold)).foregroundStyle(klein).lineLimit(1)
            Text(entry.kop).font(.groot(36, .largeTitle)).foregroundStyle(groot).minimumScaleFactor(0.5).lineLimit(1)
            Spacer(minLength: 4)
            HStack(alignment: .bottom) {
                Text(onder).font(.footnote).foregroundStyle(klein).lineLimit(2).minimumScaleFactor(0.8)
                Spacer(minLength: 4)
                if entry.plek != nil {
                    Button(intent: VerversIntent()) {
                        Image(systemName: "arrow.clockwise").font(.footnote.bold()).foregroundStyle(groot).frame(width: 32, height: 32).background(groot.opacity(0.16), in: Circle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel("Ververs de stand")
                }
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .topLeading)
    }

    private var onder: String {
        let t = entry.date.formatted(Date.FormatStyle(date: .omitted, time: .shortened).locale(nederlands))
        switch entry.toestand {
        case .leeg: return String(localized: "Tik om te beginnen")
        case .geenStand: return String(localized: "Geen verbinding om \(t)")
        case let .stand(_, n): return n == 1 ? String(localized: "van 1 plek, om \(t)") : String(localized: "van \(n) plekken, om \(t)")
        }
    }
}
