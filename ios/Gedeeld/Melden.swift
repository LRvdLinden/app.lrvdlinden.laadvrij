import Foundation

/// Wat je onderweg kunt melden. De server kent alleen deze codes. Een flitser is een snelheidscontrole, nooit een alcoholcontrole.
enum MeldSoort: String, Codable, CaseIterable, Identifiable, Sendable {
    case flitser, file, ongeval, pech, obstakel, zicht, glad
    var id: String { rawValue }
    var naam: String {
        switch self {
        case .flitser: String(localized: "Flitser"); case .file: String(localized: "File"); case .ongeval: String(localized: "Ongeval"); case .pech: String(localized: "Stilstaande auto")
        case .obstakel: String(localized: "Iets op de weg"); case .zicht: String(localized: "Slecht zicht"); case .glad: String(localized: "Glad")
        }
    }
    var symbool: String {
        switch self {
        case .flitser: "camera.fill"; case .file: "car.2.fill"; case .ongeval: "car.side.rear.and.collision.and.car.side.front"; case .pech: "car.side.fill"
        case .obstakel: "exclamationmark.triangle.fill"; case .zicht: "cloud.fog.fill"; case .glad: "snowflake"
        }
    }
}
