import { addLavashToCart, pause } from './cartFlow'
import { choosePickup, installTill, look, orderButton } from './checkoutFlow'
import { expect, installNetwork, installTelegram, test } from './fixtures'

// C1-W5: one press makes one order in the Mini App, whatever happens to the answer (docs/PHASE9_PLAN.md 3.3)
const accepted = 'Buyurtma qabul qilindi!'

test('the answer was lost after the order was made: it is found at once, there is one order', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  till.next = 'committed'
  await orderButton(page).click()

  await expect(page.getByRole('heading', { name: accepted })).toBeVisible()
  await expect(page.getByText(`#${api.orders[0].short_code}`)).toBeVisible()
  expect(api.orders).toHaveLength(1)
  expect(new Set([...till.sent, ...till.asked]).size).toBe(1)
})

test('two quick presses make one order', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  await orderButton(page).dblclick()
  await expect(page.getByRole('heading', { name: accepted })).toBeVisible()
  expect(till.sent).toHaveLength(1)
  expect(api.orders).toHaveLength(1)
})

test('two tabs with the same cart make one order', async ({ page, context, api, baseURL }) => {
  await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)

  const second = await context.newPage()
  await installTelegram(second)
  await installNetwork(second, api, new URL(baseURL ?? 'http://127.0.0.1').origin)
  await second.goto('/cart')
  await expect(second.getByText('Lavash', { exact: true })).toBeVisible()

  await orderButton(page).click()
  await expect(page.getByRole('heading', { name: accepted })).toBeVisible()
  // The other tab's cart is empty by itself: nothing is left to order there
  await expect(second.getByText('Lavash', { exact: true })).toHaveCount(0)
  await expect(orderButton(second)).toHaveCount(0)
  expect(api.orders).toHaveLength(1)
})

test('the order is late on its way: "not sent" is a promise, and it is refused when it comes', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  till.next = 'late'
  await orderButton(page).click()
  await expect(page.getByTestId('checkout-attempt')).toContainText('Buyurtma yuborilmagan')
  expect(api.orders).toHaveLength(0)

  await pause(page)
  await orderButton(page).click()
  await expect(page.getByRole('heading', { name: accepted })).toBeVisible()
  expect(till.arrive()).toMatchObject({ status: 409, body: { data: { reason: 'attempt_abandoned' } } })
  expect(api.orders).toHaveLength(1)
  expect(new Set(till.sent).size).toBe(2)
})

test('the server is still at it: the cart waits, and then shows that order', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  till.next = 'working'
  await orderButton(page).click()
  await expect(page.getByTestId('checkout-attempt')).toContainText('tekshiryapmiz')
  await expect.poll(() => till.asked.length).toBeGreaterThan(1)
  till.finish()
  await expect(page.getByRole('heading', { name: accepted })).toBeVisible()
  expect(api.orders).toHaveLength(1)
  expect(new Set([...till.sent, ...till.asked]).size).toBe(1)
})

test('an order found late that is over by now is not shown as just placed', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  let reachable = false
  await page.route('**/api/v1/checkout/attempts/*', (route) => (reachable ? route.fallback() : route.abort('connectionreset')))
  till.next = 'committed'
  await orderButton(page).click()
  await expect.poll(() => api.orders.length).toBe(1)
  await page.goto('/')
  api.orders[0].status = 'canceled'
  reachable = true
  await page.goto('/cart')
  await expect(page).toHaveURL(/\/orders$/)
  await expect(page.getByText('Oldingi buyurtmangiz yopilgan')).toBeVisible()
  expect(till.sent).toHaveLength(1)
})

test('nobody can say what became of it: after two checks a new order is offered, with a warning', async ({ page, api }) => {
  const till = await installTill(page, api)
  await addLavashToCart(page)
  await choosePickup(page)
  await page.route('**/api/v1/checkout/attempts/*', (route) => route.fulfill({ status: 503, json: { success: false, message: 'x' } }))
  till.next = 'lost'
  await orderButton(page).click()
  await page.getByRole('button', { name: 'OK' }).click()
  await page.goto('/cart')
  const anew = page.getByRole('button', { name: 'Baribir yangisini berish' })
  await expect(anew).toBeVisible()
  await look(page, 'tg-attempt-unsure')
  await anew.click()
  await page.getByRole('button', { name: 'Yangisini berish', exact: true }).click()
  await expect(anew).toHaveCount(0)
  await choosePickup(page)
  await orderButton(page).click()
  await expect(page.getByRole('heading', { name: accepted })).toBeVisible()
  expect(api.orders).toHaveLength(1)
  expect(new Set(till.sent).size).toBe(1)
})
