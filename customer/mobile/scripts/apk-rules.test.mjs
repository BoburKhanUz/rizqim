import assert from 'node:assert/strict'
import { test } from 'node:test'
import { apkProblems } from './apk-rules.mjs'

const ANDROID = 'http://schemas.android.com/apk/res/android:'
const permission = (name) => `      E: uses-permission (line=1)\n        A: ${ANDROID}name(0x01010003)="${name}" (Raw: "${name}")\n`
const PERMISSIONS = [
  'android.permission.INTERNET', 'android.permission.POST_NOTIFICATIONS', 'android.permission.ACCESS_COARSE_LOCATION', 'android.permission.ACCESS_FINE_LOCATION',
  'android.permission.ACCESS_NETWORK_STATE', 'android.permission.WAKE_LOCK', 'com.google.android.c2dm.permission.RECEIVE',
]
const PROD_LINKS = `              E: intent-filter (line=1)
                  E: data (line=1)
                    A: ${ANDROID}scheme(0x01010027)="rizqim" (Raw: "rizqim")
                    A: ${ANDROID}host(0x01010028)="pay" (Raw: "pay")
              E: intent-filter (line=1)
                  E: data (line=1)
                    A: ${ANDROID}scheme(0x01010027)="https" (Raw: "https")
                    A: ${ANDROID}host(0x01010028)="links.rizqim.uz" (Raw: "links.rizqim.uz")
                    A: ${ANDROID}pathPrefix(0x0101002b)="/p/" (Raw: "/p/")
`

// As "aapt2 dump xmltree --file AndroidManifest.xml" prints it
const manifest = (id, links) => `N: android=http://schemas.android.com/apk/res/android (line=2)
  E: manifest (line=2)
    A: package="${id}" (Raw: "${id}")
      E: uses-sdk (line=7)
        A: ${ANDROID}minSdkVersion(0x0101020c)=26
        A: ${ANDROID}targetSdkVersion(0x01010270)=36
${[...PERMISSIONS, `${id}.DYNAMIC_RECEIVER_NOT_EXPORTED_PERMISSION`].map(permission).join('')}      E: application (line=37)
        A: ${ANDROID}allowBackup(0x01010280)=false
        A: ${ANDROID}fullBackupContent(0x010104eb)=@0x7f0c0000
        A: ${ANDROID}usesCleartextTraffic(0x010104ec)=false
        A: ${ANDROID}networkSecurityConfig(0x01010527)=@0x7f0c0003
        A: ${ANDROID}dataExtractionRules(0x0101063e)=@0x7f0c0001
          E: activity (line=55)
            A: ${ANDROID}name(0x01010003)="uz.rizqim.app.MainActivity" (Raw: "uz.rizqim.app.MainActivity")
            A: ${ANDROID}exported(0x01010010)=true
            A: ${ANDROID}screenOrientation(0x0101001e)=1
${links}          E: receiver (line=110)
            A: ${ANDROID}name(0x01010003)="com.google.firebase.iid.FirebaseInstanceIdReceiver" (Raw: "x")
            A: ${ANDROID}permission(0x01010006)="com.google.android.c2dm.permission.SEND" (Raw: "x")
            A: ${ANDROID}exported(0x01010010)=true
`

const CONFIG = {
  loggingBehavior: 'none',
  server: { androidScheme: 'https', hostname: 'localhost', errorPath: 'old-webview.html', cleartext: false },
  android: { minWebViewVersion: 111, allowMixedContent: false, webContentsDebuggingEnabled: false },
  plugins: { RizqimSession: { apiUrl: 'https://api.example.uz/api/v1' } },
}
const html = (connect) => `<meta http-equiv="Content-Security-Policy" content="default-src 'self'; connect-src ${connect}; img-src 'self'">`
const page = { name: 'old-webview.html', text: '' }

const prod = (change = {}) => ({ flavor: 'prod', manifest: manifest('uz.rizqim.app', PROD_LINKS), config: CONFIG, indexHtml: html("'self' https://api.example.uz wss://api.example.uz"), assets: [page, { name: 'assets/a.js', text: 'x' }], ...change })
const demo = (change = {}) => ({ flavor: 'demo', manifest: manifest('uz.rizqim.app.namuna', ''), config: { ...CONFIG, plugins: { RizqimSession: {} } }, indexHtml: html("'none'"), assets: [page, { name: 'assets/a.js', text: 'rizqim-namuna-build' }], ...change })

test('the two packages as they should be', () => {
  assert.deepEqual(apkProblems(prod()), [])
  assert.deepEqual(apkProblems(demo()), [])
})

const refused = (name, input, problem) => test(name, () => {
  const problems = apkProblems(input)
  assert.ok(problems.some((text) => problem.test(text)), `expected ${problem}, got ${JSON.stringify(problems)}`)
})
const changed = (from, to) => prod({ manifest: prod().manifest.replace(from, to) })
const configured = (change) => prod({ config: { ...CONFIG, ...change } })

for (const name of ['ACCESS_BACKGROUND_LOCATION', 'FOREGROUND_SERVICE', 'USE_FULL_SCREEN_INTENT', 'READ_SMS', 'READ_CONTACTS', 'CAMERA', 'READ_EXTERNAL_STORAGE']) {
  refused(`no ${name}`, changed(permission('android.permission.WAKE_LOCK'), permission('android.permission.WAKE_LOCK') + permission(`android.permission.${name}`)), new RegExp(`not in the plan: android.permission.${name}`))
}
refused('a permission lost', changed(permission('android.permission.POST_NOTIFICATIONS'), ''), /missing: android.permission.POST_NOTIFICATIONS/)
refused('backup on', changed(/allowBackup\(0x01010280\)=false/, 'allowBackup(0x01010280)=true'), /allowBackup/)
refused('no data extraction rules', changed(/.*dataExtractionRules.*\n/, ''), /dataExtractionRules/)
refused('unencrypted connections', changed(/usesCleartextTraffic\(0x010104ec\)=false/, 'usesCleartextTraffic(0x010104ec)=true'), /usesCleartextTraffic/)
refused('not portrait', changed(/.*screenOrientation.*\n/, ''), /portrait/)
refused('debuggable', changed('allowBackup(0x01010280)=false', `allowBackup(0x01010280)=false\n        A: ${ANDROID}debuggable(0x0101000f)=true`), /debuggable/)
refused('another target', changed('=36', '=37'), /targetSdk is 37/)
refused('a component open to other apps', changed(/.*permission\(0x01010006\).*\n/, ''), /open to other apps: com.google.firebase/)
refused('a link that is not in the plan', changed('"/p/"', '"/"'), /the links are/)
refused('a remote page', configured({ server: { ...CONFIG.server, url: 'https://rizqim.uz' } }), /server\.url/)
refused('other pages inside the app', configured({ server: { ...CONFIG.server, allowNavigation: ['*'] } }), /allowNavigation/)
refused('no page for an old WebView', prod({ assets: [] }), /errorPath/)
refused('no address of that page', configured({ server: { ...CONFIG.server, errorPath: undefined } }), /errorPath/)
refused('calls written to the log', configured({ loggingBehavior: 'debug' }), /loggingBehavior/)
refused('a page open to a debugger', configured({ android: { minWebViewVersion: 111 } }), /webContentsDebuggingEnabled/)
refused('sample data in the real app', prod({ assets: demo().assets }), /SAMPLE DATA/)
refused('the sample bundle under the real app’s name', { ...demo(), flavor: 'prod' }, /SAMPLE DATA/)
refused('the tests’ fake phone', prod({ assets: [page, { name: 'a.js', text: 'x.__rizqimNative' }] }), /fake phone/)
refused('two servers', prod({ indexHtml: html("'self' https://other.example") }), /different servers/)
refused('no server', configured({ plugins: {} }), /no https address/)
for (const apiUrl of ['https://api.example.uz\nhttps://evil.example/api/v1', 'https://api.example.uz/api/v1\nhttps://evil.example', 'https://api.example.uz ', '\nhttps://api.example.uz/api/v1']) {
  refused(`an address of several (${JSON.stringify(apiUrl)})`, configured({ plugins: { RizqimSession: { apiUrl } } }), /no https address/)
}
refused('a sample build that may reach the network', demo({ indexHtml: html("'self'") }), /may reach the network/)
refused('a sample build that catches the real links', demo({ manifest: manifest('uz.rizqim.app.namuna', PROD_LINKS) }), /the links are/)
refused('a manifest nobody can read', prod({ manifest: '' }), /could not be read/)
