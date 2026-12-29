#!/usr/bin/env bash
# May this commit go out under this tag? The tag names the version of pubspec.yaml, the commit is on main, and the build
# number is above the one of every earlier release: Google Play and a phone refuse anything else.
#   scripts/app-release/check-tag.sh partner|courier <tag>       (needs the whole history and the tags)
set -euo pipefail
# shellcheck source=scripts/app-release/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"
app="${1:-}" tag="${2:-}"
app_settings "$app"
cd "$root"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

read -r name build <<< "$(version_of "$app_dir/pubspec.yaml")" || true
[ -n "${build:-}" ] || refuse "$app_dir/pubspec.yaml dagi version 1.2.3+4 ko'rinishida emas"
[ "$tag" = "$app-v$name" ] || refuse "teg '$tag', $app_dir/pubspec.yaml da esa versiya $name: teg $app-v$name bo'lsin"

git rev-parse -q --verify refs/remotes/origin/main > /dev/null || refuse "origin/main yo'q: tarix to'liq olinmagan"
git merge-base --is-ancestor HEAD refs/remotes/origin/main || refuse "bu commit main'da yo'q: reliz faqat main'dan chiqadi"

while read -r earlier; do
  if [ -z "$earlier" ] || [ "$earlier" = "$tag" ]; then continue; fi
  git show "$earlier:$app_dir/pubspec.yaml" > "$work/pubspec.yaml" 2> /dev/null || refuse "$earlier tegidagi versiya o'qilmadi"
  read -r _ last <<< "$(version_of "$work/pubspec.yaml")" || true
  [ -n "${last:-}" ] || refuse "$earlier tegidagi versiya o'qilmadi"
  [ "$build" -gt "$last" ] || refuse "yig'ish raqami $build, $earlier da esa $last edi: pubspec.yaml da '+' dan keyingi raqamni oshiring"
done <<< "$(git tag --list "$app-v*")"
echo "ok    $app $name+$build"
