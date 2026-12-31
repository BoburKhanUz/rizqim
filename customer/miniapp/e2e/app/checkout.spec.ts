import type { Page } from '@playwright/test'
import { addLavashToCart, pause } from '../cartFlow'
import { choosePickup, installTill, orderButton, look } from '../checkoutFlow'
import { installDeletion } from '../deletionFlow'
import { settled } from '../settled'
import { answer, expect, test as base } from './sessionServer'

// C1-W5: ordering in the installed app: an answer that never came, an app killed meanwhile, the payment page, back, the
// permission for notifications, an outdated version (docs/PHASE9_PLAN.md 3.3, 3.9 B)
const test = base.extend<{ app: void }>({
  app: [async ({ api, session }, use) => {
    session.hold({ ...api.user, phone_verified_at: new Date().toISOString() }, 24 * 60)
    await use()
  }, { auto: true }],
})
test.use({ locale: 'uz-UZ' })

const accepted = (page: Page) => page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })
const awaited = (page: Page) => page.getByRole('heading', { name: "To'lov kutilmoqda" })
const pathOf = (page: Page) => new URL(page.url()).pathname

test('killed between the sending and the answer: opened again, the order is there, once', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  // The request arrives, the answer never does, and nothing can be asked before the app is gone
  let answering = false
  await page.route('**/api/v1/checkout/attempts/**', (route) => (answering ? route.fallback() : route.abort('internetdisconnected')))
  till.next = 'committed'
  await orderButton(page).click()
  await expect(page.getByRole('alertdialog')).toContainText('ikki marta yaratilmaydi')
  expect(api.orders).toHaveLength(1)

  await page.goto('/cart')
  await expect(page.getByText(/yuborilgani hali noma'lum/)).toBeVisible()
  await look(page, 'cart-unsure')
  answering = true
  await page.goto('/cart')
  await expect(accepted(page)).toBeVisible()
  await expect(page.getByText(`#${api.orders[0].short_code}`)).toBeVisible()
  expect(api.orders).toHaveLength(1)
  // Asked with the key it was sent with; no new key was made
  expect(till.asked.at(-1)).toBe(till.sent[0])
  expect(new Set(till.sent).size).toBe(1)
})

test('it never arrived: "not sent", the cart stays, and the next press makes the one order', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  till.next = 'lost'
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight))
  await orderButton(page).click()
  // Pressed from the end of the cart, seen all the same
  await expect(page.getByText(/Buyurtma yuborilmagan/)).toBeInViewport()
  await look(page, 'cart-not-sent')
  await expect(page.getByText('Lavash', { exact: true })).toBeVisible()
  expect(api.orders).toHaveLength(0)
  await pause(page)
  await orderButton(page).click()
  await expect(accepted(page)).toBeVisible()
  expect(api.orders).toHaveLength(1)
})

test('the payment page: coming back only reads the order again, "paid" is the server\'s word', async ({ page, api, native }) => {
  const till = await installTill(page, api)
  till.paymentUrl = 'https://pay.example.test/checkout/1'
  await addLavashToCart(page)
  await choosePickup(page)
  await orderButton(page).click()
  await expect(awaited(page)).toBeVisible()
  expect((await native.callsTo('openPayment')).map(({ args }) => args[0])).toEqual([till.paymentUrl])

  const reads = () => api.callsTo('GET', '/orders').length
  const before = reads()
  await native.activate()
  await expect.poll(reads).toBeGreaterThan(before)
  await expect(awaited(page)).toBeVisible()
  await look(page, 'placed-awaiting')

  api.orders[0].payment_status = 'paid'
  await page.waitForTimeout(1_100)
  await native.activate()
  await expect(page.getByRole('heading', { name: "To'lov qabul qilindi" })).toBeVisible()
  await look(page, 'placed-paid')
  expect(till.sent).toHaveLength(1)
})

test('back from the confirmation leads to the orders, never to the cart', async ({ page, api, native }) => {
  await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  await orderButton(page).click()
  await expect(accepted(page)).toBeVisible()
  await native.back()
  await expect.poll(() => pathOf(page)).toBe('/orders')
  expect(api.orders).toHaveLength(1)
})

test('notifications are asked for after the first order, once; a refusal ends it', async ({ page, api, native }) => {
  await installTill(page, api)
  await addLavashToCart(page)
  expect(await native.callsTo('push.request')).toHaveLength(0)
  await choosePickup(page)
  await orderButton(page).click()
  await expect(page.getByText('Buyurtma holati haqida xabar beramiz.')).toBeVisible()
  await look(page, 'placed-push')
  await page.getByRole('button', { name: 'Hozir emas' }).click()
  await pause(page)
  await page.getByRole('link', { name: 'Buyurtmani kuzatish' }).click()
  await expect(page.getByText(`#${api.orders[0].short_code}`, { exact: true })).toBeVisible()

  await addLavashToCart(page)
  await choosePickup(page)
  await orderButton(page).click()
  await expect(accepted(page)).toBeVisible()
  await page.waitForTimeout(300)
  await expect(page.getByText('Buyurtma holati haqida xabar beramiz.')).toHaveCount(0)
  expect(await native.callsTo('push.request')).toHaveLength(0)
})

test('an outdated version sends no order', async ({ page, api, session }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  session.reply('/app/config', answer('app-config.outdated', 200))
  await orderButton(page).click()
  await expect(page.getByText(/eskirgan/).first()).toBeVisible()
  await look(page, 'outdated')
  expect(till.sent).toHaveLength(0)
})

test('the profile: signing out, and the invitation goes out through the phone', async ({ page, native, session }) => {
  await page.goto('/profile')
  await page.getByRole('link', { name: /Do'stni taklif qilish/ }).click()
  await settled(page)
  await page.getByRole('button', { name: 'Havolani ulashish' }).click()
  const [shared] = await native.callsTo('share')
  expect(String(shared.args[0])).toMatch(/^https:\/\/t\.me\/.+start=rizqim_/)
  await page.goto('/profile/settings')
  await page.getByRole('button', { name: 'Hisobdan chiqish' }).click()
  await settled(page)
  await page.getByRole('alertdialog').getByRole('button', { name: 'Chiqish' }).click()
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
  await expect(page.getByRole('status').filter({ hasText: 'Hisobdan chiqdingiz' })).toBeVisible()
  await expect.poll(() => session.holds()).toEqual({ session: false, values: [] })
  expect(session.sent.some(({ path }) => path === '/auth/logout')).toBe(true)
})

for (const colorScheme of ['light', 'dark'] as const) {
  test(`the cart, the confirmation, the notifications and the profile can be read (${colorScheme})`, async ({ page, api, session }) => {
    await page.emulateMedia({ colorScheme })
    installDeletion(api, '15000.00')
    const till = await installTill(page, api)
    session.reply('/me/phone-change', answer('phone-change.200.telegram'))
    session.reply('/me/phone-change/prove', answer('phone-change-prove.200.pending'))
    await addLavashToCart(page)
    await choosePickup(page)
    await look(page, `${colorScheme}-cart`)
    till.next = 'lost'
    await orderButton(page).click()
    await expect(page.getByText(/Buyurtma yuborilmagan/)).toBeVisible()
    await look(page, `${colorScheme}-cart-not-sent`)
    await pause(page)
    await orderButton(page).click()
    await expect(accepted(page)).toBeVisible()
    await expect(page.getByRole('button', { name: 'Yoqish' })).toBeVisible()
    await look(page, `${colorScheme}-placed`)
    await page.goto('/notifications')
    await expect(page.getByRole('button', { name: 'Yoqish' })).toBeVisible()
    await look(page, `${colorScheme}-notifications`)
    await page.goto('/profile')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await look(page, `${colorScheme}-profile`)
    await page.goto('/profile/info')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await look(page, `${colorScheme}-profile-info`)
    await page.goto('/profile/invite')
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
    await look(page, `${colorScheme}-profile-invite`)
    await page.goto('/profile/settings')
    const remove = page.getByRole('link', { name: "Hisobni o'chirish" })
    await expect(remove).toBeVisible()
    await look(page, `${colorScheme}-settings`)
    await remove.click()
    await look(page, `${colorScheme}-deletion`)
    await page.getByRole('checkbox').check()
    await settled(page)
    await page.getByRole('button', { name: 'Davom etish' }).click()
    await expect(page.getByRole('textbox')).toBeVisible()
    await look(page, `${colorScheme}-deletion-code`)
    await page.goto('/profile/settings')
    await page.getByRole('link', { name: "Raqamni o'zgartirish" }).click()
    await expect(page.getByRole('textbox')).toBeVisible()
    await look(page, `${colorScheme}-phone`)
    await page.getByRole('textbox').fill('907654321')
    await settled(page)
    await page.getByRole('button', { name: 'Davom etish' }).click()
    await expect(page.getByText('47', { exact: true })).toBeVisible()
    await look(page, `${colorScheme}-phone-telegram`)
  })
}
