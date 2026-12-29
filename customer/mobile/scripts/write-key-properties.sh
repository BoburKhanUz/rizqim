#!/usr/bin/env bash
# Writes android/key.properties from KEYSTORE_PASSWORD, KEY_ALIAS and KEY_PASSWORD, in the form Java's Properties reads
# back unchanged: a backslash there begins an escape, spaces in front of a value are dropped, and a letter outside ASCII is
# another one when the file is read as a stream (the Flutter apps' build.gradle.kts). Used by every Android release.
#   scripts/write-key-properties.sh <file>
set -euo pipefail
file="${1:?usage: scripts/write-key-properties.sh <file>}"
value() {
  local LC_ALL=C.UTF-8 text="${1//\\/\\\\}" at code
  case "$text" in [[:space:]]*) text="\\$text" ;; esac
  for ((at = 0; at < ${#text}; at++)); do
    printf -v code '%d' "'${text:at:1}"
    if [ "$code" -gt 65535 ]; then
      printf '\\u%04x\\u%04x' $((0xd800 + ((code - 0x10000) >> 10))) $((0xdc00 + ((code - 0x10000) & 0x3ff)))
    elif [ "$code" -gt 126 ]; then
      printf '\\u%04x' "$code"
    else
      printf '%s' "${text:at:1}"
    fi
  done
}
umask 077
{
  echo "storeFile=release.keystore"
  echo "storePassword=$(value "${KEYSTORE_PASSWORD:?}")"
  echo "keyAlias=$(value "${KEY_ALIAS:?}")"
  echo "keyPassword=$(value "${KEY_PASSWORD:?}")"
} > "$file"
