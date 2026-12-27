#!/usr/bin/env bash
# Everything that needs no phone and no built package: the scripts' own tests, the versions, the native unit tests.
#   scripts/check.sh           all of it (needs the Android SDK)
#   scripts/check.sh scripts   without the Android part
set -euo pipefail
cd "$(dirname "$0")/.."
node --test scripts/*.test.mjs
scripts/check-versions.sh
if [ "${1:-}" != scripts ]; then
  (cd android && ./gradlew --no-daemon :app:testProdDebugUnitTest)
fi
