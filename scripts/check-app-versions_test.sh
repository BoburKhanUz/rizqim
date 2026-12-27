#!/usr/bin/env bash
# Tests scripts/check-app-versions.sh against throw-away trees: green when every app agrees with its pubspec.yaml,
# red when the courier app, the partner app (or a POS app) drifts or is missing. Run: bash scripts/check-app-versions_test.sh
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
failures=0

# make_app <tree> <dir> <pubspec version> <AppConfig.version> <AppConfig.build>
make_app() {
  mkdir -p "$1/$2/lib/src"
  printf 'name: x\nversion: %s\n' "$3" > "$1/$2/pubspec.yaml"
  printf "abstract final class AppConfig {\n  static const String version = '%s';\n  static const int build = %s;\n}\n" "$4" "$5" \
    > "$1/$2/lib/src/app_config.dart"
}

make_tree() {
  local tree="$work/$1"
  for dir in pos/apps/cashier pos/apps/waiter pos/apps/kds pos/apps/customer_display courier partner/mobile; do
    make_app "$tree" "$dir" '1.2.3+4' '1.2.3' 4
  done
  echo "$tree"
}

# expect <name> <pass|fail> <tree> [text the output must hold]
expect() {
  local name="$1" want="$2" tree="$3" needle="${4:-}" out rc=0
  out="$(RIZQIM_APPS_ROOT="$tree" bash "$here/check-app-versions.sh" 2>&1)" || rc=$?
  local got=pass
  [ "$rc" -ne 0 ] && got=fail
  if [ "$got" != "$want" ] || { [ -n "$needle" ] && [[ "$out" != *"$needle"* ]]; }; then
    echo "FAIL $name: wanted $want, got $got; expected text: ${needle:-any}"
    printf '%s\n' "$out"
    failures=$((failures + 1))
  else
    echo "ok   $name"
  fi
}

tree="$(make_tree agree)"
expect 'all six apps agree' pass "$tree" 'ok   courier 1.2.3+4'
expect 'the partner app is checked' pass "$tree" 'ok   partner 1.2.3+4'

tree="$(make_tree courier-version)"
make_app "$tree" courier '1.2.4+4' '1.2.3' 4
expect 'the courier version drifts' fail "$tree" 'FAIL courier: AppConfig.version is 1.2.3, pubspec.yaml says 1.2.4'

tree="$(make_tree courier-build)"
make_app "$tree" courier '1.2.3+5' '1.2.3' 4
expect 'the courier build number drifts' fail "$tree" "FAIL courier: AppConfig.build is '4', pubspec.yaml says '5'"

tree="$(make_tree courier-missing)"
rm -rf "$tree/courier"
expect 'the courier app is missing' fail "$tree" 'FAIL courier: pubspec.yaml or lib/src/app_config.dart not found'

tree="$(make_tree partner-version)"
make_app "$tree" partner/mobile '1.2.4+4' '1.2.3' 4
expect 'the partner version drifts' fail "$tree" 'FAIL partner: AppConfig.version is 1.2.3, pubspec.yaml says 1.2.4'

tree="$(make_tree partner-build)"
make_app "$tree" partner/mobile '1.2.3+5' '1.2.3' 4
expect 'the partner build number drifts' fail "$tree" "FAIL partner: AppConfig.build is '4', pubspec.yaml says '5'"

tree="$(make_tree partner-missing)"
rm -rf "$tree/partner"
expect 'the partner app is missing' fail "$tree" 'FAIL partner: pubspec.yaml or lib/src/app_config.dart not found'

tree="$(make_tree pos-drift)"
make_app "$tree" pos/apps/waiter '2.0.0+1' '1.2.3' 4
expect 'a POS app still fails as before' fail "$tree" 'FAIL waiter'

if [ "$failures" -ne 0 ]; then
  echo "$failures test(s) failed"
  exit 1
fi
echo 'all tests passed'
