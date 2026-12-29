import SwiftUI
#if canImport(UIKit)
import UIKit
#endif

extension Color {
    init(light: UInt32, dark: UInt32) {
        func rgb(_ hex: UInt32) -> (CGFloat, CGFloat, CGFloat) {
            (CGFloat((hex >> 16) & 0xFF) / 255, CGFloat((hex >> 8) & 0xFF) / 255, CGFloat(hex & 0xFF) / 255)
        }
        let (lr, lg, lb) = rgb(light), (dr, dg, db) = rgb(dark)
        #if os(watchOS)
        _ = (lr, lg, lb)   // watchOS is altijd donker
        self.init(red: dr, green: dg, blue: db)
        #else
        self.init(UIColor { $0.userInterfaceStyle == .dark
            ? UIColor(red: dr, green: dg, blue: db, alpha: 1)
            : UIColor(red: lr, green: lg, blue: lb, alpha: 1) })
        #endif
    }
    init(vast hex: UInt32) { self.init(red: Double((hex >> 16) & 0xFF) / 255, green: Double((hex >> 8) & 0xFF) / 255, blue: Double(hex & 0xFF) / 255) }
}

/// Huisstijl van Laadvrij: paars met limoen, bezet is warm oranje.
enum Theme {
    static let paars = Color(vast: 0x5B2CC9), limoen = Color(vast: 0xCDF24E), inkt = Color(vast: 0x1C1533)
    static let oranje = Color(vast: 0xFF9A4D), bruin = Color(vast: 0x9A3F00)
    static let accent = Color(light: 0x5B2CC9, dark: 0xB79CF7)
    static let knop = Color(light: 0x5B2CC9, dark: 0xCDF24E), opKnop = Color(light: 0xFFFFFF, dark: 0x1C1533)
    static let grond = Color(light: 0xF6F4FB, dark: 0x120C24), vlak = Color(light: 0xFFFFFF, dark: 0x201838)
    static let tekst = Color(light: 0x1C1533, dark: 0xF3F0FB), grijs = Color(light: 0x5C5670, dark: 0xB4ACC9), lijn = Color(light: 0xE3DEEF, dark: 0x352B52)
    static let vrijVlak = Color(light: 0xE2D8FB, dark: 0x3A2280), vrijGrond = Color(light: 0xC9BAF3, dark: 0x2A1863), vrijTekst = Color(light: 0x5B2CC9, dark: 0xCDF24E), vrijKlein = Color(light: 0x3B2A6B, dark: 0xE2D8FB)
    static let bezetVlak = Color(light: 0xFFE6D1, dark: 0x4A2A12), bezetGrond = Color(light: 0xF7CDAA, dark: 0x351C0A), bezetTekst = Color(light: 0x9A3F00, dark: 0xFFB27A), bezetKlein = Color(light: 0x5C3413, dark: 0xE9C6A9)
    static let kast = Color(light: 0x1C1533, dark: 0x0D0819), kabel = Color(light: 0x9A3F00, dark: 0xD9732B)
}

extension Font {
    static func groot(_ maat: CGFloat, _ stijl: Font.TextStyle = .title) -> Font { .custom("BricolageLaadvrij-Bold", size: maat, relativeTo: stijl) }
}

/// De paal uit het ontwerp: de kabels schieten los en het lampje wordt limoen zodra er een plek vrij is.
struct PaalBeeld: View {
    let vrij: Int
    let totaal: Int
    private var vast: Int { max(0, totaal - vrij) }
    private var twee: Bool { totaal != 1 }

    var body: some View {
        GeometryReader { g in
            let s = g.size.height / 392
            ZStack(alignment: .topLeading) {
                RoundedRectangle(cornerRadius: 24, style: .continuous).fill(Theme.kast).frame(width: 112, height: 296).offset(x: 64, y: 64)
                Capsule().fill(vrij > 0 ? Theme.limoen : Theme.oranje).frame(width: 80, height: 12).offset(x: 80, y: 82)
                if twee {
                    kabel(94, links: true, vast: vast >= 1); kabel(146, links: false, vast: vrij == 0 && vast > 1)
                } else { kabel(120, links: true, vast: vast == 1) }
            }
            .frame(width: 220, height: 392, alignment: .topLeading)
            .scaleEffect(s, anchor: .topLeading)
            .offset(x: g.size.width - 220 * s)
        }
        .animation(.spring(duration: 0.8, bounce: 0.25), value: vrij)
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(standTekst(vrij, totaal))
    }

    @ViewBuilder private func kabel(_ x: CGFloat, links: Bool, vast: Bool) -> some View {
        Kabel(x: x, links: links).trim(from: vast ? 0 : 1, to: 1).stroke(Theme.kabel, style: StrokeStyle(lineWidth: 11, lineCap: .round)).opacity(vast ? 1 : 0)
        ZStack {
            Circle().fill(vast ? Theme.oranje : Theme.limoen).frame(width: 42, height: 42)
            if vast { RoundedRectangle(cornerRadius: 8).fill(Theme.kabel).frame(width: 18, height: 30).offset(y: 7) }
            else {
                Circle().fill(Theme.kast).frame(width: 28, height: 28)
                ForEach(0..<7, id: \.self) { i in
                    let p: [(CGFloat, CGFloat)] = [(-4, -6.5), (4, -6.5), (-8, 0), (0, 0), (8, 0), (-4, 6.5), (4, 6.5)]
                    Circle().fill(Theme.limoen).frame(width: 4.4, height: 4.4).offset(x: p[i].0, y: p[i].1)
                }
            }
        }
        .frame(width: 42, height: 42).offset(x: x - 21, y: 137)
    }

    private struct Kabel: Shape {
        let x: CGFloat; let links: Bool
        func path(in r: CGRect) -> Path {
            Path { p in
                p.move(to: CGPoint(x: x, y: 172))
                if links {
                    p.addCurve(to: CGPoint(x: 34, y: 300), control1: CGPoint(x: 60, y: 190), control2: CGPoint(x: 30, y: 230))
                    p.addCurve(to: CGPoint(x: 0, y: 358), control1: CGPoint(x: 36, y: 340), control2: CGPoint(x: 20, y: 356))
                } else {
                    p.addCurve(to: CGPoint(x: 198, y: 296), control1: CGPoint(x: 190, y: 190), control2: CGPoint(x: 204, y: 236))
                    p.addCurve(to: CGPoint(x: 220, y: 358), control1: CGPoint(x: 195, y: 334), control2: CGPoint(x: 206, y: 354))
                }
            }
        }
    }
}
