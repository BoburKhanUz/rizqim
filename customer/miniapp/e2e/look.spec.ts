import type { Page } from '@playwright/test'
import { unreadable } from './catalogFlow'
import { expect, test, userStorageKey } from './fixtures'

// How the pages sit on a narrow phone, in both builds (playwright.config.ts, SHARED): the tab a page belongs to, the
// line its headings and cards share, words that stay whole, and nothing of the page under the floating cart bar.

test.use({ locale: 'uz-UZ', viewport: { width: 360, height: 640 } })

// Signed in with the answers of the fake backend in every test, also where it is not named
test.beforeEach(({ api }) => void api)

const ADDRESSES = [
  { id: 1, title: 'Uy', address: "Toshkent, Chilonzor tumani, Bunyodkor ko'chasi, 5-uy", lat: 41.2753, lng: 69.2037, is_default: true, apartment: '12' },
  { id: 2, title: 'Uy', address: "Toshkent, Chilonzor tumani, 9-kvartal, 15-uy", lat: 41.276, lng: 69.204, is_default: false },
]

const withAddresses = (page: Page) =>
  page.addInitScript(([key, state]) => localStorage.setItem(key, state), [userStorageKey('address-storage'), JSON.stringify({ state: { addresses: ADDRESSES, selectedAddressId: 1 }, version: 1 })])

const loaded = async (page: Page) => {
  await expect(page.locator('section h2').first()).toBeVisible()
  await expect(page.locator('[aria-busy="true"]')).toHaveCount(0)
}

test('every page lights the tab it belongs to', async ({ page, api }) => {
  const lit = page.getByTestId('bottom-dock').getByRole('navigation').locator('[aria-current]')
  for (const [path, tab] of [
    ['/', 'Katalog'], ['/stores', 'Katalog'], ['/stores/ranking', 'Katalog'], [`/store/${api.store.uuid}`, 'Katalog'], ['/category/1', 'Katalog'],
    ['/cart', 'Savat'], ['/orders', 'Buyurtmalarim'], ['/profile', 'Profil'], ['/notifications', 'Profil'], ['/complaints', 'Profil'],
  ]) {
    await page.goto(path)
    await expect.soft(lit, path).toHaveText(tab)
    // Seen as well as said: its colour is not the others'
    const colours = await page.getByTestId('bottom-dock').getByRole('navigation').getByRole('link').evaluateAll((links) => links.map((link) => `${link.hasAttribute('aria-current')} ${getComputedStyle(link).color}`))
    expect.soft(new Set(colours).size, path).toBe(2)
  }
})

test('the headings start on the line of the cards below them', async ({ page, api }) => {
  api.addOrder({ status: 'delivered' })
  await withAddresses(page)
  for (const path of ['/', '/orders', '/profile', '/complaints', `/store/${api.store.uuid}`]) {
    await page.goto(path)
    await loaded(page)
    const starts = await page.locator('section[aria-label] h2').evaluateAll((headings) =>
      headings.filter((heading) => !heading.closest('.rounded-card') && getComputedStyle(heading).textAlign !== 'center').map((heading) => {
        const words = document.createRange()
        words.selectNodeContents(heading)
        return `${heading.textContent}: ${Math.round(words.getBoundingClientRect().left)}`
      }))
    expect.soft(starts.length, path).toBeGreaterThan(0)
    // The page's own margin, where every card starts
    expect.soft(starts.filter((start) => !start.endsWith(': 16')), path).toEqual([])
  }
})

test('the heading of the restaurants is one line beside its link', async ({ page }) => {
  await page.goto('/')
  await loaded(page)
  const heading = page.getByRole('region').filter({ has: page.getByRole('link', { name: "Barchasini ko'rish" }) }).getByRole('heading', { level: 2 })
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
  api.addOrder({ status: 'delivered', order_type: 'delivery', address: ADDRESSES[0].address })
  await withAddresses(page)
  const everyWidth = async (what: string) => {
    for (let width = 300; width <= 412; width += 4) {
      await page.setViewportSize({ width, height: 640 })
      expect.soft(await brokenNumbers(page), `${what} at ${width}`).toEqual([])
    }
    await page.setViewportSize({ width: 360, height: 640 })
  }
  await page.goto('/profile')
  await expect(page.getByText(/5-uy/).first()).toBeVisible()
  await everyWidth('the profile')
  await page.goto('/orders')
  await page.getByRole('button', { name: /Batafsil/ }).click()
  await expect(page.getByText(/5-uy/).first()).toBeVisible()
  await everyWidth('the order')
})

test('nothing of the page shows between the cart bar and the tabs', async ({ page, api }) => {
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: "Qo'shish: Lavash" }).click()
  const bar = page.getByTestId('bottom-dock').getByRole('link', { name: /Savatni ko'rish/ })
  await expect(bar).toBeVisible()
  await page.evaluate(() => Promise.all(document.getAnimations().map((animation) => animation.finished.catch(() => null))))
  const under = (await bar.boundingBox())!
  const tabs = (await page.getByTestId('bottom-dock').getByRole('navigation').boundingBox())!
  expect(tabs.y - (under.y + under.height)).toBeGreaterThan(4)
  // What the page has there is loud: every pixel of the gap is the page's own ground all the same
  await page.addStyleTag({ content: '#root main, #root section, #root section * { background: rgb(255, 0, 255) !important }' })
  const loud = await page.evaluate(() => Math.max(0, document.documentElement.scrollHeight - innerHeight))
  await page.evaluate((y) => window.scrollTo(0, y / 2), loud)
  const shot = await page.screenshot({ clip: { x: 0, y: under.y + under.height + 1, width: 360, height: tabs.y - under.y - under.height - 2 } })
  const colours = await page.evaluate(async (data) => {
    const image = new Image()
    image.src = `data:image/png;base64,${data}`
    await image.decode()
    const canvas = Object.assign(document.createElement('canvas'), { width: image.width, height: image.height })
    const context = canvas.getContext('2d')!
    context.drawImage(image, 0, 0)
    const { data: pixels } = context.getImageData(0, 0, image.width, image.height)
    // Magenta has no green in it: the ground (and the bar's shadow on it) has as much green as the rest
    let through = 0
    for (let i = 0; i < pixels.length; i += 4) if (pixels[i] - pixels[i + 1] > 24) through += 1
    return through
  }, shot.toString('base64'))
  expect(colours).toBe(0)
})

for (const colorScheme of ['light', 'dark'] as const) {
  test(`a profile with saved addresses can be read aloud, ${colorScheme}`, async ({ page }) => {
    await page.emulateMedia({ colorScheme })
    await withAddresses(page)
    await page.goto('/profile')
    await loaded(page)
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
  expect(drawing.y + drawing.height).toBeLessThanOrEqual(words.y)
  await expect(banner.getByTestId('promo-drawing')).toHaveAttribute('aria-hidden', 'true')
  expect(await unreadable(page)).toEqual([])
})
