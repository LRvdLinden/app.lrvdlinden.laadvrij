# Laadvrij voor Homey

Homey Pro-app (SDK 3) `app.lrvdlinden.laadvrij`. Niet gepubliceerd; publiceren alleen na akkoord van Léon.

- Teksten in 13 talen, manifest, Flowkaarten en README's: `scripts/teksten.py`. App settings: `scripts/instellingen.py`. Widgets: `scripts/widgets.py`, widgetvoorbeelden: `scripts/voorbeelden.py`. Die bestanden niet met de hand wijzigen.
- App Store-link: vul `APP_STORE` in `scripts/instellingen.py` in, dan verdwijnt "Binnenkort".
- De kaart-widget toont Apple Kaarten via `website/homey/kaart/`; de sleutel komt van `GET /beheer/api/mapkit` (secrets MAPKITJS_KEY_ID en MAPKITJS_P8_CERT). Zonder sleutel toont de widget een lijst.
- Controle: `npm test` en `npx homey app validate --level publish`. Proberen: `npx homey app run` of `npx homey app install`.
