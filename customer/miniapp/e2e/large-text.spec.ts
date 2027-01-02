import type { Page } from '@playwright/test'
import { addLavashToCart, addressRow, mainButton } from './cartFlow'
import { expect, test } from './fixtures'
import { doubleText, lost } from './textRoom'

// Whoever reads with the largest text of the phone, in Russian (the longest words of the three languages), on the narrowest
// common screen: every word of the way to an order is on the screen, whole, inside its own button and not on another word.
// Both builds: Telegram's window takes the system's text size as it is, the installed app takes at most 130% of it.
//
// APP_SHOTS_DIR=<dir> also saves the screens there, at both sizes.

test.use({ viewport: { width: 360, height: 740 } })

const shoot = async (page: Page, name: string) => {
  const dir = process.env.APP_SHOTS_DIR
  if (dir) await page.screenshot({ path: `${dir}/${test.info().project.name}-${name}.png`, fullPage: true, animations: 'disabled' })
}

const inRussian = (page: Page) =>
  page.evaluate(() => localStorage.setItem('restaurant-language-store', JSON.stringify({ state: { language: 'ru' }, version: 0 })))

test('in Russian with the text twice as large every word of the way to an order has room', async ({ page, api }) => {
  // A family's feast: seven digits in the total
  api.products[0].variants[0].price = '1250000.00'
  await addLavashToCart(page)
  await inRussian(page)

  const check = async (name: string) => {
    await shoot(page, name)
    await doubleText(page)
    // The bottom bar measures its words in the frame after
    await page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(done)))))
    expect.soft(await lost(page), name).toEqual([])
    await shoot(page, `${name}-200`)
  }

  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Evos', level: 3 })).toBeVisible()
  await check('home')

  await page.goto(`/store/${api.store.uuid}`)
  await expect(page.getByRole('heading', { name: 'Evos', level: 1 })).toBeVisible()
  await check('store')

  await page.goto('/cart')
  await expect(addressRow(page)).toBeVisible()
  await check('cart-delivery')
  await page.goto('/cart')
  await addressRow(page).click()
  await expect(mainButton(page)).toBeVisible()
  await expect(page.locator('.leaflet-container')).toBeVisible()
  await check('cart-address')
  await page.goto('/cart')
  await page.getByRole('button', { name: /Самовывоз/ }).click()
  await expect(mainButton(page)).toHaveText(/1\s250\s000/)
  await check('cart-pickup')
  await page.goto('/cart?step=payment')
  await expect(page.getByTestId('checkout-total')).toBeVisible()
  await check('cart-payment')

  await page.goto('/orders')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await check('orders')
  await page.goto('/profile')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await check('profile')
})
