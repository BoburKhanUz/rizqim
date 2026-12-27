import assert from 'node:assert/strict'
import { execFileSync, spawnSync } from 'node:child_process'
import { cpSync, existsSync, mkdirSync, mkdtempSync, rmSync, truncateSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { test } from 'node:test'

const script = (name) => join(import.meta.dirname, name)
const run = (name, ...args) => spawnSync('bash', [script(name), ...args], { encoding: 'utf8' })

function folder(t) {
  const dir = mkdtempSync(join(tmpdir(), 'rizqim-check-'))
  t.after(() => rmSync(dir, { recursive: true, force: true }))
  return dir
}

test('check-size: 25 MB passes, a byte more does not', (t) => {
  const apk = join(folder(t), 'a.apk')
  writeFileSync(apk, '')
  truncateSync(apk, 25 * 1024 * 1024)
  assert.equal(run('check-size.sh', apk).status, 0)
  truncateSync(apk, 25 * 1024 * 1024 + 1)
  const red = run('check-size.sh', apk)
  assert.equal(red.status, 1)
  assert.match(red.stderr, /more than/)
  assert.notEqual(run('check-size.sh', join(folder(t), 'missing.apk')).status, 0)
})

function repository(t) {
  const root = folder(t)
  const git = (...args) => execFileSync('git', ['-c', 'user.name=t', '-c', 'user.email=t@example.invalid', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', ...args], { cwd: root, stdio: 'pipe' })
  const write = (path, text) => {
    mkdirSync(dirname(join(root, path)), { recursive: true })
    writeFileSync(join(root, path), text)
  }
  const version = (code, name) => write('customer/mobile/android/version.properties', `# x\nversionCode=${code}\nversionName=${name}\n`)
  const capacitor = ({ shell = '9.2.1', page = '9.2.1', locked = '9.2.1', android = '9.2.1' } = {}) => {
    write('customer/mobile/package.json', JSON.stringify({ dependencies: { '@capacitor/core': shell, '@capacitor/android': android }, devDependencies: { '@capacitor/cli': shell } }))
    write('customer/mobile/package-lock.json', JSON.stringify({ packages: { 'node_modules/@capacitor/core': { version: shell } } }))
    write('customer/miniapp/package.json', JSON.stringify({ dependencies: { '@capacitor/core': page } }))
    write('customer/miniapp/package-lock.json', JSON.stringify({ packages: { 'node_modules/@capacitor/core': { version: locked } } }))
  }
  git('init', '-q')
  version(1, '1.0.0')
  capacitor()
  const release = (tag) => {
    git('add', '-A')
    git('commit', '-qm', tag)
    git('tag', tag)
  }
  return { root, version, capacitor, release, commit: () => git('commit', '-qm', 'next', '--allow-empty') }
}

test('check-versions: the first release, its tag, then only a higher versionCode', (t) => {
  const repo = repository(t)
  assert.match(run('check-versions.sh', repo.root).stdout, /no release before it/)
  repo.release('customer-app-v1.0.0')
  assert.equal(run('check-versions.sh', repo.root).status, 0)
  repo.commit()
  assert.match(run('check-versions.sh', repo.root).stderr, /versionCode 1 is not above 1/)
  repo.version(2, '1.1.0')
  assert.equal(run('check-versions.sh', repo.root).status, 0)
  repo.version(2, '1.1')
  assert.match(run('check-versions.sh', repo.root).stderr, /not X\.Y\.Z/)
})

test('check-versions: the highest tag counts, not the last in the alphabet', (t) => {
  const repo = repository(t)
  repo.version(9, '1.9.0')
  repo.release('customer-app-v1.9.0')
  repo.version(10, '1.10.0')
  repo.release('customer-app-v1.10.0')
  repo.commit()
  repo.version(10, '1.11.0')
  assert.match(run('check-versions.sh', repo.root).stderr, /not above 10 of customer-app-v1\.10\.0/)
})

test('check-versions: one Capacitor on both sides', (t) => {
  const repo = repository(t)
  for (const change of [{ page: '9.2.0' }, { page: '^9.2.1' }, { locked: '9.2.2' }, { android: '9.1.0' }]) {
    repo.capacitor(change)
    assert.equal(run('check-versions.sh', repo.root).status, 1, JSON.stringify(change))
  }
  repo.capacitor({ shell: '^9.2.1', page: '^9.2.1', locked: '^9.2.1', android: '^9.2.1' })
  assert.match(run('check-versions.sh', repo.root).stderr, /not one exact version/)
})

test('build.sh refuses a release without an https server address, before anything is built', () => {
  for (const url of ['', '/api/v1', 'http://api.example.uz']) {
    const result = spawnSync('bash', [script('build.sh'), 'release'], { encoding: 'utf8', env: { ...process.env, VITE_API_URL: url } })
    assert.equal(result.status, 1, url)
    assert.match(result.stderr, /https address/)
  }
  assert.equal(run('build.sh', 'store').status, 2)
})

const RELEASE = {
  VITE_API_URL: 'https://api.example.uz/api/v1',
  FIREBASE_APP_ID: 'x', FIREBASE_API_KEY: 'x', FIREBASE_SENDER_ID: 'x', FIREBASE_PROJECT_ID: 'x',
}

test('release.sh refuses before anything is built: no key, no Firebase, no server', (t) => {
  // A copy of the scripts beside an android folder of its own: what is missing is missing whatever this machine has
  const dir = folder(t)
  mkdirSync(join(dir, 'android'))
  mkdirSync(join(dir, 'scripts'))
  for (const name of ['release.sh', 'build.sh']) cpSync(script(name), join(dir, 'scripts', name))
  const release = (env) => {
    const clean = Object.fromEntries(Object.entries(process.env).filter(([name]) => !/^(?:FIREBASE_|VITE_)/.test(name)))
    const result = spawnSync('bash', [join(dir, 'scripts/release.sh'), join(dir, 'out')], { encoding: 'utf8', env: { ...clean, ...env } })
    assert.equal(result.status, 1, result.stderr)
    return result.stderr
  }
  assert.match(release(RELEASE), /imzo kaliti hali yo'q/)

  writeFileSync(join(dir, 'android/key.properties'), 'storeFile=release.keystore\n')
  for (const name of Object.keys(RELEASE).filter((name) => name.startsWith('FIREBASE_'))) assert.match(release({ ...RELEASE, [name]: '' }), new RegExp(name))
  for (const url of ['', 'http://api.example.uz/api/v1', 'https://api.example.uz', 'https://localhost/api/v1', 'https://10.0.0.5/api/v1']) {
    assert.match(release({ ...RELEASE, VITE_API_URL: url }), /VITE_API_URL/, url)
  }
  // What the store's Data safety answers say is not sent
  for (const name of ['VITE_ANALYTICS_ENABLED', 'VITE_SENTRY_DSN']) assert.match(release({ ...RELEASE, [name]: 'true' }), new RegExp(name))
  assert.ok(!existsSync(join(dir, 'out')))
})
