import ActivityKit
import SwiftUI
import WidgetKit

/// Live Activity op het toegangsscherm en in de Dynamic Island, zolang je op een plek wacht.
struct WachtActiviteit: Widget {
    var body: some WidgetConfiguration {
        ActivityConfiguration(for: WachtAttributes.self) { c in
            Toegangsscherm(plek: c.attributes.plek, stand: c.state)
                .activityBackgroundTint(Theme.inkt)
                .activitySystemActionForegroundColor(Theme.limoen)
                .widgetURL(c.attributes.plek.url)
        } dynamicIsland: { c in
            let vrij = c.state.vrij > 0
            return DynamicIsland {
                DynamicIslandExpandedRegion(.leading) {
                    Label(c.attributes.plek.naam, systemImage: "ev.charger").font(.subheadline.weight(.semibold)).lineLimit(1).padding(.leading, 4)
                }
                DynamicIslandExpandedRegion(.trailing) {
                    Text(c.state.tijd, style: .time).font(.footnote).foregroundStyle(.secondary).padding(.trailing, 4)
                }
                DynamicIslandExpandedRegion(.bottom) {
                    VStack(alignment: .leading, spacing: 8) {
                        Text(Kop.lang(c.state)).font(.groot(26, .title)).foregroundStyle(vrij ? Theme.limoen : Color(vast: 0xFFB27A)).lineLimit(1).minimumScaleFactor(0.7)
                        Plekken(stand: c.state)
                    }
                    .frame(maxWidth: .infinity, alignment: .leading).padding(.horizontal, 4)
                }
            } compactLeading: {
                Image(systemName: "ev.charger").foregroundStyle(vrij ? Theme.limoen : Theme.oranje)
            } compactTrailing: {
                Text(Kop.kort(c.state)).font(.subheadline.bold()).foregroundStyle(vrij ? Theme.limoen : Theme.oranje)
            } minimal: {
                Image(systemName: vrij ? "checkmark.circle.fill" : "ev.charger").foregroundStyle(vrij ? Theme.limoen : Theme.oranje)
                    .accessibilityLabel(Kop.lang(c.state))
            }
            .widgetURL(c.attributes.plek.url)
            .keylineTint(vrij ? Theme.limoen : Theme.oranje)
        }
    }
}

private enum Kop {
    static func kort(_ s: WachtAttributes.ContentState) -> String { s.vrij > 0 ? String(localized: "\(s.vrij) vrij") : String(localized: "Bezet") }
    static func lang(_ s: WachtAttributes.ContentState) -> String {
        s.vrij == 1 ? String(localized: "1 plek vrij") : s.vrij > 1 ? String(localized: "\(s.vrij) plekken vrij") : String(localized: "Nog bezet")
    }
}

private struct Toegangsscherm: View {
    let plek: Plek
    let stand: WachtAttributes.ContentState

    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            HStack {
                Label(plek.naam, systemImage: "ev.charger").lineLimit(1)
                Spacer()
                HStack(spacing: 4) { Text("Stand van"); Text(stand.tijd, style: .time) }
            }
            .font(.subheadline).foregroundStyle(Color(vast: 0xC4BCD9))
            Text(Kop.lang(stand)).font(.groot(32, .largeTitle)).foregroundStyle(stand.vrij > 0 ? Theme.limoen : Color(vast: 0xFFB27A)).lineLimit(1).minimumScaleFactor(0.7)
            Plekken(stand: stand).padding(.top, 4)
        }
        .padding(16)
    }
}

/// Eén blokje: hoeveel plekken bezet en hoeveel vrij zijn. Welke kant vrij is, geeft de databron niet door.
private struct Plekken: View {
    let stand: WachtAttributes.ContentState
    private var bezet: Int { max(0, stand.totaal - stand.vrij) }

    var body: some View {
        HStack(spacing: 8) {
            if bezet > 0 { blok(String(localized: "\(bezet) bezet"), Color(vast: 0x4A2A12), Color(vast: 0xFFB27A)) }
            if stand.vrij > 0 { blok(String(localized: "\(stand.vrij) vrij"), Theme.limoen, Theme.inkt) }
        }
    }
    private func blok(_ t: String, _ vlak: Color, _ voor: Color) -> some View {
        Text(t).font(.subheadline.bold()).foregroundStyle(voor).frame(maxWidth: .infinity).padding(.vertical, 8).background(vlak, in: RoundedRectangle(cornerRadius: 12, style: .continuous))
    }
}
