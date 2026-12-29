#!/usr/bin/env bash
# What the finished files ask of a phone, against <app>/android/release-manifest.txt: every permission and every foreground
# service with its type, nothing more and nothing less. A library may add one unseen, and Play Console's answers
# (docs/PLAY_CONSOLE.md) are written from that list. Also the package's name, targetSdk, and that it cannot be debugged.
#   scripts/app-release/check-package.sh partner|courier <file.apk or file.aab>...
set -euo pipefail
# shellcheck source=scripts/app-release/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"
app_settings "${1:-}"
shift
[ "$#" -gt 0 ] || refuse "tekshiriladigan fayl aytilmagan"
aapt2="$(android_tool aapt2)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
expected="$(sed -E 's/[[:space:]]*#.*//; /^[[:space:]]*$/d' "$root/$app_dir/android/release-manifest.txt" | LC_ALL=C sort)"
[ -n "$expected" ] || refuse "$app_dir/android/release-manifest.txt bo'sh"
status=0
fail() { echo "XATO: $(basename "$file"): $1" >&2; status=1; }

# "service <class> <types>" of every service that has a type
services() {
  awk '
    function flush() { if (name != "" && types != "") print "service " name " " types; name = types = "" }
    / E: / { flush(); inside = ($0 ~ / E: service /) }
    inside && /android:name\(/ { name = $0; sub(/^[^"]*"/, "", name); sub(/".*/, "", name) }
    inside && /android:foregroundServiceType\(/ { types = $0; sub(/.*\)=/, "", types); sub(/ .*/, "", types) }
    END { flush() }' | while read -r kind class type; do
    case "$((type))" in
      8) type=location ;;
      2048) type=shortService ;;
    esac
    echo "$kind $class $type"
  done
}

for file in "$@"; do
  apk="$file"
  if [[ "$file" == *.aab ]]; then
    # The base module holds its manifest and resources in the form aapt2 reads from a "proto" APK
    rm -rf "$work/base" "$work/base.apk"
    unzip -q "$file" base/manifest/AndroidManifest.xml base/resources.pb -d "$work"
    mv "$work/base/manifest/AndroidManifest.xml" "$work/base/AndroidManifest.xml"
    (cd "$work/base" && zip -q ../base.apk AndroidManifest.xml resources.pb)
    apk="$work/base.apk"
  fi
  "$aapt2" dump badging "$apk" > "$work/badging"
  "$aapt2" dump xmltree --file AndroidManifest.xml "$apk" > "$work/tree"
  grep -q "^package: name='$app_id' " "$work/badging" || fail "paket nomi $app_id emas"
  grep -q "^targetSdkVersion:'36'" "$work/badging" || fail "targetSdk 36 emas"
  if grep -q '^application-debuggable' "$work/badging"; then fail "debug uchun yig'ilgan"; fi
  actual="$({
    sed -nE "s/^uses-permission[^:]*: name='([^']*)'.*/permission \1/p" "$work/badging"
    services < "$work/tree"
  } | LC_ALL=C sort -u)"
  if ! diff <(echo "$expected") <(echo "$actual") >&2; then fail "ruxsatlar yoki servislar release-manifest.txt dan farq qiladi ('<' yetishmaydi, '>' ortiqcha)"; fi
  [ "$status" -ne 0 ] || echo "ok    $(basename "$file"): $(grep -c . <<< "$actual") ta ruxsat va servis ro'yxatdagidek"
done
exit "$status"
