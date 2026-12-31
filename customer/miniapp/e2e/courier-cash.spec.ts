import type { Page } from '@playwright/test'
import { pause } from './cartFlow'
import { unreadable } from './catalogFlow'
import type { FakeApi } from './fakeApi'
import { expect, test } from './fixtures'

// Phase 7 (K2): the couriers' cash in the staff screens of the Mini App, on the narrowest phone. COURIER_SHOTS=<dir> also
// saves a screenshot of each.

const SARDOR = { id: 41, name: 'Sardor Aliyev' }
const JASUR = { id: 42, name: 'Jasur Tursunov' }
const WRITES = /^\/dispatch\/cash\//

async function look(page: Page, name: string): Promise<void> {
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), `${name} is wider than the screen`).toBe(true)
  for (const scheme of ['dark', 'light'] as const) {
    await page.emulateMedia({ colorScheme: scheme })
    expect.soft(await unreadable(page), `${name}, ${scheme}`).toEqual([])
    if (!process.env.COURIER_SHOTS) continue
    await page.screenshot({ path: `${process.env.COURIER_SHOTS}/cash-${name}-${scheme}.png`, fullPage: (await page.locator('[role=dialog], [role=alertdialog]').count()) === 0, animations: 'disabled' })
  }
}

const cashOrder = (total: string) => ({ method: 'cash', paid: false, cash_to_collect: total, total, delivery_fee: '0.00', due_at_pickup: '0.00' }) as const

// A store whose server keeps the cash, and an order that waits for its courier
function waitingOrder(api: FakeApi, courier: { id: number; name: string }, code: string, total = 85000) {
  Object.assign(api.couriers, { on: true, cash: true })
  api.couriers.onOrder = (uuid, status) => void (api.orders.find((one) => one.uuid === uuid)!.status = status)
  if (!api.couriers.couriers.some((one) => one.courier.id === courier.id)) api.couriers.addCourier(courier.id, courier.name)
  const order = api.addOrder({ status: 'courier_assigned', order_type: 'delivery', type: 'delivery', short_code: code, courier_id: courier.id, payment_method: 'cash', total_price: `${total}.00` })
  api.staff.extras[order.uuid] = { courier: { ...courier, phone: null } }
  const delivery = api.couriers.addFor(order, { state: 'accepted', held: false, courier, payment: { ...cashOrder(`${total}.00`) } })
  return { order, delivery }
}

test.use({ viewport: { width: 320, height: 640 } })

test('the courier pays in first, takes the food, and sees the account and the earnings', async ({ page, api }) => {
  const me = api.signInAs('courier')
  const { order } = waitingOrder(api, { id: me.id, name: me.name ?? '' }, 'N500')
  api.couriers.earnings = { total: '45000.00', deliveries: 3, cash_collected: '170000.00' }

  await page.goto('/courier')
  const card = page.getByRole('article', { name: /N500/ })
  const pickUp = page.getByRole('button', { name: /Yo'lga chiqdim/ })
  // A new device: the account is there from the first look on, and so is what the order takes
  await expect(page.getByTestId('own-cash')).toBeVisible()
  await expect(card).toContainText(/Avval 85\s000\sso'm to'lang/)

  await pickUp.click()
  const said = page.getByRole('alertdialog')
  await expect(said).toContainText(/Avval restoranga 85\s000\sso'm to'lang/)
  await look(page, 'courier-refused')
  await said.getByRole('button').click()
  expect(order.status).toBe('courier_assigned')
  await expect(card).toContainText(/Avval 85\s000\sso'm to'lang/)
  await expect(page.getByTestId('own-cash')).toContainText("Qarz yo'q")
  await expect(page.getByText(/^45\s000\sso'm$/)).toBeVisible()
  await look(page, 'courier-due')

  // Paid in at the store; known from the first look on, also after the app is opened again
  api.couriers.book(me.id, 'handover', '-85000.00')
  await page.reload()
  await expect(page.getByTestId('own-cash')).toContainText(/Oldindan to'lagansiz: 85\s000\sso'm/)
  await expect(card).not.toContainText("to'lang")
  await pickUp.click()
  await expect.poll(() => order.status).toBe('on_the_way')
  await pause(page)
  await page.getByRole('button', { name: /Yetkazib berdim/ }).click()
  await expect.poll(() => order.status).toBe('delivered')
  await expect(page.getByTestId('own-cash')).toContainText("Qarz yo'q")
  await page.getByRole('button', { name: 'Tarix' }).click()
  await expect(page.getByRole('list', { name: 'Tarix' }).getByRole('listitem')).toHaveCount(2)
  await look(page, 'courier-history')
})

test('the manager takes the money, sees who has paid, and hands the food over', async ({ page, api }) => {
  api.signInAs('manager')
  const { order } = waitingOrder(api, SARDOR, 'N501')
  await page.goto('/manager')
  const card = page.getByRole('article', { name: /N501/ })
  const handOver = card.getByRole('button', { name: /Yo'lga chiqdi/ })
  // A new device: who has to pay is there from the first look on
  await expect(card).toContainText(/Kuryer to'lashi kerak: 85\s000\sso'm/)
  await expect(page.getByRole('button', { name: 'Kuryerlar puli' })).toBeVisible()

  await handOver.click()
  const dialog = page.locator('[role=dialog], [role=alertdialog]')
  await expect(dialog).toContainText(/Kuryer avval 85\s000\sso'm to'lashi kerak/)
  await expect(card).toContainText(/Kuryer to'lashi kerak: 85\s000\sso'm/)
  await look(page, 'limit')
  await dialog.getByRole('button', { name: /^Pul olish: 85/ }).click()
  await expect(dialog.getByRole('textbox', { name: /Sanab olingan pul/ })).toHaveValue('85000')
  await look(page, 'receive')
  await dialog.getByRole('button', { name: 'Davom etish' }).click()
  await expect(dialog).toContainText(/Sardor Aliyevdan 85\s000\sso'm oldingizmi\?/)
  await look(page, 'receive-ask')
  await dialog.getByRole('button', { name: 'Ha', exact: true }).dblclick()
  await expect(dialog).toContainText('Pul yozildi')
  await dialog.getByRole('button', { name: 'Yopish' }).click()
  expect(api.couriers.account(SARDOR.id).balance).toBe(-85_000_00)
  expect(api.calls.filter((call) => call.method === 'POST' && WRITES.test(call.path))).toHaveLength(1)
  await expect(card).toContainText("Kuryer to'lagan ✔")
  await look(page, 'paid')
  await handOver.click()
  await expect.poll(() => order.status).toBe('on_the_way')
})

test('the page of the couriers’ cash: pay back, write off, charge, history, issues', async ({ page, api }) => {
  api.signInAs('owner')
  waitingOrder(api, SARDOR, 'N502')
  api.couriers.addCourier(JASUR.id, JASUR.name)
  api.couriers.book(JASUR.id, 'collected', '60000.00')
  await page.goto('/manager')
  const dialog = page.locator('[role=dialog], [role=alertdialog]')
  await page.getByRole('button', { name: 'Kuryerlar puli' }).click()

  const jasur = page.getByRole('article', { name: JASUR.name })
  await expect(page.getByRole('article', { name: SARDOR.name })).toContainText('N502')
  await expect(jasur).toContainText(/Restoranga qarzi 60\s000\sso'm/)
  await look(page, 'page')
  const act = async (action: string, amount: string, reason: string, answer: RegExp) => {
    await jasur.getByRole('button', { name: `${JASUR.name}: ${action}` }).click()
    await dialog.getByRole('textbox', { name: /so'm/ }).fill(amount)
    await dialog.getByRole('textbox', { name: 'Sababi' }).fill(reason)
    await look(page, action === 'Qarz yozish' ? 'charge' : 'shortage')
    await dialog.getByRole('button', { name: 'Davom etish' }).click()
    await dialog.getByRole('button', { name: 'Ha', exact: true }).click()
    await expect(jasur).toContainText(answer)
    await expect(dialog).toHaveCount(0)
  }
  // More than is owed: said before anything is sent
  await jasur.getByRole('button', { name: `${JASUR.name}: Qarzdan kechish` }).click()
  await dialog.getByRole('textbox', { name: /so'm/ }).fill('60001')
  await dialog.getByRole('button', { name: 'Davom etish' }).click()
  await expect(dialog.getByRole('alert')).toHaveCount(2)
  await dialog.getByRole('button', { name: 'Yopish' }).click()

  await act('Qarzdan kechish', '10000', 'Egasi qarori', /Restoranga qarzi 50\s000\sso'm/)
  await act('Qarz yozish', '40 000', "Ovqat yo'qoldi", /Restoranga qarzi 90\s000\sso'm/)
  await jasur.getByRole('button', { name: 'Tarix' }).click()
  await expect(page.getByRole('list', { name: `${JASUR.name}: pul tarixi` }).getByRole('listitem')).toHaveCount(3)
  await expect(jasur).toContainText('Egasi qarori')
  await look(page, 'history')
})

test('a lost answer: the same movement goes again and is written once', async ({ page, api }) => {
  api.signInAs('manager')
  waitingOrder(api, SARDOR, 'N503')
  await page.goto('/manager')
  await page.getByRole('article', { name: /N503/ }).getByRole('button', { name: /Yo'lga chiqdi/ }).click()
  const dialog = page.locator('[role=dialog], [role=alertdialog]')
  await dialog.getByRole('button', { name: /^Pul olish: 85/ }).click()
  await dialog.getByRole('button', { name: 'Davom etish' }).click()
  // The server writes it; the answer never arrives
  let lose = true
  await page.route('**/dispatch/cash/*/receive', async (route) => {
    if (!lose) return route.fallback()
    lose = false
    const request = route.request()
    api.handle('POST', `/dispatch/cash/${SARDOR.id}/receive`, {}, request.postDataJSON(), request.headers().authorization ?? null, request.headers()['idempotency-key'] ?? null)
    await route.abort()
  })
  await dialog.getByRole('button', { name: 'Ha', exact: true }).click()
  await expect(dialog.getByRole('alert')).toContainText('ikki marta yozilmaydi')
  await look(page, 'unanswered')
  // The app is closed and opened again: the dialog has nothing but that movement
  await page.reload()
  await page.getByRole('button', { name: 'Kuryerlar puli' }).click()
  await page.getByRole('button', { name: `${SARDOR.name}: Pul olish` }).click()
  await expect(dialog).toContainText(/85\s000\sso'm oldingizmi/)
  await expect(dialog).toContainText('ikki marta yozilmaydi')
  await dialog.getByRole('button', { name: 'Yana yuborish' }).click()
  await expect(dialog).toHaveCount(0)
  expect(api.couriers.account(SARDOR.id).balance).toBe(-85_000_00)
})

test('hands the food over unpaid after one more question, and calls food lost', async ({ page, api }) => {
  api.signInAs('manager')
  const { order, delivery } = waitingOrder(api, SARDOR, 'N504')
  await page.goto('/manager')
  await page.getByRole('button', { name: '#N504 buyurtmasi: batafsil' }).click()
  const card = page.getByTestId('order-delivery')
  await expect(card).toContainText(/Kuryer to'lashi kerak: 85\s000\sso'm/)
  await page.getByRole('button', { name: "Yo'lga chiqdi", exact: true }).click()
  const dialog = page.locator('[role=dialog], [role=alertdialog]')
  await dialog.getByRole('button', { name: "Pul olmasdan beraman" }).click()
  await expect(dialog).toContainText(/Ovqat 85\s000\sso'm olinmasdan beriladi/)
  await look(page, 'override')
  await dialog.getByRole('button', { name: "Pul olmasdan beraman" }).click()
  await expect.poll(() => order.status).toBe('on_the_way')
  await expect(dialog).toHaveCount(0)

  Object.assign(delivery, { state: 'canceled', version: delivery.version + 1, flags: { ...delivery.flags, return_pending: true } })
  Object.assign(order, { status: 'canceled' })
  await page.reload()
  await card.getByRole('button', { name: "Ovqat yo'qoldi" }).click()
  await expect(dialog).toContainText("kuryer hisobiga qarz bo'lib yoziladi")
  await dialog.getByRole('button', { name: "Ovqat yo'qoldi" }).click()
  await expect(dialog.getByRole('alert')).toBeVisible()
  await dialog.getByRole('textbox').fill("Yo'lda tushib ketgan")
  await look(page, 'lost')
  await dialog.getByRole('button', { name: "Ovqat yo'qoldi" }).click()
  await expect(card).toHaveCount(0)
  expect(api.couriers.account(SARDOR.id).balance).toBe(85_000_00)
})

test('somebody without the right sees what is due and no button for the money', async ({ page, api }) => {
  api.signInAs('manager')
  api.couriers.cashRight = false
  waitingOrder(api, SARDOR, 'N505')
  await page.goto('/manager')
  await page.getByRole('article', { name: /N505/ }).getByRole('button', { name: /Yo'lga chiqdi/ }).click()
  const dialog = page.locator('[role=dialog], [role=alertdialog]')
  await expect(dialog).toContainText("restoran egasini")
  await expect(dialog.getByRole('button')).toHaveCount(1)
  await dialog.getByRole('button', { name: 'Yopish' }).click()
  await expect(page.getByRole('button', { name: 'Kuryerlar puli' })).toHaveCount(0)
  expect(api.calls.filter((call) => call.path.startsWith('/dispatch/cash'))).toEqual([])
})

test('a server that keeps no cash: the screens are as before and ask nothing new', async ({ page, api }) => {
  api.signInAs('manager')
  const { order } = waitingOrder(api, SARDOR, 'N506')
  api.couriers.cash = false
  await page.goto('/manager')
  await page.getByRole('button', { name: '#N506 buyurtmasi: batafsil' }).click()
  await expect(page.getByTestId('order-delivery')).toBeVisible()
  await expect(page.getByTestId('order-delivery')).not.toContainText("to'la")
  await page.goBack()
  await page.getByRole('article', { name: /N506/ }).getByRole('button', { name: /Yo'lga chiqdi/ }).click()
  await expect.poll(() => order.status).toBe('on_the_way')
  await expect(page.getByRole('button', { name: 'Kuryerlar puli' })).toHaveCount(0)
  expect(api.calls.filter((call) => call.path.startsWith('/dispatch/cash') || call.path.startsWith('/courier/'))).toEqual([])
})

test('a store without the courier app: one question per launch, and the screens are as before', async ({ page, api }) => {
  api.signInAs('manager')
  const { order } = waitingOrder(api, SARDOR, 'N507')
  api.couriers.on = false
  const asked = () => api.calls.filter((call) => /^\/(dispatch|courier)\//.test(call.path)).map((call) => call.path)
  await page.goto('/manager')
  await page.getByRole('button', { name: '#N507 buyurtmasi: batafsil' }).click()
  await expect(page.getByRole('heading', { name: /N507/ })).toBeVisible()
  await page.goBack()
  await page.getByRole('article', { name: /N507/ }).getByRole('button', { name: /Yo'lga chiqdi/ }).click()
  await expect.poll(() => order.status).toBe('on_the_way')
  await expect(page.getByRole('button', { name: 'Kuryerlar puli' })).toHaveCount(0)
  expect(asked()).toEqual(['/dispatch/couriers/live'])
})

test('the manager sees who can be reached, and whose location is a fake', async ({ page, api }) => {
  api.signInAs('manager')
  Object.assign(api.couriers, { on: true, cash: true })
  api.couriers.addCourier(SARDOR.id, SARDOR.name, { last_seen_s: 12 })
  api.couriers.addCourier(43, 'Dilshod Karimov', { online: false, last_seen_s: 640 })
  api.couriers.addCourier(44, 'Aziz Rahimov', { last_seen_s: 8, mock_location: true })
  for (const id of [SARDOR.id, 43, 44]) api.couriers.book(id, 'collected', '85000.00')
  await page.goto('/manager/cash')
  await expect(page.getByRole('article', { name: SARDOR.name })).toContainText('Oxirgi aloqa: hozirgina')
  await expect(page.getByRole('article', { name: 'Dilshod Karimov' })).toContainText("Aloqa yo'q")
  await expect(page.getByRole('article', { name: 'Aziz Rahimov' })).toContainText('Soxta joylashuv yoqilgan')
  await look(page, 'contact')
})
