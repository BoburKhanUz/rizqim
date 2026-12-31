import type { Page } from '@playwright/test'
import { addLavashToCart, addressRow, mainButton } from './cartFlow'
import { expect, test, userStorageKey } from './fixtures'

// The one button of the cart does several things: "Tayyor", "Manzilni saqlash", "Buyurtma berish". The second tap of a
// double one must not place the order that nobody asked for.

const HOME = { id: 1, title: 'Uy', address: 'Chilonzor 9, 14-uy', lat: 41.2856, lng: 69.2037, is_default: true }

const withHome = (page: Page) => page.addInitScript(({ key, address }) => {
  if (!localStorage.getItem(key)) localStorage.setItem(key, JSON.stringify({ state: { addresses: [address], selectedAddressId: 1 }, version: 1 }))
}, { key: userStorageKey('address-storage'), address: HOME })

const openPayment = (page: Page) => page.getByRole('button', { name: /^Promo-kod/ }).click()
const openAddress = async (page: Page) => {
  await addressRow(page).click()
  await page.getByRole('button', { name: 'Manzilni tahrirlash: Uy' }).click()
}

// The order's own button, wherever it stands, a set time after it took the place of the step's
const pressOrder = (page: Page, after: number) => page.evaluate(async (wait) => {
  const button = () => document.querySelector<HTMLButtonElement>('[data-testid="main-button"] button')
  const order = () => (button()?.textContent?.startsWith('Buyurtma berish') && !button()?.disabled ? button() : null)
  const rest = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))
  button()!.click()
  for (let i = 0; i < 1000 && !order(); i += 1) await rest(4)
  await rest(wait)
  order()!.click()
}, after)

for (const after of [10, 80, 300]) {
  test(`the button on the page: a press ${after} ms after it left a step orders nothing; a later one orders`, async ({ page, api }) => {
    await withHome(page)
    await addLavashToCart(page)
    await expect(mainButton(page)).toBeEnabled()
    for (const [open, text] of [[openPayment, 'Tayyor'], [openAddress, 'Manzilni saqlash']] as const) {
      await open(page)
      await expect(mainButton(page)).toHaveText(text)
      await page.waitForTimeout(800)
      await pressOrder(page, after)
      await expect(mainButton(page)).toHaveText(/^Buyurtma berish/)
      await page.waitForTimeout(900)
      expect(api.callsTo('POST', '/orders')).toHaveLength(0)
    }
    await expect(mainButton(page)).toBeEnabled()
    await mainButton(page).click()
    await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()
    expect(api.callsTo('POST', '/orders')).toHaveLength(1)
  })
}

test('a promo code that was typed goes with "Tayyor"; a refused one is said there', async ({ page, api }) => {
  await withHome(page)
  await addLavashToCart(page)
  await openPayment(page)
  await page.getByRole('textbox', { name: 'Promo-kod' }).fill('LAVASH')
  await mainButton(page).click()
  await expect(page.getByRole('alert').filter({ hasText: "Bunday promo-kod yo'q." })).toBeInViewport()
  await expect(page).toHaveURL(/step=payment/)

  api.promoCode = 'LAVASH'
  await page.waitForTimeout(800)
  await mainButton(page).click()
  await expect(page).toHaveURL(/\/cart$/)
  await expect(page.getByRole('button', { name: /^Promo-kod/ })).toContainText('LAVASH')
  expect(api.callsTo('POST', '/orders')).toHaveLength(0)
})

// Telegram draws its own button and tells of a press by an event: where it stands and what it says is not the page's
interface TelegramWindow {
  sent: [string, string][]
  Telegram: { WebView: { receiveEvent: (name: string, data: unknown) => void } }
}
const withTelegramButton = (page: Page) => page.addInitScript(() => {
  const sent: [string, string][] = []
  Object.assign(window, { sent, TelegramWebviewProxy: { postEvent: (name: string, data: string) => sent.push([name, data]) } })
})
const telegramText = (page: Page) => page.evaluate(() => {
  const last = (window as unknown as TelegramWindow).sent.filter(([name]) => name === 'web_app_setup_main_button').at(-1)
  return (JSON.parse(last?.[1] ?? '{}') as { text?: string }).text
})
const NO_BUTTON = 'there is no such button in the installed app'

test("Telegram's own button: a double tap on it closes a step and orders nothing", async ({ page, api }) => {
  test.skip(test.info().project.name === 'app', NO_BUTTON)
  await withTelegramButton(page)
  await withHome(page)
  await addLavashToCart(page)
  const text = () => telegramText(page)
  const press = (times: number, gap = 0) => page.evaluate(async ([count, pause]) => {
    const { WebView } = (window as unknown as TelegramWindow).Telegram
    for (let i = 0; i < count; i += 1) {
      if (i > 0) await new Promise((resolve) => setTimeout(resolve, pause))
      WebView.receiveEvent('main_button_pressed', null)
    }
  }, [times, gap] as const)
  await expect.poll(text).toMatch(/^Buyurtma berish · 37/)
  for (const gap of [60, 150, 300]) {
    for (const [open, name] of [[openPayment, 'Tayyor'], [openAddress, 'Manzilni saqlash']] as const) {
      await open(page)
      await expect.poll(text).toBe(name)
      await page.waitForTimeout(800)
      await press(2, gap)
      await expect.poll(text).toMatch(/^Buyurtma berish · 37/)
      await page.waitForTimeout(900)
      expect(api.callsTo('POST', '/orders'), `${name}, ${gap} ms`).toHaveLength(0)
    }
  }
  await press(1)
  await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()
  expect(api.callsTo('POST', '/orders')).toHaveLength(1)
})

for (const after of [10, 60, 200]) {
  test(`Telegram's own button: a press ${after} ms after a promo code was checked orders nothing`, async ({ page, api }) => {
    test.skip(test.info().project.name === 'app', NO_BUTTON)
    await withTelegramButton(page)
    await withHome(page)
    api.promoCode = 'LAVASH'
    await page.route('**/promo/validate', async (route) => {
      await new Promise((resolve) => setTimeout(resolve, 1000))
      await route.fallback()
    })
    await addLavashToCart(page)
    await expect.poll(() => telegramText(page)).toMatch(/^Buyurtma berish · /)
    await openPayment(page)
    await page.getByRole('textbox', { name: 'Promo-kod' }).fill('LAVASH')
    await expect.poll(() => telegramText(page)).toBe('Tayyor')
    await page.waitForTimeout(800)
    // "Tayyor", and once more a set time after the button became the order's
    const pressed = await page.evaluate(async (wait) => {
      const { sent, Telegram } = window as unknown as TelegramWindow
      const rest = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))
      const orders = () => {
        const last = JSON.parse(sent.filter(([name]) => name === 'web_app_setup_main_button').at(-1)![1]) as { text: string; is_active: boolean }
        return last.text.startsWith('Buyurtma berish') && last.is_active
      }
      Telegram.WebView.receiveEvent('main_button_pressed', null)
      for (let i = 0; i < 1000 && !orders(); i += 1) await rest(4)
      await rest(wait)
      Telegram.WebView.receiveEvent('main_button_pressed', null)
      return orders()
    }, after)
    expect(pressed).toBe(true)
    await page.waitForTimeout(900)
    expect(api.callsTo('POST', '/orders')).toHaveLength(0)
  })
}
