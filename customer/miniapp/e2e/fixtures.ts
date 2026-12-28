// Playwright fixtures shared by the specs: a page whose API is a FakeApi (e2e/fakeApi.ts) and which opens inside a
// (fake) Telegram launch, so the app signs in through its normal /auth/telegram flow. A spec that also runs in the `app`
// project (playwright.config.ts, SHARED) gets the installed app there, with the same customer signed in.
import { readFileSync } from 'node:fs'
import { test as base, expect, type Page, type Request } from '@playwright/test'
import { CUSTOMER_ID, FakeApi, TELEGRAM_ID } from './fakeApi'
import { readServerFixturesWith } from './serverFixtures'

export { expect }

readServerFixturesWith((file) => JSON.parse(readFileSync(new URL(`../../../packages/api-spec/fixtures/${file}`, import.meta.url), 'utf8')))

// What Telegram hands the Mini App on launch (the tgWebAppData launch parameter, an initData query string).
// The backend is the only one that verifies the hash, and here the backend is the fake. auth_date is when Telegram
// opened the app (epoch seconds): now, unless a test asks for an older launch (the fake refuses one over 10 minutes old,
// as the backend does).
export function buildInitData(telegramId: string = TELEGRAM_ID, firstName = 'Ali', authDate: number = Math.floor(Date.now() / 1000)): string {
  const user = { id: Number(telegramId), first_name: firstName, username: `user_${telegramId}`, language_code: 'uz' }
  return `query_id=E2E&user=${encodeURIComponent(JSON.stringify(user))}&auth_date=${authDate}&hash=e2e`
}

// Where the SDK looks for the launch parameters (per tab: sessionStorage)
const LAUNCH_PARAMS_KEY = '__telegram__initParams'

export async function installTelegram(page: Page, telegramId: string = TELEGRAM_ID): Promise<void> {
  // The app bundles Telegram's own web-app script (@twa-dev/sdk), which builds window.Telegram.WebApp from the launch
  // parameters it finds in sessionStorage. Seeding them there is what opening the Mini App from Telegram amounts to.
  await page.addInitScript(({ key, initData }) => {
    if (sessionStorage.getItem(key) === null) {
      sessionStorage.setItem(key, JSON.stringify({ tgWebAppData: initData, tgWebAppVersion: '8.0', tgWebAppPlatform: 'web' }))
    }
  }, { key: LAUNCH_PARAMS_KEY, initData: buildInitData(telegramId) })
}

// The next load of this tab is a launch by another Telegram account (the device's storage stays as it is). Takes effect
// on the next page.goto / page.reload.
export async function relaunchAs(page: Page, telegramId: string, firstName = 'Ali'): Promise<void> {
  await page.evaluate(({ key, initData }) => {
    sessionStorage.setItem(key, JSON.stringify({ tgWebAppData: initData, tgWebAppVersion: '8.0', tgWebAppPlatform: 'web' }))
  }, { key: LAUNCH_PARAMS_KEY, initData: buildInitData(telegramId, firstName) })
}

// The key a per-user store is saved under (src/lib/userStorage.ts): the Telegram account's, in the installed app the customer's
export const userStorageKey = (name: 'auth-storage' | 'cart-storage' | 'address-storage', person: string = isApp() ? String(CUSTOMER_ID) : TELEGRAM_ID): string =>
  `${name}:${person}`

const isApp = () => test.info().project.name === 'app'

function jsonBody(request: Request): Record<string, unknown> | null {
  try {
    return request.postDataJSON() as Record<string, unknown> | null
  } catch {
    return null // no body, or not JSON
  }
}

export async function installNetwork(page: Page, api: FakeApi, origin: string): Promise<void> {
  // Nothing but the app itself and the mocked API is reachable: external images, tiles and scripts are answered empty
  // (they are not what these tests are about, and the CI runner may be offline from them anyway)
  await page.route((url) => url.origin !== origin, (route) => {
    const isScript = route.request().resourceType() === 'script'
    return route.fulfill(isScript ? { status: 200, contentType: 'application/javascript', body: '' } : { status: 204 })
  })

  await page.route('**/api/v1/**', async (route) => {
    const request = route.request()
    const url = new URL(request.url())
    const result = api.handle(
      request.method(),
      url.pathname.replace(/^\/api\/v1/, ''),
      Object.fromEntries(url.searchParams),
      jsonBody(request),
      await request.headerValue('authorization'),
      await request.headerValue('idempotency-key'),
    )
    await route.fulfill({ status: result.status, contentType: 'application/json', body: JSON.stringify(result.body) })
  })
}

interface Fixtures {
  /** The fake backend of this test: seed it (api.addOrder(...), api.signInAs(...)) before page.goto(). */
  api: FakeApi
}

export const test = base.extend<Fixtures>({
  api: async ({ page, baseURL }, use) => {
    if (isApp()) {
      const { openApp } = await import('./app/sessionServer')
      return openApp(page, new URL(baseURL ?? 'http://127.0.0.1').origin, use)
    }
    const api = new FakeApi()
    const pageErrors: string[] = []
    page.on('pageerror', (error) => pageErrors.push(error.message))

    await installTelegram(page)
    await installNetwork(page, api, new URL(baseURL ?? 'http://127.0.0.1').origin)

    await use(api)

    // A request the fake has no endpoint for, or an exception nobody caught, is a failure even if the assertions passed
    expect(api.unhandled, 'API calls the e2e fake does not implement').toEqual([])
    expect(pageErrors, 'uncaught errors in the page').toEqual([])
  },
})
