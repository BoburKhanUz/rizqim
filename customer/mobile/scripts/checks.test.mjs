import assert from 'node:assert/strict'
import { execFileSync, spawnSync } from 'node:child_process'
import { cpSync, existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, statSync, truncateSync, writeFileSync } from 'node:fs'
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

// grep takes a value of several lines for several patterns, and one listed line is enough for it
const BROKEN_URLS = [
  'https://api.rizqim.uz/api/v1\nhttps://evil.example/api/v1', 'https://evil.example/api/v1\nhttps://api.rizqim.uz/api/v1', 'https://evil.example\n\nhttps://api.rizqim.uz/api/v1',
  'https://api.rizqim.uz/api/v1\n', '\nhttps://api.rizqim.uz/api/v1', 'https://api.rizqim.uz/api/v1\r', ' https://api.rizqim.uz/api/v1', 'https://api.rizqim.uz /api/v1', 'https://api.rizqim.uz/api/v1\t',
]

test('an address with a space or a line break in it is refused everywhere', (t) => {
  const { mobile, root } = releaseFolder(t)
  const bin = join(root, 'bin')
  mkdirSync(bin)
  writeFileSync(join(bin, 'npx'), '#!/usr/bin/env bash\necho BUILT\nexit 9\n', { mode: 0o755 })
  mkdirSync(join(root, 'customer/miniapp'), { recursive: true })
  for (const url of BROKEN_URLS) {
    for (const [name, ...args] of [['check-release.sh'], ['build.sh', 'release']]) {
      const result = spawnSync('bash', [join(mobile, 'scripts', name), ...args], { encoding: 'utf8', env: { ...cleanEnv, PATH: `${bin}:${process.env.PATH}`, VITE_API_URL: url } })
      assert.equal(result.status, 1, `${name} ${JSON.stringify(url)}`)
      assert.equal(result.stdout, '', `${name} ${JSON.stringify(url)}`)
      assert.match(result.stderr, /VITE_API_URL/)
    }
  }
})

const RELEASE = {
  VITE_API_URL: 'https://api.rizqim.uz/api/v1',
  FIREBASE_APP_ID: 'x', FIREBASE_API_KEY: 'x', FIREBASE_SENDER_ID: 'x', FIREBASE_PROJECT_ID: 'x',
}

// The scripts in a repository of their own, with the version that goes out
function releaseFolder(t) {
  const repo = repository(t)
  const mobile = join(repo.root, 'customer/mobile')
  mkdirSync(join(mobile, 'scripts'))
  for (const name of ['release.sh', 'build.sh', 'check-release.sh', 'check-versions.sh', 'check-versions.mjs']) cpSync(script(name), join(mobile, 'scripts', name))
  cpSync(script('../servers.txt'), join(mobile, 'servers.txt'))
  return { ...repo, mobile }
}

const cleanEnv = Object.fromEntries(Object.entries(process.env).filter(([name]) => !/^(?:FIREBASE_|VITE_)/.test(name)))

test('the servers of a release are the ones the server settings name', () => {
  const listed = readFileSync(script('../servers.txt'), 'utf8').split('\n').filter((line) => line && !line.startsWith('#'))
  const hosts = ['production', 'staging'].map((name) => /^APP_URL=(\S+)$/m.exec(readFileSync(script(`../../../backend/.env.${name}.example`), 'utf8'))[1])
  assert.deepEqual(listed, hosts.map((host) => `${host}/api/v1`))
})

test('check-release: a listed server and a version that never went out', (t) => {
  const repo = releaseFolder(t)
  const check = (url = RELEASE.VITE_API_URL) => spawnSync('bash', [join(repo.mobile, 'scripts/check-release.sh')], { encoding: 'utf8', env: { ...cleanEnv, VITE_API_URL: url } })
  assert.equal(check().stdout, 'api.rizqim.uz\n')
  assert.equal(check('https://api.stg.rizqim.uz/api/v1').stdout, 'api.stg.rizqim.uz\n')
  assert.equal(check('https://api.example.uz/api/v1').status, 1)
  repo.release('customer-app-v1.0.0')
  // On the very commit of the tag: a check of it passes, a second release of it does not
  assert.equal(run('check-versions.sh', repo.root).status, 0)
  assert.match(check().stderr, /versionCode 1 is not above 1/)
  repo.version(2, '1.0.0')
  assert.match(check().stderr, /versionName 1\.0\.0 has gone out already/)
  repo.version(2, '1.0.1')
  assert.equal(check().status, 0)
})

test('build.sh: a clean bundle folder, no debug panel, no fake phone, whatever this machine is set to', (t) => {
  const { mobile, root } = releaseFolder(t)
  const bin = join(root, 'bin')
  mkdirSync(bin)
  // In place of vite: writes down what it was given and stops the build there
  writeFileSync(join(bin, 'npx'), '#!/usr/bin/env bash\nenv | grep "^VITE_" | sort > "$SEEN"\nls -d dist-app* >> "$SEEN" 2>/dev/null\nexit 9\n', { mode: 0o755 })
  const seen = join(root, 'seen')
  const build = (kind, env) => {
    for (const name of ['dist-app', 'dist-app-demo']) {
      mkdirSync(join(root, 'customer/miniapp', name), { recursive: true })
      writeFileSync(join(root, 'customer/miniapp', name, 'old.js'), '')
    }
    rmSync(seen, { force: true })
    const result = spawnSync('bash', [join(mobile, 'scripts/build.sh'), kind], { encoding: 'utf8', env: { ...cleanEnv, PATH: `${bin}:${process.env.PATH}`, SEEN: seen, ...env } })
    return { ...result, given: existsSync(seen) ? readFileSync(seen, 'utf8').trim().split('\n') : null }
  }
  const release = build('release', { VITE_API_URL: RELEASE.VITE_API_URL, VITE_FAKE_NATIVE: 'true', VITE_DEMO: 'true' })
  assert.deepEqual(release.given, ['VITE_API_URL=https://api.rizqim.uz/api/v1', 'VITE_APP_DEBUG=', 'VITE_DEMO=', 'VITE_FAKE_NATIVE=', 'dist-app-demo'])
  const demo = build('demo', { VITE_API_URL: RELEASE.VITE_API_URL, VITE_FAKE_NATIVE: 'true' })
  assert.deepEqual(demo.given, ['VITE_API_URL=', 'VITE_APP_DEBUG=', 'VITE_DEMO=true', 'VITE_FAKE_NATIVE=', 'dist-app'])
  for (const kind of ['release', 'demo']) {
    const refused = build(kind, { VITE_API_URL: RELEASE.VITE_API_URL, VITE_APP_DEBUG: 'true' })
    assert.equal(refused.status, 1)
    assert.match(refused.stderr, /VITE_APP_DEBUG/)
    assert.equal(refused.given, null)
  }
})

test('write-key-properties: Gradle reads back the very password', (t) => {
  const dir = folder(t)
  const file = join(dir, 'key.properties')
  // As android/app/build.gradle reads it, and then as the Flutter apps' build.gradle.kts do: a stream, not text
  writeFileSync(join(dir, 'Read.java'), `class Read { public static void main(String[] a) throws Exception {
    var keys = new java.util.Properties();
    if (a.length == 1) try (var in = java.nio.file.Files.newBufferedReader(java.nio.file.Path.of(a[0]))) { keys.load(in); }
    else try (var in = new java.io.FileInputStream(a[0])) { keys.load(in); }
    var out = new StringBuilder();
    for (var name : new String[] { "storeFile", "storePassword", "keyAlias", "keyPassword" }) out.append(keys.getProperty(name)).append('\\n');
    System.out.write(out.toString().getBytes("UTF-8")); System.out.flush(); } }`)
  const java = process.env.JAVA_HOME ? join(process.env.JAVA_HOME, 'bin/java') : 'java'
  const secrets = { KEYSTORE_PASSWORD: 'a\\b\\\\n\\u0041', KEY_ALIAS: ' two=words: #!', KEY_PASSWORD: "\\tail's $HOME `x` ü😀\\" }
  const written = spawnSync('bash', [script('write-key-properties.sh'), file], { encoding: 'utf8', env: { ...process.env, ...secrets } })
  assert.equal(written.status, 0, written.stderr)
  assert.equal(statSync(file).mode & 0o777, 0o600)
  for (const way of [[], ['stream']]) {
    const read = spawnSync(java, [join(dir, 'Read.java'), file, ...way], { encoding: 'utf8' })
    assert.equal(read.stdout, `release.keystore\n${Object.values(secrets).join('\n')}\n`, read.stderr)
  }
})

test('check-ran: skipped, failed or missing tests are no success', (t) => {
  const file = join(folder(t), 'TEST-x.xml')
  const suite = (tests, skipped, failures = 0) => writeFileSync(file, `<?xml version="1.0"?>\n<testsuite name="x" tests="${tests}" skipped="${skipped}" failures="${failures}" errors="0" timestamp="t">\n</testsuite>\n`)
  assert.equal(run('check-ran.sh', file, '3').status, 1)
  suite(3, 0)
  assert.equal(run('check-ran.sh', file, '3').status, 0)
  for (const [tests, skipped, failures] of [[3, 3], [3, 1], [0, 0], [2, 0], [3, 0, 1]]) {
    suite(tests, skipped, failures)
    assert.equal(run('check-ran.sh', file, '3').status, 1, `${tests} ${skipped}`)
  }
  writeFileSync(file, '')
  assert.equal(run('check-ran.sh', file, '3').status, 1)
})

test('release.sh refuses before anything is built: no key, no Firebase, no server', (t) => {
  // A copy of the scripts beside an android folder of its own: what is missing is missing whatever this machine has
  const dir = releaseFolder(t).mobile
  const release = (env) => {
    const result = spawnSync('bash', [join(dir, 'scripts/release.sh'), join(dir, 'out')], { encoding: 'utf8', env: { ...cleanEnv, ...env } })
    assert.equal(result.status, 1, result.stderr)
    return result.stderr
  }
  assert.match(release(RELEASE), /imzo kaliti hali yo'q/)

  writeFileSync(join(dir, 'android/key.properties'), 'storeFile=release.keystore\n')
  for (const name of Object.keys(RELEASE).filter((name) => name.startsWith('FIREBASE_'))) assert.match(release({ ...RELEASE, [name]: '' }), new RegExp(name))
  for (const url of ['', 'http://api.example.uz/api/v1', 'https://api.example.uz', 'https://localhost/api/v1', 'https://10.0.0.5/api/v1', 'https://api.example.uz/api/v1', 'https://api.rizqim.uz.evil.example/api/v1', 'https://api.rizqim.uz/api/v1/', '# The servers']) {
    assert.match(release({ ...RELEASE, VITE_API_URL: url }), /VITE_API_URL/, url)
  }
  // What the store's Data safety answers say is not sent
  for (const name of ['VITE_ANALYTICS_ENABLED', 'VITE_SENTRY_DSN']) assert.match(release({ ...RELEASE, [name]: 'true' }), new RegExp(name))
  assert.ok(!existsSync(join(dir, 'out')))
})

test('release-customer.yml: the command that tags a release is shown for the production server only', (t) => {
  const workflow = readFileSync(script('../../../.github/workflows/release-customer.yml'), 'utf8')
  const step = workflow.split(/^      - /m).find((text) => text.startsWith('name: Say what was built\n'))
  const body = step.slice(step.indexOf('        run: |\n') + '        run: |\n'.length).replace(/^ {10}/gm, '')
  const { mobile, root } = releaseFolder(t)
  mkdirSync(join(root, 'release'))
  writeFileSync(join(root, 'release/a.apk.sha256'), 'abc  a.apk\n')
  writeFileSync(join(root, 'release/upload-key-sha256.txt'), 'AB:CD\n')
  const summary = (url) => {
    const file = join(root, 'summary')
    rmSync(file, { force: true })
    const result = spawnSync('bash', ['-c', body], { cwd: mobile, encoding: 'utf8', env: { ...cleanEnv, API_URL: url, GITHUB_SHA: 'c0ffee', RUNNER_TEMP: root, GITHUB_OUTPUT: join(root, 'output'), GITHUB_STEP_SUMMARY: file } })
    assert.equal(result.status, 0, result.stderr)
    return readFileSync(file, 'utf8')
  }
  assert.match(summary('https://api.rizqim.uz/api/v1'), /git tag customer-app-v1\.0\.0 c0ffee && git push origin customer-app-v1\.0\.0/)
  const staging = summary('https://api.stg.rizqim.uz/api/v1')
  assert.doesNotMatch(staging, /git tag|git push/)
  assert.match(staging, /abc {2}a\.apk[^]*Play Console'ga yuklanmaydi/)
})
