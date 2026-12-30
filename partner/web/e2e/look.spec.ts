import type { Locator, Page } from '@playwright/test'
import { expect, openSignedIn, test } from './fixtures'

// How the panel stands on the owner's phone (390 x 844) and on a 1360 px desktop: what has to be seen without scrolling is on the
// first screen, a table hides no column, and no page is wider than the screen.

const PHONE = { width: 390, height: 844 }
const DESKTOP = { width: 1360, height: 900 }

// Wholly inside the window
const inView = async (page: Page, target: Locator) => {
  const box = (await target.boundingBox())!
  const { width, height } = page.viewportSize()!
  return box.x >= 0 && box.x + box.width <= width && box.y >= 0 && box.y + box.height <= height
}
// The element a finger meets in the middle of the target is the target itself: nothing lies over it
const reachable = (target: Locator) =>
  target.evaluate((el) => {
    const { left, top, width, height } = el.getBoundingClientRect()
    const met = document.elementFromPoint(left + width / 2, top + height / 2)
    return met !== null && el.contains(met)
  })
const overflow = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)

test('on a phone the red notice is one line and the waiting order is on the first screen', async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(PHONE)
  api.partner.on = true
  api.partner.silent = [1, 2]
  api.orders.add({ short_code: 'A101', status: 'new' })
  await openSignedIn(page, signIn, '/orders')

  const notice = page.getByRole('region', { name: "Buyurtmani qabul qilishga tayyor telefon yo'q" })
  await expect(notice).toBeVisible()
  expect((await notice.boundingBox())!.height).toBeLessThanOrEqual(48)
  const accept = page.getByRole('article', { name: '#A101' }).getByRole('button', { name: 'Qabul qilish' })
  await expect(accept).toBeVisible()
  expect(await inView(page, accept)).toBe(true)

  // A tap says which branches and what to do
  await expect(notice.getByText(/^Filiallar: /)).toBeHidden()
  await notice.getByRole('button').click()
  await expect(notice.getByText(/^Filiallar: /)).toBeVisible()

  // The selects open on a tap, and one in use is never hidden
  await expect(page.getByLabel('Turi')).toBeHidden()
  await page.getByRole('button', { name: 'Filtr', exact: true }).click()
  await page.getByLabel('Turi').selectOption('delivery')
  await page.getByRole('button', { name: 'Filtr', exact: true }).click({ force: true })
  await expect(page.getByLabel('Turi')).toBeVisible()

  // The live status and the sound button stand in the header, over nothing
  const header = (await page.getByRole('banner').boundingBox())!
  const name = (await page.getByRole('banner').getByText('Rizqim Hamkor').boundingBox())!
  const live = (await page.locator('main [data-status]').first().boundingBox())!
  expect(live.y + live.height).toBeLessThanOrEqual(header.y + header.height)
  expect(live.x).toBeGreaterThan(name.x + name.width)
  expect(await reachable(page.getByRole('button', { name: "Yangi buyurtma ovozini o'chirish" }))).toBe(true)
})

test('on a desktop the red notice says everything and four columns fit', async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(DESKTOP)
  api.partner.on = true
  api.partner.silent = [1, 2]
  api.orders.add({ short_code: 'A101', status: 'on_the_way' })
  await openSignedIn(page, signIn, '/orders')
  await expect(page.getByText(/^Filiallar: /)).toBeVisible()
  const last = (await page.locator('[data-column="courier"]').boundingBox())!
  const board = (await page.getByTestId('board').boundingBox())!
  expect(last.x + last.width).toBeLessThanOrEqual(board.x + board.width)
})

test('the menu of a phone closes on a tap beside it, and shows where the person is', async ({ page, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(PHONE)
  await openSignedIn(page, signIn, '/settings')
  await page.getByRole('button', { name: 'Menyuni ochish' }).click()
  const current = page.getByRole('navigation').getByRole('link', { name: 'Sozlamalar', exact: true })
  await expect.poll(() => reachable(current)).toBe(true)
  await page.mouse.click(PHONE.width - 20, 500)
  await expect(current).toBeHidden()
  await expect(page).toHaveURL(/\/settings$/)
})

test("a dish's whole name is read in the menu of a phone", async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(PHONE)
  const name = "To'y oshi (bayramona, qazi va bedana tuxumi bilan)"
  api.menu.addProduct({ name, variants: [{ name: '1 porsiya', price: '45000.00' }] })
  await openSignedIn(page, signIn, '/menu')
  const link = page.getByRole('link', { name, exact: true })
  await expect(link).toBeVisible()
  // Not cut: every line of the text lies inside its paragraph
  expect(await link.evaluate((el) => {
    const text = document.createRange()
    text.selectNodeContents(el)
    return text.getBoundingClientRect().right <= el.parentElement!.getBoundingClientRect().right + 1 && getComputedStyle(el).textOverflow !== 'ellipsis'
  })).toBe(true)
})

for (const size of [PHONE, DESKTOP]) {
  test(`a shift's difference and its report button are seen at ${size.width} px`, async ({ page, signIn, reverb }) => {
    void reverb
    await page.setViewportSize(size)
    await openSignedIn(page, signIn, '/shifts')
    const list = page.getByRole('table', { name: 'Smenalar' })
    const difference = list.getByText(/Kam:\s10\s000\sso'm/)
    await expect(difference).toBeVisible()
    for (const target of [difference, page.getByRole('button', { name: 'Hisobotni ochish: 2026-10-21, Z 12' })]) {
      expect(await inView(page, target)).toBe(true)
      expect(await reachable(target)).toBe(true)
    }
  })
}

test('no page is wider than a phone, also with the text twice as large', async ({ page, signIn, reverb }) => {
  void reverb
  test.setTimeout(120_000)
  await page.setViewportSize({ width: 360, height: 800 })
  await signIn()
  for (const path of ['/menu', '/stoplist/batches', '/daily-menu', '/yield', '/reports', '/reports/channels', '/shifts/sync-errors', '/staff', '/staff-pay', '/tips', '/billing', '/brands', '/marketing', '/vouchers', '/audit', '/accounts', '/banquets', '/banquets/report', '/bookings', '/kitchen-times']) {
    await page.goto(path)
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await page.waitForLoadState('networkidle')
    expect.soft(await overflow(page), path).toBeLessThanOrEqual(0)
    await page.evaluate(() => (document.documentElement.style.fontSize = '200%'))
    expect.soft(await overflow(page), `${path}, 200 %`).toBeLessThanOrEqual(0)
  }
})

test('the small controls of the calendars and the brand list are 44 px', async ({ page, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(DESKTOP)
  await openSignedIn(page, signIn, '/bookings')
  const least = async (target: Locator) => {
    await expect(target).toBeVisible()
    const box = (await target.boundingBox())!
    return Math.min(box.width, box.height)
  }
  expect(await least(page.getByRole('group', { name: 'Xona 1' }).getByRole('button').first())).toBeGreaterThanOrEqual(44)
  await page.goto('/banquets')
  expect(await least(page.locator('main a[href="/banquets/report"]'))).toBeGreaterThanOrEqual(44)
  await page.goto('/brands')
  expect(await least(page.locator('main table label').first())).toBeGreaterThanOrEqual(44)
})

// A sum cut at the edge of a table or under its pinned buttons reads as another sum: "1 000 000" as "1 000". Every table either
// fits or is drawn as cards.
for (const language of ['uz', 'ru'] as const) {
  test(`no table cuts a column on a desktop, ${language}`, async ({ page, context, signIn, reverb }) => {
    void reverb
    test.setTimeout(120_000)
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    await signIn()
    for (const width of [768, 1024, 1360]) {
      await page.setViewportSize({ width, height: 900 })
      for (const path of ['/accounts', '/shifts', '/vouchers', '/banquets/report', '/reports/channels', '/marketing', '/audit', '/fiscal']) {
        await page.goto(path)
        await expect(page.locator('main tbody tr').first()).toBeVisible()
        const hidden = await page.locator('.data-table').evaluateAll((frames) => frames.filter((frame) => frame.scrollWidth > frame.clientWidth + 1).map((frame) => frame.querySelector('caption')?.textContent))
        expect.soft(hidden, `${path} at ${width}`).toEqual([])
      }
    }
  })
}

for (const language of ['uz', 'ru', 'en'] as const) {
  test(`without a live connection the phone header says so in full words that fit, ${language}`, async ({ page, context, signIn, reverb }) => {
    reverb.breakDown()
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    await page.setViewportSize({ width: 360, height: 780 })
    await openSignedIn(page, signIn, '/orders')
    const header = page.getByRole('banner')
    const name = (await header.locator('span').first().boundingBox())!
    for (const status of ['connecting', 'offline']) {
      const live = page.locator(`main span[data-status="${status}"]`)
      await expect(live).toBeVisible({ timeout: 20_000 })
      expect.soft((await live.boundingBox())!.x, status).toBeGreaterThanOrEqual(name.x + name.width)
      expect.soft(await live.locator('span:visible').evaluateAll((words) => words.filter((word) => !word.matches('.sr-only') && word.scrollWidth > word.clientWidth && word.clientWidth > 1).length), status).toBe(0)
    }
  })
}

test('the branch of an order is read whole on its card', async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(DESKTOP)
  api.orders.add({ short_code: 'A101', status: 'new', customer: { name: 'Dilnoza Rahimova-Abdurahmonova', phone: '+998901112233' } })
  await openSignedIn(page, signIn, '/orders')
  const branch = page.getByRole('article', { name: '#A101' }).getByText('Chilonzor')
  await expect(branch).toBeVisible()
  const card = (await page.getByRole('article', { name: '#A101' }).boundingBox())!
  const box = (await branch.boundingBox())!
  expect(box.x + box.width).toBeLessThanOrEqual(card.x + card.width)
})

test('the filters of a phone stay open while one is set, and close by their button', async ({ page, signIn, reverb }) => {
  void reverb
  await page.setViewportSize(PHONE)
  await openSignedIn(page, signIn, '/orders')
  const button = page.getByRole('button', { name: 'Filtr', exact: true })
  const type = page.getByLabel('Turi')
  await button.click()
  await type.selectOption('delivery')
  // Nothing to close while an order may be hidden by a filter
  await expect(button).toHaveAttribute('aria-disabled', 'true')
  await button.click({ force: true })
  await type.focus()
  await type.selectOption('')
  await expect(type).toBeVisible()
  await expect(type).toBeFocused()
  await button.click()
  await expect(type).toBeHidden()
})

test('a button with two lines of words keeps air above and below them', async ({ page, context, api, signIn, reverb }) => {
  void reverb
  await context.addCookies([{ name: 'rz_lang', value: 'ru', domain: '127.0.0.1', path: '/' }])
  await page.setViewportSize(DESKTOP)
  api.orders.add({ short_code: 'A101', status: 'ready', type: 'delivery' })
  await openSignedIn(page, signIn, '/orders')
  const button = page.getByRole('article', { name: '#A101' }).getByRole('button').last()
  await expect(button).toBeVisible()
  const air = await button.evaluate((el) => {
    const words = document.createRange()
    words.selectNodeContents(el)
    const [box, text] = [el.getBoundingClientRect(), words.getBoundingClientRect()]
    return { above: text.top - box.top, below: box.bottom - text.bottom, lines: Math.round(text.height / parseFloat(getComputedStyle(el).lineHeight)) }
  })
  expect(air.lines).toBe(2)
  expect(Math.min(air.above, air.below)).toBeGreaterThanOrEqual(5)
})
