#!/usr/bin/env bash
# Permissions, backup, orientation, links, Capacitor settings and sample data of a finished APK (scripts/apk-rules.mjs).
#   scripts/check-manifest.sh <apk> prod|demo
set -euo pipefail
apk="${1:?usage: scripts/check-manifest.sh <apk> prod|demo}"
flavor="${2:?usage: scripts/check-manifest.sh <apk> prod|demo}"
case "$flavor" in prod|demo) ;; *) echo "prod or demo, not '$flavor'" >&2; exit 2 ;; esac
aapt2="$(find "${ANDROID_HOME:?ANDROID_HOME is not set}/build-tools" -name aapt2 -type f | sort -V | tail -1)"
test -n "$aapt2" || { echo "aapt2 not found in $ANDROID_HOME/build-tools" >&2; exit 2; }
exec node "$(dirname "$0")/check-manifest.mjs" "$aapt2" "$apk" "$flavor"
