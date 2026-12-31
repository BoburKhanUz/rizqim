import type { Page } from '@playwright/test'
import { addLavashToCart, addressRow, mainButton, pause } from './cartFlow'
import { expect, test, userStorageKey } from './fixtures'
import { hostedByTelegram } from './telegramHost'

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
  await pause(page)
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

// The finger stays where it was: whatever the button there does at that moment is what it presses
const tap = (page: Page, times: number, gap = 0) => page.evaluate(async ([count, pause]) => {
  for (let i = 0; i < count; i += 1) {
    if (i > 0) await new Promise((resolve) => setTimeout(resolve, pause))
    document.querySelector<HTMLButtonElement>('[data-testid="main-button"] button')!.click()
  }
}, [times, gap] as const)

test('a double tap on the button closes a step and orders nothing', async ({ page, api }) => {
  if (test.info().project.name !== 'app') await hostedByTelegram(page)
  await withHome(page)
  await addLavashToCart(page)
  await expect(mainButton(page)).toHaveText(/^Buyurtma berish/)
  for (const gap of [60, 150, 300]) {
    for (const [open, name] of [[openPayment, 'Tayyor'], [openAddress, 'Manzilni saqlash']] as const) {
      await open(page)
      await expect(mainButton(page)).toHaveText(name)
      await page.waitForTimeout(800)
      await tap(page, 2, gap)
      await expect(mainButton(page)).toHaveText(/^Buyurtma berish/)
      await page.waitForTimeout(900)
      expect(api.callsTo('POST', '/orders'), `${name}, ${gap} ms`).toHaveLength(0)
    }
  }
  await expect(mainButton(page)).toBeEnabled()
  await tap(page, 1)
  await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()
  expect(api.callsTo('POST', '/orders')).toHaveLength(1)
})

for (const after of [10, 60, 200]) {
  test(`a press ${after} ms after a promo code was checked orders nothing`, async ({ page, api }) => {
    if (test.info().project.name !== 'app') await hostedByTelegram(page)
    await withHome(page)
    api.promoCode = 'LAVASH'
    await page.route('**/promo/validate', async (route) => {
      await new Promise((resolve) => setTimeout(resolve, 1000))
      await route.fallback()
    })
    await addLavashToCart(page)
    await expect(mainButton(page)).toHaveText(/^Buyurtma berish/)
    await openPayment(page)
    await page.getByRole('textbox', { name: 'Promo-kod' }).fill('LAVASH')
    await expect(mainButton(page)).toHaveText('Tayyor')
    await page.waitForTimeout(800)
    // "Tayyor", and once more a set time after the button became the order's
    await pressOrder(page, after)
    await page.waitForTimeout(900)
    await expect(mainButton(page)).toHaveText(/^Buyurtma berish/)
    expect(api.callsTo('POST', '/orders')).toHaveLength(0)
  })
}
