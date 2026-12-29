# Laadvrij

Een melding zodra er een plek vrijkomt bij jouw openbare laadpaal. Voor iPhone, iPad, Apple Watch en Android.

| Map | Wat |
| --- | --- |
| `ios/` | Xcode-project: app, widgets met Live Activity, Apple Watch |
| `android/` | Android-app (Kotlin, Compose) |
| `website/` | laadvrij.lrvdlinden.app, met `/beheer` |
| `beheer/` | tests, voorbeeldinstellingen en uitleg van het beheer |
| `design/` | app-icoon |
| `tools/` | bouwt de pagina's en deelafbeeldingen van de site |

## APK en website-ZIP maken
1. In `LRvdLinden/app.lrvdlinden.secrets`: Actions → **Android signing** → repo `LRvdLinden/app.lrvdlinden.laadvrij`.
2. Hier: Actions → **Android** → Run workflow. Het artifact *Laadvrij-website-met-APK* bevat de map `web/` met de ondertekende APK erin.

## Beheer
Zie `beheer/README.md`. Status en tarieven: Nationaal Dataportaal Wegverkeer (NDW). Kaart op Android: PDOK, Kadaster.

© PixelForges. Alle rechten voorbehouden.
