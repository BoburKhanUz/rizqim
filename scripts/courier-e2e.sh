#!/usr/bin/env bash
# K1-I: one courier's day across the whole stack, in one command:
#
#   scripts/courier-e2e.sh                      # Laravel + Reverb on a fresh database, the tests, stop and clean up
#   scripts/courier-e2e.sh -- --name revoked    # arguments after `--` go to `dart test`
#
# e2e/courier: the customer orders in the Mini App, the store cooks and assigns, the courier app's data layer carries it
# and hands it over by the customer's code; the live channel and the reads without it; a day offline with an order given
# away meanwhile; a cancel on the way; a revoked phone; another courier; the same courier in the Mini App.
# The stack is the one of courier/tool/server-check.sh (its header: what it needs and the COURIER_CHECK_* variables).
set -euo pipefail
exec "$(dirname "${BASH_SOURCE[0]}")/../courier/tool/server-check.sh" --e2e "$@"
