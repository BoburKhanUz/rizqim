import { addLavashToCart } from '../cartFlow'
import { choosePickup, installTill, look, orderButton } from '../checkoutFlow'
import { installDeletion } from '../deletionFlow'
import { settled } from '../settled'
import { expect, test } from './sessionServer'

// C1-I: the whole way of somebody who has just installed the app, in one go and on one page that is never told anything
// between the steps: sign in, choose, order, pay, come back, see the order, leave for good. Each step on its own, with all
// that can go wrong in it: signin, catalog, checkout, orders-map and account-deletion.spec.ts. The same way against the real
// server: e2e/stack/tests/phone-app.spec.ts
test.use({ locale: 'uz-UZ' })

test('installed, signed in, ordered, paid, followed, account deleted', async ({ page, api, session, native, outsideRequests }) => {
  const till = await installTill(page, api)
  till.paymentUrl = 'https://pay.example.test/checkout/1'
  const deletion = installDeletion(api, '15000.00')
  session.reply('/auth/phone/verify', session.signedIn('verify.200.known', { phone_verified_at: new Date().toISOString() }))

  await test.step('signing in with the number and the code', async () => {
    await page.goto('/')
    await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
    await page.getByLabel('Telefon raqamingiz').fill('901234567')
    await page.getByRole('button', { name: 'Kod olish', exact: true }).click()
    await page.getByLabel('SMS kod').fill('123456')
    await expect(page.getByRole('navigation')).toBeVisible()
    await expect.poll(() => session.holds().session).toBe(true)
  })

  await test.step('from the catalogue to the cart', () => addLavashToCart(page))

  await test.step('the order is sent once and the payment page opens outside the page', async () => {
    await choosePickup(page)
    await orderButton(page).click()
    await expect(page.getByRole('heading', { name: "To'lov kutilmoqda" })).toBeVisible()
    expect((await native.callsTo('openPayment')).map(({ args }) => args[0])).toEqual([till.paymentUrl])
    expect(till.sent).toHaveLength(1)
    expect(api.orders).toHaveLength(1)
  })

  await test.step('back from the payment: "paid" is what the server says', async () => {
    api.orders[0].payment_status = 'paid'
    await native.activate()
    await expect(page.getByRole('heading', { name: "To'lov qabul qilindi" })).toBeVisible()
  })

  await test.step('the order is among the orders', async () => {
    await settled(page)
    await page.getByRole('link', { name: 'Buyurtmani kuzatish' }).click()
    await expect(page.getByText(`#${api.orders[0].short_code}`, { exact: true })).toBeVisible()
    await look(page, 'journey-orders')
  })

  await test.step('the account is deleted from the profile, and the phone keeps nothing of it', async () => {
    await settled(page)
    await page.getByRole('navigation').getByRole('link', { name: 'Profil' }).click()
    await page.getByRole('link', { name: /^Sozlamalar/ }).click()
    await page.getByRole('link', { name: "Hisobni o'chirish" }).click()
    await page.getByRole('checkbox').check()
    await settled(page)
    await page.getByRole('button', { name: 'Davom etish' }).click()
    await page.getByRole('textbox').fill('123456')
    await expect(page.getByRole('heading', { name: "So'rovingiz qabul qilindi" })).toBeVisible()
    expect(deletion.state).toMatchObject({ state: 'pending' })
    await settled(page)
    await page.getByRole('button', { name: 'Tushunarli' }).click()
    await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
    await expect.poll(() => session.holds()).toEqual({ session: false, values: [] })
  })

  expect(till.sent).toHaveLength(1)
  expect(outsideRequests).toEqual([])
})
