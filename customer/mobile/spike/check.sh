#!/usr/bin/env bash
# The experiment's checks, in three parts. Node 24+ on PATH for all of them.
#
#   ./check.sh            what needs no Android SDK: logic, fixture server, project review, the page and the Mini App
#                         bundle in Chromium (CPU slowed down)
#   ./check.sh build      the APK: needs JDK 21 and an Android SDK with platform android-37 (ANDROID_HOME).
#                         SPIKE_SERVER_URL=https://host must be set to the fixture server the phone can reach.
#   ./check.sh device     the automatic part on a connected emulator or phone (adb): install, start, the payment link
#                         is accepted, WebView version, and the old-WebView page on an old image.
#
# Nothing here turns a probe green: the probes run inside the app and show their own result.
set -euo pipefail
cd "$(dirname "$0")"

APP_ID="uz.rizqim.customer.spike"
APK="android/app/build/outputs/apk/release/app-release.apk"
LIMIT_BYTES=$((25 * 1024 * 1024)) # plan 3.10: "APK <= 25 MB"

node_major="$(node -p 'process.versions.node.split(".")[0]')"
if [ "$node_major" -lt 24 ]; then
  echo "FAIL: Node $node_major; the Capacitor 9 CLI needs Node 24 or newer" >&2
  exit 1
fi

case "${1:-local}" in
  local)
    [ -d node_modules ] || npm ci --no-audit --no-fund
    node --test tests/core.test.mjs tests/project.test.mjs
    # web/ and server/fake-api.mjs are made by the Playwright set-up; the server tests need the second
    npx playwright test --trace off
    node --test tests/server.test.mjs
    echo "web/ (what goes into the APK): $(du -sk web | cut -f1) kB, JavaScript $(find web/assets -name '*.js' -exec cat {} + | wc -c | awk '{ printf "%.0f", $1 / 1024 }') kB"
    ;;

  build)
    : "${SPIKE_SERVER_URL:?set SPIKE_SERVER_URL to the fixture server, e.g. https://spike.example}"
    : "${ANDROID_HOME:?set ANDROID_HOME to an Android SDK with platforms;android-37}"
    [ -d node_modules ] || npm ci --no-audit --no-fund
    node scripts/prepare-web.mjs
    npx cap sync android
    (cd android && ./gradlew --no-daemon assembleRelease)

    size="$(wc -c < "$APK" | tr -d '[:space:]')"
    mb="$(awk -v b="$size" 'BEGIN { printf "%.2f", b / 1048576 }')"
    if [ "$size" -gt "$LIMIT_BYTES" ]; then
      echo "FAIL: APK $mb MB, limit 25 MB" >&2
      exit 1
    fi
    echo "ok   APK $mb MB ($size bytes): $APK"

    # The merged manifest of the APK, not the source: the plugins add their own lines
    aapt2="$(find "$ANDROID_HOME/build-tools" -name aapt2 | sort -V | tail -1)"
    got="$("$aapt2" dump permissions "$APK" | sed -n "s/^uses-permission: name='\(.*\)'$/\1/p" | sort | tr '\n' ' ')"
    # DYNAMIC_RECEIVER_NOT_EXPORTED_PERMISSION is androidx's own, declared by the app for itself; the last three
    # come with firebase-messaging (the push plugin)
    want="android.permission.ACCESS_COARSE_LOCATION android.permission.ACCESS_FINE_LOCATION android.permission.ACCESS_NETWORK_STATE android.permission.INTERNET android.permission.POST_NOTIFICATIONS android.permission.WAKE_LOCK com.google.android.c2dm.permission.RECEIVE $APP_ID.DYNAMIC_RECEIVER_NOT_EXPORTED_PERMISSION "
    got_sorted="$(echo "$got" | tr ' ' '\n' | sed '/^$/d' | sort | tr '\n' ' ')"
    want_sorted="$(echo "$want" | tr ' ' '\n' | sed '/^$/d' | sort | tr '\n' ' ')"
    if [ "$got_sorted" != "$want_sorted" ]; then
      echo "FAIL: permissions of the APK differ" >&2
      echo "  expected: $want_sorted" >&2
      echo "  found:    $got_sorted" >&2
      exit 1
    fi
    echo "ok   permissions: $got_sorted"
    target="$("$aapt2" dump badging "$APK" | sed -n "s/^targetSdkVersion:'\(.*\)'$/\1/p")"
    [ "$target" = "36" ] || { echo "FAIL: targetSdkVersion $target, expected 36" >&2; exit 1; }
    echo "ok   targetSdkVersion 36"
    ;;

  device)
    command -v adb >/dev/null || { echo "FAIL: adb not found" >&2; exit 1; }
    [ -f "$APK" ] || { echo "FAIL: $APK is missing: run ./check.sh build first" >&2; exit 1; }
    adb get-state >/dev/null
    api="$(adb shell getprop ro.build.version.sdk | tr -d '\r')"
    webview="$(adb shell dumpsys webviewupdate | sed -n 's/.*Current WebView package (name, version): (\(.*\))/\1/p' | tr -d '\r')"
    echo "device: API $api, WebView $webview"

    adb install -r "$APK"
    adb shell am force-stop "$APP_ID"
    adb shell am start -W -n "$APP_ID/.MainActivity" | tr -d '\r' | grep -E 'Status|TotalTime|WaitTime'

    # E3: the system gives rizqim://pay/<id> to this app and to nothing else
    resolved="$(adb shell cmd package resolve-activity --brief -a android.intent.action.VIEW -c android.intent.category.BROWSABLE -d 'rizqim://pay/00000000-0000-4000-8000-000000000000' | tr -d '\r' | tail -1)"
    if [ "$resolved" != "$APP_ID/.MainActivity" ]; then
      echo "FAIL: rizqim://pay/... resolves to '$resolved'" >&2
      exit 1
    fi
    echo "ok   rizqim://pay/<id> opens $resolved"
    other="$(adb shell cmd package resolve-activity --brief -a android.intent.action.VIEW -c android.intent.category.BROWSABLE -d 'rizqim://order/1' | tr -d '\r' | tail -1)"
    case "$other" in
      "$APP_ID"/*) echo "FAIL: rizqim://order/1 opens the app too: the filter is wider than /pay" >&2; exit 1 ;;
      *) echo "ok   rizqim://order/1 is not taken by the app" ;;
    esac

    sleep 8
    mkdir -p .work
    adb exec-out screencap -p > .work/screen.png
    major="${webview##*, }"; major="${major%%.*}"
    if [ -n "$major" ] && [ "$major" -lt 111 ] 2>/dev/null; then
      # E11: an old image (API 26-28 without Play updates). The app must show old-webview.html, not a white page.
      focus="$(adb shell dumpsys window | grep -m1 mCurrentFocus | tr -d '\r')"
      echo "E11: WebView $major < 111. Focus: $focus"
      echo "E11: look at .work/screen.png: it must show the 'Android System WebView' update text in three languages."
      adb logcat -d -s Capacitor | grep -i 'webview' | tail -5 || true
    else
      # Sign-in → kill → reopen → session in place → refresh cut by a kill → recovered: the page's own buttons,
      # pressed over the WebView's DevTools socket
      node scripts/device-run.mjs
      echo "The other steps need a hand: docs/CUSTOMER_APP_SPIKE.md."
      echo "E11 needs an emulator image with an old WebView: API 26 'Google APIs' image, then ./check.sh device again."
    fi
    if adb logcat -d | grep -E "FATAL EXCEPTION|E/Capacitor" | grep -q .; then
      echo "FAIL: errors in logcat:" >&2
      adb logcat -d | grep -E -A6 "FATAL EXCEPTION|E/Capacitor" | tail -40 >&2
      exit 1
    fi
    echo "ok   no crash and no Capacitor error in logcat"
    ;;

  *)
    echo "usage: ./check.sh [local|build|device]" >&2
    exit 2
    ;;
esac
