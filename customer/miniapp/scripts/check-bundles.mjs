#!/usr/bin/env node
// What each build of the customer app must and must not hold (run after both builds):
//   Telegram (dist):      no native-shell code; index.html as it was (Telegram's script, no CSP meta)
//   installed app (dist-app): no Telegram SDK, no telegram-web-app.js, no staff screens (neither their chunks nor their
//                         code inside another chunk), no fake native side, a Content-Security-Policy that names the
//                         API over https, and no more JavaScript at start than the Telegram build
//   RIZQIM Agents (dist-agents, served at /agents/): none of the customers' checkout or session and no staff screens, its
//                         own limit of JavaScript at start; and the customers' builds hold nothing of it
//
//   npm run build && npm run build:app && npm run build:agents && node scripts/check-bundles.mjs [dist] [dist-app] [dist-agents]
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const telegramDir = resolve(process.argv[2] ?? join(root, 'dist'))
const appDir = resolve(process.argv[3] ?? join(root, 'dist-app'))
const agentsDir = resolve(process.argv[4] ?? join(root, 'dist-agents'))

const failures = []
const fail = (message) => failures.push(message)

for (const [name, dir, page] of [['Telegram', telegramDir, 'index.html'], ['app', appDir, 'index.html'], ['agents', agentsDir, 'agents.html']]) {
  if (!existsSync(join(dir, page))) {
    console.error(`${name} build not found in ${dir}: build it first (npm run build / build:app / build:agents)`)
    process.exit(2)
  }
}

const scripts = (dir) =>
  readdirSync(join(dir, 'assets'))
    .filter((name) => name.endsWith('.js'))
    .map((name) => ({ name, text: readFileSync(join(dir, 'assets', name), 'utf8') }))

const telegram = { html: readFileSync(join(telegramDir, 'index.html'), 'utf8'), scripts: scripts(telegramDir) }
const app = { html: readFileSync(join(appDir, 'index.html'), 'utf8'), scripts: scripts(appDir) }
const agents = { html: readFileSync(join(agentsDir, 'agents.html'), 'utf8'), scripts: scripts(agentsDir) }

const holding = (build, pattern) => build.scripts.filter((file) => pattern.test(file.text)).map((file) => file.name)

// --- The Telegram build holds nothing of the native shell ----------------------------------------------------------
for (const [what, pattern] of [
  ['@capacitor', /@capacitor|Capacitor\b/],
  ['the fake native bridge key', /__rizqimNative/],
  ['the app build\'s gate', /app-sign-in-gate/],
]) {
  const files = holding(telegram, pattern)
  if (files.length > 0) fail(`Telegram build: ${what} found in ${files.join(', ')}`)
}
if (!/<script src="https:\/\/telegram\.org\/js\/telegram-web-app\.js"><\/script>/.test(telegram.html)) {
  fail('Telegram build: index.html lost the telegram-web-app.js script tag')
}
if (/Content-Security-Policy/i.test(telegram.html)) fail('Telegram build: index.html gained a Content-Security-Policy (the Telegram build must not change)')

// --- The app build holds nothing of Telegram's SDK -----------------------------------------------------------------
if (/telegram/i.test(app.html)) fail('app build: index.html still mentions Telegram (the telegram-web-app.js tag?)')
const outsideScripts = [...app.html.matchAll(/<script\b[^>]*\bsrc="([^"]+)"/g)].map((match) => match[1]).filter((src) => /^(?:[a-z]+:)?\/\//i.test(src))
if (outsideScripts.length > 0) fail(`app build: scripts from outside the package: ${outsideScripts.join(', ')}`)
if (/<script\b(?![^>]*\bsrc=)/.test(app.html)) fail('app build: an inline script in index.html (the Content-Security-Policy forbids it)')

// Marks of telegram-web-app.js (bundled by @twa-dev/sdk): its event names and the host objects it talks to
for (const [what, pattern] of [
  ['Telegram SDK (TelegramWebviewProxy)', /TelegramWebviewProxy/],
  ['Telegram SDK (web_app_ready)', /web_app_ready|web_app_expand/],
  ['Telegram SDK (tgWebAppData launch parameters)', /tgWebAppData|__telegram__initParams/],
  ['the "only in Telegram" notice', /Bot orqali ochish/],
]) {
  const files = holding(app, pattern)
  if (files.length > 0) fail(`app build: ${what} found in ${files.join(', ')}`)
  // The check is not vacuous: the Telegram build does hold it
  if (holding(telegram, pattern).length === 0) fail(`check out of date: "${what}" is not in the Telegram build either`)
}
if (app.scripts.some((file) => file.name.startsWith('telegram-vendor'))) fail('app build: a telegram-vendor chunk')

// --- The app build has no staff screens ----------------------------------------------------------------------------
// The staff pages are exactly the ones the Telegram build's route table loads (src/platform/telegram/routes.tsx)
const routesSource = readFileSync(join(root, 'src/platform/telegram/routes.tsx'), 'utf8')
const staffPages = [...routesSource.matchAll(/import\('\.\.\/\.\.\/pages\/(\w+)'\)/g)].map((match) => match[1])
if (staffPages.length < 10) fail(`check out of date: only ${staffPages.length} staff pages found in src/platform/telegram/routes.tsx`)
const chunkOf = (build, page) => build.scripts.find((file) => new RegExp(`^${page}-[\\w-]+\\.js$`).test(file.name))
// A staff page pulled into another chunk has no file of its own: its texts give it away. The marks of a page are the
// longer string literals that only its chunk holds in the Telegram build.
const literals = (text) => new Set([...text.matchAll(/"([^"\\\n]{16,80})"|'([^'\\\n]{16,80})'|`([^`\\$\n]{16,80})`/g)].map((match) => match[1] ?? match[2] ?? match[3]))
for (const page of staffPages) {
  if (chunkOf(app, page)) fail(`app build: the staff screen ${page} is in the bundle (${chunkOf(app, page).name})`)
  const chunk = chunkOf(telegram, page)
  if (!chunk) {
    fail(`Telegram build: the staff screen ${page} lost its chunk`)
    continue
  }
  const elsewhere = telegram.scripts.filter((file) => file !== chunk)
  const marks = [...literals(chunk.text)]
    // texts for people (words with spaces), not pieces of minified code caught between two quotes
    .filter((literal) => /^[\p{L}\p{N} .,:'’ʻ!?-]+$/u.test(literal) && /\p{L}{3} \p{L}{3}/u.test(literal))
    .filter((literal) => !elsewhere.some((file) => file.text.includes(literal)))
    .sort((a, b) => b.length - a.length)
    .slice(0, 5)
  if (marks.length === 0) fail(`check out of date: the staff screen ${page} has no text of its own to look for`)
  for (const mark of marks) {
    const files = app.scripts.filter((file) => file.text.includes(mark)).map((file) => file.name)
    if (files.length > 0) fail(`app build: code of the staff screen ${page} found in ${files.join(', ')} ("${mark.slice(0, 40)}")`)
    const inAgents = agents.scripts.filter((file) => file.text.includes(mark)).map((file) => file.name)
    if (inAgents.length > 0) fail(`agents' build: code of the staff screen ${page} found in ${inAgents.join(', ')} ("${mark.slice(0, 40)}")`)
  }
}

// --- A release build of the app has no fake native side (the e2e's stand-in goes to dist-app-e2e) ------------------
{
  const files = holding(app, /__rizqimNative/)
  if (files.length > 0) fail(`app build: the fake native side (VITE_FAKE_NATIVE) is in ${files.join(', ')}: this is a test build, not a release`)
}

// --- The app build carries its Content-Security-Policy -------------------------------------------------------------
const policy = /<meta http-equiv="Content-Security-Policy" content="([^"]*)"/.exec(app.html)?.[1]
if (!policy) {
  fail('app build: index.html has no Content-Security-Policy meta')
} else {
  const directive = (name) => policy.split(';').map((part) => part.trim()).find((part) => part.startsWith(`${name} `))
  if (directive('default-src') !== "default-src 'self'") fail(`app build: default-src is not 'self' (${directive('default-src')})`)
  if (directive('script-src') !== "script-src 'self'") fail(`app build: script-src is not 'self' (${directive('script-src')})`)
  if (/unsafe-eval/.test(policy)) fail("app build: the Content-Security-Policy allows 'unsafe-eval'")
  if (/(?:^|\s)\*(?:\s|;|$)/.test(policy)) fail('app build: the Content-Security-Policy has a wildcard source')
  for (const name of ['connect-src', 'img-src', 'object-src', 'base-uri']) if (!directive(name)) fail(`app build: no ${name} in the Content-Security-Policy`)
  // The app is not on the API's origin: its policy names the API (https) and the API's socket (wss)
  const connect = (directive('connect-src') ?? '').split(' ')
  const apiOrigin = connect.find((source) => source.startsWith('https://'))
  if (!apiOrigin) fail('app build: connect-src names no https origin (VITE_API_URL must be an absolute https address)')
  else if (!connect.some((source) => source.startsWith('wss://'))) fail('app build: connect-src names no wss:// socket')
  if (connect.some((source) => /^(?:http|ws):\/\//.test(source))) fail(`app build: connect-src allows an unencrypted origin (${connect.join(' ')})`)
}

// --- The app starts with no more JavaScript than the Telegram build ------------------------------------------------
// At start: the entry script and what index.html preloads with it
function initialBytes(dir, html) {
  const files = [...html.matchAll(/<(?:script|link)\b[^>]*\b(?:src|href)="\/(?:agents\/)?(assets\/[^"]+\.js)"/g)].map((match) => match[1])
  return [...new Set(files)].reduce((sum, file) => sum + statSync(join(dir, file)).size, 0)
}
const telegramBytes = initialBytes(telegramDir, telegram.html)
const appBytes = initialBytes(appDir, app.html)
if (appBytes === 0 || telegramBytes === 0) fail('could not measure the initial JavaScript (no entry script in index.html?)')
if (appBytes > telegramBytes) fail(`app build: ${appBytes} bytes of JavaScript at start, more than the Telegram build's ${telegramBytes}`)

// --- RIZQIM Agents and the customers' app hold nothing of each other ------------------------------------------------
for (const [what, pattern] of [
  ['the cart', /cart-storage/],
  ['the customers\' session', /auth-storage/],
  ['the checkout', /Buyurtma berish/],
]) {
  const files = holding(agents, pattern)
  if (files.length > 0) fail(`agents' build: ${what} found in ${files.join(', ')}`)
  if (holding(telegram, pattern).length === 0) fail(`check out of date: "${what}" is not in the Telegram build either`)
}
for (const [what, pattern] of [
  ['the agents\' drafts', /rizqim-agents:/],
  ['the agents\' screens', /Yangi joy qo'shish/],
  ['the agents\' pay', /Buyurtmalardan haq/],
]) {
  for (const [name, build] of [['Telegram', telegram], ['app', app]]) {
    const files = holding(build, pattern)
    if (files.length > 0) fail(`${name} build: ${what} found in ${files.join(', ')}`)
  }
  if (holding(agents, pattern).length === 0) fail(`check out of date: "${what}" is not in the agents' build either`)
}
if (/<script\b(?![^>]*\bsrc=)/.test(agents.html) || /<script\b[^>]*\bsrc="(?!\/agents\/)/.test(agents.html)) {
  fail("agents' build: a script in agents.html that the Content-Security-Policy of docker/nginx.conf forbids")
}
// Opened outdoors on a weak connection: the map and its library come later, by themselves
const AGENTS_LIMIT = 460_000
const agentsBytes = initialBytes(agentsDir, agents.html)
if (agentsBytes === 0) fail("could not measure the agents' JavaScript at start")
if (agentsBytes > AGENTS_LIMIT) fail(`agents' build: ${agentsBytes} bytes of JavaScript at start, more than its limit of ${AGENTS_LIMIT}`)

if (failures.length > 0) {
  console.error(`Bundle check: ${failures.length} failure(s)\n`)
  for (const failure of failures) console.error(`  ${failure}`)
  process.exit(1)
}
console.log(`Bundle check: ok. JavaScript at start: Telegram ${telegramBytes} bytes, app ${appBytes} bytes, agents ${agentsBytes} bytes; ${staffPages.length} staff screens only in the Telegram build.`)
