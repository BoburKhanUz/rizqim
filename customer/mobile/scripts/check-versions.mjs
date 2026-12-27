// - android/version.properties: versionCode above the one of the last tag customer-app-v*, versionName X.Y.Z
// - @capacitor/core: exactly the same version in customer/mobile and customer/miniapp, declared and locked; cli and android
//   of that version too (the page's half and the phone's half of the bridge speak one protocol)
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'

const [root, kind] = process.argv.slice(2)
const VERSION_FILE = 'customer/mobile/android/version.properties'
const problems = []

const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim()
const readVersion = (text) => ({ code: Number(/^versionCode=(\d+)\s*$/m.exec(text)?.[1]), name: /^versionName=(\S+)\s*$/m.exec(text)?.[1] ?? '' })

const now = readVersion(readFileSync(join(root, VERSION_FILE), 'utf8'))
if (!Number.isInteger(now.code) || now.code < 1) problems.push(`${VERSION_FILE}: versionCode is not a number above 0`)
if (!/^\d+\.\d+\.\d+$/.test(now.name)) problems.push(`${VERSION_FILE}: versionName is not X.Y.Z (${now.name})`)

const [lastTag] = git('tag', '--list', 'customer-app-v*', '--sort=-version:refname').split('\n').filter(Boolean)
if (lastTag) {
  const last = readVersion(git('show', `${lastTag}:${VERSION_FILE}`))
  // The tag of this very commit is this version, not the one before: a check of that commit passes, a second release does not
  const same = kind !== 'release' && git('rev-list', '-n1', lastTag) === git('rev-parse', 'HEAD') && last.code === now.code
  if (!same && !(now.code > last.code)) problems.push(`versionCode ${now.code} is not above ${last.code} of ${lastTag}: a phone would refuse the update`)
}
if (kind === 'release' && git('tag', '--list', `customer-app-v${now.name}`)) problems.push(`versionName ${now.name} has gone out already: the tag customer-app-v${now.name} is there`)

const json = (path) => JSON.parse(readFileSync(join(root, path), 'utf8'))
const versions = {}
for (const folder of ['customer/mobile', 'customer/miniapp']) {
  versions[`${folder}/package.json`] = json(`${folder}/package.json`).dependencies?.['@capacitor/core']
  versions[`${folder}/package-lock.json`] = json(`${folder}/package-lock.json`).packages?.['node_modules/@capacitor/core']?.version
}
const shell = json('customer/mobile/package.json')
versions['@capacitor/android'] = shell.dependencies?.['@capacitor/android']
versions['@capacitor/cli'] = shell.devDependencies?.['@capacitor/cli']
const [core] = Object.values(versions)
if (!/^\d+\.\d+\.\d+$/.test(core ?? '')) problems.push(`@capacitor/core is not one exact version (${core})`)
for (const [where, version] of Object.entries(versions)) if (version !== core) problems.push(`Capacitor ${version} in ${where}, ${core} in customer/mobile/package.json`)

for (const problem of problems) console.error(`FAIL  ${problem}`)
if (problems.length > 0) process.exitCode = 1
else console.log(`ok    version ${now.name} (${now.code})${lastTag ? `, after ${lastTag}` : ', no release before it'}; Capacitor ${core}`)
