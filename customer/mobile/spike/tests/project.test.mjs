// The generated Android project and the configuration, checked as text (no Android SDK needed): what a line-by-line
// review found right must stay right.
import assert from 'node:assert/strict'
import { existsSync, readFileSync, readdirSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const spike = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const read = (path) => readFileSync(join(spike, path), 'utf8')
const pkg = JSON.parse(read('package.json'))
const lock = JSON.parse(read('package-lock.json'))
const manifest = read('android/app/src/main/AndroidManifest.xml')
const config = read('capacitor.config.ts')

test('every dependency is pinned to one exact version, and the lock file agrees', () => {
  const all = { ...pkg.dependencies, ...pkg.devDependencies }
  for (const [name, version] of Object.entries(all)) {
    assert.match(version, /^\d+\.\d+\.\d+$/, `${name} is not pinned: ${version}`)
    assert.equal(lock.packages[`node_modules/${name}`]?.version, version, `${name} in package-lock.json`)
  }
  assert.equal(pkg.dependencies['@capacitor/core'], pkg.dependencies['@capacitor/android'])
  assert.equal(pkg.dependencies['@capacitor/core'], pkg.devDependencies['@capacitor/cli'])
  assert.match(pkg.dependencies['@capacitor/core'], /^9\./)
})

test('the Gradle project names exactly the plugins of package.json', () => {
  const settings = read('android/capacitor.settings.gradle')
  const linked = [...settings.matchAll(/node_modules\/(@[\w-]+\/[\w-]+)\//g)].map((match) => match[1]).sort()
  const expected = Object.keys(pkg.dependencies).filter((name) => name !== '@capacitor/core').sort()
  assert.deepEqual(linked, expected, 'run `npx cap sync android` after changing the plugins')
})

test('SDK levels: Android 8 and up, built against 37, target 36 stated in the app module', () => {
  const variables = read('android/variables.gradle')
  assert.match(variables, /minSdkVersion = 26\b/)
  assert.match(variables, /compileSdkVersion = 37\b/)
  assert.match(variables, /targetSdkVersion = 36\b/)
  // Without this line Android Gradle Plugin 9 takes compileSdk as the target
  assert.match(read('android/app/build.gradle'), /^\s*targetSdkVersion rootProject\.ext\.targetSdkVersion$/m)
  assert.match(read('android/build.gradle'), /com\.android\.tools\.build:gradle:9\.\d+\.\d+'/)
  assert.match(read('android/gradle/wrapper/gradle-wrapper.properties'), /gradle-9\.\d+(\.\d+)?-all\.zip/)
})

test('manifest: no backup, no transfer to another phone, four permissions, one exported activity', () => {
  assert.match(manifest, /android:allowBackup="false"/)
  assert.match(manifest, /android:dataExtractionRules="@xml\/data_extraction_rules"/)
  assert.match(manifest, /android:fullBackupContent="@xml\/backup_rules"/)
  for (const file of ['data_extraction_rules.xml', 'backup_rules.xml']) {
    const rules = read(`android/app/src/main/res/xml/${file}`)
    for (const domain of ['root', 'file', 'database', 'sharedpref', 'external']) assert.ok(rules.includes(`<exclude domain="${domain}" path="." />`), `${file}: ${domain}`)
  }
  assert.match(read('android/app/src/main/res/xml/data_extraction_rules.xml'), /<device-transfer>/)

  const permissions = [...manifest.matchAll(/<uses-permission android:name="android\.permission\.(\w+)"/g)].map((match) => match[1]).sort()
  assert.deepEqual(permissions, ['ACCESS_COARSE_LOCATION', 'ACCESS_FINE_LOCATION', 'INTERNET', 'POST_NOTIFICATIONS'])

  assert.equal([...manifest.matchAll(/android:exported="true"/g)].length, 1)
  assert.ok(!manifest.includes('<provider'), 'no file provider: the customer app shares no files')
  assert.ok(!manifest.includes('usesCleartextTraffic'))
  assert.match(manifest, /android:windowSoftInputMode="adjustResize"/)
  assert.match(manifest, /android:enableOnBackInvokedCallback="true"/)
  assert.match(manifest, /android:launchMode="singleTask"/)
})

test('the payment link: rizqim://pay only, openable from a browser', () => {
  const filter = /<intent-filter>\s*<action android:name="android\.intent\.action\.VIEW" \/>\s*<category android:name="android\.intent\.category\.DEFAULT" \/>\s*<category android:name="android\.intent\.category\.BROWSABLE" \/>\s*<data android:scheme="@string\/pay_scheme" android:host="pay" \/>\s*<\/intent-filter>/
  assert.match(manifest, filter)
  assert.equal([...manifest.matchAll(/<data /g)].length, 1, 'no other link opens the app')
  const strings = read('android/app/src/main/res/values/strings.xml')
  const base = JSON.parse(read('capacitor.base.json'))
  assert.ok(strings.includes(`<string name="pay_scheme">${base.payScheme}</string>`))
  assert.ok(strings.includes(`<string name="package_name">${base.appId}</string>`))
  assert.ok(read('android/app/build.gradle').includes(`applicationId "${base.appId}"`))
})

test('the shell loads only its own code, and tells an old WebView apart', () => {
  assert.ok(!/^\s*url:/m.test(config), 'no server.url')
  assert.ok(!/allowNavigation:/.test(config), 'no allowNavigation')
  assert.match(config, /androidScheme: 'https'/)
  assert.match(config, /hostname: 'localhost'/)
  assert.match(config, /minWebViewVersion: 111/)
  assert.match(config, /errorPath: 'old-webview\.html'/)
  assert.match(config, /cleartext: plainHttp/)
  assert.match(config, /allowMixedContent: plainHttp/)
  const page = read('www/old-webview.html')
  assert.ok(!/<script/i.test(page), 'the page must work without script: plugins and modern JavaScript are not available there')
  assert.ok(!/(var\(|display:\s*(flex|grid)|<link )/i.test(page), 'only what a very old browser renders')
  for (const words of ['Android System WebView', 'Yangilash', 'Обновить', 'Update']) assert.ok(page.includes(words), words)
})

test('the native code of the spike is two files, and its plugin is registered before the bridge starts', () => {
  const dir = 'android/app/src/main/java/uz/rizqim/customer/spike'
  assert.deepEqual(readdirSync(join(spike, dir)).sort(), ['MainActivity.java', 'SpikeDevicePlugin.java'])
  const activity = read(`${dir}/MainActivity.java`)
  assert.ok(activity.indexOf('registerPlugin(SpikeDevicePlugin.class)') < activity.indexOf('super.onCreate('))
  const plugin = read(`${dir}/SpikeDevicePlugin.java`)
  const methods = [...plugin.matchAll(/@PluginMethod\s+public void (\w+)\(/g)].map((match) => match[1]).sort()
  assert.deepEqual(methods, ['info', 'kill', 'memory', 'sinceProcessStart'])
})

test('nothing secret or generated is in the tree', () => {
  assert.ok(!existsSync(join(spike, 'android/app/google-services.json')) || read('.gitignore').includes('android/app/google-services.json'))
  const ignore = read('.gitignore')
  for (const line of ['node_modules/', '.work/', 'web/', 'server/fake-api.mjs', 'android/app/google-services.json']) assert.ok(ignore.includes(line), line)
})

test('the test page states its policy and loads no script from outside', () => {
  const page = read('www/spike/index.html')
  assert.match(page, /Content-Security-Policy" content="default-src 'self'; script-src 'self'; style-src 'self';/)
  assert.ok(!/unsafe-(inline|eval)/.test(page))
  for (const src of [...page.matchAll(/(?:src|href)="([^"]+)"/g)].map((match) => match[1])) assert.ok(!/^(https?:)?\/\//.test(src), src)
  assert.ok(!/ style="/.test(page) && !/<script>[^<]/.test(page), 'no inline style or script')
})
