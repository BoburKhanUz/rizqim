#!/usr/bin/env bash
# What the kernel says about processes that died by themselves: segfaults, traps, out of memory. A PHP worker that dies
# writes nothing to the server's log, and the client sees only a closed connection: this is where the cause is.
# A CI step after a failed job (`if: failure()`); it never fails itself.
set -uo pipefail

if ! lines="$(sudo -n dmesg -T 2> /dev/null || dmesg -T 2> /dev/null)"; then
  echo "The kernel log cannot be read here: whether a process crashed is not known."
  exit 0
fi
dead="$(grep -E 'segfault at|traps: |general protection|Out of memory|oom-kill|Killed process' <<< "$lines" | tail -n 50)"
if [ -z "$dead" ]; then
  echo "The kernel log names no crashed or killed process."
  exit 0
fi
printf '%s\n' "$dead"
# On the job's page too, not only inside this step
if [ "${GITHUB_ACTIONS:-}" = true ]; then
  echo "::error title=A process crashed or was killed::$(tail -n 1 <<< "$dead")"
fi
