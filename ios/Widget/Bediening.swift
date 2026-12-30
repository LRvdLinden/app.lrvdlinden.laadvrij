import AppIntents
import SwiftUI
import WidgetKit

// Knoppen voor het Bedieningspaneel (iOS 18). Ze openen de app meteen op de goede plek.

@available(iOS 18.0, *)
struct NaarHuisKnop: ControlWidget {
    var body: some ControlWidgetConfiguration {
        StaticControlConfiguration(kind: "app.lrvdlinden.laadvrij.huis") { ControlWidgetButton(action: OpenSnel(.huis)) { Label("Naar huis", systemImage: "house.fill") } }
            .displayName("Naar huis").description("Zoekt de route naar huis.")
    }
}
@available(iOS 18.0, *)
struct LaadpaalKnop: ControlWidget {
    var body: some ControlWidgetConfiguration {
        StaticControlConfiguration(kind: "app.lrvdlinden.laadvrij.laden") { ControlWidgetButton(action: OpenSnel(.laden)) { Label("Vrije laadpaal zoeken", systemImage: "ev.charger") } }
            .displayName("Vrije laadpaal zoeken").description("Opent de kaart met laadpalen om je heen.")
    }
}
@available(iOS 18.0, *)
struct MeldKnop: ControlWidget {
    var body: some ControlWidgetConfiguration {
        StaticControlConfiguration(kind: "app.lrvdlinden.laadvrij.melden") { ControlWidgetButton(action: OpenSnel(.melden)) { Label("Meld verkeer", systemImage: "exclamationmark.bubble.fill") } }
            .displayName("Meld verkeer").description("Meld een file, ongeval of iets anders op de weg.")
    }
}
@available(iOS 18.0, *)
struct MeerijdKnop: ControlWidget {
    var body: some ControlWidgetConfiguration {
        StaticControlConfiguration(kind: "app.lrvdlinden.laadvrij.meerijden") { ControlWidgetButton(action: OpenSnel(.meerijden)) { Label("Meerijden", systemImage: "car.fill") } }
            .displayName("Meerijden").description("Waarschuwt je voor verkeer, ook zonder route.")
    }
}
