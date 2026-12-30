import CoreLocation

/// Rijden zonder route: alleen waarschuwingen. Wordt nog uitgewerkt.
@MainActor @Observable
final class Meerijden {
    static let shared = Meerijden()
    private(set) var aan = false
    private(set) var straks: NaviMelding?
    func start() { aan = true }
    func stop() { aan = false }
}
