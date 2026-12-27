#!/usr/bin/env bash
# A release APK above 25 MB is red (docs/PHASE9_PLAN.md, 5 and 6).
#   scripts/check-size.sh <apk>
set -euo pipefail
apk="${1:?usage: scripts/check-size.sh <apk>}"
limit=$((25 * 1024 * 1024))
size="$(wc -c < "$apk")"
if [ "$size" -gt "$limit" ]; then
  echo "FAIL  $size bytes, more than $limit" >&2
  exit 1
fi
echo "ok    $((size / 1024)) KB (limit $((limit / 1024)) KB)"
