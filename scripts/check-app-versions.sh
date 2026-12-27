#!/usr/bin/env bash
# M5 S5: every POS app's AppConfig.version / AppConfig.build must equal the `version:` line of its pubspec.yaml
# (`0.1.0+1` -> version 0.1.0, build 1). The version goes to the server in X-Rizqim-App-Version, so a drift would
# make the update notice wrong. Run from anywhere; exits 1 on any mismatch.
# K0-A: the courier app (courier/) is checked the same way; its forced-update gate reads the same header.
# PHASE8 P: the partner app (partner/mobile) too.
#
# RIZQIM_APPS_ROOT: check another tree instead of this repository (scripts/check-app-versions_test.sh).
set -euo pipefail

root="${RIZQIM_APPS_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
status=0

# name:directory (relative to the repository root)
apps=(
  cashier:pos/apps/cashier
  waiter:pos/apps/waiter
  kds:pos/apps/kds
  customer_display:pos/apps/customer_display
  courier:courier
  partner:partner/mobile
)

for entry in "${apps[@]}"; do
  app="${entry%%:*}"
  dir="${entry#*:}"
  pubspec="$root/$dir/pubspec.yaml"
  config="$root/$dir/lib/src/app_config.dart"
  if [ ! -f "$pubspec" ] || [ ! -f "$config" ]; then
    echo "FAIL $app: pubspec.yaml or lib/src/app_config.dart not found" >&2
    status=1
    continue
  fi

  bad=0
  line="$(sed -n -E 's/^version:[[:space:]]*([^[:space:]#]+).*/\1/p' "$pubspec" | head -n 1)"
  want_version="${line%%+*}"
  want_build=""
  if [[ "$line" == *+* ]]; then want_build="${line#*+}"; fi

  have_version="$(sed -n -E "s/^[[:space:]]*static const String version = '([^']*)';.*/\1/p" "$config" | head -n 1)"
  have_build="$(sed -n -E 's/^[[:space:]]*static const int build = ([0-9]+);.*/\1/p' "$config" | head -n 1)"

  if [ -z "$line" ] || [ -z "$have_version" ]; then
    echo "FAIL $app: cannot read the version (pubspec '$line', AppConfig.version '$have_version')" >&2
    status=1
    continue
  fi
  if [ "$have_version" != "$want_version" ]; then
    echo "FAIL $app: AppConfig.version is $have_version, pubspec.yaml says $want_version" >&2
    status=1
    bad=1
  fi
  if [ "$have_build" != "$want_build" ]; then
    echo "FAIL $app: AppConfig.build is '${have_build:-missing}', pubspec.yaml says '${want_build:-missing}'" >&2
    status=1
    bad=1
  fi
  [ "$bad" -eq 0 ] && echo "ok   $app $want_version+$want_build"
done

exit "$status"
