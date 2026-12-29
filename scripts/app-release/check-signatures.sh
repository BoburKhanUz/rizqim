#!/usr/bin/env bash
# Every file is signed, all by one certificate, and not by the debug key. Prints the certificate's SHA-256 as Play Console
# writes it (AB:CD:...).
#   scripts/app-release/check-signatures.sh <file.apk or file.aab>...
set -euo pipefail
# shellcheck source=scripts/app-release/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"
[ "$#" -gt 0 ] || refuse "tekshiriladigan fayl aytilmagan"
apksigner="$(android_tool apksigner)"
first=''
for file in "$@"; do
  name="$(basename "$file")"
  if [[ "$file" == *.aab ]]; then
    signed="$(jarsigner -verify "$file")" || refuse "$name imzosi noto'g'ri"
    grep -q '^jar verified' <<< "$signed" || refuse "$name imzolanmagan"
    cert="$(keytool -printcert -jarfile "$file")"
    print="$(sed -nE '/^[[:space:]]*SHA256: ([0-9A-F:]{95})$/{s//\1/p;q}' <<< "$cert")"
  else
    cert="$("$apksigner" verify --print-certs "$file")" || refuse "$name imzolanmagan"
    print="$(sed -nE '/^.*certificate SHA-256 digest: ([0-9a-f]{64})$/{s//\1/p;q}' <<< "$cert" | tr '[:lower:]' '[:upper:]' | sed -E 's/(..)/\1:/g; s/:$//')"
  fi
  if grep -qi 'Android Debug' <<< "$cert"; then refuse "$name debug kalit bilan imzolangan: bunday fayl telefonda hech qachon yangilanmaydi"; fi
  [ -n "$print" ] || refuse "$name: kalitning barmoq izi o'qilmadi"
  [ -z "$first" ] || [ "$first" = "$print" ] || refuse "fayllar har xil kalit bilan imzolangan"
  first="$print"
done
echo "$first"
