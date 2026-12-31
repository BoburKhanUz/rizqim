import type { Page } from '@playwright/test'
import { unreadable } from './catalogFlow'
import { expect, test, userStorageKey } from './fixtures'
import { giveLongMenu } from './scrollRestoreFlow'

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
    ['/', 'Bosh sahifa'], ['/stores', 'Bosh sahifa'], ['/stores/ranking', 'Bosh sahifa'], [`/store/${api.store.uuid}`, 'Bosh sahifa'], ['/category/1', 'Bosh sahifa'],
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
  await withAddresses(page)
  // The orders' and the profile's pages have the new look's margin
  for (const [path, margin] of [['/', 16], ['/orders', 20], ['/profile/settings', 20], ['/complaints', 20], [`/store/${api.store.uuid}`, 16]] as const) {
    await page.goto(path)
    await loaded(page)
    const starts = await page.locator('section:is([aria-label], [aria-labelledby]) h2').evaluateAll((headings) =>
      headings.filter((heading) => !heading.closest('.rounded-card') && getComputedStyle(heading).textAlign !== 'center').map((heading) => {
        const words = document.createRange()
        words.selectNodeContents(heading)
        return `${heading.textContent}: ${Math.round(words.getBoundingClientRect().left)}`
      }))
    expect.soft(starts.length, path).toBeGreaterThan(0)
    // The page's own margin, where every card starts
    expect.soft(starts.filter((start) => !start.endsWith(`: ${margin}`)), path).toEqual([])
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
  await scroll(page, loud / 2)
  // The bar went down with the scroll (the next test): it is back after a little way up
  await scroll(page, -20)
  await expect.poll(async () => (await bar.boundingBox())!.y).toBe(under.y)
  await expect(page.getByTestId('cart-bar')).toHaveCSS('opacity', '1')
  const shot = await page.screenshot({ clip: { x: 0, y: under.y + under.height + 1, width: 360, height: tabs.y - under.y - under.height - 2 } })
  const colours = await page.evaluate(async (data) => {
    const image = new Image()
    image.src = `data:image/png;base64,${data}`
    await image.decode()
    const canvas = Object.assign(document.createElement('canvas'), { width: image.width, height: image.height })
    const context = canvas.getContext('2d')!
    context.drawImage(image, 0, 0)
    const { data: pixels } = context.getImageData(0, 0, image.width, image.height)
    // Magenta has less green than red and than blue. The ground and the bar's shadow have as much of each, and the edge
    // of a letter (the consent line stands here) is short of one end of the spectrum, never of the middle
    let through = 0
    for (let i = 0; i < pixels.length; i += 4) if (Math.min(pixels[i], pixels[i + 2]) - pixels[i + 1] > 24) through += 1
    return through
  }, shot.toString('base64'))
  if (colours > 0) await test.info().attach('the gap', { body: shot, contentType: 'image/png' })
  expect(colours).toBe(0)
})

test('the cart bar leaves the dishes while the page is scrolled down, and is back on the way up and with every dish added', async ({ page, api }) => {
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: "Qo'shish: Lavash" }).click()
  const bar = page.getByTestId('cart-bar')
  await expect(bar).toHaveCSS('opacity', '1')
  await page.addStyleTag({ content: '#root { min-height: 3000px }' })
  // Whether a tap where the bar was would press it
  const at = (await bar.getByRole('link').boundingBox())!
  const pressed = () => page.evaluate((y) => Boolean(document.elementFromPoint(180, y)?.closest('[data-testid="cart-bar"]')), at.y + at.height / 2)
  expect(await pressed()).toBe(true)

  await scroll(page, 300)
  await expect(bar).toHaveCSS('opacity', '0')
  expect(await pressed()).toBe(false)
  await scroll(page, -40)
  await expect(bar).toHaveCSS('opacity', '1')
  await scroll(page, 300)
  await expect(bar).toHaveCSS('opacity', '0')
  await scroll(page, 3000)
  await expect(bar).toHaveCSS('opacity', '1')

  await scroll(page, -2000)
  await scroll(page, 300)
  await expect(bar).toHaveCSS('opacity', '0')
  // A press without a scroll: the dish itself may be off the screen by now
  await page.getByRole('button', { name: "Lavash: ko'paytirish" }).evaluate((button: HTMLElement) => button.click())
  await expect(bar).toHaveCSS('opacity', '1')
  await expect(bar.getByRole('link')).toContainText('2')
})

test('a dish added in the middle of the menu brings the cart bar back, after a scroll like a finger makes', async ({ page, api }) => {
  giveLongMenu(api)
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: "Qo'shish: Lavash" }).click()
  const bar = page.getByTestId('cart-bar')
  await expect(bar).toHaveCSS('opacity', '1')
  for (let step = 0; step < 8; step += 1) await scroll(page, 100)
  await expect(bar).toHaveCSS('opacity', '0')
  // Pressed where it is, without a scroll of its own
  const at = await page.evaluate(() => {
    const boxes = [...document.querySelectorAll('button[aria-label^="Qo\'shish"]')].map((button) => button.getBoundingClientRect())
    const box = boxes.find((one) => one.top > 150 && one.top < 420)!
    return { x: box.x + box.width / 2, y: box.y + box.height / 2 }
  })
  await page.mouse.click(at.x, at.y)
  await expect(bar.getByRole('link')).toContainText('2')
  await expect(bar).toHaveCSS('opacity', '1')
  // ... and it stays: not for one frame
  await page.waitForTimeout(500)
  await expect(bar).toHaveCSS('opacity', '1')
})

test('back from the cart: the cart bar is there, wherever the menu was left', async ({ page, api }) => {
  giveLongMenu(api)
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: "Qo'shish: Lavash" }).click()
  const bar = page.getByTestId('cart-bar')
  for (let step = 0; step < 6; step += 1) await scroll(page, 100)
  await scroll(page, -40)
  await expect(bar).toHaveCSS('opacity', '1')
  const left = await page.evaluate(() => window.scrollY)
  await bar.getByRole('link').click()
  await expect(page.getByRole('heading', { name: 'Savat', level: 1 })).toBeVisible()
  await page.goBack()
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(left)
  await page.waitForTimeout(500)
  await expect(bar).toHaveCSS('opacity', '1')
  // The customer's own scroll still sends it away
  for (let step = 0; step < 6; step += 1) await scroll(page, 40)
  await expect(bar).toHaveCSS('opacity', '0')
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

test('the price of a dish and its button share a line', async ({ page, api }) => {
  // Room for both in any font: where the letters are too wide for a row, the button wraps under the price on purpose
  await page.setViewportSize({ width: 480, height: 844 })
  await page.goto(`/store/${api.store.uuid}`)
  const add = page.getByRole('button', { name: "Qo'shish: Lavash" })
  const row = page.getByRole('listitem').filter({ has: add })
  const button = (await add.boundingBox())!
  const price = (await row.getByText(/25.000\sso'm/).boundingBox())!
  expect(price.y).toBeGreaterThan(button.y)
  expect(price.y + price.height).toBeLessThan(button.y + button.height)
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
  await page.goto('/cart')
  for (const address of ADDRESSES) {
    const words = page.getByRole('radio', { name: address.address }).locator('.line-clamp-2')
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
  expect(drawing.y + drawing.height).toBeLessThanOrEqual(words.y)
  await expect(banner.getByTestId('promo-drawing')).toHaveAttribute('aria-hidden', 'true')
  expect(await unreadable(page)).toEqual([])
})
