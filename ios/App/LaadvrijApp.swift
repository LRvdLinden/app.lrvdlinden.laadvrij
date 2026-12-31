import SwiftUI

@main
struct LaadvrijApp: App {
    @UIApplicationDelegateAdaptor(AppDelegate.self) private var delegate
    @AppStorage("ui.weergave") private var weergave: AppearanceSetting = .system
    @State private var staat = Staat.shared
    init() { SnelStart.start() }

    var body: some Scene {
        WindowGroup {
            Hoofd()
                .environment(staat)
                .tint(Theme.accent)
                .preferredColorScheme(weergave.colorScheme)
        }
    }
}

enum AppearanceSetting: String, CaseIterable, Identifiable {
    case system, light, dark
    var id: String { rawValue }
    var label: LocalizedStringKey { switch self { case .system: "Automatisch"; case .light: "Licht"; case .dark: "Donker" } }
    var colorScheme: ColorScheme? { switch self { case .system: nil; case .light: .light; case .dark: .dark } }
}

struct Hoofd: View {
    @Environment(Staat.self) private var staat
    @Environment(\.scenePhase) private var fase
    @AppStorage("onboarding.done") private var klaar = false
    @State private var splash = true
    @State private var onderbroken: BewaardeRit?
    #if DEBUG
    private let demo = Demo.scherm != nil
    #else
    private let demo = false
    #endif

    var body: some View {
        @Bindable var staat = staat
        ZStack {
            TabView(selection: $staat.tab) {
                MijnPaal().tabItem { Label("Mijn paal", systemImage: "ev.charger") }.tag(Tab.paal)
                KaartScherm().tabItem { Label("Kaart", systemImage: "map") }.tag(Tab.kaart)
                ReisScherm().tabItem { Label("Reis", systemImage: "point.topleft.down.to.point.bottomright.curvepath") }.tag(Tab.reis)
                MeldingenScherm().tabItem { Label("Meldingen", systemImage: "bell") }.tag(Tab.meldingen)
                Instellingen().tabItem { Label("Instellingen", systemImage: "gearshape") }.tag(Tab.instellingen)
            }
            .sensoryFeedback(.selection, trigger: staat.tab)
            if !klaar && !demo {
                Welkom { withAnimation { klaar = true }; if staat.favorieten.isEmpty { staat.tab = .kaart } }.transition(.opacity)
            }
            if Meerijden.shared.aan { MeerijdenScherm().transition(.move(edge: .bottom).combined(with: .opacity)).zIndex(1) }
            if Rit.shared.bezig { RitScherm().transition(.move(edge: .bottom).combined(with: .opacity)).zIndex(1) }
            if !Rit.shared.bezig, !Meerijden.shared.aan { VStack { Spacer(); BerichtBalk() }.padding(.bottom, 70).zIndex(2) }
            if splash { Splash().transition(.opacity) }
        }
        #if DEBUG
        .sheet(isPresented: Binding(get: { !splash && ["scan", "filter", "auto", "storing", "groepmaken", "naviinst", "naviinst2", "naviadres"].contains(Demo.scherm ?? "") }, set: { _ in })) {
            switch Demo.scherm {
            case "scan": ScanScherm()
            case "naviinst": NavigationStack { NaviInstellingenScherm(sluitbaar: true) }
            case "naviadres": NavigationStack { AdresInvoer(werk: false) }
            case "naviinst2": NavigationStack { NaviInstellingenScherm(sluitbaar: true).defaultScrollAnchor(.bottom) }
            case "filter": Filters()
            case "groepmaken": if let g = staat.groepen.first { GroepBewerken(groep: g, rond: g.palen.first) }
            case "auto": NavigationStack { AutoKeuze(sluitbaar: true) }
            default: if let p = staat.palen.first { StoringMelden(paal: p) }
            }
        }
        #endif
        .animation(.spring(duration: 0.45), value: Rit.shared.bezig).animation(.spring(duration: 0.45), value: Meerijden.shared.aan)
        .sheet(item: $staat.venster) { v in
            switch v {
            case .bestemming: Bestemming()
            case .melden: MeldScherm().presentationDetents([.large]).presentationCornerRadius(32)
            }
        }
        .alert("Verder met je rit?", isPresented: Binding(get: { onderbroken != nil }, set: { if !$0 { onderbroken = nil } }), presenting: onderbroken) { b in
            Button("Verder") { Rit.shared.verder(b) }
            Button("Stop de rit", role: .cancel) { Rit.bewaard = nil }
        } message: { b in Text("Je was onderweg naar \(b.doel.naam).") }
        #if DEBUG
        .task { DemoRit.start(Demo.scherm) }
        #endif
        .onChange(of: Rit.shared.bezig) { if Rit.shared.bezig { onderbroken = nil } }
        .onOpenURL { staat.open(url: $0) }
        .reviewPrompt(isCalm: klaar && !splash && !staat.bladOpen && !Rit.shared.bezig && !Meerijden.shared.aan && onderbroken == nil && staat.venster == nil)
        .task {
            try? await Task.sleep(for: .milliseconds(900))
            withAnimation(.easeOut(duration: 0.3)) { splash = false }
            #if DEBUG
            if let g = UserDefaults.standard.string(forKey: "geo").flatMap(URL.init(string:)) { staat.open(url: g) }
            #endif
            if !demo, klaar, !Rit.shared.bezig, !Meerijden.shared.aan { onderbroken = Rit.bewaard }
        }
        .task(id: fase) {
            guard fase == .active else { staat.locatie.stop(); return }
            if !demo { staat.locatie.start() }
            staat.stuur()
            await staat.blijfVers()
        }
    }
}

/// Sluit aan op het startscherm: de lamp van de paal springt van oranje op limoen.
private struct Splash: View {
    @State private var aan = false
    @Environment(\.accessibilityReduceMotion) private var rustig
    var body: some View {
        ZStack(alignment: .bottom) {
            Theme.paars
            UnevenRoundedRectangle(topLeadingRadius: 40, topTrailingRadius: 40, style: .continuous).fill(.white)
                .frame(width: 168, height: 420)
                .overlay(alignment: .top) {
                    VStack(spacing: 42) {
                        Capsule().fill(Theme.paars).frame(width: 100, height: 22)
                        Circle().fill(Theme.paars).frame(width: 104, height: 104)
                            .overlay(Circle().fill(aan ? Theme.limoen : Theme.oranje).frame(width: 50, height: 50).scaleEffect(aan ? 1 : 0.7))
                    }.padding(.top, 40)
                }
                .offset(y: aan || rustig ? 0 : 60)
        }
        .ignoresSafeArea()
        .accessibilityHidden(true)
        .onAppear { withAnimation(.spring(duration: 0.55, bounce: 0.4)) { aan = true } }
    }
}
