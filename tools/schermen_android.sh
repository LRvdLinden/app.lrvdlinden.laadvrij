#!/usr/bin/env bash
# Hoort bij .github/workflows/schermen-android.yml
P=app.lrvdlinden.laadvrij; mkdir -p uit; adb install -r -g android/app/build/outputs/apk/debug/app-debug.apk
adb logcat -c
neem() { adb shell am force-stop $P; adb shell am start -n $P/.DemoRitActivity --es scherm "$1" "${@:3}" > /dev/null; sleep "${WACHT:-16}"; adb exec-out screencap -p > "uit/$2.png"; adb shell pidof $P > /dev/null || echo "$2: app gestopt" | tee -a uit/verslag.txt; }
WACHT=30 neem navi navi
if [ -n "$SCHERMEN" ]; then for s in $SCHERMEN; do neem $s $s; done; adb logcat -d | grep -E "AndroidRuntime|Mbgl.* [EW] |FATAL" | tail -40 > uit/log.txt; exit 0; fi
for s in keuze laden stad kruis file rijstrook afslag rotonde vol heel drie stops bevestig traject flitspaal licht mee pauze er lopen; do neem $s $s; done
neem rijstrook rijstrook-donker --ez donker true; neem mee mee-donker --ez donker true; neem traject instellingen --ez instellingen true; neem traject melden --ez melden true
adb shell settings put system accelerometer_rotation 0; adb shell settings put system user_rotation 1; sleep 3
neem rijstrook liggend; neem rijstrook auto --ez auto true; neem heel auto-heel --ez auto true; neem tehard auto-traject --ez auto true; neem mee auto-mee --ez auto true
adb logcat -d | grep -E "AndroidRuntime|FATAL|Mbgl    :" | tail -60 > uit/log.txt
exit 0
