import type { Locator, Page } from '@playwright/test'
import { addLavashToCart, addressRow, mainButton, pause } from './cartFlow'
import type { FakeApi } from './fakeApi'
import { expect, test, userStorageKey } from './fixtures'
import { hostedByTelegram, HOME_INDICATOR, type TelegramHost } from './telegramHost'

// Inside a Telegram that has a main button of its own (e2e/telegramHost.ts): under the page, below the tabs, in its own
// letters. The customer's screens never show it: their button is the page's own, above the tabs, in the one orange.

test.use({ locale: 'uz-UZ', viewport: { width: 390, height: 844 } })

const ORANGE = 'rgb(244, 89, 11)'
const HOME = { id: 1, title: 'Uy', address: "Chilonzor 9, 14-uy", lat: 41.2856, lng: 69.2037, is_default: true }
const withHome = (page: Page) => page.addInitScript(({ key, address }) => {
  localStorage.setItem(key, JSON.stringify({ state: { addresses: [address], selectedAddressId: 1 }, version: 1 }))
}, { key: userStorageKey('address-storage'), address: HOME })

const tabs = (page: Page) => page.getByTestId('bottom-dock').getByRole('navigation')
const box = async (locator: Locator) => (await locator.boundingBox())!

async function ownButton(page: Page, host: TelegramHost, name: string | RegExp) {
  await expect(mainButton(page)).toHaveText(name)
  expect(host.shown, "Telegram's own main button").toEqual([])
  expect(page.viewportSize()!.height, 'the page has the whole height').toBe(844)
}

test('the button is above the tabs, orange, and the end of the page is above it', async ({ page, api }) => {
  void api
  const host = await hostedByTelegram(page)
  await withHome(page)
  for (const [path, name] of [['/profile/addresses', "Yangi manzil qo'shish"], ['/profile/invite', 'Havolani ulashish']]) {
    await page.goto(path)
    await ownButton(page, host, name)
    const button = await box(mainButton(page))
    expect(button.y + button.height).toBeLessThanOrEqual((await box(tabs(page))).y)
    await expect(mainButton(page)).toHaveCSS('background-color', ORANGE)
    await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight))
    const end = await page.locator('main, [data-look] #root').last().evaluate((root) => {
      const dock = document.querySelector('[data-testid="bottom-dock"]')!
      const words = [...root.querySelectorAll('p, h1, h2, h3, li, button, a')].filter((item) => !dock.contains(item) && item.getClientRects().length > 0)
      return Math.max(...words.map((item) => item.getBoundingClientRect().bottom)) - dock.getBoundingClientRect().top
    })
    expect(end, `${path}: the last words are over the button`).toBeLessThanOrEqual(0)
  }
  // The strip of the phone under the page has the colour of the tabs
  expect(host.bottomBar()).toBe('#2c2c2e')
})

test('the cart and all its steps', async ({ page, api }) => {
  const host = await hostedByTelegram(page)
  await withHome(page)
  await addLavashToCart(page)
  await ownButton(page, host, /^Buyurtma berish/)
  await page.getByRole('button', { name: /^Promo-kod/ }).click()
  await ownButton(page, host, 'Tayyor')
  await pause(page)
  await mainButton(page).click()
  await ownButton(page, host, /^Buyurtma berish/)
  await addressRow(page).click()
  await ownButton(page, host, "Yangi manzil qo'shish")
  await page.getByRole('button', { name: 'Manzilni tahrirlash: Uy' }).click()
  await ownButton(page, host, 'Manzilni saqlash')
  await page.waitForTimeout(800)
  await mainButton(page).click()
  await ownButton(page, host, /^Buyurtma berish/)
  await page.waitForTimeout(800)
  await expect(mainButton(page)).toBeEnabled()
  await mainButton(page).click()
  await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()
  expect(api.callsTo('POST', '/orders')).toHaveLength(1)
  expect(host.shown).toEqual([])
})

test('a panel opened by half: the button and the tabs stand at the end of what is seen, and do not jump while it is dragged', async ({ page, api }) => {
  void api
  const host = await hostedByTelegram(page)
  await withHome(page)
  await addLavashToCart(page)
  const end = async () => { const bar = await box(tabs(page)); return Math.round(bar.y + bar.height) }
  expect(await end()).toBe(844)
  await host.sheet(500)
  await expect.poll(end).toBe(500)
  expect((await box(mainButton(page))).y).toBeLessThan(500)
  // The last words of the page can be brought above them
  await page.evaluate(() => window.scrollTo(0, document.documentElement.scrollHeight))
  const last = await page.getByText('Taomni restoran sotadi.').boundingBox()
  expect(last!.y + last!.height).toBeLessThanOrEqual((await box(page.getByTestId('bottom-dock'))).y)

  for (const [height, expanded] of [[560, false], [640, false], [760, true]] as const) {
    await host.sheet(height, { stable: false, expanded })
    await page.waitForTimeout(100)
    expect(await end(), `dragged to ${height}`).toBe(500)
  }
  await host.sheet(844, { expanded: true })
  await expect.poll(end).toBe(844)

  // What cannot be true is not believed
  for (const wrong of [40, 5000]) {
    await host.sheet(500)
    await expect.poll(end).toBe(500)
    await host.sheet(wrong)
    await expect.poll(end, `${wrong}`).toBe(844)
  }
})

test('typing in a panel opened by half: the button stands on the keyboard', async ({ page, api }) => {
  void api
  const host = await hostedByTelegram(page)
  await withHome(page)
  await addLavashToCart(page)
  await page.getByTestId('consent-notice').getByRole('button').click()
  await host.sheet(500)
  await page.getByRole('button', { name: /^Promo-kod/ }).click()
  const field = page.getByRole('textbox', { name: 'Promo-kod' })
  await field.click()
  const end = async () => { const button = await box(page.getByTestId('main-button')); return Math.round(button.y + button.height) }
  await host.sheet(300)
  await expect.poll(end).toBe(300)
  await expect(field).toBeInViewport()
  expect((await box(field)).y + (await box(field)).height).toBeLessThanOrEqual((await box(page.getByTestId('main-button'))).y)
  // Telegram opened the panel for the keyboard
  await host.sheet(844 - 336, { expanded: true })
  await expect.poll(end).toBe(844 - 336)
  await host.sheet(844, { expanded: true })
  await expect.poll(end).toBe(844 - HOME_INDICATOR)
})

for (const how of ['resize', 'overlay', 'event'] as const) {
  test(`a phone on its side: the field being typed in is seen (${how})`, async ({ page, api }) => {
    const [height, keys] = [360, 190]
    await page.setViewportSize({ width: 740, height })
    const past = api.addOrder({ status: 'delivered', payment_status: 'paid' })
    const host = await hostedByTelegram(page)
    await withHome(page)
    for (const [path, field, button] of [
      ['/profile/info', page.getByRole('textbox', { name: 'Ism-familiya' }), page.getByRole('button', { name: 'Saqlash' })],
      [`/orders/${past.uuid}/rate`, page.getByRole('textbox', { name: /^Fikringiz/ }), page.getByRole('button', { name: 'Yuborish' })],
      ['/complaints', page.getByRole('textbox', { name: 'Batafsil yozing' }), page.getByRole('button', { name: 'Yuborish' })],
    ] as const) {
      await page.goto(path)
      await field.evaluate((element) => element.scrollIntoView({ block: 'center' }))
      await field.click()
      await host.keyboard(keys, how)
      const place = async () => {
        const { y, height: tall } = await box(field)
        return y >= 0 && y + Math.min(tall, 56) <= height - keys && (await field.evaluate((element) => {
          const at = element.getBoundingClientRect()
          return element.contains(document.elementFromPoint(at.left + at.width / 2, at.top + 28)) || element === document.elementFromPoint(at.left + at.width / 2, at.top + 28)
        }))
      }
      await expect.poll(place, path).toBe(true)
      // The button is after the fields, and can be brought above the keyboard
      await button.evaluate((element) => element.scrollIntoView({ block: 'nearest' }))
      await expect.poll(async () => { const at = await box(button); return at.y >= 0 && at.y + at.height <= height - keys }, `${path}: the button`).toBe(true)
      await host.keyboard(0, how)
      await field.blur()
    }
    // The dock's own button does the same
    await addLavashToCart(page)
    await page.getByRole('button', { name: /^Promo-kod/ }).click()
    const promo = page.getByRole('textbox', { name: 'Promo-kod' })
    await promo.click()
    await host.keyboard(keys, how)
    await expect.poll(async () => { const at = await box(promo); return at.y >= 0 && at.y + at.height <= height - keys }, 'the promo code').toBe(true)
    await mainButton(page).evaluate((element) => element.scrollIntoView({ block: 'nearest' }))
    await expect.poll(async () => { const at = await box(mainButton(page)); return at.y >= 0 && at.y + at.height <= height - keys }, 'its button').toBe(true)
  })
}

for (const how of ['resize', 'overlay', 'event'] as const) {
  test(`a keyboard that gets a little lower or higher while one types: the field stays in sight (${how})`, async ({ page, api }) => {
    const height = 400
    await page.setViewportSize({ width: 740, height })
    const past = api.addOrder({ status: 'delivered', payment_status: 'paid' })
    const host = await hostedByTelegram(page)
    await withHome(page)
    await page.goto(`/orders/${past.uuid}/rate`)
    const [field, bar] = [page.getByRole('textbox', { name: /^Fikringiz/ }), page.getByTestId('action-bar')]
    await field.click()
    for (const left of [215, 225, 215, 225]) {
      await host.keyboard(height - left, how)
      await expect(page.locator('html[data-low]')).toHaveCount(left < 220 ? 1 : 0)
      // As far down as it can stand there: the end of the field at the end of what is seen
      await expect.poll(async () => {
        const [typed, button] = [await box(field), await box(bar)]
        const end = left < 220 ? left : button.y
        return typed.y >= 0 && typed.y + Math.min(typed.height, 56) <= end
      }, `${left}`).toBe(true)
      if (left < 220) await field.evaluate((element, seen) => window.scrollBy(0, element.getBoundingClientRect().bottom - seen), left)
    }
  })
}

test('a dish has one button, on its own sheet, with its count beside it', async ({ page, api }) => {
  const host = await hostedByTelegram(page)
  await page.goto(`/store/${api.store.uuid}`)
  await page.getByRole('button', { name: 'Lavash', exact: true }).click()
  const sheet = page.getByRole('dialog')
  const add = sheet.getByRole('button', { name: /^Savatga/ })
  await expect(add).toHaveCSS('background-color', ORANGE)
  expect((await box(sheet.getByRole('button', { name: "Ko'paytirish" }))).y).toBeGreaterThan(700)
  await expect(mainButton(page)).toHaveCount(0)
  expect(host.shown).toEqual([])
})

test('the gift of the invitation is whole on its card, and not on the words', async ({ page, api }) => {
  void api
  await hostedByTelegram(page)
  for (const language of ['uz', 'ru', 'en']) {
    await page.goto('/profile/invite')
    await page.evaluate((to) => localStorage.setItem('restaurant-language-store', JSON.stringify({ state: { language: to }, version: 0 })), language)
    for (const [width, zoom] of [[320, 1], [360, 1], [390, 1], [430, 1], [320, 1.3], [360, 1.3], [390, 1.3]]) {
      await page.setViewportSize({ width, height: 844 })
      await page.reload()
      await expect(mainButton(page)).toBeVisible()
      const found = await page.evaluate((scale) => {
        const gift = document.querySelector<SVGElement>('main svg.lucide-gift, #root svg.lucide-gift')!
        const card = gift.closest<HTMLElement>('.bg-night')!
        for (const words of card.querySelectorAll('p')) {
          const { fontSize, lineHeight } = getComputedStyle(words)
          words.style.fontSize = `${parseFloat(fontSize) * scale}px`
          words.style.lineHeight = `${parseFloat(lineHeight) * scale}px`
        }
        const [inner, outer] = [gift.getBoundingClientRect(), card.getBoundingClientRect()]
        const said = [...card.querySelectorAll('p')].map((words) => {
          const range = document.createRange()
          range.selectNodeContents(words)
          return [...range.getClientRects()]
        }).flat()
        return {
          margin: Math.min(inner.left - outer.left, inner.top - outer.top, outer.right - inner.right, outer.bottom - inner.bottom),
          over: said.some((line) => line.right > inner.left && line.left < inner.right && line.bottom > inner.top && line.top < inner.bottom),
          cut: said.some((line) => line.right > outer.right - 10),
          size: inner.width,
        }
      }, zoom)
      expect.soft(found.margin, `${language} ${width} ${zoom}: the margin`).toBeGreaterThanOrEqual(12)
      expect.soft(found, `${language} ${width} ${zoom}`).toMatchObject({ over: false, cut: false })
      expect.soft(found.size).toBeGreaterThanOrEqual(96)
    }
  }
})

test('under the button of a page without tabs, beside the home indicator, nothing of the page is seen', async ({ page, api }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await page.setViewportSize({ width: 390, height: 600 })
  await hostedByTelegram(page)
  const unpaid = api.addOrder({ status: 'new', payment_status: 'pending', payment_method: 'click' })
  const strip = async () => { await page.waitForTimeout(150); return (await page.screenshot({ clip: { x: 0, y: 600 - HOME_INDICATOR + 2, width: 390, height: HOME_INDICATOR - 2 }, animations: 'disabled' })).toString('base64') }
  for (const path of ['/profile/addresses/new', `/orders/${unpaid.uuid}`, '/cart']) {
    if (path === '/cart') {
      await addLavashToCart(page)
      await page.getByRole('button', { name: /^Promo-kod/ }).click()
    } else await page.goto(path)
    await expect(tabs(page)).toHaveCount(0)
    await page.waitForLoadState('networkidle')
    const seen = new Set<string>()
    for (const y of [0, 40, 85, 130, 10_000]) {
      await page.evaluate((to) => window.scrollTo(0, to), y)
      seen.add(await strip())
    }
    expect(await page.evaluate(() => document.documentElement.scrollHeight), `${path} scrolls`).toBeGreaterThan(640)
    expect(seen.size, path).toBe(1)
  }
})

test('a restaurant opened with an empty cart is seen down to the edge: no empty strip at the bottom', async ({ page, api }) => {
  await page.setViewportSize({ width: 390, height: 844 })
  await hostedByTelegram(page)
  await page.goto(`/store/${api.store.uuid}`)
  await expect(page.getByRole('heading', { name: 'Lavash', exact: true })).toBeVisible()
  await expect(tabs(page)).toHaveCount(0)
  await page.getByTestId('consent-notice').getByRole('button').click()
  const edge = () => page.evaluate((y) => {
    const paints = (element: Element) => element.closest('.fixed') !== null && getComputedStyle(element).backgroundColor !== 'rgba(0, 0, 0, 0)'
    const all = [...document.querySelectorAll('.fixed')].filter((element) => { const box = element.getBoundingClientRect(); return box.height > 0 && box.top <= y && box.bottom >= y })
    return all.filter(paints).length
  }, 844 - HOME_INDICATOR / 2)
  await expect.poll(edge).toBe(0)
})

const editProfile = async (page: Page, host: TelegramHost) => {
  await page.getByRole('button', { name: 'Tahrirlash' }).click()
  await expect.poll(() => host.button().is_visible).toBe(true)
  // Telegram's bar takes its height from the page
  expect(page.viewportSize()!.height).toBe(844 - 58)
  await expect(page.getByTestId('main-button')).toHaveCount(0)
}

test("the staff keep Telegram's button on their screens, and a shop page they open has the page's own", async ({ page, api }) => {
  api.signInAs('owner')
  const answer = api.handle.bind(api)
  api.handle = (...args) => (args[1] === '/owner/settings' ? { status: 404, body: { success: false } } : answer(...args))
  const host = await hostedByTelegram(page)
  await page.goto('/profile')
  await editProfile(page, host)
  const goTo = (path: string) => page.evaluate((to) => { history.pushState({}, '', to); window.dispatchEvent(new PopStateEvent('popstate')) }, path)
  await goTo('/cart')
  await expect.poll(() => host.button().is_visible).toBe(false)
  expect(page.viewportSize()!.height).toBe(844)
  await goTo('/profile')
  await editProfile(page, host)
})

/** What is typed in, then the button, both above the keyboard and the button right on it: not a second keyboard higher. */
async function standsOnKeyboard(page: Page, host: TelegramHost, field: Locator, action: Locator, how: 'resize' | 'overlay' | 'event') {
  const left = 844 - 336
  await field.click()
  await host.keyboard(336, how)
  await expect(tabs(page)).toHaveCount(0)
  await expect(async () => {
    const [typed, button] = [await box(field), await box(action)]
    expect(typed.y).toBeGreaterThanOrEqual(0)
    expect(typed.y + typed.height).toBeLessThanOrEqual(button.y + 1)
    expect(button.y + button.height).toBeLessThanOrEqual(left)
    expect(button.y + button.height).toBeGreaterThan(left - 40)
  }).toPass({ timeout: 3_000 })
  await expect(field).toBeFocused()
  await host.keyboard(0, how)
  await expect.poll(async () => { const button = await box(action); return button.y + button.height }).toBeGreaterThan(700)
  await field.blur()
}

for (const how of ['resize', 'overlay', 'event'] as const) {
  test(`the button stands on the keyboard (${how})`, async ({ page, api }) => {
    const answer = api.handle.bind(api)
    api.handle = (...args) => (args[1] === '/user/profile' ? { status: 200, body: { success: true, message: '' } } : answer(...args))
    const host = await hostedByTelegram(page)
    await withHome(page)
    await page.goto('/profile/info')
    await standsOnKeyboard(page, host, page.getByRole('textbox', { name: 'Ism-familiya' }), page.getByRole('button', { name: 'Saqlash' }), how)
    await page.goto('/profile/addresses/new')
    await standsOnKeyboard(page, host, page.getByRole('textbox', { name: /Kuryerga eslatma/ }), page.getByRole('button', { name: 'Manzilni saqlash' }), how)
    await addLavashToCart(page)
    await page.getByRole('button', { name: /^Promo-kod/ }).click()
    await standsOnKeyboard(page, host, page.getByRole('textbox', { name: 'Promo-kod' }), mainButton(page), how)
    // Pressed with the keyboard open: at the first touch, without the button going away from under the finger
    await page.goto('/profile/info')
    const name = page.getByRole('textbox', { name: 'Ism-familiya' })
    await name.click()
    await host.keyboard(336, how)
    await expect(tabs(page)).toHaveCount(0)
    await pause(page)
    await page.getByRole('button', { name: 'Saqlash' }).click()
    await expect(page).toHaveURL(/\/profile$/)
    expect(host.shown).toEqual([])
  })
}

/** Every address of the customer's own, for the check that none of them shows Telegram's button. */
const screens = (api: FakeApi, order: string, past: string) => [
  '/', '/stores', '/stores/ranking', '/category/1', `/store/${api.store.uuid}`, `/store/${api.store.uuid}?section=reviews`, '/cart',
  '/orders', `/orders/${order}`, `/orders/${past}`, `/orders/${past}/rate`, '/complaints', `/complaints?order=${past}`, '/success', '/notifications',
  '/profile', '/profile/info', '/profile/addresses', '/profile/addresses/new', '/profile/invite', '/profile/settings',
]

for (const theme of ['dark', 'light'] as const) {
  test(`no screen of the customer shows Telegram's main button (${theme})`, async ({ page, api }) => {
    test.setTimeout(120_000)
    const order = api.addOrder({ status: 'preparing', payment_status: 'pending' })
    const past = api.addOrder({ status: 'delivered', payment_status: 'paid' })
    const host = await hostedByTelegram(page, theme)
    await withHome(page)
    for (const path of screens(api, order.uuid, past.uuid)) {
      await page.goto(path)
      await expect(page.getByRole('heading').first()).toBeVisible()
      await page.waitForLoadState('networkidle')
      expect(host.shown, path).toEqual([])
      expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), path).toBe(0)
    }
  })
}
