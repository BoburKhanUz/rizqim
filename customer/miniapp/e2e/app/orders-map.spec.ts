import type { Locator, Page } from '@playwright/test'
import { addLavashToCart, addressRow } from '../cartFlow'
import { unreadable } from '../catalogFlow'
import { expect, test as base } from './sessionServer'

// C1-W6: the order a tapped notification is about, and choosing an address on the map in the installed app: whose gesture is
// whose, the system back, the location permission. Pull to refresh on the orders is in shell.spec.ts.
//
// APP_SHOTS_DIR=<dir> also saves screenshots there.

const test = base.extend<{ app: void }>({
  app: [async ({ api, session }, use) => {
    session.hold({ ...api.user, phone_verified_at: new Date().toISOString() }, 24 * 60)
    await use()
  }, { auto: true }],
})
test.use({ locale: 'uz-UZ', viewport: { width: 360, height: 740 } })

const TILE = `<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256"><path fill="#f2efe9" d="M0 0h256v256H0z"/><path stroke="#fff" stroke-width="14" d="M0 70h256M90 0v256M0 190h256M200 0v256"/><path fill="#cfe8c5" d="M110 90h70v80h-70z"/></svg>`
const pathOf = (page: Page) => new URL(page.url()).pathname
const map = (page: Page): Locator => page.locator('.rz-map')
const pin = (page: Page): Locator => map(page).locator('.leaflet-marker-icon')
const reason = (page: Page) => page.getByText(/Joylashuvga ruxsat berilmagan/)
const titled = (page: Page, code: string): Locator => page.getByRole('heading', { name: `Buyurtma #${code}`, level: 1 })

/** `area`: only what is in it must fit (the rest of the page is another row's). */
async function look(page: Page, name: string, area = 'body'): Promise<void> {
  const wide = await page.evaluate((area) => {
    const width = document.documentElement.clientWidth
    if (document.documentElement.scrollWidth <= width) return []
    return [...document.querySelectorAll(`${area} *`)].filter((element) => !element.closest('.leaflet-pane') && element.getBoundingClientRect().right > width + 1).map((element) => `${element.tagName} "${element.textContent?.slice(0, 40)}"`)
  }, area)
  expect.soft(wide, `${name} is wider than the screen`).toEqual([])
  for (const scheme of ['dark', 'light'] as const) {
    await page.emulateMedia({ colorScheme: scheme })
    expect.soft(await unreadable(page), `${name}, ${scheme}`).toEqual([])
    if (process.env.APP_SHOTS_DIR) await page.screenshot({ path: `${process.env.APP_SHOTS_DIR}/orders-map-${name}-${scheme}.png`, fullPage: true, animations: 'disabled' })
  }
}

// Every text size of the page twice as large
const doubleText = (page: Page) => page.evaluate(() => {
  const root = document.documentElement
  const sizes = new Set<string>()
  const visit = (rules: CSSRuleList) => {
    for (const rule of rules) {
      if (rule instanceof CSSStyleRule) for (const property of rule.style) if (/^--text-[a-z0-9]+(--line-height)?$/.test(property)) sizes.add(property)
      if ('cssRules' in rule) visit((rule as CSSGroupingRule).cssRules)
    }
  }
  for (const sheet of document.styleSheets) visit(sheet.cssRules)
  if (sizes.size === 0) throw new Error('no text sizes found')
  const now = getComputedStyle(root)
  for (const [property, value] of [...sizes].map((size) => [size, now.getPropertyValue(size)])) root.style.setProperty(property, `calc(${value} * 2)`)
})

async function openPicker(page: Page) {
  await page.route(/^https:\/\/tile\.openstreetmap\.org\//, (route) => route.fulfill({ contentType: 'image/svg+xml', body: TILE }))
  await addLavashToCart(page)
  await addressRow(page).click()
  await expect(map(page).locator('.leaflet-container')).toBeVisible()
}

test.describe('a tapped notification', () => {
  test('opens the order it is about, from any page and from another order', async ({ page, api, native }) => {
    const orders = Array.from({ length: 12 }, () => api.addOrder({ status: 'preparing' }))
    const [last, first] = [orders[11], orders[0]]
    await page.goto('/stores')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()

    await native.openPush({ type: 'order_updates', order_uuid: last.uuid, status: 'preparing' })
    await expect.poll(() => pathOf(page)).toBe(`/orders/${last.uuid}`)
    await expect(titled(page, last.short_code!)).toBeInViewport()
    await look(page, 'pushed')

    await native.openPush({ type: 'order_updates', order_uuid: first.uuid, status: 'preparing' })
    await expect.poll(() => pathOf(page)).toBe(`/orders/${first.uuid}`)
    await expect(titled(page, first.short_code!)).toBeInViewport()

    // Back from an order is the list; the orders are a tab: back from them is the catalog
    await native.back()
    await expect.poll(() => pathOf(page)).toBe('/orders')
    await native.back()
    await expect.poll(() => pathOf(page)).toBe('/')
  })

  test('about an order of somebody else opens only the list; of an unknown kind, nothing', async ({ page, api, native }) => {
    const order = api.addOrder({ status: 'preparing' })
    await page.goto('/stores')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await native.openPush({ type: 'promotions', order_uuid: order.uuid })
    await page.waitForTimeout(300)
    expect(pathOf(page)).toBe('/stores')
    await native.openPush({ type: 'order_updates', order_uuid: '99999999-0000-4000-8000-000000000000' })
    await expect(page.getByText(`#${order.short_code}`, { exact: true })).toBeVisible()
    await expect(page.getByRole('button', { expanded: true })).toHaveCount(0)
  })
})

test.describe('the location', () => {
  test('is asked for only on a tap, with the reason beside it; refused, the map and the search do the work', async ({ page, api }) => {
    await page.addInitScript(() => {
      const asked = { count: 0 }
      ;(window as unknown as { __asked: typeof asked }).__asked = asked
      const real = navigator.geolocation.getCurrentPosition.bind(navigator.geolocation)
      navigator.geolocation.getCurrentPosition = (...args) => {
        asked.count += 1
        real(...args)
      }
    })
    const asked = () => page.evaluate(() => (window as unknown as { __asked: { count: number } }).__asked.count)
    await openPicker(page)
    await expect(page.getByText(/Manzilni tezroq topish uchun/)).toBeVisible()
    expect(await asked()).toBe(0)

    // The browser of the tests has no permission: a refusal
    await page.getByRole('button', { name: 'Joylashuvimni aniqlash' }).click()
    await expect(reason(page)).toBeInViewport({ ratio: 1 })
    await expect(reason(page)).not.toContainText('Telegram')
    expect(await asked()).toBe(1)
    await look(page, 'refused')

    await map(page).click({ position: { x: 90, y: 140 } })
    await expect(pin(page)).toHaveCount(1)
    await expect(page.getByLabel('Manzil', { exact: true })).toHaveValue(api.reverseAddress ?? '')
    await page.getByRole('button', { name: 'Manzilni saqlash' }).click()
    await expect(addressRow(page)).toContainText(api.reverseAddress ?? '')
  })
})

test.describe('the system back with the picker open', () => {
  test('closes it in the cart; the next one leaves the page', async ({ page, native }) => {
    await openPicker(page)
    await native.back()
    await expect(map(page)).toHaveCount(0)
    expect(pathOf(page)).toBe('/cart')
    await expect(page.getByRole('heading', { name: 'Savat', level: 1 })).toBeVisible()
    await native.back()
    await expect.poll(() => pathOf(page)).not.toBe('/cart')
  })

  test('closes it in the profile', async ({ page, native }) => {
    await page.goto('/profile/addresses')
    await page.getByRole('button', { name: "Yangi manzil qo'shish" }).click()
    await expect(map(page).locator('.leaflet-container')).toBeVisible()
    await native.back()
    await expect(map(page)).toHaveCount(0)
    expect(pathOf(page)).toBe('/profile/addresses')
  })

  test('does not swallow a press once the picker is gone (pickup chosen)', async ({ page, native }) => {
    await openPicker(page)
    await page.getByRole('button', { name: 'Orqaga' }).click()
    await page.getByRole('group', { name: 'Buyurtma turi' }).getByRole('button', { name: /Olib ketish/ }).click()
    await expect(map(page)).toHaveCount(0)
    await native.back()
    await expect.poll(() => pathOf(page)).not.toBe('/cart')
  })
})

test('one finger on the map moves the map, two zoom it, and the page stays; beside it the page scrolls', async ({ page }) => {
  await openPicker(page)
  // Low enough for the page to have something to scroll
  await page.setViewportSize({ width: 360, height: 480 })
  const box = (await map(page).boundingBox())!
  // The edge of the screen is the system's back gesture: the map is seen there, but it is not the map that is touched
  const touched = (x: number) => page.evaluate(([x, y]) => document.elementFromPoint(x, y)!.closest('.leaflet-container') !== null, [x, box.y + box.height / 2])
  expect([await touched(2), await touched(15), await touched(180), await touched(360 - 15), await touched(360 - 2)]).toEqual([false, false, true, false, false])
  const middle = { x: box.x + box.width / 2, y: box.y + box.height / 2 }

  const cdp = await page.context().newCDPSession(page)
  const fingers = (type: 'touchStart' | 'touchMove' | 'touchEnd', ...points: Array<{ x: number; y: number }>) =>
    cdp.send('Input.dispatchTouchEvent', { type, touchPoints: points.map((point, id) => ({ ...point, id })) })
  const state = () => page.evaluate(() => ({
    scroll: Math.round(window.scrollY),
    pane: document.querySelector<HTMLElement>('.rz-map .leaflet-map-pane')!.style.transform,
    page: window.visualViewport!.scale,
    zoom: Math.max(...[...document.querySelectorAll<HTMLImageElement>('.rz-map .leaflet-tile')].map((tile) => Number(/\/(\d+)\/\d+\/\d+\.png/.exec(tile.src)?.[1]))),
  }))

  const before = await state()
  await fingers('touchStart', middle)
  for (let step = 1; step <= 8; step += 1) await fingers('touchMove', { x: middle.x, y: middle.y - step * 10 })
  await fingers('touchEnd')
  const dragged = await state()
  expect(dragged.scroll).toBe(before.scroll)
  expect(dragged.pane).not.toBe(before.pane)
  await expect(pin(page)).toHaveCount(0) // a drag is not a tap

  await fingers('touchStart', { x: middle.x - 20, y: middle.y }, { x: middle.x + 20, y: middle.y })
  for (let step = 1; step <= 8; step += 1) await fingers('touchMove', { x: middle.x - 20 - step * 8, y: middle.y }, { x: middle.x + 20 + step * 8, y: middle.y })
  await fingers('touchEnd')
  await expect.poll(async () => (await state()).zoom).toBeGreaterThan(before.zoom)
  expect(await state()).toMatchObject({ scroll: before.scroll, page: 1 })

  const beside = { x: 8, y: middle.y }
  await fingers('touchStart', beside)
  for (let step = 1; step <= 8; step += 1) await fingers('touchMove', { x: beside.x, y: beside.y - step * 10 })
  await fingers('touchEnd')
  await expect.poll(async () => (await state()).scroll).toBeGreaterThan(before.scroll)
})

test('in Russian with the text twice as large everything has room', async ({ page, api, native }) => {
  await openPicker(page)
  await page.evaluate((key) => localStorage.setItem(key, JSON.stringify({ state: { language: 'ru' }, version: 0 })), 'restaurant-language-store')
  await page.goto('/cart')
  await addressRow(page).click()
  await expect(map(page).locator('.leaflet-container')).toBeVisible()
  await page.getByRole('button', { name: 'Определить моё место' }).click()
  await expect(page.getByText(/Нет доступа к местоположению/)).toBeVisible()
  await doubleText(page)
  await look(page, 'picker-ru-200', 'div:has(> .rz-map)')

  const order = api.addOrder({ status: 'preparing' })
  await native.openPush({ type: 'order_updates', order_uuid: order.uuid, status: 'preparing' })
  await expect(page.getByRole('heading', { name: `Заказ #${order.short_code}`, level: 1 })).toBeVisible()
  // A dish and its price, a sum and its name do not lie on each other
  const covered = await page.evaluate(() => {
    const boxes = (element: Element) => {
      const range = document.createRange()
      range.selectNodeContents(element)
      return [...range.getClientRects()]
    }
    return [...document.querySelectorAll('li, dl > div')].filter((row) => row.children.length === 2 && row.closest('ul, dl')).filter((row) =>
      boxes(row.children[0]).some((one) => boxes(row.children[1]).some((two) => one.left < two.right && two.left < one.right && one.top < two.bottom && two.top < one.bottom))).map((row) => row.textContent)
  })
  expect(covered).toEqual([])
  await look(page, 'pushed-ru-200')
})

test('no store here, and no Telegram to write to: the message is not promised', async ({ page, api, session }) => {
  api.user.telegram_id = null
  session.hold({ ...api.user, phone_verified_at: new Date().toISOString() }, 24 * 60)
  api.areaDemandAvailable = true
  api.listByDeliveryRadius = true
  await page.addInitScript(
    ({ key, address }) => localStorage.setItem(key, JSON.stringify({ state: { addresses: [address], selectedAddressId: 1 }, version: 1 })),
    { key: `address-storage:${api.user.id}`, address: { id: 1, title: 'Uy', address: 'Samarqand', lat: 39.65, lng: 66.96, is_default: true } },
  )
  await page.goto('/stores')
  await expect(page.getByText("Bu manzilga hozircha yetkazib beradigan restoran yo'q")).toBeVisible()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('button', { name: 'Ochilsa xabar bering' })).toHaveCount(0)
  await look(page, 'no-store')
})
