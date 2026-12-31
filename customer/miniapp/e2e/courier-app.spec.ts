import type { Page } from '@playwright/test'
import { unreadable } from './catalogFlow'
import { expect, test } from './fixtures'

// Phase 7 (K1): what the courier app adds to the Mini App: the delivery's decisions on the staff order screen, the customer's
// code on the courier's screen and on the customer's order. COURIER_SHOTS=<dir> also saves a screenshot of each.

const SARDOR = { id: 41, name: 'Sardor Aliyev' }
const JASUR = { id: 42, name: 'Jasur Tursunov' }

async function look(page: Page, name: string): Promise<void> {
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), `${name} is wider than the screen`).toBe(true)
  for (const scheme of ['dark', 'light'] as const) {
    await page.emulateMedia({ colorScheme: scheme })
    expect.soft(await unreadable(page), `${name}, ${scheme}`).toEqual([])
    if (!process.env.COURIER_SHOTS) continue
    await page.screenshot({ path: `${process.env.COURIER_SHOTS}/miniapp-${name}-${scheme}.png`, fullPage: (await page.locator('[role=dialog], [role=alertdialog]').count()) === 0, animations: 'disabled' })
  }
}

test.use({ viewport: { width: 360, height: 740 } })

test('a manager decides about a failed delivery on the order screen', async ({ page, api }) => {
  api.signInAs('manager')
  const order = api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', short_code: 'D400', address: 'Chilonzor 9, 14-uy' })
  api.couriers.on = true
  api.couriers.addCourier(SARDOR.id, SARDOR.name)
  api.couriers.addCourier(JASUR.id, JASUR.name)
  api.couriers.onOrder = (uuid, status) => void (api.orders.find((one) => one.uuid === uuid)!.status = status)
  api.staff.extras[order.uuid] = { courier: { ...SARDOR, phone: null } }
  const delivery = api.couriers.addFor(order, { state: 'failed', courier: SARDOR, version: 6 })

  await page.goto('/manager')
  await page.getByRole('button', { name: '#D400 buyurtmasi: batafsil' }).click()
  const card = page.getByTestId('order-delivery')
  const delivered = page.getByRole('button', { name: 'Yetkazib berildi' })
  await expect(card).toContainText("Yetkazib bo'lmadi")
  await expect(card).toContainText("Mijoz yo'q yoki javob bermayapti")
  await expect(card).toContainText('Ovqat hali kuryerda')
  // The order's own next step waits until it is decided what happens to the delivery
  await expect(delivered).toHaveCount(0)
  await look(page, 'order')

  const dialog = page.getByRole('alertdialog')
  await card.getByRole('button', { name: 'Boshqa kuryerga berish' }).click()
  await dialog.getByRole('radio', { name: /Jasur Tursunov/ }).check()
  await look(page, 'reassign')
  await dialog.getByRole('button', { name: 'Boshqa kuryerga berish' }).click()
  await expect(card).toContainText("Bajarildi. Endi: Kuryer yo'lda.")
  await expect(card).toContainText('Ovqatni hozir ushlab turgan: Sardor Aliyev')
  await expect(delivered).toBeVisible()

  // Jasur could not deliver it either
  Object.assign(delivery, { state: 'failed', version: 8, handover: null, flags: { ...delivery.flags, handover_pending: false }, fail: { reason: 'refused', note: null, failed_at: new Date().toISOString(), can_return_at: new Date().toISOString() } })
  await page.reload()
  await card.getByRole('button', { name: 'Buyurtmani bekor qilish' }).click()
  await expect(dialog).toContainText('Mijozning puli')
  await look(page, 'cancel')
  await dialog.getByRole('button', { name: 'Buyurtmani bekor qilish' }).click()
  await expect(card).toContainText('Bajarildi. Endi: Bekor qilindi.')
  await card.getByRole('button', { name: 'Ovqat qaytdi' }).click()
  await dialog.getByRole('button', { name: 'Ovqat qaytdi' }).click()
  await expect(card).toHaveCount(0)
  expect(delivery.held).toBe(false)
  expect(order.status).toBe('canceled')
  const writes = api.calls.filter((call) => call.method === 'POST' && call.path.startsWith('/dispatch/'))
  expect(writes.map((call) => [call.status, call.body?.version])).toEqual([[200, 6], [200, 8], [200, 9]])
  expect(new Set(writes.map((call) => call.idempotencyKey)).size).toBe(3)
})

test('a manager who carries the order closes it with the code, from the list and from the order', async ({ page, api }) => {
  const me = api.signInAs('manager')
  api.couriers.on = true
  const mine = ['D406', 'D407'].map((short_code) => {
    const order = api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', short_code, courier_id: me.id })
    api.couriers.codes[order.uuid] = '4821'
    api.staff.extras[order.uuid] = { courier: { id: me.id, name: me.name, phone: null } }
    api.couriers.addFor(order, { state: 'picked_up', confirmation: 'code', courier: { id: me.id, name: me.name ?? '' } })
    return order
  })
  const enter = async (code: string) => {
    const dialog = page.getByRole('dialog', { name: `#${code}: mijoz kodi` })
    await dialog.getByLabel('Kod').fill('4821')
    await look(page, 'own-code')
    await dialog.getByRole('button', { name: 'Topshirdim' }).click()
    await expect(dialog).toHaveCount(0)
  }

  await page.goto('/manager')
  await page.getByRole('article', { name: /D406/ }).getByRole('button', { name: /Yetkazib berildi/ }).click()
  await enter('D406')
  await expect(page.getByRole('article', { name: /D406/ }).getByRole('button', { name: /Yetkazib berildi/ })).toHaveCount(0)

  await page.getByRole('button', { name: '#D407 buyurtmasi: batafsil' }).click()
  await expect(page.getByTestId('order-delivery').getByRole('button', { name: 'Boshqa kuryerga berish' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Kodsiz tasdiqlash' })).toHaveCount(0)
  await page.getByRole('button', { name: 'Yetkazib berildi' }).click()
  await enter('D407')
  await expect(page.getByRole('button', { name: 'Yetkazib berildi' })).toHaveCount(0)
  expect(mine.map((order) => order.status)).toEqual(['delivered', 'delivered'])
})

test('a manager is told where the food and the money are before an order with a courier is cancelled', async ({ page, api }) => {
  api.signInAs('manager')
  api.couriers.on = true
  const order = api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', short_code: 'D408' })
  api.staff.extras[order.uuid] = { courier: { ...SARDOR, phone: null } }
  const delivery = api.couriers.addFor(order, { state: 'picked_up', courier: SARDOR })
  await page.goto('/manager')
  await page.getByRole('button', { name: '#D408 buyurtmasi: batafsil' }).click()
  await page.getByRole('button', { name: 'Bekor qilish', exact: true }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog).toContainText('Ovqat hozir kuryerda (Sardor Aliyev)')
  await expect(dialog).toContainText('Mijozning puli')
  await look(page, 'cancel-order')
  await dialog.getByRole('radio').first().check()
  Object.assign(delivery, { state: 'canceled', flags: { ...delivery.flags, return_pending: true } })
  await dialog.getByRole('button', { name: 'Bekor qilish', exact: true }).click()
  await expect(dialog).toHaveCount(0)
  expect(order.status).toBe('canceled')
  // The food is still out: the screen keeps asking for it
  await expect(page.getByTestId('order-delivery').getByRole('button', { name: 'Ovqat qaytdi' })).toBeVisible()
})

test('without the courier app the order screen has nothing new', async ({ page, api }) => {
  api.signInAs('manager')
  api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', short_code: 'D401' })
  await page.goto('/manager')
  await page.getByRole('button', { name: '#D401 buyurtmasi: batafsil' }).click()
  await expect(page.getByRole('heading', { name: 'Buyurtma #D401' })).toBeVisible()
  await expect.poll(() => api.calls.filter((call) => call.path.startsWith('/dispatch/')).map((call) => call.status)).toEqual([403])
  await expect(page.getByRole('heading', { name: 'Yetkazish', exact: true })).toHaveCount(0)
  await expect(page.getByRole('button', { name: 'Bekor qilish', exact: true })).toHaveCount(0)
  expect(api.callsTo('GET', '/me/permissions')).toHaveLength(0)
})

test('the courier hands the order over with the code the customer reads out', async ({ page, api }) => {
  const courier = api.signInAs('courier')
  const order = api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', courier_id: courier.id, short_code: 'D402' })
  api.couriers.on = true
  api.couriers.codes[order.uuid] = '4821'

  await page.goto('/courier')
  await page.getByRole('button', { name: /Yetkazib berdim/ }).click()
  const dialog = page.getByRole('dialog', { name: '#D402: mijoz kodi' })
  await expect(dialog.getByLabel('Kod')).toBeFocused()
  await dialog.getByLabel('Kod').fill('1234')
  await dialog.getByRole('button', { name: 'Topshirdim' }).click()
  await expect(dialog.getByRole('alert')).toHaveText("Kod noto'g'ri. Yana 4 marta urinish mumkin.")
  await look(page, 'code')
  expect(order.status).toBe('on_the_way')
  await dialog.getByLabel('Kod').fill('4821')
  await dialog.getByLabel('Kod').press('Enter')
  await expect(page.getByRole('button', { name: /^Topshirilganlar \(1\)$/ })).toBeVisible()
  await expect(dialog).toHaveCount(0)
})

test('after five wrong codes the courier is sent to the store', async ({ page, api }) => {
  const courier = api.signInAs('courier')
  const order = api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', courier_id: courier.id, short_code: 'D403' })
  api.couriers.on = true
  api.couriers.codes[order.uuid] = '4821'
  await page.goto('/courier')
  await page.getByRole('button', { name: /Yetkazib berdim/ }).click()
  for (let left = 4; left >= 0; left--) {
    await page.getByRole('textbox', { name: 'Kod' }).fill('0000')
    await page.getByRole('button', { name: 'Topshirdim' }).click()
    if (left > 0) await expect(page.getByRole('alert').filter({ hasText: `Yana ${left} marta` })).toBeVisible()
  }
  await expect(page.getByRole('alertdialog')).toContainText("Restoranga qo'ng'iroq qiling")
  await look(page, 'locked')
})

test('the customer sees that the courier is on the way, with the code to tell', async ({ page, api }) => {
  api.addOrder({ status: 'on_the_way', order_type: 'delivery', type: 'delivery', short_code: 'D404', delivery_code: '4821' })
  api.addOrder({ status: 'preparing', order_type: 'delivery', type: 'delivery', short_code: 'D405', delivery_code: null })
  await page.goto('/orders')
  const block = page.getByTestId('order-courier')
  await expect(block).toHaveCount(1)
  // Said in big words on that order's card, and the code under them, a box for each digit
  const card = page.getByTestId('order-card').filter({ hasText: '#D404' })
  await expect(card.getByRole('heading', { name: "Kuryeringiz yo'lda", level: 2 })).toBeVisible()
  await expect(card.getByTestId('order-courier')).toBeVisible()
  for (const digit of '4821') await expect(block.getByText(digit, { exact: true })).toBeVisible()
  // In order, and read out once, digit by digit
  await expect(block.getByRole('paragraph').first()).toMatchAriaSnapshot('- paragraph: 4 8 2 1')
  await expect(block.locator('[aria-hidden="true"]')).toHaveText('4821')
  await look(page, 'customer')
})
