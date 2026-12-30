import SwiftUI

/// Nu, vertrek om of aankomst om, met een herinnering op tijd.
struct VertrekScherm: View {
    @Environment(\.dismiss) private var dicht
    @Binding var wanneer: Wanneer
    @Binding var tijd: Date
    /// Reistijd van de gekozen route in seconden, met laden.
    let duur: Int
    @State private var gezet = Vertrek.gepland
    @State private var geweigerd = false
    private let rit = Rit.shared
    var vertrek: Date { wanneer == .aankomst ? tijd.addingTimeInterval(-Double(duur)) : wanneer == .vertrek ? tijd : .now }
    private var kan: Bool { vertrek.timeIntervalSinceNow > Vertrek.vooraf }

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    Picker("Wanneer", selection: $wanneer) { ForEach(Wanneer.allCases) { Text($0.naam).tag($0) } }.pickerStyle(.segmented)
                    if wanneer != .nu { DatePicker(wanneer.naam, selection: $tijd, in: Date.now..., displayedComponents: [.date, .hourAndMinute]).environment(\.locale, nederlands).vak() }
                    VStack(alignment: .leading, spacing: 4) {
                        Text(samenvatting).font(.groot(24, .title2))
                        Text(vertrek < .now.addingTimeInterval(-60) ? "Dat red je niet meer. Kies een latere tijd." : "Een schatting met het verkeer van nu.").font(.subheadline).foregroundStyle(vertrek < .now.addingTimeInterval(-60) ? Theme.bezetTekst : Theme.grijs)
                    }.vak()
                    if wanneer != .nu {
                        Button { zet() } label: { Label("Herinner mij om \(Vertrek.tijd(vertrek.addingTimeInterval(-Vertrek.vooraf)))", systemImage: "bell.fill") }.buttonStyle(Knop()).disabled(!kan)
                        if !kan, vertrek > .now { Text("Je vertrekt al binnen 10 minuten, een herinnering is niet meer nodig.").font(.subheadline).foregroundStyle(Theme.grijs) }
                    }
                    if let g = gezet, g.vertrek > .now {
                        HStack { Label("Herinnering voor \(g.doel.naam), vertrek \(Vertrek.tijd(g.vertrek))", systemImage: "checkmark.circle.fill").font(.subheadline.weight(.semibold)).foregroundStyle(Theme.vrijTekst); Spacer(); Button("Wis") { Vertrek.vergeet(); withAnimation { gezet = nil } }.frame(minWidth: 44, minHeight: 44) }.vak()
                    }
                }.padding(16)
            }
            .foregroundStyle(Theme.tekst).background(Theme.grond.ignoresSafeArea()).navigationTitle("Vertrekken").navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .confirmationAction) { Button("Klaar") { dicht() } } }
            .onChange(of: wanneer) { oud, nieuw in if oud == .nu { tijd = Self.kwartier(nieuw == .aankomst ? Date.now.addingTimeInterval(Double(duur) + 1800) : Date.now.addingTimeInterval(1800)) } }
            .alert("Meldingen staan uit", isPresented: $geweigerd) {
                Button("Open Instellingen") { UIApplication.shared.open(URL(string: UIApplication.openNotificationSettingsURLString)!) }
                Button("Niet nu", role: .cancel) {}
            } message: { Text("Zet meldingen voor Laadvrij aan in Instellingen, dan kunnen we je herinneren.") }
        }
    }
    private var samenvatting: String {
        let a = Vertrek.tijd(vertrek.addingTimeInterval(Double(duur)))
        return wanneer == .nu ? "Vertrek je nu, dan ben je er om \(a)" : "Vertrek om \(Vertrek.tijd(vertrek)) om er om \(a) te zijn"
    }
    static func kwartier(_ d: Date) -> Date { Date(timeIntervalSinceReferenceDate: (d.timeIntervalSinceReferenceDate / 900).rounded(.up) * 900) }
    private func zet() {
        guard let d = rit.doel else { return }
        let g = GeplandeRit(doel: d, stops: rit.eigenStops.map(\.plek), vervoer: rit.vervoer, vertrek: vertrek)
        Task { if await Vertrek.herinner(g, aankomst: g.vertrek.addingTimeInterval(Double(duur))) { withAnimation { gezet = g } } else { geweigerd = true } }
    }
}
