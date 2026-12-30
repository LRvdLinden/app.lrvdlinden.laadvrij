import UIKit
import UserNotifications

@MainActor
enum Push {
    static var token: String? { Winkel.d.string(forKey: "push.token") }
    #if DEBUG
    static let omgeving = "sandbox"
    #else
    static let omgeving = "production"
    #endif

    private static let opties: UNAuthorizationOptions = [.alert, .sound, .badge, .carPlay]
    /// Alleen meldingen met deze categorie in `aps.category` komen op het scherm van de auto.
    static let categorie = UNNotificationCategory(identifier: "laadpaal", actions: [], intentIdentifiers: [], options: .allowInCarPlay)
    static func mag() async -> Bool { await UNUserNotificationCenter.current().notificationSettings().authorizationStatus == .authorized }

    /// Vraagt pas toestemming als iemand een melding aanzet.
    static func vraag() async -> Bool {
        let c = UNUserNotificationCenter.current()
        switch await c.notificationSettings().authorizationStatus {
        case .notDetermined: guard (try? await c.requestAuthorization(options: opties)) == true else { return false }
        case .denied: return false
        default: _ = try? await c.requestAuthorization(options: opties)   // vraagt niets meer, voegt CarPlay toe bij wie al ja zei
        }
        UIApplication.shared.registerForRemoteNotifications()
        return true
    }
    static func herinner() async { if await UNUserNotificationCenter.current().notificationSettings().authorizationStatus == .authorized { UIApplication.shared.registerForRemoteNotifications() } }

    private struct Versie: Encodable { let token, platform, env, version, build, locale: String }
    /// Voor een melding als er een nieuwe versie in de App Store staat; hooguit één keer per dag en per versie.
    static func meldVersie() async {
        guard let token else { return }
        let i = Bundle.main.infoDictionary ?? [:], v = i["CFBundleShortVersionString"] as? String ?? "", b = i["CFBundleVersion"] as? String ?? ""
        let merk = "\(v)-\(b)-\(token.suffix(8))-\(Int(Date.now.timeIntervalSince1970 / 86_400))"
        guard Winkel.d.string(forKey: "push.versie") != merk else { return }
        if await Net.stuur("apple/register", Versie(token: token, platform: UIDevice.current.userInterfaceIdiom == .pad ? "ipados" : "ios", env: omgeving, version: v, build: b, locale: Locale.current.identifier(.bcp47))) { Winkel.d.set(merk, forKey: "push.versie") }
    }
}

final class AppDelegate: NSObject, UIApplicationDelegate, UNUserNotificationCenterDelegate {
    func application(_ a: UIApplication, didFinishLaunchingWithOptions o: [UIApplication.LaunchOptionsKey: Any]? = nil) -> Bool {
        UNUserNotificationCenter.current().delegate = self
        UNUserNotificationCenter.current().setNotificationCategories([Push.categorie])
        Task { @MainActor in await Push.herinner(); Staat.shared.hervatActiviteit() }
        return true
    }
    func application(_ a: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken t: Data) {
        Winkel.d.set(t.map { String(format: "%02x", $0) }.joined(), forKey: "push.token")
        Task { @MainActor in Staat.shared.stuur() }
    }
    func application(_ a: UIApplication, didFailToRegisterForRemoteNotificationsWithError e: Error) {}

    func userNotificationCenter(_ c: UNUserNotificationCenter, willPresent n: UNNotification) async -> UNNotificationPresentationOptions {
        await Staat.shared.ververs(); await Staat.shared.stuurNu()
        return [.banner, .sound, .list]
    }
    func userNotificationCenter(_ c: UNUserNotificationCenter, didReceive r: UNNotificationResponse) async {
        guard let s = r.notification.request.content.userInfo["url"] as? String, let u = URL(string: s) else { return }
        await MainActor.run { if u.scheme == "laadvrij" { Staat.shared.open(url: u) } else { UIApplication.shared.open(u) } }
    }
}
