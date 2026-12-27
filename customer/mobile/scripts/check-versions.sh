#!/usr/bin/env bash
# The version of a build that goes out, and the one Capacitor version on both sides of the bridge.
#   scripts/check-versions.sh [repository root]
set -euo pipefail
root="${1:-$(cd "$(dirname "$0")/../../.." && pwd)}"
exec node "$(dirname "$0")/check-versions.mjs" "$root"
