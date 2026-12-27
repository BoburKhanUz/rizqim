#!/usr/bin/env bash
# Tests the size gate with files of an exact size (no build needed): 25 MB passes, one byte more is red, a missing
# ABI is red, an unexpected ABI is red. Run: bash courier/tool/check-apk-size_test.sh
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
limit=$((25 * 1024 * 1024))
failures=0

# apks <case> <bytes of armeabi-v7a | -> <bytes of arm64-v8a | ->
apks() {
  mkdir -p "$work/$1"
  [ "$2" = - ] || truncate -s "$2" "$work/$1/app-armeabi-v7a-release.apk"
  [ "$3" = - ] || truncate -s "$3" "$work/$1/app-arm64-v8a-release.apk"
}

# expect <case> <pass|fail> [text the output must hold]
expect() {
  local name="$1" want="$2" needle="${3:-}" out rc=0
  out="$(bash "$here/check-apk-size.sh" "$work/$name" 2>&1)" || rc=$?
  local got=pass
  [ "$rc" -ne 0 ] && got=fail
  if [ "$got" != "$want" ] || { [ -n "$needle" ] && [[ "$out" != *"$needle"* ]]; }; then
    echo "FAIL $name: wanted $want${needle:+ with '$needle'}, got $got"
    echo "$out" | sed 's/^/    /'
    failures=$((failures + 1))
  else
    echo "ok   $name"
  fi
}

apks small 18000000 21000000
expect small pass 'ok   arm64-v8a: 20.03 MB'

apks exactly-25mb "$limit" "$limit"
expect exactly-25mb pass

apks one-byte-over 18000000 $((limit + 1))
expect one-byte-over fail 'FAIL arm64-v8a: 25.00 MB'

apks v7-over $((limit + 4096)) 18000000
expect v7-over fail 'FAIL armeabi-v7a'

apks missing-abi 18000000 -
expect missing-abi fail 'FAIL arm64-v8a'

mkdir -p "$work/empty"
expect empty fail

apks extra-abi 18000000 18000000
truncate -s 1000 "$work/extra-abi/app-x86_64-release.apk"
expect extra-abi fail 'kutilmagan APK: app-x86_64-release.apk'

if [ "$failures" -ne 0 ]; then
  echo "$failures test(s) failed"
  exit 1
fi
echo 'all tests passed'
