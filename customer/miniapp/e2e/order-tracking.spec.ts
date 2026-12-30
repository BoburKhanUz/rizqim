import type { Page } from '@playwright/test'
import type { CourierFixture } from '../../../packages/ts/staff/src/test/courierFixtures'
import type { Order } from '../src/types'
import { unreadable } from './catalogFlow'
import type { FakeApi } from './fakeApi'
import { expect, test } from './fixtures'
import { serverFixture } from './serverFixtures'

// Phase 7 (K3): the customer follows the courier on the order (components/OrderTracking.tsx), in both builds. The answers are
// the frozen ones of the contract, with a weak ETag and 304s as the server sends them. TRACKING_SHOTS=<dir> also saves pictures.

type State = 'waiting' | 'delivering' | 'delivering_other' | 'no_signal' | 'arrived' | 'finished' | 'unavailable' | 'delivering.withheld'
interface Asked { ifNoneMatch: string | null; status: number }

const ADDRESS = { address: 'Chilonzor 9, 14-uy', latitude: 41.2902, longitude: 69.2113 }
const TILE = `<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><path fill="#f2efe9" d="M0 0h256v256H0z"/><path stroke="#fff" stroke-width="14" d="M0 70h256M90 0v256M0 190h256M200 0v256"/><path fill="#cfe8c5" d="M110 90h70v80h-70z"/></svg>`

// The tracking route of the fake server: what it says now, and what it was asked
class Tracking {
  readonly asked: Asked[] = []
  private data: Record<string, unknown> = {}

  private readonly page: Page

  constructor(page: Page) {
    this.page = page
    this.say('waiting')
  }

  say(state: State, over: Record<string, unknown> = {}) {
    this.data = { ...(structuredClone(serverFixture<CourierFixture>('courier', `order.tracking.${state}`).response.data) as Record<string, unknown>), ...over }
  }

  async install(origin: string) {
    await this.page.route(/^https:\/\/tile\.openstreetmap\.org\//, (route) => route.fulfill({ contentType: 'image/svg+xml', body: TILE }))
    await this.page.route('**/api/v1/orders/*/tracking', async (route) => {
      // The installed app asks from another origin: what the server's CORS settings allow and show
      const cors = { 'access-control-allow-origin': origin, 'access-control-allow-headers': 'authorization, content-type, accept, bypass-tunnel-reminder, if-none-match', 'access-control-expose-headers': 'etag' }
      const request = route.request()
      if (request.method() === 'OPTIONS') return route.fulfill({ status: 204, headers: cors })
      const { position, ...rest } = this.data as { position: { lat: number; lng: number } | null }
      const etag = `W/"${Buffer.from(JSON.stringify([rest, position?.lat, position?.lng])).toString('base64url').slice(-40)}"`
      const ifNoneMatch = await request.headerValue('if-none-match')
      const status = ifNoneMatch === etag ? 304 : 200
      this.asked.push({ ifNoneMatch, status })
      const headers = { ...cors, etag, 'cache-control': 'private, no-cache' }
      if (status === 304) return route.fulfill({ status, headers })
      return route.fulfill({ status, contentType: 'application/json', headers, body: JSON.stringify({ success: true, message: 'OK', data: this.data }) })
    })
  }
}

async function open(page: Page, api: FakeApi, state: State, over: Partial<Order> = {}) {
  const tracking = new Tracking(page)
  const order = api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', short_code: 'T500', shipping_address: ADDRESS as Order['shipping_address'], ...over })
  await tracking.install(new URL(test.info().project.use.baseURL!).origin)
  tracking.say(state)
  await page.goto('/orders')
  return { tracking, order, block: page.getByTestId('order-tracking'), map: page.locator('.leaflet-container') }
}

async function look(page: Page, name: string): Promise<void> {
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), `${name} is wider than the screen`).toBe(true)
  for (const scheme of ['dark', 'light'] as const) {
    await page.emulateMedia({ colorScheme: scheme })
    expect.soft(await unreadable(page), `${name}, ${scheme}`).toEqual([])
    if (process.env.TRACKING_SHOTS) await page.screenshot({ path: `${process.env.TRACKING_SHOTS}/${test.info().project.name}-${name}-${scheme}.png`, fullPage: true, animations: 'disabled' })
  }
}

test.use({ viewport: { width: 360, height: 740 } })

test('every state in plain words, the map only where the server gives a place', async ({ page, api }) => {
  await page.clock.install()
  const { tracking, block, map } = await open(page, api, 'waiting', { delivery_code: '4821' })
  const scripts: string[] = []
  page.on('request', (request) => void scripts.push(request.url()))
  const title = block.getByRole('status')

  await expect(title).toHaveText('Kuryer kutilmoqda')
  await look(page, 'waiting')

  const next = async (state: State, over = {}) => {
    tracking.say(state, over)
    await page.clock.runFor(16_000)
  }
  await next('delivering_other')
  await expect(title).toHaveText('Sardor avval boshqa mijozga boradi')
  await expect(block).toContainText('Taxminan 25 daqiqa')
  await expect(map).toHaveCount(0)
  await look(page, 'delivering_other')
  // Until there is somebody to show, no map code is loaded
  expect(scripts.filter((url) => /leaflet|TrackingMap/.test(url))).toEqual([])

  await next('delivering')
  await expect(title).toHaveText('Sardor sizga olib kelyapti')
  await expect(block).toContainText('Taxminan 10 daqiqa')
  await expect(map).toBeVisible()
  await expect(map.locator('.rz-place')).toHaveCount(3)
  expect(scripts.filter((url) => /leaflet-[^/]*\.js/.test(url)).length).toBeGreaterThan(0)
  // The store's place comes with the courier's: the whole menu is not read for one point
  expect(api.callsTo('GET', '/catalog')).toHaveLength(0)
  // All three marks are inside the picture
  const frame = (await map.boundingBox())!
  for (const mark of await map.locator('.rz-place').all()) {
    const box = (await mark.boundingBox())!
    expect(box.x >= frame.x && box.y >= frame.y && box.x + box.width <= frame.x + frame.width && box.y + box.height <= frame.y + frame.height).toBe(true)
  }
  // The picture is not read out; the words say what is on it
  await expect(map.locator('.leaflet-map-pane')).toHaveAttribute('aria-hidden', 'true')
  await expect(block).toContainText("Xaritada kuryer, restoran va manzilingiz ko'rsatilgan.")
  await expect(page.getByRole('button', { name: 'Kattalashtirish' })).toBeVisible()
  await look(page, 'delivering')

  // Near the door of another customer: the words stay, the map goes, and nothing is said of a lost connection
  await next('delivering.withheld')
  await expect(title).toHaveText('Sardor sizga olib kelyapti')
  await expect(map).toHaveCount(0)
  await expect(block).toContainText('Taxminan')
  await look(page, 'withheld')

  await next('no_signal')
  await expect(title).toHaveText("Kuryer bilan hozir aloqa yo'q")
  await expect(map).toHaveCount(0)
  await look(page, 'no_signal')

  await next('arrived')
  await expect(title).toHaveText('Sardor eshigingiz oldida')
  await expect(map).toBeVisible()
  await expect(block).not.toContainText('Taxminan')
  await look(page, 'arrived')
})

test('the courier moves on the map, also after the customer picked a zoom', async ({ page, api }) => {
  await page.clock.install()
  const { tracking, map } = await open(page, api, 'delivering')
  const courier = map.locator('.rz-place--courier')
  await expect(courier).toBeVisible()
  await page.getByRole('button', { name: 'Kattalashtirish' }).click()
  await page.clock.runFor(1_000)
  tracking.say('delivering', { position: { lat: 41.2871, lng: 69.2092, age_s: 3 } })
  await page.clock.runFor(16_000)
  await expect.poll(async () => {
    const [frame, mark] = [(await map.boundingBox())!, (await courier.boundingBox())!]
    return Math.round(Math.hypot(mark.x + mark.width / 2 - frame.x - frame.width / 2, mark.y + mark.height / 2 - frame.y - frame.height / 2))
  }).toBeLessThan(3)
})

test('a 304 leaves the point and its age: after 120 s it hides itself', async ({ page, api }) => {
  await page.clock.install()
  const { tracking, block, map } = await open(page, api, 'delivering', {})
  await expect(map).toBeVisible()
  await page.clock.runFor(16_000)
  await expect.poll(() => tracking.asked.length).toBe(2)
  expect(tracking.asked[1]).toEqual({ ifNoneMatch: expect.stringMatching(/^W\//), status: 304 })
  await expect(block).toContainText('Kuryer joyi 30 soniya oldin yangilandi')
  await expect(map).toBeVisible()
  // From here on nothing is newer: the server repeats the same old point
  tracking.say('delivering', { position: { lat: 41.28433, lng: 69.20518, age_s: 119 } })
  // On a busy computer the answer with that age may come late, so the clock goes on until it has been counted
  await expect(async () => {
    await page.clock.runFor(10_000)
    await expect(block.getByRole('status')).toHaveText("Kuryer bilan hozir aloqa yo'q", { timeout: 100 })
  }).toPass({ timeout: 20_000 })
  await expect(map).toHaveCount(0)
})

test('nothing is asked while the page is hidden, and the old place does not come back with it', async ({ page, api }) => {
  await page.clock.install()
  const { tracking, block, map } = await open(page, api, 'delivering')
  await expect(map).toBeVisible()
  const hide = (hidden: boolean) =>
    page.evaluate((now) => {
      Object.defineProperty(document, 'hidden', { configurable: true, get: () => now })
      Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => (now ? 'hidden' : 'visible') })
      document.dispatchEvent(new Event('visibilitychange', { bubbles: true }))
    }, hidden)
  await hide(true)
  const before = tracking.asked.length
  await page.clock.runFor(180_000)
  expect(tracking.asked).toHaveLength(before)
  tracking.say('delivering_other')
  await hide(false)
  await expect(block.getByRole('status')).toHaveText('Sardor avval boshqa mijozga boradi')
  await expect(map).toHaveCount(0)
  expect(tracking.asked).toHaveLength(before + 1)
})

test('the courier is gone at once after another courier and after the delivery', async ({ page, api }) => {
  await page.clock.install()
  const { tracking, order, block, map } = await open(page, api, 'delivering', { delivery_code: '4821' })
  await expect(map).toBeVisible()
  // Given to somebody who has not taken it over yet
  tracking.say('waiting')
  await page.clock.runFor(16_000)
  await expect(block.getByRole('status')).toHaveText('Kuryer kutilmoqda')
  await expect(page.getByText('Sardor')).toHaveCount(0)
  await expect(map).toHaveCount(0)

  tracking.say('delivering', { courier: { first_name: 'Jasur' } })
  await page.clock.runFor(16_000)
  await expect(block.getByRole('status')).toHaveText('Jasur sizga olib kelyapti')

  // The tracking hears of the delivery first and has the list read again
  Object.assign(order, { status: 'delivered', delivery_code: null })
  tracking.say('finished')
  await page.clock.runFor(16_000)
  await expect(block).toHaveCount(0)
  await expect(page.getByText('4821')).toHaveCount(0)
  await expect(page.getByText('Yetkazildi')).toBeVisible()
  const after = tracking.asked.length
  await page.clock.runFor(180_000)
  expect(tracking.asked).toHaveLength(after)
})

test('a store that does not follow its couriers: the page of before, asked once', async ({ page, api }) => {
  await page.clock.install()
  const { tracking, block } = await open(page, api, 'unavailable', { delivery_code: '4821' })
  await expect(page.getByText("Kuryeringiz yo'lda")).toBeVisible()
  await page.clock.runFor(300_000)
  await expect(block).toHaveCount(0)
  await expect(page.locator('.leaflet-container')).toHaveCount(0)
  expect(tracking.asked).toHaveLength(1)
  expect(api.callsTo('GET', '/catalog')).toHaveLength(0)
})

// Delivery stage 1: somebody of the store carries it themself: no courier to follow, no code, the store's own phone
test("an order the store carries itself: it is on its way, and the store's phone, nothing of a courier", async ({ page, api }) => {
  const { block, map } = await open(page, api, 'unavailable', { delivery_code: null, store_phone: '+998712000000' })
  await expect(page.getByText("Yo'lda", { exact: true })).toBeVisible()
  await page.getByRole('button', { name: /T500/ }).first().click()
  await expect(page.getByRole('link', { name: /\+998712000000/ })).toHaveAttribute('href', 'tel:+998712000000')
  await expect(block).toHaveCount(0)
  await expect(map).toHaveCount(0)
  await expect(page.getByText(/kuryer/i)).toHaveCount(0)
  await look(page, 'self-carried')
})

test('in Russian with text twice as big, nothing is cut off', async ({ page, api }) => {
  await page.addInitScript(() => localStorage.setItem('restaurant-language-store', JSON.stringify({ state: { language: 'ru' }, version: 0 })))
  const { block } = await open(page, api, 'delivering', { delivery_code: '4821' })
  await expect(block.getByRole('status')).toHaveText('Sardor везет вам заказ')
  await expect(block.locator('.rz-place')).toHaveCount(3)
  await page.addStyleTag({ content: 'html { font-size: 200% }' })
  const cut = await block.evaluate((root) => [...root.querySelectorAll('*')].filter((one) => !one.closest('.leaflet-container') && !one.classList.contains('sr-only') && one.scrollWidth > one.clientWidth + 1 && getComputedStyle(one).display !== 'inline').map((one) => one.outerHTML.slice(0, 120)))
  expect(cut).toEqual([])
  await look(page, 'ru-200')
})
