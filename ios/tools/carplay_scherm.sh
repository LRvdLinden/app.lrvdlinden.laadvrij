#!/bin/bash
# Hulp voor de workflow Schermen CarPlay: opent het CarPlay-scherm van de simulator en legt het vast.
APP="$1"; B=app.lrvdlinden.laadvrij; mkdir -p uit; L=uit/verslag.txt; exec > >(tee "$L") 2>&1
codesign -d --entitlements - "$APP" | head -30; otool -s __TEXT __entitlements "$APP/Laadvrij" | head -3
T=$(xcrun simctl list devicetypes | grep -E '^iPhone 1[67] Pro \(' | tail -1 | sed -E 's/.*\((com[^)]*)\).*/\1/'); R=$(xcrun simctl list runtimes | grep '^iOS ' | grep -v unavailable | tail -1 | grep -oE 'com\.apple\.CoreSimulator\.SimRuntime[^ ]*')
echo "$T $R"; ID=$(xcrun simctl create cp "$T" "$R"); xcrun simctl boot "$ID"; xcrun simctl bootstatus "$ID" -b > /dev/null
xcrun simctl spawn "$ID" defaults write -g AppleLanguages -array nl; xcrun simctl spawn "$ID" defaults write -g AppleLocale nl_NL
xcrun simctl install "$ID" "$APP"; xcrun simctl privacy "$ID" grant location $B; xcrun simctl location "$ID" set 52.2138,5.9545
defaults write com.apple.iphonesimulator CarPlayExtraOptions -bool YES
D=$(xcode-select -p); ls "$D/Applications"; open -a "$D/Applications/Simulator.app" --args -CurrentDeviceUDID "$ID" || open -a Simulator; sleep 25
menu() { osascript -e "tell application \"System Events\" to tell process \"Simulator\" to $1" 2>&1; }
osascript -e 'tell application "Simulator" to activate'; sleep 2
menu 'get name of every menu item of menu 1 of menu bar item "I/O" of menu bar 1'
M=$(menu 'get name of every menu item of menu 1 of menu bar item "I/O" of menu bar 1' | tr ',' '\n' | sed 's/^ *//' | grep -i "display" | head -1); echo "menu: $M"
menu "get name of every menu item of menu 1 of menu item \"$M\" of menu 1 of menu bar item \"I/O\" of menu bar 1"
K=$(menu "get name of every menu item of menu 1 of menu item \"$M\" of menu 1 of menu bar item \"I/O\" of menu bar 1" | tr ',' '\n' | sed 's/^ *//' | grep -i carplay | head -1); echo "keuze: $K"
xcrun simctl launch "$ID" $B -scherm navi -AppleLanguages "(nl)" -AppleLocale nl_NL; sleep 8
menu "click menu item \"$K\" of menu 1 of menu item \"$M\" of menu 1 of menu bar item \"I/O\" of menu bar 1"; sleep 20
menu 'get {name, position, size} of every window'
foto() { xcrun simctl io "$ID" screenshot --display=external "uit/$1.png" 2>&1 | tail -1; }
foto start; screencapture -x uit/mac.png
W=$(menu 'get name of every window' | tr ',' '\n' | sed 's/^ *//' | grep -i -E "carplay|external" | head -1); echo "venster: $W"
command -v cliclick > /dev/null || brew install cliclick > /dev/null 2>&1; which cliclick
read X Y BR HO <<< "$(menu "get {position, size} of window \"$W\"" | tr ',' ' ')"; echo "plek $X $Y $BR $HO"
echo "$X $Y $BR $HO" > uit/venster.txt
# tik: deel van het CarPlay-scherm (0..1); de titelbalk van het venster is 28 punten hoog
tik() { menu "perform action \"AXRaise\" of window \"$W\"" > /dev/null; cliclick "c:$(python3 -c "print(int($X+$BR*$1))"),$(python3 -c "print(int($Y+28+($HO-28)*$2))")"; sleep "${3:-5}"; }
[ -f ios/tools/carplay_tikken.txt ] && while read -r N TX TY WACHT; do [ -n "$N" ] || continue; tik "$TX" "$TY" "${WACHT:-5}"; foto "$N"; done < ios/tools/carplay_tikken.txt
find ~/Library/Logs/DiagnosticReports -name "Laadvrij*" -exec sh -c 'head -c 7000 "$1" > "uit/crash-$(basename "$1").txt"' _ {} \;
exit 0
