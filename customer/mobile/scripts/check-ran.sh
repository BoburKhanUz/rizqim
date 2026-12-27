#!/usr/bin/env bash
# A test that was skipped, or never ran, proves nothing, and Gradle calls both a success.
#   scripts/check-ran.sh <TEST-….xml of Gradle> <how many tests at least>
set -euo pipefail
report="${1:?usage: scripts/check-ran.sh <report> <tests>}"
least="${2:?usage: scripts/check-ran.sh <report> <tests>}"
[ -f "$report" ] || { echo "no test ran: $report is not there" >&2; exit 1; }
counts="$(sed -nE 's/^<testsuite .* tests="([0-9]+)" skipped="([0-9]+)" failures="([0-9]+)" errors="([0-9]+)".*$/\1 \2 \3 \4/p' "$report")"
read -r tests skipped failures errors <<< "$counts" || true
if [ -z "${errors:-}" ] || [ "$tests" -lt "$least" ] || [ "$skipped$failures$errors" != 000 ]; then
  echo "tests ${tests:-?} (at least $least), skipped ${skipped:-?}, failures ${failures:-?}, errors ${errors:-?}: $report" >&2
  exit 1
fi
echo "ok    $tests tests ran, none skipped"
