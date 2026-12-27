import { expect, test } from '@playwright/test'
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { SERVER_PORT } from '../../playwright.config.mjs'
import { createSpikeServer } from '../../server/server.mjs'
import { APP_ORIGIN, FakeNative, serveApp, webRoot } from './fakeNative.mjs'

const SERVER = `http://127.0.0.1:${SERVER_PORT}`
const PAGE = `${APP_ORIGIN}/spike/index.html`
let spike
let skewMs = 0
const pushed = []
const scratch = mkdtempSync(join(tmpdir(), 'spike-e2e-'))

test.beforeAll(async () => {
  const key = join(scratch, 'key.json')
  writeFileSync(key, JSON.stringify({ project_id: 'p', client_email: 'e', token_uri: 'https://example.invalid/token', private_key: 'unused' }))
  spike = await createSpikeServer({
    env: {},
    allowedOrigins: APP_ORIGIN,
    reportDir: join(scratch, 'reports'),
    now: () => Date.now() + skewMs,
    fcmServiceAccount: key,
    fcmSend: async (_account, message) => {
      pushed.push(message)
      return { ok: true, status: 200 }
    },
  })
  await spike.listen(SERVER_PORT)
})
test.afterAll(async () => {
  await spike.close()
  rmSync(scratch, { recursive: true, force: true })
})
test.beforeEach(() => {
  skewMs = 0
})

// The module script runs after the document is parsed: wait until the page has set its promise, then for the promise
const pageReady = async (page) => {
  await page.waitForFunction(() => window.spikeReady)
  await page.evaluate(() => window.spikeReady)
}

const rowOf = (page, id) => page.locator(`.row[data-probe="${id}"]`)
const statusOf = (page, id) => rowOf(page, id).getAttribute('data-status')
const expectStatus = (page, id, status, timeout = 20_000) => expect(rowOf(page, id), `${id}`).toHaveAttribute('data-status', status, { timeout })
const start = (page, step) => page.locator(`li[data-step="${step}"] button`).click()

// Chromium asks before a public page may talk to a loopback or LAN address (Local Network Access). The test's fixture
// server is on 127.0.0.1, so the permission is granted here; on a phone a LAN server may be refused the same way.
const allowLocalServer = (page) => page.context().grantPermissions(['local-network-access'])

// Playwright switches the browser's HTTP cache off while it intercepts requests, which is how https://localhost is
// served in these tests. The probe then sees two full answers and says so in red: it does not pretend. The cache
// itself is tested below from a page that is served over real HTTP.
async function expectNoCacheHere(page) {
  await expectStatus(page, 'cache304', 'fail')
  await expect(rowOf(page, 'cache304').locator('.detail')).toHaveText(/the server saw 2 full and 0 conditional requests/)
}

async function open(page, { native = true, overrides = {} } = {}) {
  const errors = []
  page.on('pageerror', (error) => errors.push(error.message))
  await allowLocalServer(page)
  await serveApp(page, overrides)
  const fake = new FakeNative()
  if (native) await fake.install(page)
  await page.goto(PAGE)
  await pageReady(page)
  return { fake, errors }
}

test('the first launch lands on the test page, not in the Mini App', async ({ page }) => {
  await serveApp(page)
  await page.goto(`${APP_ORIGIN}/`)
  await expect(page).toHaveURL(PAGE)
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Rizqim app test')
})

test('outside the app nothing native is green: server probes pass with their numbers, the rest say why not', async ({ page }) => {
  const { errors } = await open(page, { native: false })
  for (const id of ['cors', 'realtime']) {
    await expectStatus(page, id, 'pass')
    await expect(rowOf(page, id).locator('.value')).toHaveText(/^\d+ ms$/)
  }
  await expectNoCacheHere(page)
  for (const id of ['shell', 'csp', 'keystore', 'insets', 'oldWebView']) await expectStatus(page, id, 'blocked')
  await expect(rowOf(page, 'csp').locator('.detail')).toHaveText(/not inside the app/)

  // Every manual step refuses as well, and none of them leaves a green row behind
  for (const step of ['session', 'payReturn', 'push', 'keyboard', 'back', 'edgeBack', 'stripDrag', 'geolocation', 'fontScale', 'perf', 'coldStart', 'warmStart']) {
    await start(page, step)
    await expect(page.locator(`li[data-step="${step}"] .row[data-status="blocked"]`).first()).toBeVisible()
  }
  await expect(page.locator('.steps .row[data-status="pass"], .steps .row[data-status="warn"]')).toHaveCount(0)
  await expect(page.locator('#gate')).toHaveAttribute('data-gate', 'incomplete')
  expect(errors).toEqual([])
})

test('inside the app the automatic probes run by themselves and show pass with a number', async ({ page }) => {
  const { fake, errors } = await open(page)
  await expectNoCacheHere(page)
  for (const id of ['shell', 'csp', 'cors', 'realtime', 'keystore', 'insets']) {
    await expectStatus(page, id, 'pass')
    await expect(rowOf(page, id).locator('.value')).toHaveText(/^-?\d+(\.\d+)? \w+$/)
  }
  await expect(rowOf(page, 'shell').locator('.value')).toHaveText('141 v')
  await expectStatus(page, 'oldWebView', 'blocked')
  await expect(page.locator('#device')).toContainText('Test Phone 1 · Android 15 · 1870 MB')
  expect(fake.storage.size, 'the storage self-test cleans up').toBe(0)
  expect(errors).toEqual([])
})

test('the policy is real: with no policy on the page the CSP probe fails instead of passing', async ({ page }) => {
  const html = readFileSync(join(webRoot, 'spike/index.html'), 'utf8').replace(/<meta http-equiv="Content-Security-Policy"[^>]*>/, '')
  await open(page, { overrides: { '/spike/index.html': html } })
  await expectStatus(page, 'csp', 'fail')
  await expect(rowOf(page, 'csp').locator('.detail')).toHaveText(/not enforced/)
})

test('a WebView older than 111 and a wrong inset are red', async ({ page }) => {
  await allowLocalServer(page)
  await serveApp(page)
  const fake = new FakeNative()
  fake.device.webViewVersion = '109.0.5414.86'
  // Edge to edge, a 48 px status bar, and the page told nothing about it
  fake.device.systemBars = { top: 96, right: 0, bottom: 48, left: 0 }
  await fake.install(page)
  await page.goto(PAGE)
  await pageReady(page)
  await expectStatus(page, 'shell', 'fail')
  await expect(rowOf(page, 'shell').locator('.value')).toHaveText('109 v')
  await expectStatus(page, 'insets', 'fail')
  await expect(rowOf(page, 'insets').locator('.value')).toHaveText('48 dp')
})

test('a server that refuses the app origin turns the server probes red', async ({ page }) => {
  await open(page, { overrides: { '/spike/build-info.js': `window.SPIKE_BUILD = ${JSON.stringify({ serverUrl: SERVER, firebase: false, commit: 'test', payScheme: 'rizqim' })}` } })
  await expectStatus(page, 'cors', 'pass')
  // The same page from an origin the server does not allow
  const other = await page.context().newPage()
  await other.route('https://other.example/**', (route) => {
    const path = new URL(route.request().url()).pathname
    const body = readFileSync(join(webRoot, path))
    const type = path.endsWith('.html') ? 'text/html' : path.endsWith('.css') ? 'text/css' : 'text/javascript'
    // The page's own policy would block the connection first; this test is about the server's answer
    return route.fulfill({ status: 200, contentType: type, body: path.endsWith('.html') ? body.toString().replace(/<meta http-equiv="Content-Security-Policy"[^>]*>/, '') : body })
  })
  await other.goto('https://other.example/spike/index.html')
  await pageReady(other)
  for (const id of ['cors', 'cache304', 'realtime']) await expectStatus(other, id, 'fail')
})

test('304: with the browser cache at work the second request is conditional and the probe is green', async ({ page }) => {
  // The page over real HTTP from its own port, with nothing intercepted, against a fixture server that allows that origin
  const { createServer } = await import('node:http')
  let serverUrl = ''
  const files = createServer((req, res) => {
    try {
      const path = new URL(req.url, 'http://x').pathname
      let body = readFileSync(join(webRoot, path))
      if (path === '/spike/build-info.js') body = `window.SPIKE_BUILD = ${JSON.stringify({ serverUrl, firebase: false, commit: 'test' })}`
      if (path === '/spike/index.html') body = body.toString().replaceAll(SERVER, serverUrl).replaceAll(SERVER.replace('http', 'ws'), serverUrl.replace('http', 'ws'))
      res.writeHead(200, { 'content-type': path.endsWith('.html') ? 'text/html' : path.endsWith('.css') ? 'text/css' : 'text/javascript' })
      res.end(body)
    } catch {
      res.writeHead(404)
      res.end()
    }
  })
  await new Promise((resolve) => files.listen(0, '127.0.0.1', resolve))
  const origin = `http://127.0.0.1:${files.address().port}`
  const second = await createSpikeServer({ env: {}, allowedOrigins: origin, reportDir: join(scratch, 'reports') })
  serverUrl = `http://127.0.0.1:${await second.listen()}`
  try {
    await page.goto(`${origin}/spike/index.html`)
    await pageReady(page)
    await expectStatus(page, 'cache304', 'pass')
    await expect(rowOf(page, 'cache304').locator('.detail')).toHaveText('second request was a 304 on the wire and a full body in the page')
    await expect(rowOf(page, 'cache304').locator('.value')).toHaveText(/^\d+ ms$/)
  } finally {
    // The page keeps connections open; close() alone waits for them
    await page.close()
    await second.close()
    files.closeAllConnections()
    await new Promise((resolve) => files.close(resolve))
  }
})

test('sign-in, kill, reopen: the session is there; then a refresh cut by a kill is recovered inside the grace', async ({ page }) => {
  const { fake } = await open(page)
  await start(page, 'session')
  await expect.poll(() => fake.killed).toBe(1)
  await expect(page.locator('#notice')).toContainText('The app will close now')
  expect(await statusOf(page, 'session')).toBe('running')
  expect(fake.storage.get('spike_refresh')).toMatch(/^r_/)
  expect(await page.evaluate(() => JSON.stringify(localStorage)), 'the refresh token never goes to web storage').not.toContain('r_')

  await fake.reopen()
  await expect(page).toHaveURL(PAGE)
  await expectStatus(page, 'session', 'pass')
  await expect(rowOf(page, 'session').locator('.value')).toHaveText(/^\d+ ms$/)

  // The next probe starts by itself and ends the process once more
  await expect.poll(() => fake.killed, { timeout: 15_000 }).toBe(2)
  const before = fake.storage.get('spike_refresh')
  await fake.reopen()
  await expectStatus(page, 'refreshKill', 'pass')
  await expect(rowOf(page, 'refreshKill').locator('.value')).toHaveText(/^\d+(\.\d+)? s$/)
  expect(fake.storage.get('spike_refresh'), 'the token is replaced after the recovery').not.toBe(before)
})

test('reopened after the grace: the cut refresh costs the session, and the probe says so in red', async ({ page }) => {
  const { fake } = await open(page)
  await start(page, 'session')
  await expect.poll(() => fake.killed).toBe(1)
  await fake.reopen()
  await expect.poll(() => fake.killed, { timeout: 15_000 }).toBe(2)
  skewMs = 31_000 // the server's clock: the person took longer than the 30 s grace
  await fake.reopen()
  await expectStatus(page, 'refreshKill', 'fail')
  await expect(rowOf(page, 'refreshKill').locator('.detail')).toHaveText(/signed out/)
  expect(fake.storage.has('spike_refresh')).toBe(false)
})

test('kill probes are not green when the app was not really closed, or the token did not survive', async ({ page }) => {
  const { fake } = await open(page)
  await start(page, 'session')
  await expect.poll(() => fake.killed).toBe(1)
  // The page comes back in the same process (the kill did not happen)
  await page.goto(PAGE)
  await expectStatus(page, 'session', 'idle')
  await expect(rowOf(page, 'session').locator('.detail')).toHaveText(/not closed/)

  await start(page, 'session')
  await expect.poll(() => fake.killed).toBe(2)
  fake.storage.clear() // a storage that loses its data with the process
  await fake.reopen()
  await expectStatus(page, 'session', 'fail')
  await expect(rowOf(page, 'session').locator('.detail')).toHaveText(/gone/)
})

test('payment return: the page of the server, the link back with the same id, browserFinished', async ({ page, request }) => {
  const { fake } = await open(page)
  await start(page, 'payReturn')
  await expect.poll(() => fake.browser.opened.length).toBe(1)
  const url = fake.browser.opened[0]
  const uuid = url.split('/').pop()
  expect(url).toBe(`${SERVER}/spike/pay/${uuid}`)
  expect(await (await request.get(url)).text()).toContain(`intent://pay/${uuid}#Intent;scheme=rizqim;package=uz.rizqim.customer.spike;end`)
  await request.post(`${url}/ping?via=tap`)
  expect(await statusOf(page, 'payReturn')).toBe('running')

  await fake.emit('App', 'appUrlOpen', { url: `rizqim://pay/${uuid}` })
  await fake.emit('Browser', 'browserFinished')
  await expectStatus(page, 'payReturn', 'pass')
  await expect(rowOf(page, 'payReturn').locator('.detail')).toHaveText(/the button was tapped; browserFinished by itself/)
})

test('payment return: another id, or a tab that never reports closing, is red', async ({ page }) => {
  const { fake } = await open(page)
  await start(page, 'payReturn')
  await expect.poll(() => fake.browser.opened.length).toBe(1)
  await fake.emit('App', 'appUrlOpen', { url: 'rizqim://pay/3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b' })
  await expectStatus(page, 'payReturn', 'fail')
  await expect(rowOf(page, 'payReturn').locator('.detail')).toHaveText(/unexpected link/)

  fake.browser.finishOnClose = false
  await start(page, 'payReturn')
  await expect.poll(() => fake.browser.opened.length).toBe(2)
  await fake.emit('App', 'appUrlOpen', { url: `rizqim://pay/${fake.browser.opened[1].split('/').pop()}` })
  await expectStatus(page, 'payReturn', 'fail')
  await expect(rowOf(page, 'payReturn').locator('.detail')).toHaveText(/browserFinished never came/)
  expect(fake.browser.closed).toBe(1)
})

test('keyboard: green when the page is resized, red when the keyboard lies over the button', async ({ page }) => {
  const { fake } = await open(page)
  await start(page, 'keyboard')
  await expect.poll(() => fake.hasListener('Keyboard', 'keyboardDidShow')).toBe(true)
  await page.setViewportSize({ width: 390, height: 544 }) // adjustResize
  await fake.emit('Keyboard', 'keyboardDidShow', { keyboardHeight: 300 })
  await expectStatus(page, 'keyboard', 'pass')
  await expect(rowOf(page, 'keyboard').locator('.value')).toHaveText('300 px')
  await page.setViewportSize({ width: 390, height: 844 })

  await start(page, 'keyboard')
  await expect.poll(() => fake.hasListener('Keyboard', 'keyboardDidShow')).toBe(true)
  await fake.emit('Keyboard', 'keyboardDidShow', { keyboardHeight: 300 }) // nothing resized
  await expectStatus(page, 'keyboard', 'fail')
  await expect(rowOf(page, 'keyboard').locator('.detail')).toHaveText(/under the keyboard/)
})

test('back, edge swipe, row drag, font, location', async ({ page, context }) => {
  const { fake } = await open(page)

  await start(page, 'back')
  await expect.poll(() => fake.hasListener('App', 'backButton')).toBe(true)
  expect(await statusOf(page, 'back')).toBe('running')
  await fake.emit('App', 'backButton', { canGoBack: false })
  await expectStatus(page, 'back', 'pass')
  await expect(rowOf(page, 'back').locator('.detail')).toHaveText(/gestures, Android 15, target API 36/)

  await start(page, 'edgeBack')
  await expect.poll(() => fake.hasListener('App', 'edgeGesture')).toBe(true)
  for (const phase of ['start', 'progress', 'progress', 'commit']) await fake.emit('App', 'edgeGesture', { phase, swipeEdge: 'left', progress: 0.5 })
  await expectStatus(page, 'edgeBack', 'pass')
  await expect(rowOf(page, 'edgeBack').locator('.value')).toHaveText('2 events')

  // Three swipes from the left edge; the system takes two of them as "back"
  await start(page, 'stripDrag')
  await expect.poll(() => fake.hasListener('App', 'backButton')).toBe(true)
  const strip = page.locator('.stage .strip')
  const box = await strip.boundingBox()
  await strip.dispatchEvent('pointerdown', { clientX: 6, clientY: box.y + 20 })
  await strip.dispatchEvent('pointermove', { clientX: 120, clientY: box.y + 20 })
  await fake.emit('App', 'backButton', {})
  await fake.emit('App', 'backButton', {})
  await expectStatus(page, 'stripDrag', 'fail')
  await expect(rowOf(page, 'stripDrag').locator('.value')).toHaveText('2 x')
  await expect(rowOf(page, 'stripDrag').locator('.detail')).toHaveText(/edge zone is 24 dp/)

  // Normal system font: not judged. Large font the page does not follow: red.
  await start(page, 'fontScale')
  await expectStatus(page, 'fontScale', 'idle')
  fake.device.fontScale = 1.3
  await start(page, 'fontScale')
  await expectStatus(page, 'fontScale', 'fail')
  await expect(rowOf(page, 'fontScale').locator('.detail')).toHaveText(/ignores the setting/)

  await context.grantPermissions(['geolocation'], { origin: APP_ORIGIN })
  await context.setGeolocation({ latitude: 41.31, longitude: 69.28, accuracy: 12 })
  await start(page, 'geolocation')
  await expectStatus(page, 'geolocation', 'pass')
  await expect(rowOf(page, 'geolocation').locator('.value')).toHaveText('12 m')
})

test('location refused is red; buttons-only navigation blocks the gesture probes with the reason', async ({ page, context }) => {
  await allowLocalServer(page)
  await serveApp(page)
  const fake = new FakeNative()
  fake.device.navigationMode = 0
  fake.device.sdkInt = 29
  fake.device.release = '10'
  await fake.install(page)
  await page.goto(PAGE)
  await pageReady(page)
  await context.clearPermissions()
  await start(page, 'geolocation')
  await expectStatus(page, 'geolocation', 'fail')
  await start(page, 'edgeBack')
  await expectStatus(page, 'edgeBack', 'blocked')
  await expect(rowOf(page, 'edgeBack').locator('.detail')).toHaveText(/Android 14/)
  await start(page, 'stripDrag')
  await expectStatus(page, 'stripDrag', 'blocked')
})

test('push: blocked without Firebase in the build; with it, only a tap on the notification of the closed app is green', async ({ page }) => {
  const first = await open(page)
  await start(page, 'push')
  await expectStatus(page, 'push', 'blocked')
  await expect(rowOf(page, 'push').locator('.detail')).toHaveText(/google-services\.json/)
  await page.unrouteAll()

  const build = `window.SPIKE_BUILD = ${JSON.stringify({ serverUrl: SERVER, firebase: true, commit: 'test', payScheme: 'rizqim' })}`
  await serveApp(page, { '/spike/build-info.js': build })
  const fake = first.fake
  await fake.reopen('/spike/index.html')
  await pageReady(page)
  pushed.length = 0
  await start(page, 'push')
  await expect.poll(() => fake.killed).toBe(1)
  await expect(page.locator('#notice')).toContainText('Wait for the notification')

  // Opened by the icon, not by the notification: not green
  await expect.poll(() => pushed.length, { timeout: 15_000 }).toBe(1)
  expect(pushed[0].token).toBe(fake.push.token)
  await fake.reopen('/spike/index.html')
  await expectStatus(page, 'push', 'idle', 30_000)
  await expect(rowOf(page, 'push').locator('.detail')).toHaveText(/not opened by a tap/)

  // Again, this time the tap starts the app: the event waits for the first listener
  pushed.length = 0
  await start(page, 'push')
  await expect.poll(() => fake.killed).toBe(2)
  await expect.poll(() => pushed.length, { timeout: 15_000 }).toBe(1)
  await fake.emit('PushNotifications', 'pushNotificationActionPerformed', { actionId: 'tap', notification: { id: '1', data: pushed[0].data } }, { retain: true })
  await fake.reopen('/spike/index.html')
  await expectStatus(page, 'push', 'pass', 30_000)
  await expect(rowOf(page, 'push').locator('.value')).toHaveText(/^\d+(\.\d+)? s$/)
})

test('cold start: six launches, the first dropped, the median judged; the result is shared with one button', async ({ page }) => {
  const { fake } = await open(page)
  await start(page, 'coldStart')
  await expect.poll(() => fake.killed).toBe(1)
  for (let launch = 1; launch <= 6; launch += 1) {
    await fake.reopen('/') // the icon: the app starts in the Mini App, measures, and ends itself
    if (launch < 6) await expect.poll(() => fake.killed, { timeout: 40_000 }).toBe(1 + launch)
  }
  await expect(page).toHaveURL(PAGE, { timeout: 40_000 })
  await expect(rowOf(page, 'coldStart')).toHaveAttribute('data-status', /pass|warn|fail/)
  await expect(rowOf(page, 'coldStart').locator('.value')).toHaveText(/^\d+ ms$/)
  const stored = await page.evaluate(() => JSON.parse(localStorage.getItem('spike.results')).coldStart)
  expect(stored.extra.launches).toHaveLength(6)
  expect(stored.steps).toEqual(['launches'])

  await page.locator('#send').click()
  await expect.poll(() => fake.shared?.text).toContain('RIZQIM customer app experiment (C1-E)')
  expect(fake.shared.text).toMatch(/E8 coldStart (PASS|WARN|FAIL) \d+ ms/)
  expect(fake.shared.text).toContain('phone Test Phone 1, Android 15 (API 35), RAM 1870 MB')
  expect(fake.shared.text).toContain('E11 BLOCKED')
  expect(fake.shared.text).toContain('E17 OUTSIDE-THE-APP')
  expect(fake.shared.text).toMatch(/^gate: (RED|AMBER|GREEN|INCOMPLETE)$/m)
  await expect(page.locator('#notice')).toContainText('also saved on the server')
})
