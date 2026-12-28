// Fixtures of the `app` project: the installed app's build in a plain browser. No Telegram launch (there is none in
// the app), the API is the same FakeApi as the Mini App's specs use, and the native side is a fake (./fakeNative.ts).
import { test as base, expect, type Page } from '@playwright/test'
import { E2E_APP_API_ORIGIN } from '../../playwright.config'
import { courierServer } from '../courierServer'
import { FakeApi } from '../fakeApi'
import { installNetwork } from '../fixtures'
import { installFakeNative, type FakeNative, type FakeNativeOptions } from './fakeNative'

export { expect }

// The app is not on the API's origin (the package is its own origin). Nothing listens here: the fake answers in the page.
export const APP_API_ORIGIN = E2E_APP_API_ORIGIN

// The fake backend on the API's own origin, with the headers a browser asks of another origin (the real ones are the
// server's CORS settings). Registered after installNetwork, so it answers first.
async function installCrossOriginApi(page: Page, api: FakeApi, pageOrigin: string): Promise<void> {
  const cors = {
    'access-control-allow-origin': pageOrigin,
    'access-control-allow-headers': 'authorization, content-type, idempotency-key, accept, accept-language, x-requested-with, if-none-match',
    'access-control-allow-methods': 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
    'access-control-max-age': '600',
  }
  await page.route(`${APP_API_ORIGIN}/api/v1/**`, async (route) => {
    const request = route.request()
    if (request.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors })
    const url = new URL(request.url())
    let body: Record<string, unknown> | null = null
    try {
      body = request.postDataJSON() as Record<string, unknown> | null
    } catch {
      // no body, or not JSON
    }
    const result = api.handle(
      request.method(),
      url.pathname.replace(/^\/api\/v1/, ''),
      Object.fromEntries(url.searchParams),
      body,
      await request.headerValue('authorization'),
      await request.headerValue('idempotency-key'),
    )
    await route.fulfill({ status: result.status, contentType: 'application/json', headers: cors, body: JSON.stringify(result.body) })
  })
}

/** The fake backend for as long as `use` runs, and nothing that must not have happened meanwhile. */
export async function serveApi(page: Page, origin: string, use: (api: FakeApi) => Promise<void>): Promise<void> {
  const api = new FakeApi(courierServer())
  const pageErrors: string[] = []
  const blockedByPolicy: string[] = []
  page.on('pageerror', (error) => pageErrors.push(error.message))
  // The page's Content-Security-Policy refused something: the browser says so on the console
  page.on('console', (message) => {
    if (message.type() === 'error' && /Content Security Policy/i.test(message.text())) blockedByPolicy.push(message.text())
  })
  await installNetwork(page, api, origin)
  await installCrossOriginApi(page, api, origin)

  await use(api)

  expect(api.unhandled, 'API calls the e2e fake does not implement').toEqual([])
  expect(pageErrors, 'uncaught errors in the page').toEqual([])
  expect(blockedByPolicy, 'refused by the Content-Security-Policy').toEqual([])
}

interface Fixtures {
  /** The fake backend of this test. */
  api: FakeApi
  /** The fake native side: what the page called on it, and the device's part to play. */
  native: FakeNative
  /** Set with test.use({ nativeOptions: { startLink: ... } }) before the page loads. */
  nativeOptions: FakeNativeOptions
  /** Every request the page made to an origin other than its own and the API's (the app build loads nothing from outside its package). */
  outsideRequests: string[]
}

export const test = base.extend<Fixtures>({
  nativeOptions: [{}, { option: true }],

  outsideRequests: async ({ page, baseURL }, use) => {
    const origin = new URL(baseURL ?? 'http://127.0.0.1').origin
    const outside: string[] = []
    page.on('request', (request) => {
      const url = request.url()
      if (/^https?:/.test(url) && ![origin, APP_API_ORIGIN].includes(new URL(url).origin)) outside.push(url)
    })
    await use(outside)
  },

  native: async ({ page, nativeOptions }, use) => {
    await use(await installFakeNative(page, nativeOptions))
  },

  api: ({ page, baseURL }, use) => serveApi(page, new URL(baseURL ?? 'http://127.0.0.1').origin, use),
})
