#!/usr/bin/env bash
# Installe l'APK sur un téléphone simulé et photographie les écrans importants. Les licences ne sont jamais acceptées ici :
# si l'image du téléphone en demande une nouvelle, l'essai s'arrête.
set -uo pipefail
APK="$1"; SORTIE="$2"; mkdir -p "$SORTIE"; APP=com.dcknowing.donald
IMAGE="system-images;android-35;google_apis;x86_64"
export PATH="$ANDROID_HOME/cmdline-tools/latest/bin:$ANDROID_HOME/platform-tools:$ANDROID_HOME/emulator:$PATH"
echo 'KERNEL=="kvm", GROUP="kvm", MODE="0666", OPTIONS+="static_node=kvm"' | sudo tee /etc/udev/rules.d/99-kvm.rules >/dev/null
sudo udevadm control --reload-rules && sudo udevadm trigger --name-match=kvm
sdkmanager --install emulator platform-tools "$IMAGE" </dev/null >"$SORTIE/sdk.txt" 2>&1 || { tail -5 "$SORTIE/sdk.txt"; exit 1; }
# avdmanager et emulator doivent chercher le téléphone simulé au même endroit.
export ANDROID_AVD_HOME="$HOME/.android/avd"; mkdir -p "$ANDROID_AVD_HOME"
echo no | avdmanager create avd -n essai -k "$IMAGE" -d pixel_6 >/dev/null || exit 1
emulator -avd essai -no-window -no-audio -no-boot-anim -no-snapshot -gpu swiftshader_indirect >"$SORTIE/emulateur.txt" 2>&1 &
# Chaque commande a une limite : un téléphone simulé qui se fige n'arrête pas tout.
adb() { timeout 40 "$ANDROID_HOME/platform-tools/adb" "$@"; }
etape() { echo "$(date +%T) $*" | tee -a "$SORTIE/etapes.txt"; }
etape demarrage
echec() { etape "le telephone simule ne demarre pas"; tail -25 "$SORTIE/emulateur.txt"; exit 1; }
timeout 90 "$ANDROID_HOME/platform-tools/adb" wait-for-device || echec
for _ in $(seq 90); do [ "$(adb shell getprop sys.boot_completed 2>/dev/null | tr -d '\r')" = 1 ] && break; sleep 2; done
[ "$(adb shell getprop sys.boot_completed | tr -d '\r')" = 1 ] || echec
etape pret; adb root; sleep 3; adb wait-for-device; adb logcat -c
etape installation; timeout 120 "$ANDROID_HOME/platform-tools/adb" install "$APK" | tee "$SORTIE/installation.txt"
adb shell pm grant $APP android.permission.POST_NOTIFICATIONS
photo() { etape "$1"; adb exec-out screencap -p >"$SORTIE/$1.png"; adb shell uiautomator dump /sdcard/e.xml >/dev/null 2>&1; echo "== $1"; adb shell cat /sdcard/e.xml 2>/dev/null | grep -o ' text="[^"]\+"' | head -12; adb shell dumpsys activity activities | grep -m1 -i topResumedActivity; }
alerte() { adb shell am broadcast -n $APP/.alertes.RecepteurAlertes -a $APP.ESSAI >/dev/null; sleep 4; }
{
  adb shell am start -W -n $APP/.MainActivity; sleep 2; photo 1-accueil; sleep 14; photo 2-page
  echo "plein ecran : $(adb shell appops get $APP USE_FULL_SCREEN_INTENT)"
  alerte; photo 3-alerte-dans-donalde
  adb shell input keyevent KEYCODE_BACK; sleep 1; adb shell input keyevent KEYCODE_HOME; sleep 2
  alerte; photo 4-alerte-autre-application
  adb shell cmd notification 2>/dev/null | head -1; adb shell service call notification 1 >/dev/null 2>&1
  adb shell input keyevent KEYCODE_HOME; adb shell locksettings set-pin 1234; adb shell input keyevent KEYCODE_SLEEP; sleep 4
  alerte; photo 5-alerte-verrouille
  adb shell dumpsys window | grep -m2 -iE 'mDreamingLockscreen|isKeyguardShowing|mShowingLockscreen'
} 2>&1 | tee "$SORTIE/deroule.txt"
adb logcat -d | grep -E "FATAL EXCEPTION|AndroidRuntime|$APP" | tail -80 >"$SORTIE/journal.txt"
grep -A25 "FATAL EXCEPTION" "$SORTIE/journal.txt" && exit 1
adb emu kill >/dev/null 2>&1; kill %1 2>/dev/null; exit 0
