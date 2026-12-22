// A waiter's phone in the browser (wave U-2): sign in by SMS code, land on /waiter, open a table, add a dish with a
// modifier, send it to the kitchen and ask for the bill.
import { expect, test, type Account } from './fixtures'
import { VALID_CODE } from './fake/backend'

const WAITER: Account = {
  id: 21,
  name: 'Ali Valiyev',
  role: 'waiter',
  phone: '+998901112233',
  storeId: 1,
  storeName: 'Lazzat Oshxona',
  branchId: 1,
  branchName: 'Chilonzor',
  permissions: ['orders.view', 'orders.manage', 'tables.manage', 'menu.view'],
}

test.use({ viewport: { width: 390, height: 844 }, hasTouch: true })

test('a waiter opens a table, sends a dish with a modifier and asks for the bill', async ({ page, api, reverb }) => {
  api.accounts.set(WAITER.phone, [WAITER])

  await page.goto('/login')
  await page.getByLabel('Telefon raqami').fill('90 111 22 33')
  await page.getByRole('button', { name: 'Kod yuborish' }).click()
  await page.getByLabel('SMS kod').fill(VALID_CODE)
  await page.getByRole('button', { name: 'Kirish' }).click()
  await expect(page).toHaveURL(/\/waiter$/)

  await page.getByRole('tab', { name: "Bo'sh (1)" }).click()
  await page.getByRole('button', { name: 'Ochish: Stol 5' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Ochish' }).click()
  await expect(page).toHaveURL(/\/waiter\/order\/w-1$/)

  await page.getByRole('button', { name: "Taom qo'shish" }).click()
  await page.getByRole('button', { name: /Shashlik/ }).click()
  const dish = page.getByRole('dialog')
  await expect(dish.getByRole('button', { name: "Qo'shish" })).toBeDisabled()
  await dish.getByRole('checkbox', { name: 'Achchiq' }).check()
  await dish.getByRole('button', { name: "Qo'shish" }).click()
  await page.getByRole('button', { name: 'Savat, 1 qator' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Yuborish' }).click()

  await expect(page.getByText('Oshxonada')).toBeVisible()
  expect(api.waiter.tickets).toEqual(['Shashlik'])
  await expect.poll(() => reverb.subscribed).toContain('private-pos-branch.1')

  // The kitchen says it is ready: the screen reads the order again
  api.waiter.orders[0].items[0].kitchen_status = 'ready'
  reverb.emit('private-pos-branch.1', 'kitchen.item_status_changed', { item_id: 1 })
  await expect(page.getByRole('button', { name: 'Hammasini berdim (1)' })).toBeVisible()

  await page.getByRole('button', { name: "Schyot so'rash" }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: "So'rash" }).click()
  await expect(page.getByRole('button', { name: "Schyot so'ralgan" })).toBeDisabled()

  // One socket for the whole visit: screens rendering and navigating must not open the channel again
  expect(api.callsTo('POST', '/broadcasting/auth')).toHaveLength(1)

  // No money on this phone, and nothing wider than it
  await expect(page.getByRole('button', { name: /to'lash|chegirma|promo|ko'chirish|yopish/i })).toHaveCount(0)
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
})
