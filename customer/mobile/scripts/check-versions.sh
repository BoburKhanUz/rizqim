#!/usr/bin/env bash
# The version of a build that goes out, and the one Capacitor version on both sides of the bridge.
#   scripts/check-versions.sh [--release] [repository root]
#   --release: also right after the last one was tagged, the version has to be a new one
set -euo pipefail
kind=check
if [ "${1:-}" = --release ]; then kind=release; shift; fi
root="${1:-$(cd "$(dirname "$0")/../../.." && pwd)}"
exec node "$(dirname "$0")/check-versions.mjs" "$root" "$kind"
