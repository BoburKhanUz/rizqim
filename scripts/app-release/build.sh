#!/usr/bin/env bash
# The signed files of one Flutter app, checked, with their checksums. Nothing is published from here.
#   scripts/app-release/build.sh partner|courier release    production <empty output folder>
#   scripts/app-release/build.sh partner|courier field-test production|staging <empty output folder>
# release: the App Bundle (.aab) for Google Play and an APK per ABI for a phone in the hand. field-test: the APKs alone, with
# the switches of the field test (docs/PARTNER_DEVICE_TEST.md, docs/COURIER_FIELD_TEST.md); never for Play.
# Needs Flutter, a JDK, ANDROID_HOME, and:
#   FIREBASE_APP_ID, FIREBASE_API_KEY, FIREBASE_SENDER_ID, FIREBASE_PROJECT_ID   without them no order would ever ring
#   <app>/android/key.properties   the upload key (never in git); the debug key is refused
# No value is printed: a message names what is missing. Used by .github/workflows/release-flutter-app.yml.
set -euo pipefail
# shellcheck source=scripts/app-release/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"
app="${1:-}" kind="${2:-}" server="${3:-}" out="${4:?usage: build.sh partner|courier release|field-test production|staging <empty output folder>}"
app_settings "$app"
cd "$root"

# customer/mobile/servers.txt: production, then staging. The Flutter apps add /v1 themselves
case "$kind:$server" in
  release:production | field-test:production) line=1 ;;
  field-test:staging) line=2 ;;
  *) refuse "reliz faqat production uchun, dala sinovi production yoki staging uchun yig'iladi ('$kind $server' emas)" ;;
esac
url="$(grep '^https://' customer/mobile/servers.txt | sed -n "${line}p")"
[[ "$url" =~ ^https://[a-z0-9.-]+/api/v1$ ]] || refuse "customer/mobile/servers.txt da $server manzili yo'q"
url="${url%/v1}"

[ -f "$app_dir/android/key.properties" ] || refuse "imzo kaliti hali yo'q: $app_dir/android/key.properties topilmadi (debug kalit bilan reliz chiqarilmaydi)"
firebase=(FIREBASE_APP_ID FIREBASE_API_KEY FIREBASE_SENDER_ID FIREBASE_PROJECT_ID)
for name in "${firebase[@]}"; do
  [ -n "${!name:-}" ] || refuse "$name yo'q: Firebase qiymatlarisiz yangi buyurtma signali kelmaydi"
done
[[ "$FIREBASE_SENDER_ID" =~ ^[0-9]+$ ]] || refuse "FIREBASE_SENDER_ID faqat raqamdan iborat bo'lsin (project_number)"
[[ "$FIREBASE_APP_ID" =~ ^1:${FIREBASE_SENDER_ID}:android:[0-9a-f]+$ ]] || refuse "FIREBASE_APP_ID shu loyihaning Android ilovasiniki emas (1:<project_number>:android:… bo'lishi kerak)"
[[ "$FIREBASE_API_KEY$FIREBASE_PROJECT_ID" =~ ^[A-Za-z0-9_-]+$ ]] || refuse "FIREBASE_API_KEY yoki FIREBASE_PROJECT_ID ichida ortiqcha belgi, bo'sh joy yoki yangi qator bor"

mkdir -p "$out"
[ -z "$(ls -A "$out")" ] || refuse "$out bo'sh emas"
out="$(cd "$out" && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

read -r version build <<< "$(version_of "$app_dir/pubspec.yaml")"
commit="$(git rev-parse --short=7 HEAD)"
host="${url#https://}"
name="rizqim-$app-$version-$build-${host%%/*}"
label=''
if [ "$kind" = field-test ]; then label=field-test name="$name-field-test-$commit"; fi
arguments=(--release --target-platform 'android-arm,android-arm64' "--dart-define=RIZQIM_API_URL=$url" "--dart-define=RIZQIM_COMMIT=$commit" "--dart-define=RIZQIM_BUILD_LABEL=$label")
for value in "${firebase[@]}"; do arguments+=("--dart-define=$value=${!value}"); done

export ORG_GRADLE_PROJECT_requireReleaseSigning=true
outputs="$app_dir/build/app/outputs"
# Never a file of an earlier build
rm -rf "$outputs"
(cd "$app_dir" && flutter build apk --split-per-abi "${arguments[@]}")
courier/tool/check-apk-size.sh "$outputs/flutter-apk"
files=()
for abi in arm64-v8a armeabi-v7a; do
  cp "$outputs/flutter-apk/app-$abi-release.apk" "$out/$name-$abi.apk"
  files+=("$out/$name-$abi.apk")
done
if [ "$kind" = release ]; then
  (cd "$app_dir" && flutter build appbundle "${arguments[@]}")
  cp "$outputs/bundle/release/app-release.aab" "$out/$name.aab"
  files+=("$out/$name.aab")
fi

"$here/check-package.sh" "$app" "${files[@]}"
print="$("$here/check-signatures.sh" "${files[@]}")"

# What was built is what was asked for: the server is in the code, the four Firebase values are where the phone reads them
aapt2="$(android_tool aapt2)"
for abi in arm64-v8a armeabi-v7a; do
  apk="$out/$name-$abi.apk"
  unzip -p "$apk" "lib/$abi/libapp.so" > "$work/$abi.so"
  grep -qaF "$url" "$work/$abi.so" || refuse "$abi: ilova ichida server manzili yo'q"
  "$aapt2" dump resources "$apk" > "$work/resources"
  for pair in google_app_id:FIREBASE_APP_ID google_api_key:FIREBASE_API_KEY gcm_defaultSenderId:FIREBASE_SENDER_ID project_id:FIREBASE_PROJECT_ID; do
    value="${pair#*:}"
    grep -A 1 -E "string/${pair%%:*}\$" "$work/resources" | grep -qF "\"${!value}\"" || refuse "$abi: $value ilovaga tushmagan"
  done
done
if [ "$kind" = release ]; then
  # One Dart code in the bundle and in the APKs
  for abi in arm64-v8a armeabi-v7a; do
    unzip -p "$out/$name.aab" "base/lib/$abi/libapp.so" | cmp -s - "$work/$abi.so" || refuse "$abi: AAB va APK ichidagi kod har xil"
  done
fi

(cd "$out" && for file in "$name"*; do sha256sum "$file" > "$file.sha256"; done)
echo "$print" > "$out/upload-key-sha256.txt"
ls -l "$out"
echo "$app_label $version+$build. Yuklash kalitining barmoq izi: $print"
