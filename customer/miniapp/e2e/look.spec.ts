import type { Page } from '@playwright/test'
import { pause } from './cartFlow'
import { unreadable } from './catalogFlow'
import { expect, test, userStorageKey } from './fixtures'
import { giveLongMenu } from './scrollRestoreFlow'

// How the pages sit on a narrow phone, in both builds (playwright.config.ts, SHARED): the tab a page belongs to, the
// line its headings and cards share, words that stay whole, and the cart bar in place of the tabs on a menu.

test.use({ locale: 'uz-UZ', viewport: { width: 360, height: 640 } })

// Signed in with the answers of the fake backend in every test, also where it is not named
test.beforeEach(({ api }) => void api)

const ADDRESSES = [
  { id: 1, title: 'Uy', address: "Toshkent, Chilonzor tumani, Bunyodkor ko'chasi, 5-uy", lat: 41.2753, lng: 69.2037, is_default: true, apartment: '12' },
  { id: 2, title: 'Uy', address: "Toshkent, Chilonzor tumani, 9-kvartal, 15-uy", lat: 41.276, lng: 69.204, is_default: false },
]

const withAddresses = (page: Page) =>
  page.addInitScript(([key, state]) => localStorage.setItem(key, state), [userStorageKey('address-storage'), JSON.stringify({ state: { addresses: ADDRESSES, selectedAddressId: 1 }, version: 1 })])

// Scrolls, and lets the page see it: two scrolls in one frame are one to it
const scroll = (page: Page, by: number) =>
  page.evaluate(async (y) => {
    window.scrollBy(0, y)
    for (let i = 0; i < 3; i += 1) await new Promise((next) => requestAnimationFrame(next))
  }, by)

const loaded = async (page: Page) => {
  await expect(page.locator('section h2').first()).toBeVisible()
  await expect(page.locator('[aria-busy="true"]')).toHaveCount(0)
}

test('every page lights the tab it belongs to', async ({ page, api }) => {
  const lit = page.getByTestId('bottom-dock').getByRole('navigation').locator('[aria-current]')
  for (const [path, tab] of [
    ['/', 'Bosh sahifa'], ['/stores', 'Bosh sahifa'], ['/stores/ranking', 'Bosh sahifa'], [`/store/${api.store.uuid}?section=reviews`, 'Bosh sahifa'], ['/category/1', 'Bosh sahifa'],
    ['/cart', 'Savat'], ['/orders', 'Buyurtmalar'], ['/profile', 'Profil'], ['/profile/addresses', 'Profil'], ['/profile/invite', 'Profil'], ['/profile/settings', 'Profil'], ['/notifications', 'Profil'], ['/complaints', 'Profil'],
  ]) {
    await page.goto(path)
    await expect.soft(lit, path).toHaveText(tab)
    // Seen as well as said: its colour is not the others'
    const colours = await page.getByTestId('bottom-dock').getByRole('navigation').getByRole('link').evaluateAll((links) => links.map((link) => `${link.hasAttribute('aria-current')} ${getComputedStyle(link).color}`))
    expect.soft(new Set(colours).size, path).toBe(2)
  }
})

test('a page with one thing to do has no tabs under it, and they are back after it', async ({ page, api }) => {
  const order = api.addOrder({ status: 'delivered', payment_status: 'paid' })
  const tabs = page.getByTestId('bottom-dock').getByRole('navigation')
  for (const path of ['/profile/info', '/profile/addresses/new', `/orders/${order.uuid}/rate`]) {
    await page.goto(path)
    await expect(page.getByRole('textbox').first()).toBeVisible()
    await expect(tabs, path).toHaveCount(0)
  }
  await page.goto(`/orders/${order.uuid}`)
  await expect(tabs).toBeVisible()
})

test('the headings start on the line of the cards below them', async ({ page, api }) => {
  api.addOrder({ status: 'delivered' })
  // A menu names its parts only when there are several
  api.products[1].category_id = 0
  await withAddresses(page)
  for (const path of ['/', '/orders', '/profile/settings', '/complaints', `/store/${api.store.uuid}`]) {
    await page.goto(path)
    await loaded(page)
    const starts = await page.locator('section h2').evaluateAll((headings) =>
      headings.filter((heading) => !heading.closest('.rounded-card, .rounded-panel, .sr-only') && getComputedStyle(heading).textAlign !== 'center').map((heading) => {
        const words = document.createRange()
        words.selectNodeContents(heading)
        return `${heading.textContent}: ${Math.round(words.getBoundingClientRect().left)}`
      }))
    expect.soft(starts.length, path).toBeGreaterThan(0)
    // The page's own margin, where every card starts
    expect.soft(starts.filter((start) => !start.endsWith(': 20')), path).toEqual([])
  }
})

test('the heading of the restaurants is one line beside its link', async ({ page }) => {
  await page.goto('/')
  await loaded(page)
  const heading = page.getByRole('region').filter({ has: page.getByRole('link', { name: 'Hammasi' }) }).getByRole('heading', { level: 2 })
  await expect(heading).toBeVisible()
  expect(await heading.evaluate((element) => element.getBoundingClientRect().height / Number.parseFloat(getComputedStyle(element).lineHeight))).toBeLessThan(1.5)
})

// Words of an address that are drawn on two lines, like "5-" and "uy"
const brokenNumbers = (page: Page) =>
  page.evaluate(() => {
    const broken: string[] = []
    const seen = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
    for (let node = seen.nextNode(); node; node = seen.nextNode()) {
      for (const match of (node.textContent ?? '').matchAll(/\d+-\p{L}+/gu)) {
        const range = document.createRange()
        range.setStart(node, match.index)
        range.setEnd(node, match.index + match[0].length)
        if (new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size > 1) broken.push(match[0])
      }
    }
    return broken
  })

test('the number of a house stays on one line, at any width', async ({ page, api }) => {
  const order = api.addOrder({ status: 'delivered', order_type: 'delivery', address: ADDRESSES[0].address })
  await withAddresses(page)
  const everyWidth = async (what: string) => {
    for (let width = 300; width <= 412; width += 4) {
      await page.setViewportSize({ width, height: 640 })
      expect.soft(await brokenNumbers(page), `${what} at ${width}`).toEqual([])
    }
    await page.setViewportSize({ width: 360, height: 640 })
  }
  await page.goto('/profile/addresses')
  await expect(page.getByText(/5-uy/).first()).toBeVisible()
  await everyWidth('the addresses')
  await page.goto(`/orders/${order.uuid}`)
  await expect(page.getByText(/5-uy/).first()).toBeVisible()
  await everyWidth('the order')
})

test('on a menu the cart bar stands in place of the tabs: always there, and nothing of the page under it', async ({ page, api }) => {
  giveLongMenu(api)
  await page.goto(`/store/${api.store.uuid}`)
  const dock = page.getByTestId('bottom-dock')
  const add = page.getByRole('button', { name: "Qo'shish: Lavash" })
  await expect(add).toBeVisible()
  await expect(dock.getByRole('navigation')).toHaveCount(0)
  await expect(page.getByTestId('cart-bar')).toHaveCount(0)

  await add.click()
  const bar = page.getByTestId('cart-bar')
  await expect(bar.getByRole('link')).toHaveText(/^Savat, 1 ta taom\s*25.000\sso'm$/)
  const at = (await bar.boundingBox())!
  expect(at.y + at.height).toBe(640)
  // Whatever way the page is scrolled, a tap there is the bar's
  for (const by of [300, -40, 300, 3000]) {
    await scroll(page, by)
    expect(await bar.boundingBox()).toEqual(at)
    expect(await page.evaluate((y) => [4, 180, 356].every((x) => document.elementFromPoint(x, y)?.closest('[data-testid="cart-bar"]')), at.y + 4)).toBe(true)
  }
  // The end of the page is above it
  const last = page.getByTestId('store-seller')
  await last.scrollIntoViewIfNeeded()
  expect((await last.boundingBox())!.y + (await last.boundingBox())!.height).toBeLessThanOrEqual(at.y)
})

test('back from the cart: the menu is where it was left, and the cart bar is there', async ({ page, api }) => {
  giveLongMenu(api)
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: "Qo'shish: Lavash" }).click()
  const bar = page.getByTestId('cart-bar')
  for (let step = 0; step < 6; step += 1) await scroll(page, 100)
  const left = await page.evaluate(() => window.scrollY)
  await pause(page)
  await bar.getByRole('link').click()
  await expect(page.getByRole('heading', { name: 'Savat', level: 1 })).toBeVisible()
  await page.goBack()
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(left)
  await expect(bar).toBeVisible()
})

test('the consent line lies on the tabs, from edge to edge', async ({ page }) => {
  await page.goto('/')
  const notice = (await page.getByTestId('consent-notice').boundingBox())!
  const tabs = (await page.getByTestId('bottom-dock').getByRole('navigation').boundingBox())!
  expect(notice.x).toBe(0)
  expect(notice.width).toBe(360)
  expect(Math.abs(notice.y + notice.height - tabs.y)).toBeLessThan(1)
})

test('a store without a picture starts with its name, not with an empty band', async ({ page, api }) => {
  await page.goto(`/store/${api.store.uuid}`)
  await loaded(page)
  expect((await page.getByRole('heading', { level: 1 }).boundingBox())!.y).toBeLessThan(120)
})

test('the button of a dish lies on its photo, and the stepper after it covers no words', async ({ page, api }) => {
  await page.goto(`/store/${api.store.uuid}`)
  const add = page.getByRole('button', { name: "Qo'shish: Lavash" })
  const row = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Lavash', exact: true }) })
  const photo = (await row.getByTestId('product-image-placeholder').boundingBox())!
  const button = (await add.boundingBox())!
  expect(button.x).toBeGreaterThan(photo.x)
  expect(button.y + button.height).toBeLessThan(photo.y + photo.height)
  await add.click()
  const less = (await row.getByRole('button', { name: /^Lavash: / }).first().boundingBox())!
  const price = (await row.getByText(/25.000\sso'm/).boundingBox())!
  expect(less.x).toBeGreaterThanOrEqual(price.x + price.width)
})

test('the cart says on its button what is missing, in words that can be read', async ({ page, api }) => {
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: "Qo'shish: Lavash" }).click()
  await page.goto('/cart')
  const button = page.getByTestId('bottom-dock').getByRole('button', { name: 'Yetkazish manzilini tanlang' })
  await expect(button).toBeDisabled()
  await expect(button).toHaveCSS('opacity', '1')
})

test('nothing that tells one thing from another is cut: an address in the cart, the title of a page', async ({ page, api }) => {
  await withAddresses(page)
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: "Qo'shish: Lavash" }).click()
  const cut = (element: Element) => element.scrollHeight > element.clientHeight + 1 || element.scrollWidth > element.clientWidth + 1
  await page.goto('/cart?step=address')
  for (const address of ADDRESSES) {
    const words = page.getByRole('radio', { name: address.address }).locator('[class*="line-clamp"]')
    expect(await words.evaluate(cut), address.address).toBe(false)
  }
  await page.goto('/stores/ranking')
  expect(await page.getByRole('heading', { level: 1 }).evaluate(cut)).toBe(false)
})

for (const colorScheme of ['light', 'dark'] as const) {
  test(`the saved addresses can be read aloud, ${colorScheme}`, async ({ page }) => {
    await page.emulateMedia({ colorScheme })
    await withAddresses(page)
    await page.goto('/profile/addresses')
    // Two of the same name: the whole address tells them apart
    await expect(page.getByRole('button', { name: /^Uy .*5-uy/, pressed: true })).toHaveCount(1)
    await expect(page.getByRole('button', { name: /^Uy .*15-uy/, pressed: false })).toHaveCount(1)
    expect(await unreadable(page)).toEqual([])
  })
}

test('a banner without a picture keeps its words clear of what is drawn on it', async ({ page, api }) => {
  const handle = api.handle.bind(api)
  api.handle = (...args) => {
    const answer = handle(...args)
    if (args[0] !== 'GET' || args[1] !== '/catalog' || args[2].store_id) return answer
    const body = structuredClone(answer.body) as { data: { promos?: unknown[] } }
    body.data.promos = [{ id: 1, title: "Uzun nomli aksiya: ikkita lavash olganga ichimlik sovg'a, faqat shu hafta", image_url: null, store_uuid: api.store.uuid, product_id: null }]
    return { ...answer, body }
  }
  await page.goto('/')
  await loaded(page)
  const banner = page.getByRole('region', { name: 'Aksiyalar' })
  await expect(banner.getByTestId('promo-drawing')).toBeVisible()
  const drawing = (await banner.getByTestId('promo-drawing').boundingBox())!
  const words = (await banner.getByText(/Uzun nomli/).boundingBox())!
  expect(words.x + words.width).toBeLessThanOrEqual(drawing.x)
  await expect(banner.getByTestId('promo-drawing')).toHaveAttribute('aria-hidden', 'true')
  expect(await unreadable(page)).toEqual([])
})
