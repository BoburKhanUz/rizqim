#!/usr/bin/env bash
# The two files of a release, signed with the upload key, and their checksums: the App Bundle (.aab) is what Google Play
# takes, the APK is for a phone in the hand (a tester, a shop's own link). Nothing is published from here.
#   scripts/release.sh <empty output folder>
# Needs what scripts/build.sh needs, and:
#   VITE_API_URL              the server's address, https://<host>/api/v1: it stays in the files for good
#   FIREBASE_APP_ID, FIREBASE_API_KEY, FIREBASE_SENDER_ID, FIREBASE_PROJECT_ID
#   android/key.properties    the upload key (never in git); the debug key is refused
# Used by .github/workflows/release-customer.yml; docs/CUSTOMER_APP.md.
set -euo pipefail
cd "$(dirname "$0")/.."
out="${1:?usage: scripts/release.sh <empty output folder>}"
refuse() { echo "release.sh: $1" >&2; exit 1; }

[ -f android/key.properties ] || refuse "imzo kaliti hali yo'q: android/key.properties topilmadi (debug kalit bilan reliz chiqarilmaydi)"
for name in FIREBASE_APP_ID FIREBASE_API_KEY FIREBASE_SENDER_ID FIREBASE_PROJECT_ID; do
  [ -n "${!name:-}" ] || refuse "$name yo'q: Firebase qiymatlarisiz bildirishnomalar ishlamaydi"
done
host="$(sed -nE 's#^https://([a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,})/api/v1$#\1#p' <<< "${VITE_API_URL:-}")"
[ -n "$host" ] || refuse "VITE_API_URL https://<server>/api/v1 ko'rinishida bo'lsin (hozir: ${VITE_API_URL:-})"
# Play's Data safety answers (docs/CUSTOMER_APP.md) say that neither statistics nor crash reports leave the phone
for name in VITE_ANALYTICS_ENABLED VITE_SENTRY_DSN; do
  [ -z "${!name:-}" ] || refuse "$name relizda bo'sh bo'lsin: Play'dagi \"Data safety\" javoblari usiz yozilgan"
  # Empty, not unset: a developer's customer/miniapp/.env cannot turn it on either
  export "$name="
done
mkdir -p "$out"
[ -z "$(ls -A "$out")" ] || refuse "$out bo'sh emas"
out="$(cd "$out" && pwd)"

export ORG_GRADLE_PROJECT_requireReleaseSigning=true
scripts/build.sh release
(cd android && ./gradlew --no-daemon :app:bundleProdRelease)

version="$(sed -nE 's/^versionName=([0-9.]+)$/\1/p' android/version.properties)"
code="$(sed -nE 's/^versionCode=([0-9]+)$/\1/p' android/version.properties)"
name="rizqim-$version-$code-$host"
cp android/app/build/outputs/apk/prod/release/app-prod-release.apk "$out/$name.apk"
cp android/app/build/outputs/bundle/prodRelease/app-prod-release.aab "$out/$name.aab"

# Signed, both by one certificate, and not by the debug key
apksigner="$(find "${ANDROID_HOME:?}/build-tools" -name apksigner | sort -V | tail -n 1)"
apk_cert="$("$apksigner" verify --print-certs "$out/$name.apk")"
aab_cert="$(keytool -printcert -jarfile "$out/$name.aab")"
jarsigner -verify "$out/$name.aab" | grep -q '^jar verified' || refuse "$name.aab imzolanmagan"
if grep -qi 'Android Debug' <<< "$apk_cert$aab_cert"; then refuse "debug kalit bilan imzolangan"; fi
apk_print="$(sed -nE 's/^.*certificate SHA-256 digest: ([0-9a-f]{64})$/\1/p' <<< "$apk_cert" | head -n 1)"
aab_print="$(sed -nE 's/^[[:space:]]*SHA256: ([0-9A-F:]{95})$/\1/p' <<< "$aab_cert" | head -n 1)"
if [ -z "$apk_print" ] || [ "$apk_print" != "$(tr -d ':' <<< "$aab_print" | tr '[:upper:]' '[:lower:]')" ]; then refuse "APK va AAB imzosi bir xil emas"; fi
# One web bundle in both: index.html names every other file by its content
page="$(unzip -p "$out/$name.apk" assets/public/index.html)"
if [ -z "$page" ] || [ "$page" != "$(unzip -p "$out/$name.aab" base/assets/public/index.html)" ]; then refuse "APK va AAB ichidagi sahifa har xil"; fi

(cd "$out" && for file in "$name".*; do sha256sum "$file" > "$file.sha256"; done)
echo "$aab_print" > "$out/upload-key-sha256.txt"
ls -l "$out"
echo "Yuklash kalitining barmoq izi (ANDROID_CERT_SHA256 uchun): $aab_print"
