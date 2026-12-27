#!/usr/bin/env bash
# The size gate of the courier app's release APKs (docs/PHASE7_PLAN.md section 4: "reliz APK (--release
# --split-per-abi) <= 25 MB, CI o'lchaydi"). Every app-*-release.apk in the directory must be at most the limit, and
# both ABIs the plan names must be there: a build that produced nothing is red too.
#
# Usage: check-apk-size.sh <directory with the APKs> [limit in bytes]
set -euo pipefail

dir="${1:?usage: check-apk-size.sh <apk directory> [limit bytes]}"
limit="${2:-$((25 * 1024 * 1024))}"
status=0

for abi in armeabi-v7a arm64-v8a; do
  apk="$dir/app-$abi-release.apk"
  if [ ! -f "$apk" ]; then
    echo "FAIL $abi: $apk topilmadi" >&2
    status=1
    continue
  fi
  size="$(wc -c < "$apk" | tr -d '[:space:]')"
  mb="$(awk -v b="$size" 'BEGIN { printf "%.2f", b / 1048576 }')"
  if [ "$size" -gt "$limit" ]; then
    echo "FAIL $abi: $mb MB ($size bayt), chegara $limit bayt" >&2
    status=1
  else
    echo "ok   $abi: $mb MB ($size bayt)"
  fi
done

# Only the two ABIs of the plan are shipped
for apk in "$dir"/app-*-release.apk; do
  [ -e "$apk" ] || continue
  case "$(basename "$apk")" in
    app-armeabi-v7a-release.apk | app-arm64-v8a-release.apk) ;;
    *)
      echo "FAIL kutilmagan APK: $(basename "$apk")" >&2
      status=1
      ;;
  esac
done

exit "$status"
