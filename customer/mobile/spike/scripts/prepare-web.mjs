// Assembles web/ (the Capacitor webDir) without touching customer/miniapp:
//   /            the Mini App's production build, taken from a clean export of HEAD, with spike-boot.js put in the
//                place of Telegram's script (a launch by a fake Telegram account, the way the e2e fixtures do it)
//   /spike/      the test page (www/spike)
//   /old-webview.html   what a WebView older than android.minWebViewVersion is shown (server.errorPath)
// and server/fake-api.mjs: the Mini App's own e2e backend (e2e/fakeApi.ts), bundled for the fixture server.
//
// SPIKE_SERVER_URL   where the fixture server (server/server.mjs) is reachable from the phone, e.g. https://spike.example
//                    Unset: the probes that need a server report "blocked", they do not turn green.
import { execFileSync } from 'node:child_process'
import { cpSync, existsSync, mkdirSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const spike = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const repo = resolve(spike, '../../..')
const work = join(spike, '.work')
const web = join(spike, 'web')

// The address the build is made with; replaced by the real one when web/ is assembled, so that changing the server
// does not rebuild the Mini App
export const SERVER_SENTINEL = 'https://spike-server.invalid'
const serverUrl = (process.env.SPIKE_SERVER_URL || '').trim().replace(/\/+$/, '')
if (serverUrl && !/^https?:\/\/[^/\s]+$/.test(serverUrl)) {
  throw new Error(`SPIKE_SERVER_URL must be an origin like https://host[:port], got "${serverUrl}"`)
}

const run = (cmd, args, cwd, env = {}) => execFileSync(cmd, args, { cwd, stdio: 'inherit', env: { ...process.env, ...env } })
const git = (...args) => execFileSync('git', args, { cwd: repo, encoding: 'utf8' }).trim()

// 1. The Mini App of HEAD, built once per commit of its sources
const sources = ['customer/miniapp', 'packages/ts']
const commit = git('rev-parse', 'HEAD')
const tree = git('rev-parse', ...sources.map((path) => `HEAD:${path}`)).replace(/\s+/g, '-')
const built = join(work, 'built', tree)
if (!existsSync(join(built, 'dist/index.html')) || !existsSync(join(built, 'fake-api.mjs'))) {
  const src = join(work, 'src')
  rmSync(src, { recursive: true, force: true })
  mkdirSync(src, { recursive: true })
  const archive = join(work, 'head.tar')
  execFileSync('git', ['archive', '--format=tar', '-o', archive, 'HEAD', ...sources], { cwd: repo })
  run('tar', ['-xf', archive, '-C', src])
  rmSync(archive)

  // The same steps as customer/miniapp/Dockerfile
  run('npm', ['ci', '--no-audit', '--no-fund'], join(src, 'packages/ts/api-client'))
  run('npm', ['run', 'build'], join(src, 'packages/ts/api-client'))
  const app = join(src, 'customer/miniapp')
  run('npm', ['ci', '--no-audit', '--no-fund'], app, { PUPPETEER_SKIP_DOWNLOAD: '1' })
  run('npx', ['vite', 'build'], app, {
    VITE_API_URL: `${SERVER_SENTINEL}/api/v1`,
    VITE_REVERB_APP_KEY: '',
    VITE_SENTRY_DSN: '',
    VITE_APP_DEBUG: '',
    VITE_ANALYTICS_ENABLED: '',
  })
  // The e2e backend of the same commit, as one file the fixture server imports
  run('npx', ['rolldown', 'e2e/fakeApi.ts', '--format', 'esm', '--platform', 'node', '--file', join(app, 'fake-api.mjs')], app)

  rmSync(built, { recursive: true, force: true })
  mkdirSync(built, { recursive: true })
  cpSync(join(app, 'dist'), join(built, 'dist'), { recursive: true })
  cpSync(join(app, 'fake-api.mjs'), join(built, 'fake-api.mjs'))
  rmSync(src, { recursive: true, force: true })
}

// 2. web/
rmSync(web, { recursive: true, force: true })
cpSync(join(built, 'dist'), web, { recursive: true })
cpSync(join(spike, 'www'), web, { recursive: true })

const walk = (dir) => readdirSync(dir).flatMap((name) => {
  const path = join(dir, name)
  return statSync(path).isDirectory() ? walk(path) : [path]
})
let replaced = 0
for (const file of walk(web)) {
  if (!/\.(js|html|css|json)$/.test(file)) continue
  const text = readFileSync(file, 'utf8')
  if (!text.includes(SERVER_SENTINEL)) continue
  writeFileSync(file, text.replaceAll(SERVER_SENTINEL, serverUrl || SERVER_SENTINEL))
  replaced += 1
}
if (replaced === 0) throw new Error('The Mini App build does not contain the API address: VITE_API_URL is no longer honoured?')

// The Mini App's index: Telegram's remote script out (nothing is loaded from outside the APK), the boot script in
const indexPath = join(web, 'index.html')
const index = readFileSync(indexPath, 'utf8')
const telegramTag = /<script src="https:\/\/telegram\.org\/js\/telegram-web-app\.js"><\/script>/
if (!telegramTag.test(index)) throw new Error('index.html of the Mini App has no telegram-web-app.js tag any more: review prepare-web.mjs')
writeFileSync(indexPath, index.replace(telegramTag, '<script src="/spike-boot.js"></script>'))

// The test page: Capacitor's JavaScript as a plain script (no bundler), and the policy's connect-src
cpSync(join(spike, 'node_modules/@capacitor/core/dist/capacitor.js'), join(web, 'spike/vendor/capacitor.js'))
const pagePath = join(web, 'spike/index.html')
const connect = serverUrl ? `${serverUrl} ${serverUrl.replace(/^http/, 'ws')}` : ''
const page = readFileSync(pagePath, 'utf8')
if (!page.includes('__SPIKE_CONNECT_SRC__')) throw new Error('www/spike/index.html lost its connect-src placeholder')
writeFileSync(pagePath, page.replace('__SPIKE_CONNECT_SRC__', connect).replace(/ +;/, ';'))

const firebase = existsSync(join(spike, 'android/app/google-services.json'))
const info = {
  serverUrl,
  firebase,
  commit,
  builtAt: new Date().toISOString(),
  ...JSON.parse(readFileSync(join(spike, 'capacitor.base.json'), 'utf8')),
}
writeFileSync(join(web, 'spike/build-info.js'), `window.SPIKE_BUILD = ${JSON.stringify(info, null, 2)}\n`)

// 3. The fixture server's catalogue
cpSync(join(built, 'fake-api.mjs'), join(spike, 'server/fake-api.mjs'))

console.log(`web/ ready: Mini App ${commit.slice(0, 8)}, server ${serverUrl || '(none: server probes will be blocked)'}, firebase ${firebase ? 'yes' : 'no (push probe will be blocked)'}`)
