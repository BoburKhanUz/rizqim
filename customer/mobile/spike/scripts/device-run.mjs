// The automatic part on an emulator or a phone over adb (./check.sh device): presses the test page's own buttons
// through the WebView's DevTools socket and reads what the page shows. It decides nothing itself.
//   sign-in → the app ends itself → started again → "session" must read pass
//   → the refresh is cut by a second kill → started again → "refreshKill" must read pass
// Not run on this machine (no Android SDK): see docs/CUSTOMER_APP_SPIKE.md, "Tekshirilmagan".
import { execFileSync } from 'node:child_process'
import { chromium } from '@playwright/test'

const APP_ID = 'uz.rizqim.customer.spike'
const PORT = 9333
const adb = (...args) => execFileSync('adb', args, { encoding: 'utf8' }).trim()
// The module script runs after the document is parsed: wait until the page has set its promise, then for the promise
const pageReady = async (page) => {
  await page.waitForFunction(() => window.spikeReady)
  await page.evaluate(() => window.spikeReady)
}
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))
const pid = () => {
  try {
    return adb('shell', 'pidof', APP_ID)
  } catch {
    return ''
  }
}

async function untilGone(timeoutMs) {
  for (const started = Date.now(); Date.now() - started < timeoutMs; await sleep(300)) if (!pid()) return true
  return false
}

async function attach() {
  adb('shell', 'am', 'start', '-W', '-n', `${APP_ID}/.MainActivity`)
  for (let attempt = 0; attempt < 40; attempt += 1) {
    await sleep(500)
    const id = pid()
    if (!id) continue
    try {
      adb('forward', `tcp:${PORT}`, `localabstract:webview_devtools_remote_${id}`)
      const browser = await chromium.connectOverCDP(`http://127.0.0.1:${PORT}`)
      const page = browser.contexts().flatMap((context) => context.pages()).find((candidate) => candidate.url().includes('/spike/index.html'))
      if (page) {
        await pageReady(page)
        return { browser, page }
      }
      await browser.close()
    } catch {
      // the socket is not there yet
    }
  }
  throw new Error('the test page did not appear (is the WebView debuggable and the app installed?)')
}

const read = (page, id) => page.evaluate((probe) => {
  const row = document.querySelector(`.row[data-probe="${probe}"]`)
  return { status: row.dataset.status, value: row.querySelector('.value').textContent, detail: row.querySelector('.detail').textContent }
}, id)

async function settled(page, id, timeoutMs) {
  for (const started = Date.now(); Date.now() - started < timeoutMs; await sleep(500)) {
    const row = await read(page, id)
    if (!['idle', 'running'].includes(row.status)) return row
  }
  return read(page, id)
}

let failed = false
const report = (id, row) => {
  console.log(`${row.status === 'pass' ? 'ok  ' : 'FAIL'} ${id}: ${row.status} ${row.value} — ${row.detail}`)
  if (row.status !== 'pass') failed = true
}

adb('shell', 'am', 'force-stop', APP_ID)
let { browser, page } = await attach()
for (const id of ['shell', 'csp', 'cors', 'cache304', 'realtime', 'keystore', 'insets']) report(id, await settled(page, id, 30_000))

await page.locator('li[data-step="session"] button').click()
await browser.close().catch(() => {})
if (!(await untilGone(30_000))) throw new Error('the app did not end itself after the sign-in')
;({ browser, page } = await attach())
report('session', await settled(page, 'session', 30_000))

// The page starts the next probe by itself and ends the process once more, in the middle of a token refresh
await browser.close().catch(() => {})
if (!(await untilGone(40_000))) throw new Error('the app did not end itself during the refresh')
;({ browser, page } = await attach())
report('refreshKill', await settled(page, 'refreshKill', 40_000))
await browser.close().catch(() => {})
adb('forward', '--remove', `tcp:${PORT}`)
process.exit(failed ? 1 : 0)
