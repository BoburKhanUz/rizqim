#!/usr/bin/env bash
# Builds the customer app's Android package.
#   scripts/build.sh demo      sample data inside the app, no server: installs beside the real app as "Rizqim Namuna"
#   scripts/build.sh release   the real app; needs VITE_API_URL=https://<host>/api/v1 (docs/OPERATIONS.md)
# Needs Node 24, JDK 21, ANDROID_HOME with platform 37. Signed with the debug key unless android/key.properties exists.
set -euo pipefail
cd "$(dirname "$0")/.."
kind="${1:-}"
miniapp=../miniapp

case "$kind" in
  demo)
    bundle="$miniapp/dist-app-demo"; variant=Demo; flavor=demo
    unset VITE_API_URL
    (cd "$miniapp" && VITE_DEMO=true npx vite build --mode app)
    ;;
  release)
    bundle="$miniapp/dist-app"; variant=Prod; flavor=prod
    if [[ ! "${VITE_API_URL:-}" =~ ^https://[^/]+ ]]; then
      echo "VITE_API_URL must be the server's https address, for example https://api.example.uz/api/v1" >&2
      exit 1
    fi
    export VITE_API_URL
    unset VITE_DEMO VITE_FAKE_NATIVE
    (cd "$miniapp" && npx vite build --mode app)
    ;;
  *)
    echo "usage: scripts/build.sh demo|release" >&2
    exit 2
    ;;
esac

rm -rf web
mkdir web
cp -R "$bundle/." web/
cp www/old-webview.html web/
npx cap sync android
(cd android && ./gradlew --no-daemon ":app:assemble${variant}Release")

apk="android/app/build/outputs/apk/$flavor/release/app-$flavor-release.apk"
test -f "$apk"
scripts/check-size.sh "$apk"
scripts/check-manifest.sh "$apk" "$flavor"
echo "$PWD/$apk"
