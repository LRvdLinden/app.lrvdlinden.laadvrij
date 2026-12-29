#if os(iOS)
import ActivityKit
import Foundation

/// Live Activity tijdens het wachten. De server stuurt dezelfde velden mee in een pushbericht.
struct WachtAttributes: ActivityAttributes {
    struct ContentState: Codable, Hashable {
        var vrij: Int
        var totaal: Int
        var bijgewerkt: Int
        var tijd: Date { Date(timeIntervalSince1970: TimeInterval(bijgewerkt)) }
    }
    let plek: Plek
}
#endif
