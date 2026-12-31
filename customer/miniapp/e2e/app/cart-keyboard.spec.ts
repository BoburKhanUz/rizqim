import type { Locator, Page } from '@playwright/test'
import { addLavashToCart, addressRow, mainButton } from '../cartFlow'
import { expect, test as base } from './sessionServer'

// Typing in the cart, its payment and the address on a small phone (360x640) with a keyboard of 300 px: the field, the main
// button and the way out are seen, or come into sight by scrolling, above the keyboard.
const test = base.extend<{ app: void }>({
  app: [async ({ api, session }, use) => {
    session.hold({ ...api.user, phone_verified_at: new Date().toISOString() }, 24 * 60)
    await use()
  }, { auto: true }],
})
test.use({ locale: 'uz-UZ', viewport: { width: 360, height: 640 } })

const KEYBOARD = 300
const FREE = 640 - KEYBOARD

const bottom = async (locator: Locator) => {
  const box = (await locator.boundingBox())!
  return box.y + box.height
}

// The element is, or can be scrolled to be, above the main button that stands on the keyboard
async function within(page: Page, element: Locator) {
  await element.scrollIntoViewIfNeeded()
  await expect.poll(async () => {
    const box = (await element.boundingBox())!
    const dock = (await page.getByTestId('bottom-dock').boundingBox())!
    if (box.y + box.height > dock.y + 1) await page.evaluate((by) => window.scrollBy(0, by), box.y + box.height - dock.y)
    if (box.y < 0) await page.evaluate((by) => window.scrollBy(0, by), box.y)
    const now = (await element.boundingBox())!
    return now.y >= -1 && now.y + now.height <= dock.y + 1
  }).toBe(true)
}

async function typeIn(page: Page, field: Locator, open: (height: number) => Promise<void>) {
  await field.click()
  await open(KEYBOARD)
  await expect(page.getByRole('navigation')).toHaveCount(0)
  await expect(field).toBeFocused()
  // By itself, without a finger: what is typed is seen
  await expect.poll(() => bottom(field)).toBeLessThanOrEqual(await page.getByTestId('bottom-dock').boundingBox().then((dock) => dock!.y + 1))
  await expect.poll(() => bottom(mainButton(page))).toBeLessThanOrEqual(FREE + 1)
  await expect.poll(() => bottom(mainButton(page))).toBeGreaterThan(FREE - 40) // right above the keyboard
}

const shoot = async (page: Page, name: string) => {
  if (process.env.APP_SHOTS_DIR) await page.screenshot({ path: `${process.env.APP_SHOTS_DIR}/${name}-keyboard.png` })
}

// The line of the first launch is read and closed
async function openCart(page: Page) {
  await addLavashToCart(page)
  await page.getByTestId('consent-notice').getByRole('button').click()
}

test('the note of the cart', async ({ page, native }) => {
  await openCart(page)
  const row = page.getByRole('button', { name: /izoh/ })
  await row.click()
  const note = page.getByRole('textbox', { name: /izoh/i })
  await typeIn(page, note, native.keyboard)
  await note.fill("Achchiq qo'shmang")
  await shoot(page, 'Savat')
  await within(page, row)
  await native.keyboard(0)
  await expect(page.getByRole('navigation')).toBeVisible()
})

test('the promo code', async ({ page, native }) => {
  await openCart(page)
  await page.getByRole('button', { name: /^Promo-kod/ }).click()
  const code = page.getByRole('textbox', { name: 'Promo-kod' })
  await typeIn(page, code, native.keyboard)
  await code.fill('LAVASH')
  await shoot(page, 'Tolov')
  await within(page, page.getByRole('button', { name: "Qo'llash" }))
  await within(page, page.getByRole('button', { name: 'Orqaga' }))
  await expect(mainButton(page)).toHaveText('Tayyor')
})

test('the address on the map: the search, and the fields of the sheet', async ({ page, native }) => {
  await openCart(page)
  await addressRow(page).click()
  await expect(page.locator('.leaflet-container')).toBeVisible()
  const search = page.getByLabel('Manzil', { exact: true })
  await typeIn(page, search, native.keyboard)
  await search.fill("Bog'ishamol, 7")
  await shoot(page, 'Manzil-xarita-qidiruv')
  await native.keyboard(0)

  for (const name of ['Xonadon', 'Qavat']) {
    const field = page.getByRole('textbox', { name: new RegExp(name) })
    await typeIn(page, field, native.keyboard)
    await field.fill('12')
    if (name === 'Xonadon') await shoot(page, 'Manzil-xarita')
    await within(page, page.getByRole('button', { name: 'Orqaga' }))
    await native.keyboard(0)
  }
})
