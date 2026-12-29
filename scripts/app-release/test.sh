#!/usr/bin/env bash
# Tests the scripts of this folder without Flutter and without a real key: throw-away git repositories, tiny packages made by
# aapt2, keys that live for the run. Needs ANDROID_HOME and a JDK.   bash scripts/app-release/test.sh
set -euo pipefail
# shellcheck source=scripts/app-release/common.sh
source "$(dirname "${BASH_SOURCE[0]}")/common.sh"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
export GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.com GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.com
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1
failures=0

# expect <name> <pass|fail> <text the output must hold> <command>...
expect() {
  local name="$1" want="$2" needle="$3" out rc=0 got=pass
  shift 3
  out="$("$@" 2>&1)" || rc=$?
  [ "$rc" -eq 0 ] || got=fail
  if [ "$got" != "$want" ] || [[ "$out" != *"$needle"* ]]; then
    echo "FAIL $name: wanted $want with '$needle', got $got"
    printf '%s\n' "$out"
    failures=$((failures + 1))
  else
    echo "ok   $name"
  fi
}

# --- check-tag.sh ---
repo="$work/repo"
export RIZQIM_APPS_ROOT="$repo"
git init -q -b main "$repo"
g() { git -C "$repo" "$@"; }
# release <app folder> <version>: a commit on main with that version
release() {
  mkdir -p "$repo/$1"
  printf 'name: x\nversion: %s\n' "$2" > "$repo/$1/pubspec.yaml"
  g add -A
  g commit -q --allow-empty -m "$2"
  g update-ref refs/remotes/origin/main HEAD
}
tag_check() { bash "$here/check-tag.sh" "$@"; }

release partner/mobile 0.2.0+2
expect 'the first release' pass 'ok    partner 0.2.0+2' tag_check partner partner-v0.2.0
expect 'the tag is another version' fail "teg partner-v0.2.0 bo'lsin" tag_check partner partner-v0.3.0
expect 'the tag of the other app' fail "teg partner-v0.2.0 bo'lsin" tag_check partner courier-v0.2.0
expect 'an unknown app' fail 'partner yoki courier' tag_check waiter waiter-v0.2.0
g tag partner-v0.2.0
expect 'a run again for the same tag' pass 'ok    partner 0.2.0+2' tag_check partner partner-v0.2.0
release partner/mobile 0.2.1+2
expect 'the build number was forgotten' fail 'partner-v0.2.0 da esa 2 edi' tag_check partner partner-v0.2.1
release partner/mobile 0.10.0+10
g tag partner-v0.10.0
release partner/mobile 0.9.0+9
expect 'below a release that is not the newest by name' fail 'partner-v0.10.0 da esa 10 edi' tag_check partner partner-v0.9.0
release courier 0.1.0+1
expect "the other app's releases do not count" pass 'ok    courier 0.1.0+1' tag_check courier courier-v0.1.0
release partner/mobile 0.11
expect 'a version without a build number' fail "ko'rinishida emas" tag_check partner partner-v0.11
release partner/mobile 0.11.0+11
expect 'the next release' pass 'ok    partner 0.11.0+11' tag_check partner partner-v0.11.0
g commit -q --allow-empty -m 'not on main'
expect 'a commit that is not on main' fail "main'da yo'q" tag_check partner partner-v0.11.0
g update-ref -d refs/remotes/origin/main
expect 'no origin/main to compare with' fail "origin/main yo'q" tag_check partner partner-v0.11.0

# --- build.sh: what it refuses before it builds anything ---
mkdir -p "$repo/customer/mobile" "$repo/partner/mobile/android"
printf 'https://api.example.uz/api/v1\nhttps://api.stg.example.uz/api/v1\n' > "$repo/customer/mobile/servers.txt"
build() { env -u FIREBASE_APP_ID -u FIREBASE_API_KEY -u FIREBASE_SENDER_ID -u FIREBASE_PROJECT_ID "$@"; }
good=(FIREBASE_APP_ID=1:42:android:0a FIREBASE_API_KEY=no-key FIREBASE_SENDER_ID=42 FIREBASE_PROJECT_ID=no-project)
run=(bash "$here/build.sh" partner release production "$work/out")
expect 'a release for staging' fail 'faqat production' build bash "$here/build.sh" partner release staging "$work/out"
expect 'no signing key' fail "imzo kaliti hali yo'q" build "${good[@]}" "${run[@]}"
touch "$repo/partner/mobile/android/key.properties"
expect 'no Firebase values' fail "FIREBASE_APP_ID yo'q" build "${run[@]}"
expect 'one Firebase value is missing' fail "FIREBASE_PROJECT_ID yo'q" build "${good[@]:0:3}" "${run[@]}"
expect 'the Firebase app of another project' fail 'shu loyihaning' build "${good[@]}" FIREBASE_SENDER_ID=43 "${run[@]}"
expect 'a new line pasted with a value' fail 'ortiqcha belgi' build "${good[@]}" $'FIREBASE_API_KEY=no-key\n' "${run[@]}"
mkdir -p "$work/full" && touch "$work/full/x"
expect 'an output folder with files' fail "bo'sh emas" build "${good[@]}" bash "$here/build.sh" partner release production "$work/full"

# --- check-package.sh ---
aapt2="$(android_tool aapt2)"
platform="$(find "$ANDROID_HOME/platforms" -name android.jar -path '*/android-3[6-9]*' | sort -V | tail -n 1)"
[ -n "$platform" ] || refuse "Android 36+ platformasi topilmadi: $ANDROID_HOME/platforms"
printf 'permission android.permission.INTERNET # the server\nservice uz.rizqim.partner.Ring shortService\n' > "$repo/partner/mobile/android/release-manifest.txt"
ring='<service android:name="uz.rizqim.partner.Ring" android:foregroundServiceType="shortService" android:exported="false"/>'
internet='<uses-permission android:name="android.permission.INTERNET"/>'
# package <name> <package> <targetSdk> <attributes of application> <permissions> <services>: <name>.apk and <name>.aab
package() {
  local dir="$work/package"
  rm -rf "$dir" && mkdir -p "$dir/base/manifest" "$dir/res/values"
  echo '<resources><string name="app_name">x</string></resources>' > "$dir/res/values/strings.xml"
  cat > "$dir/AndroidManifest.xml" <<XML
<manifest xmlns:android="http://schemas.android.com/apk/res/android" package="$2" android:versionCode="1" android:versionName="1">
<uses-sdk android:minSdkVersion="26" android:targetSdkVersion="$3"/>$5<application android:label="@string/app_name" $4>$6</application></manifest>
XML
  "$aapt2" compile --dir "$dir/res" -o "$dir/res.zip"
  "$aapt2" link -I "$platform" --manifest "$dir/AndroidManifest.xml" -o "$work/$1.apk" "$dir/res.zip"
  "$aapt2" link --proto-format -I "$platform" --manifest "$dir/AndroidManifest.xml" -o "$dir/proto.apk" "$dir/res.zip"
  unzip -q "$dir/proto.apk" -d "$dir/proto"
  mv "$dir/proto/AndroidManifest.xml" "$dir/base/manifest/"
  mv "$dir/proto/resources.pb" "$dir/base/"
  (cd "$dir" && zip -qr "$work/$1.aab" base)
}
package good uz.rizqim.partner 36 '' "$internet" "$ring"
package other uz.rizqim.other 36 '' "$internet" "$ring"
package old uz.rizqim.partner 35 '' "$internet" "$ring"
package debug uz.rizqim.partner 36 'android:debuggable="true"' "$internet" "$ring"
package more uz.rizqim.partner 36 '' "$internet<uses-permission android:name=\"android.permission.CAMERA\"/>" "$ring"
package less uz.rizqim.partner 36 '' '' "$ring"
package type uz.rizqim.partner 36 '' "$internet" "${ring/shortService/dataSync}"
package silent uz.rizqim.partner 36 '' "$internet" ''
for kind in apk aab; do
  check() { bash "$here/check-package.sh" partner "$work/$1.$kind"; }
  expect "$kind: as the list says" pass "2 ta ruxsat va servis" check good
  expect "$kind: another package" fail 'paket nomi' check other
  expect "$kind: an old targetSdk" fail 'targetSdk 36 emas' check old
  expect "$kind: debuggable" fail 'debug uchun' check debug
  expect "$kind: one permission more" fail '> permission android.permission.CAMERA' check more
  expect "$kind: one permission less" fail '< permission android.permission.INTERNET' check less
  expect "$kind: another service type" fail '< service uz.rizqim.partner.Ring shortService' check type
  expect "$kind: the service is gone" fail '< service uz.rizqim.partner.Ring shortService' check silent
done
expect 'a bad file is not hidden by a good one after it' fail 'CAMERA' bash "$here/check-package.sh" partner "$work/more.apk" "$work/good.apk"

# --- check-signatures.sh ---
apksigner="$(android_tool apksigner)"
# sign <name of the certificate> <file>
sign() {
  local store="$work/${1// /-}.keystore"
  [ -f "$store" ] || keytool -genkeypair -keystore "$store" -alias k -keyalg RSA -keysize 2048 -validity 2 -dname "CN=$1" -storepass throwaway 2> /dev/null
  if [[ "$2" == *.aab ]]; then jarsigner -keystore "$store" -storepass throwaway "$2" k > /dev/null
  else "$apksigner" sign --ks "$store" --ks-pass pass:throwaway "$2"; fi
}
signatures() { bash "$here/check-signatures.sh" "$@"; }
for name in one two mine; do cp "$work/good.apk" "$work/$name.apk"; cp "$work/good.aab" "$work/$name.aab"; done
expect 'an APK that is not signed' fail 'imzolanmagan' signatures "$work/one.apk"
expect 'a bundle that is not signed' fail 'imzolanmagan' signatures "$work/one.aab"
sign Upload "$work/one.apk"
sign Upload "$work/one.aab"
sign Other "$work/two.aab"
sign 'Android Debug' "$work/mine.apk"
sign 'Android Debug' "$work/mine.aab"
print="$(keytool -list -v -keystore "$work/Upload.keystore" -storepass throwaway 2> /dev/null | sed -n 's/^.*SHA256: //p' | head -n 1)"
expect 'one key: its print as Play Console shows it' pass "$print" signatures "$work/one.apk" "$work/one.aab"
expect 'two keys' fail 'har xil kalit' signatures "$work/one.apk" "$work/two.aab"
expect 'an APK with the debug key' fail 'debug kalit' signatures "$work/mine.apk"
expect 'a bundle with the debug key' fail 'debug kalit' signatures "$work/mine.aab"

if [ "$failures" -ne 0 ]; then
  echo "$failures test(s) failed"
  exit 1
fi
echo 'all tests passed'
