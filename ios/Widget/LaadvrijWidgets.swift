import SwiftUI
import WidgetKit

@main
struct LaadvrijWidgets: WidgetBundle {
    var body: some Widget {
        PaalWidget()
        WachtActiviteit()
        RitActiviteitWidget()
        if #available(iOS 18.0, *) {
            NaarHuisKnop()
            LaadpaalKnop()
            MeldKnop()
            MeerijdKnop()
        }
    }
}
