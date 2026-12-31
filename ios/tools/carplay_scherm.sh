#!/bin/bash
# Hulp voor de workflow Schermen CarPlay: opent het CarPlay-scherm van de simulator en legt het vast.
APP="$1"; B=app.lrvdlinden.laadvrij; mkdir -p uit; L=uit/verslag.txt; exec > >(tee "$L") 2>&1
codesign -d --entitlements - "$APP" | head -30; otool -s __TEXT __entitlements "$APP/Laadvrij" | head -3
T=$(xcrun simctl list devicetypes | grep -E '^iPhone 16 Pro \(' | tail -1 | sed -E 's/.*\((com[^)]*)\).*/\1/'); xcrun simctl list runtimes | grep '^iOS '
R=$(xcrun simctl list runtimes | grep "^iOS ${IOS:-}" | grep -v unavailable | tail -1 | grep -oE 'com\.apple\.CoreSimulator\.SimRuntime[^ ]*')
echo "$T $R"; ID=$(xcrun simctl create cp "$T" "$R"); xcrun simctl boot "$ID"; xcrun simctl bootstatus "$ID" -b > /dev/null
xcrun simctl spawn "$ID" defaults write -g AppleLanguages -array nl; xcrun simctl spawn "$ID" defaults write -g AppleLocale nl_NL
xcrun simctl install "$ID" "$APP"; xcrun simctl privacy "$ID" grant location $B; xcrun simctl privacy "$ID" grant microphone $B; xcrun simctl location "$ID" set 52.2138,5.9545
defaults write com.apple.CrashReporter DialogType none
defaults write com.apple.iphonesimulator CarPlayExtraOptions -bool YES
D=$(xcode-select -p); ls "$D/Applications"; open -a "$D/Applications/Simulator.app" --args -CurrentDeviceUDID "$ID" || open -a Simulator; sleep 25
menu() { osascript -e "tell application \"System Events\" to tell process \"Simulator\" to $1" 2>&1; }
osascript -e 'tell application "Simulator" to activate'; sleep 2
menu 'get name of every menu item of menu 1 of menu bar item "I/O" of menu bar 1'
M=$(menu 'get name of every menu item of menu 1 of menu bar item "I/O" of menu bar 1' | tr ',' '\n' | sed 's/^ *//' | grep -i "display" | head -1); echo "menu: $M"
menu "get name of every menu item of menu 1 of menu item \"$M\" of menu 1 of menu bar item \"I/O\" of menu bar 1"
K=$(menu "get name of every menu item of menu 1 of menu item \"$M\" of menu 1 of menu bar item \"I/O\" of menu bar 1" | tr ',' '\n' | sed 's/^ *//' | grep -i carplay | head -1); echo "keuze: $K"
xcrun simctl launch "$ID" $B -scherm navi -AppleLanguages "(nl)" -AppleLocale nl_NL; sleep 8
menu "click menu item \"$K\" of menu 1 of menu item \"$M\" of menu 1 of menu bar item \"I/O\" of menu bar 1"; sleep 4
menu 'click button "Run" of window "TV Out Extended Setup"'; sleep 25
menu 'get {name, position, size} of every window'
foto() { xcrun simctl io "$ID" screenshot --display=external "uit/$1.png" 2>&1 | tail -1; }
foto start; screencapture -x uit/mac.png
W=$(menu 'get name of every window' | tr ',' '\n' | sed 's/^ *//' | grep "CarPlay" | head -1); echo "venster: $W"
command -v cliclick > /dev/null || brew install cliclick > /dev/null 2>&1
cat > "$RUNNER_TEMP/lees.swift" <<'S'
import Foundation; import Vision
let r = VNRecognizeTextRequest(); r.recognitionLanguages = ["nl-NL", "en-US"]; r.usesLanguageCorrection = false
try VNImageRequestHandler(url: URL(fileURLWithPath: CommandLine.arguments[1])).perform([r])
for o in r.results ?? [] { let b = o.boundingBox; print(String(format: "%.3f %.3f", b.midX, 1 - b.midY), o.topCandidates(1).first?.string ?? "") }
S
swiftc -O "$RUNNER_TEMP/lees.swift" -o "$RUNNER_TEMP/lees" 2>&1 | grep error
# tik op een punt (0..1 van het CarPlay-scherm); de titelbalk van het venster telt niet mee
tik() { local X Y BR HO; read -r X Y BR HO <<< "$(menu "get {position, size} of window \"$W\"" | tr ',' ' ')"; X=${X%,*}; Y=${Y%,*}; menu "perform action \"AXRaise\" of window \"$W\"" > /dev/null
  cliclick "c:$((X+BR/2)),$((Y+14))"; sleep 0.4   # titelbalk: het venster actief maken
  cliclick "c:$(python3 -c "print(int($X+($BR-400)/2+400*$1))"),$(python3 -c "print(int($Y+$HO-(18 if $BR>410 else 0)-240+240*$2))")"; }
# doe NAAM TEKST [dy]: zoek de tekst op het scherm, tik erop en maak een foto
doe() { foto _nu > /dev/null; local r; r=$("$RUNNER_TEMP/lees" uit/_nu.png 2>/dev/null | grep -i -m1 -- "$2"); [ -z "$r" ] && { echo "$1: '$2' niet gevonden"; "$RUNNER_TEMP/lees" uit/_nu.png 2>/dev/null | cut -c1-80 | head -20; return 1; }
  read -r x y _ <<< "$r"; tik "$x" "$(python3 -c "print($y+${3:-0})")"; sleep 6; foto "$1" > /dev/null; echo "$1: $("$RUNNER_TEMP/lees" "uit/$1.png" 2>/dev/null | cut -d' ' -f3- | tr '\n' '|')"; }
zie() { foto "$1" > /dev/null; echo "$1: $("$RUNNER_TEMP/lees" "uit/$1.png" 2>/dev/null | cut -d' ' -f3- | tr '\n' '|')"; }
open_app() { for _p in "0.066 0.42" "0.25 0.58" "0.066 0.42" "0.25 0.58"; do tik $_p; sleep 4; foto _nu > /dev/null; "$RUNNER_TEMP/lees" uit/_nu.png 2>/dev/null | grep -q "Agenda" || return 0; done; echo "app niet geopend"; }
dicht() { tik 0.066 0.885; sleep 3; xcrun simctl terminate "$ID" $B 2> /dev/null; xcrun simctl location "$ID" set 52.2138,5.9545; sleep 3; }   # eerst naar het beginscherm van CarPlay
start() { dicht; xcrun simctl launch "$ID" $B -scherm "$1" -AppleLanguages "(nl)" -AppleLocale nl_NL; sleep 9; open_app; sleep "${2:-13}"; }
tik 0.25 0.58; sleep 6
start navirijstrook; zie rijden
start vrij; zie leeg; doe bestemming Bestemming; tik 0.17 0.09; sleep 4
tik 0.945 0.72; sleep 6; zie zoeken; for k in "D" "A" "M"; do foto _nu >/dev/null; r=$("$RUNNER_TEMP/lees" uit/_nu.png 2>/dev/null | awk -v k="$k" 'toupper($3)==k && $2>0.3 {print $1,$2; exit}'); echo "toets $k: $r"; [ -n "$r" ] && tik $r; sleep 1; done; sleep 5; zie zoeken2
dicht; xcrun simctl launch "$ID" $B -scherm vrij -cpspraak "Navigeer naar Dam 1 Amsterdam" -AppleLanguages "(nl)" -AppleLocale nl_NL; sleep 9; open_app; sleep 5; tik 0.945 0.9; sleep 4; zie spraak; sleep 5; zie spraak2; sleep 6; zie spraak3; sleep 6; zie spraak4
dicht; xcrun simctl launch "$ID" $B -scherm vrij -cpspraak "Albert Heijn Apeldoorn" -AppleLanguages "(nl)" -AppleLocale nl_NL; sleep 9; open_app; sleep 5; tik 0.945 0.9; sleep 16; zie spraaklijst
start vrij; doe bestemming2 Bestemming; tik 0.945 0.79; sleep 2; tik 0.945 0.79; sleep 2; zie bestemming3
dicht; xcrun simctl launch "$ID" $B -scherm vrij -geo "geo-navigation:///directions?destination=Kerkstraat%2010%20Amersfoort" -AppleLanguages "(nl)" -AppleLocale nl_NL; sleep 9; open_app; sleep 10; zie geo; screencapture -x uit/mac.png
xcrun simctl spawn "$ID" log show --last 14m --style compact --predicate '(process == "Laadvrij" OR process == "CarPlayTemplateUIHost") AND (messageType == error OR messageType == fault OR eventMessage CONTAINS "unrecognized" OR eventMessage CONTAINS "Terminating app")' 2> /dev/null | grep -i -E "carplay|unrecognized|terminating" | grep -v "Connection in" | cut -c1-600 | tail -60 > uit/log.txt
rm -f uit/_nu.png
find ~/Library/Logs/DiagnosticReports \( -name "Laadvrij*" -o -name "CarPlayTemplate*" \) -exec sh -c 'head -c 14000 "$1" > "uit/crash-$(basename "$1").txt"' _ {} \;
exit 0
