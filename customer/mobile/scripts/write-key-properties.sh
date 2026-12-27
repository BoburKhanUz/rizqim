#!/usr/bin/env bash
# Writes android/key.properties from KEYSTORE_PASSWORD, KEY_ALIAS and KEY_PASSWORD, in the form Java's Properties reads
# back unchanged: a backslash there begins an escape, and spaces in front of a value are dropped.
#   scripts/write-key-properties.sh <file>
set -euo pipefail
file="${1:?usage: scripts/write-key-properties.sh <file>}"
value() {
  local text="${1//\\/\\\\}"
  case "$text" in [[:space:]]*) text="\\$text" ;; esac
  printf '%s' "$text"
}
umask 077
{
  echo "storeFile=release.keystore"
  echo "storePassword=$(value "${KEYSTORE_PASSWORD:?}")"
  echo "keyAlias=$(value "${KEY_ALIAS:?}")"
  echo "keyPassword=$(value "${KEY_PASSWORD:?}")"
} > "$file"
