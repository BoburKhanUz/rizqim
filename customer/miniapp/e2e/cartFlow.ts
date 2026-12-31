// Steps shared by the specs that start from a filled cart
import type { Locator, Page } from '@playwright/test'
import { expect } from './fixtures'

// The cart's main button, whatever it says (what is missing, or the action)
export const mainButton = (page: Page): Locator => page.getByTestId('main-button').getByRole('button')

// "Buyurtma berish" ignores a press for 700 ms after any other one and after the button began to do something else
// (settle, src/hooks/useMainButton.ts): a person is slower than a test
export const pause = (page: Page): Promise<void> => page.waitForTimeout(750)

// The delivery address in the cart: its row opens the saved ones, or, with none saved, the map
export const addressRow = (page: Page): Locator => page.getByRole('region', { name: /^(Yetkazib berish manzili|Адрес доставки)$/ }).getByRole('button').first()

// The row of one product on the store page: the list item that holds both its name and its "add" button
export const productCard = (page: Page, name: string): Locator =>
  page
    .getByRole('listitem')
    .filter({ has: page.getByRole('heading', { name, exact: true }) })
    .filter({ has: page.getByRole('button', { name: /^Qo'shish/ }) })

// Browse the catalog: Home -> the store -> add a product -> the cart
export async function addLavashToCart(page: Page) {
  await page.goto('/')
  await page.getByRole('heading', { name: 'Evos', level: 3 }).click()
  await expect(page.getByRole('heading', { name: 'Evos', level: 1 })).toBeVisible()

  await productCard(page, 'Lavash').getByRole('button', { name: /^Qo'shish/ }).click()
  // The floating "view cart" bar appears as soon as something is in the cart (it once did not re-render on add); having just
  // come up under the finger, it is not pressed for a moment (src/hooks/pressGuard.ts)
  await expect(page.getByRole('link', { name: /^Savat, \d+ ta taom/ })).toBeVisible()
  await pause(page)
  await page.getByRole('link', { name: /^Savat, \d+ ta taom/ }).click()

  await expect(page.getByRole('heading', { name: 'Savat', level: 1 })).toBeVisible()
  await expect(page.getByText('Lavash', { exact: true })).toBeVisible()
  await pause(page)
}
