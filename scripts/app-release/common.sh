# shellcheck shell=bash
# The two Flutter apps that go to Google Play (docs/MOBILE_RELEASE.md). Sourced by the scripts beside it:
#   app_settings partner|courier   sets app_dir (from the repository root), app_id and app_label
# RIZQIM_APPS_ROOT: another tree instead of this repository (test.sh).

# keytool and jarsigner of the JDK in use
if [ -n "${JAVA_HOME:-}" ]; then PATH="$JAVA_HOME/bin:$PATH"; fi

refuse() { echo "XATO: $1" >&2; exit 1; }

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck disable=SC2034 # read by the scripts that source this file
root="${RIZQIM_APPS_ROOT:-$(cd "$here/../.." && pwd)}"

# shellcheck disable=SC2034 # read by the scripts that source this file
app_settings() {
  case "${1:-}" in
    partner) app_dir=partner/mobile app_id=uz.rizqim.partner app_label='Rizqim Hamkor' ;;
    courier) app_dir=courier app_id=uz.rizqim.courier app_label='Rizqim Kuryer' ;;
    *) refuse "ilova nomi partner yoki courier bo'lsin, '${1:-}' emas" ;;
  esac
}

# version_of <file with the text of a pubspec.yaml>: "0.2.0 2"
version_of() { sed -nE 's/^version:[[:space:]]*([0-9]+\.[0-9]+\.[0-9]+)\+([0-9]+)[[:space:]]*(#.*)?$/\1 \2/p' "$1" | head -n 1; }

# The newest build tool of the Android SDK
android_tool() {
  local tool
  tool="$(find "${ANDROID_HOME:?ANDROID_HOME is not set}/build-tools" -name "$1" -type f | sort -V | tail -n 1)"
  [ -n "$tool" ] || refuse "$1 topilmadi: $ANDROID_HOME/build-tools"
  echo "$tool"
}
