// The real Mini App bundle of HEAD inside the "shell": origin https://localhost, API on another origin (the fixture
// server), a launch by a fake Telegram account. Chromium on a desktop CPU, slowed down: the numbers show that the
// measurement works and where the bundle stands; they are not the phone's numbers.
import { expect, test } from '@playwright/test'
import { mkdtempSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { SERVER_PORT } from '../../playwright.config.mjs'
import { createSpikeServer } from '../../server/server.mjs'
import { APP_ORIGIN, FakeNative, serveApp } from './fakeNative.mjs'

const PAGE = `${APP_ORIGIN}/spike/index.html`
const CPU_SLOWDOWN = Number(process.env.SPIKE_CPU_SLOWDOWN) || 4
let spike
const scratch = mkdtempSync(join(tmpdir(), 'spike-miniapp-'))

test.beforeAll(async () => {
  spike = await createSpikeServer({ env: {}, allowedOrigins: APP_ORIGIN, reportDir: scratch })
  await spike.listen(SERVER_PORT)
})
test.afterAll(async () => {
  await spike.close()
  rmSync(scratch, { recursive: true, force: true })
})

// The module script runs after the document is parsed: wait until the page has set its promise, then for the promise
const pageReady = async (page) => {
  await page.waitForFunction(() => window.spikeReady)
  await page.evaluate(() => window.spikeReady)
}

async function open(page) {
  const errors = []
  page.on('pageerror', (error) => errors.push(error.message))
  await page.context().grantPermissions(['local-network-access'])
  await serveApp(page)
  const fake = new FakeNative()
  await fake.install(page)
  await page.goto(PAGE)
  await pageReady(page)
  return { fake, errors }
}

test('E1: the Mini App opens from https://localhost, signs in and shows the catalogue of the cross-origin API', async ({ page }) => {
  const { errors } = await open(page)
  const api = []
  page.on('request', (request) => request.url().includes('/api/v1/') && api.push(`${request.method()} ${new URL(request.url()).pathname}`))
  await page.locator('#browse').click()
  await expect(page).toHaveURL(`${APP_ORIGIN}/`)
  await expect(page.getByRole('article').first()).toBeVisible({ timeout: 30_000 })
  expect(await page.getByRole('article').count()).toBeGreaterThanOrEqual(40)
  const picture = page.locator('#root article img').first()
  await expect(picture).toHaveAttribute('src', /\/spike\/img\/\d+\.png$/)
  await expect.poll(() => picture.evaluate((img) => img.naturalWidth), 'the picture of the other origin is drawn').toBeGreaterThan(0)
  expect(api).toContain('POST /api/v1/auth/telegram')
  expect(await page.evaluate(() => typeof window.Telegram?.WebApp?.initData), 'no Telegram script from outside: the bundled SDK made the object').toBe('string')
  const outside = await page.evaluate(() => performance.getEntriesByType('resource').map((entry) => entry.name).filter((name) => /telegram\.org/.test(name)))
  expect(outside).toEqual([])

  // Back to the test page by the button the boot script adds
  await page.locator('[data-spike="banner"]').click()
  await expect(page).toHaveURL(PAGE)
  expect(errors).toEqual([])
})

test(`E8: the automatic run measures taps, page changes and scrolling (CPU slowed ${CPU_SLOWDOWN}x)`, async ({ page }) => {
  test.setTimeout(240_000)
  const { fake } = await open(page)
  const cdp = await page.context().newCDPSession(page)
  await cdp.send('Emulation.setCPUThrottlingRate', { rate: CPU_SLOWDOWN })
  await page.locator('li[data-step="perf"] button').click()
  await expect(page).toHaveURL(`${APP_ORIGIN}/`)
  await expect(page).toHaveURL(PAGE, { timeout: 200_000 })
  await pageReady(page)
  await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 })

  const results = await page.evaluate(() => JSON.parse(localStorage.getItem('spike.results')))
  const line = (id) => `${id}: ${results[id].status} ${results[id].value ?? ''} ${results[id].unit ?? ''} — ${results[id].detail}`
  for (const id of ['catalog', 'tap', 'transition', 'scroll', 'longFrame']) console.log(`[CPU ${CPU_SLOWDOWN}x] ${line(id)}`)

  expect(results.catalog.status, line('catalog')).toBe('pass')
  expect(results.catalog.steps).toEqual(['run', 'home-rendered'])
  const run = results.catalog.extra.run
  expect(run.articles).toBeGreaterThanOrEqual(40)
  expect(run.taps.length, 'taps measured').toBeGreaterThanOrEqual(3)
  expect(run.transitions.length, 'page changes measured').toBeGreaterThanOrEqual(3)
  expect(run.scrollSeconds).toBeGreaterThanOrEqual(9)
  expect(run.scrollRangePx, 'the home page is long enough to scroll').toBeGreaterThan(1500)
  expect(run.notes.filter((note) => !/^a sheet opened on tap/.test(note)), 'a dish with sizes opens a sheet: that is its visible answer').toEqual([])
  // Each speed probe is a judged number (green, amber or red), never "not done"
  for (const id of ['tap', 'transition', 'scroll', 'longFrame']) {
    expect(['pass', 'warn', 'fail'], line(id)).toContain(results[id].status)
    expect(Number.isFinite(results[id].value), line(id)).toBe(true)
    await expect(page.locator(`.row[data-probe="${id}"] .value`)).toHaveText(/^\d+(\.\d+)? (ms|fps)$/)
  }
  expect(fake.killed).toBe(0)
})
