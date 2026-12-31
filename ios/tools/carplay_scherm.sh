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
osascript -e 'tell application "Simulator" to activate' -e 'tell application "System Events" to tell process "Simulator" to get name of every menu bar item of menu bar 1'
osascript -e 'tell application "System Events" to tell process "Simulator" to click menu item "CarPlay" of menu 1 of menu item "External Displays" of menu 1 of menu bar item "I/O" of menu bar 1'
sleep 12; osascript -e 'tell application "System Events" to tell process "Simulator" to get {name, position, size} of every window'
xcrun simctl io "$ID" enumerate | head -60
screencapture -x uit/mac.png; xcrun simctl io "$ID" screenshot --display=external uit/start.png
