import Foundation

/// Zelfde vorm als in Routevrij (daar met vertalingen), zodat de bestanden voor borden en palen in beide apps gelijk blijven.
func tr(_ nl: String, _ x: Any...) -> String { x.enumerated().reduce(nl) { $0.replacingOccurrences(of: "%\($1.offset + 1)", with: "\($1.element)") } }
