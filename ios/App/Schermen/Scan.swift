import AVFoundation
import SwiftUI
import VisionKit

/// Scan de QR-code of het nummer op een paal, of typ het nummer over.
struct ScanScherm: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    @State private var nummer = ""
    @State private var bezig = false
    @State private var fout: String?
    @State private var keuze: [Gevonden] = []
    @State private var gehad: Set<String> = []
    @State private var kan = false
    @FocusState private var typt: Bool

    var body: some View {
        NavigationStack {
            ScrollView {
                VStack(alignment: .leading, spacing: 16) {
                    camera.frame(height: 300).frame(maxWidth: .infinity).background(Theme.inkt).clipShape(RoundedRectangle(cornerRadius: 26, style: .continuous))
                    VStack(alignment: .leading, spacing: 10) {
                        Text("Of typ het paalnummer").font(.headline)
                        HStack(spacing: 10) {
                            TextField("Paalnummer", text: $nummer, prompt: Text(verbatim: "Bijvoorbeeld LC7265")).focused($typt).textInputAutocapitalization(.characters).autocorrectionDisabled().submitLabel(.search).onSubmit { zoek(nummer) }
                                .padding(.horizontal, 14).frame(minHeight: 50).background(Theme.grond, in: RoundedRectangle(cornerRadius: 14, style: .continuous))
                            Button { zoek(nummer) } label: { if bezig { ProgressView() } else { Text("Zoek").font(.headline) } }
                                .frame(minWidth: 76, minHeight: 50).foregroundStyle(Theme.opKnop).background(Theme.knop, in: RoundedRectangle(cornerRadius: 14, style: .continuous))
                                .disabled(bezig || nummer.trimmingCharacters(in: .whitespaces).count < 4)
                        }
                        Text("Het nummer staat meestal bij de QR-code of onder het scherm van de paal.").font(.subheadline).foregroundStyle(Theme.grijs)
                    }.vak()
                    if let fout { Label(fout, systemImage: "exclamationmark.circle").foregroundStyle(Theme.bezetTekst).padding(14).frame(maxWidth: .infinity, alignment: .leading).background(Theme.bezetVlak, in: RoundedRectangle(cornerRadius: 18, style: .continuous)) }
                    if !keuze.isEmpty {
                        VStack(alignment: .leading, spacing: 4) {
                            Text("Welke paal bedoel je?").font(.headline).padding(.bottom, 4)
                            ForEach(keuze) { g in
                                Button { open(g) } label: {
                                    HStack {
                                        VStack(alignment: .leading) { Text(g.naam).fontWeight(.semibold); Text([g.aanbieder, staat.locatie.meters(g.lat, g.lon).map(afstand) ?? ""].filter { !$0.isEmpty }.joined(separator: ", ")).font(.subheadline).foregroundStyle(Theme.grijs) }
                                        Spacer(); Image(systemName: "chevron.right").foregroundStyle(Theme.grijs)
                                    }.frame(minHeight: 50).contentShape(Rectangle())
                                }.buttonStyle(.plain)
                            }
                        }.vak()
                    }
                }.padding(18).frame(maxWidth: 640).frame(maxWidth: .infinity)
            }
            .scrollDismissesKeyboard(.interactively).foregroundStyle(Theme.tekst).background(Theme.grond.ignoresSafeArea())
            .navigationTitle("Paal zoeken").navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Sluiten") { weg() } } }
        }
        .task { await vraagCamera() }
        .sensoryFeedback(.success, trigger: keuze) { _, n in !n.isEmpty }
    }

    @ViewBuilder private var camera: some View {
        if kan {
            Scanner { zoek($0, automatisch: true) }
                .overlay(alignment: .bottom) { Text("Richt op de QR-code of het nummer").font(.subheadline.weight(.semibold)).foregroundStyle(.white).padding(.horizontal, 14).padding(.vertical, 8).background(.black.opacity(0.55), in: Capsule()).padding(14) }
        } else {
            VStack(spacing: 12) {
                Image(systemName: "qrcode.viewfinder").font(.system(size: 54)).foregroundStyle(Theme.limoen)
                Text("De camera is niet beschikbaar").font(.headline)
                Button("Geef toegang bij Instellingen") { UIApplication.shared.open(URL(string: UIApplication.openSettingsURLString)!) }.font(.subheadline.weight(.semibold)).tint(Theme.limoen).frame(minHeight: 44)
            }.foregroundStyle(.white).padding()
        }
    }
    private func vraagCamera() async {
        guard DataScannerViewController.isSupported else { return }
        kan = await AVCaptureDevice.requestAccess(for: .video) && DataScannerViewController.isAvailable
    }
    private func zoek(_ t: String, automatisch: Bool = false) {
        let t = t.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !bezig, t.count >= 4, !automatisch || !gehad.contains(t) else { return }
        gehad.insert(t); fout = nil; keuze = []; if !automatisch { typt = false }
        if let u = URL(string: t), let p = Plek(url: u) { weg(); staat.open(p); return }
        bezig = true
        Task {
            defer { bezig = false }
            do {
                let l = try await Net.paal(code: t)
                if l.count == 1 { open(l[0]) } else if l.isEmpty { fout = String(localized: "Deze paal kennen we niet. Controleer het nummer, of zoek de paal op de kaart.") } else { keuze = l }
            } catch let e as NetFout where e.code == 503 { fout = String(localized: "De lijst met paalnummers wordt nog gemaakt. Probeer het over een paar minuten opnieuw."); gehad.remove(t) }
            catch { fout = String(localized: "Geen verbinding. Probeer het opnieuw."); gehad.remove(t) }
        }
    }
    private func open(_ g: Gevonden) { weg(); staat.open(g.plek) }
}

private struct Scanner: UIViewControllerRepresentable {
    let gevonden: (String) -> Void
    func makeCoordinator() -> Regelaar { Regelaar(gevonden) }
    func makeUIViewController(context: Context) -> DataScannerViewController {
        let v = DataScannerViewController(recognizedDataTypes: [.barcode(symbologies: [.qr, .dataMatrix]), .text()], qualityLevel: .balanced, isHighFrameRateTrackingEnabled: false, isGuidanceEnabled: false, isHighlightingEnabled: true)
        v.delegate = context.coordinator
        return v
    }
    func updateUIViewController(_ v: DataScannerViewController, context: Context) { context.coordinator.gevonden = gevonden; if !v.isScanning { try? v.startScanning() } }
    static func dismantleUIViewController(_ v: DataScannerViewController, coordinator: Regelaar) { v.stopScanning() }

    final class Regelaar: NSObject, DataScannerViewControllerDelegate {
        var gevonden: (String) -> Void
        init(_ g: @escaping (String) -> Void) { gevonden = g }
        func dataScanner(_ s: DataScannerViewController, didAdd l: [RecognizedItem], allItems: [RecognizedItem]) {
            for i in l {
                switch i {
                case .barcode(let b): if let t = b.payloadStringValue { gevonden(t); return }
                case .text(let t):
                    // alleen wat er echt uitziet als een EVSE-nummer; andere tekst kun je aantikken
                    if let r = t.transcript.range(of: #"\b[A-Z]{2}\*[A-Z0-9]{3}\*E[A-Z0-9*]{3,}"#, options: .regularExpression) { gevonden(String(t.transcript[r])); return }
                @unknown default: break
                }
            }
        }
        func dataScanner(_ s: DataScannerViewController, didTapOn i: RecognizedItem) {
            switch i { case .barcode(let b): if let t = b.payloadStringValue { gevonden(t) }; case .text(let t): gevonden(t.transcript); @unknown default: break }
        }
    }
}

// MARK: Storingen

struct StoringRegel: View {
    let storing: Storing
    var body: some View {
        VStack(alignment: .leading, spacing: 4) {
            if storing.defect > 0 { Label(storing.defect == 1 ? "1 laadpunt is defect volgens de aanbieder" : "\(storing.defect) laadpunten zijn defect volgens de aanbieder", systemImage: "bolt.slash") }
            if storing.n > 0 {
                Label { VStack(alignment: .leading) { Text(storing.n == 1 ? "1 melding: \(soort)" : "\(storing.n) meldingen, als laatste: \(soort)"); Text(Date(timeIntervalSince1970: TimeInterval(storing.at)), format: .relative(presentation: .named)).font(.footnote) } } icon: { Image(systemName: "exclamationmark.bubble") }
            }
        }
        .environment(\.locale, nederlands)
        .font(.subheadline.weight(.semibold)).foregroundStyle(Theme.bezetTekst).padding(14).frame(maxWidth: .infinity, alignment: .leading)
        .background(Theme.bezetVlak, in: RoundedRectangle(cornerRadius: 16, style: .continuous)).accessibilityElement(children: .combine)
    }
    private var soort: String { (StoringSoort(rawValue: storing.soort)?.naam ?? String(localized: "storing")).lowercased() }
}

struct StoringMelden: View {
    @Environment(Staat.self) private var staat
    @Environment(\.dismiss) private var weg
    let paal: Paal
    @State private var bezig: StoringSoort?
    @State private var klaar = false
    @State private var fout = false
    var body: some View {
        NavigationStack {
            List {
                if klaar {
                    Section { Label("Bedankt, je melding staat erbij.", systemImage: "checkmark.circle.fill").font(.headline).foregroundStyle(Theme.accent).padding(.vertical, 8) }
                } else {
                    Section {
                        ForEach(StoringSoort.allCases) { s in
                            Button { stuur(s) } label: { HStack { Label(s.naam, systemImage: s.icoon).foregroundStyle(Theme.tekst); Spacer(); if bezig == s { ProgressView() } }.frame(minHeight: 34).contentShape(Rectangle()) }.disabled(bezig != nil)
                        }
                    } header: { Text("Wat is er met \(paal.naam)?").textCase(nil) } footer: { if fout { Text("Je melding is niet verstuurd. Probeer het opnieuw.").foregroundStyle(Theme.bezetTekst) } }
                }
                Section { Text("Je melding is zichtbaar voor andere gebruikers van Laadvrij. We geven hem niet door aan de aanbieder van de paal. Zit je kabel vast of is het gevaarlijk? Bel dan het nummer op de paal.").font(.subheadline).foregroundStyle(Theme.grijs) }.listRowBackground(Color.clear)
            }
            .scrollContentBackground(.hidden).background(Theme.grond).navigationTitle("Storing melden").navigationBarTitleDisplayMode(.inline)
            .toolbar { ToolbarItem(placement: .cancellationAction) { Button("Sluiten") { weg() } } }
        }
        .presentationDetents([.large]).presentationCornerRadius(32).sensoryFeedback(.success, trigger: klaar)
    }
    private func stuur(_ s: StoringSoort) {
        bezig = s; fout = false
        Task { let ok = await staat.meld(s, bij: paal); bezig = nil; withAnimation { klaar = ok; fout = !ok } }
    }
}
