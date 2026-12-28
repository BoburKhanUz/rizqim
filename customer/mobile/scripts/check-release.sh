#!/usr/bin/env bash
# What can be refused before a release is built: a server that is not in servers.txt, a version that has gone out already.
# Prints the server's host.
#   VITE_API_URL=https://<host>/api/v1 scripts/check-release.sh
set -euo pipefail
cd "$(dirname "$0")/.."
url="${VITE_API_URL:-}"
# Before grep: it takes each line of a value for a pattern of its own, and one listed line would let the others through
if [[ "$url" =~ [[:space:]] ]]; then
  echo "VITE_API_URL bitta manzil bo'lsin: ichida bo'sh joy yoki yangi qator bor" >&2
  exit 1
fi
if ! grep -qxF -- "$url" servers.txt || [[ "$url" != https://* ]]; then
  echo "VITE_API_URL customer/mobile/servers.txt dagi manzillardan biri bo'lsin (hozir: $url)" >&2
  exit 1
fi
scripts/check-versions.sh --release >&2
host="${url#https://}"
echo "${host%%/*}"
