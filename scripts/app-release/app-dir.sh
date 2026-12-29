#!/usr/bin/env bash
# The folder of an app, from the repository root:  scripts/app-release/app-dir.sh partner|courier
set -euo pipefail
# shellcheck source=scripts/app-release/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"
app_settings "${1:-}"
echo "$app_dir"
