import type { Page } from '@playwright/test'
import { unreadable } from './axe'
import { expect, openSignedIn, OWNER, test, type Account } from './fixtures'
import type { FakeBackend } from './fake/backend'
import { courierFixture } from './fake/couriers'

// "Kuryerlar" (Phase 7, K1): who is on shift, the deliveries and the decisions about them, issues, settings; and the warning
// before an order a courier has is cancelled. The server is held against the contract's fixtures (fake/couriers.ts).

const SARDOR = { id: 41, name: 'Sardor Aliyev' }
const JASUR = { id: 42, name: 'Jasur Tursunov' }

function seed(api: FakeBackend) {
  const { couriers } = api
  couriers.on = true
  couriers.addCourier(SARDOR.id, SARDOR.name)
  couriers.addCourier(JASUR.id, JASUR.name)
  couriers.addCourier(43, 'Bekzod Qodirov', { on_shift: false, online: false })
  return {
    away: couriers.addOrder({ order_code: 'YOLDA1', courier: SARDOR }),
    failed: couriers.addOrder({
      order_code: 'BORMA1',
      courier: SARDOR,
      state: 'failed',
      fail: { reason: 'absent', note: "Qo'ng'iroqqa javob bermadi", failed_at: new Date(Date.now() - 4 * 60_000).toISOString(), can_return_at: new Date(Date.now() + 16 * 60_000).toISOString() },
    }),
  }
}
const card = (page: Page, code: string) => page.getByTestId(`delivery-${code}`)
const manager = (over: Partial<Account>): Account => ({ ...OWNER, id: 8, name: 'Dilshod Menejer', role: 'manager', branchId: 1, branchName: 'Chilonzor', ...over })
const fits = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)

test('the page and its menu entry appear only in a store that uses the courier app', async ({ page, api, signIn, reverb }) => {
  void reverb
  await openSignedIn(page, signIn, '/orders')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await expect.poll(() => api.calls.some((call) => call.path.startsWith('/v1/dispatch/'))).toBe(true)
  const menu = page.getByRole('navigation', { name: 'Asosiy menyu' })
  await expect(menu.getByRole('link', { name: 'Kuryerlar' })).toHaveCount(0)
  // Somebody who kept the address
  await page.goto('/couriers')
  await expect(page.getByText('Kuryer ilovasi yoqilmagan')).toBeVisible()
  expect(api.callsTo('GET', '/v1/dispatch/deliveries')).toHaveLength(0)

  api.couriers.on = true
  await page.reload()
  await menu.getByRole('link', { name: 'Kuryerlar' }).click()
  await expect(page.getByText("Restoranda kuryer yo'q")).toBeVisible()
  await expect(page.getByText("Ochiq yetkazish yo'q")).toBeVisible()
})

test('an order goes to another courier, and a failed one is cancelled with the money said first', async ({ page, api, signIn, reverb }) => {
  void reverb
  const { away, failed } = seed(api)
  await openSignedIn(page, signIn, '/couriers')
  const shift = page.getByRole('list', { name: 'Smenadagi kuryerlar' })
  await expect(shift.getByRole('listitem')).toHaveCount(2)
  await expect(shift.getByRole('listitem').filter({ hasText: SARDOR.name })).toContainText("Qo'lida 2 ta buyurtma")

  await card(page, 'YOLDA1').getByRole('button', { name: 'Boshqa kuryerga berish' }).click()
  const dialog = page.getByRole('alertdialog')
  await expect(dialog).toContainText('Ovqat hozir kuryerda (Sardor Aliyev)')
  await dialog.getByRole('radio', { name: /Jasur Tursunov/ }).check()
  await dialog.getByRole('button', { name: 'Boshqa kuryerga berish' }).click()
  await expect(page.getByText("YOLDA1: bajarildi. Endi: Kuryer yo'lda.")).toBeVisible()
  await expect(card(page, 'YOLDA1')).toContainText('Ovqatni hozir ushlab turgan: Sardor Aliyev')
  await expect(card(page, 'YOLDA1')).toContainText('Yangi kuryer ovqatni hali olmadi')
  expect(away.delivery.courier).toEqual(JASUR)

  await card(page, 'BORMA1').getByRole('button', { name: 'Buyurtmani bekor qilish' }).click()
  await expect(dialog).toContainText('Mijozning puli')
  await expect(dialog).toContainText("qaytariladigan pul yo'q")
  expect(failed.delivery.state).toBe('failed')
  await dialog.getByRole('button', { name: 'Buyurtmani bekor qilish' }).click()
  // The order is over, its food is not: it stays at the top until somebody has it
  const held = page.getByRole('list', { name: 'Ovqat kuryerda qolgan' })
  await expect(held.getByTestId('delivery-BORMA1')).toContainText('Bekor qilindi')
  expect(failed.order.status).toBe('canceled')
  await held.getByRole('button', { name: 'Ovqat qaytdi' }).click()
  await dialog.getByLabel('Izoh (ixtiyoriy)').fill('Oshxonada')
  await dialog.getByRole('button', { name: 'Ovqat qaytdi' }).click()
  await expect(card(page, 'BORMA1')).toHaveCount(0)

  const writes = api.calls.filter((call) => call.method === 'POST' && call.path.startsWith('/v1/dispatch/'))
  expect(writes.map((call) => call.status)).toEqual([200, 200, 200])
  expect(writes.every((call) => typeof call.body?.version === 'number')).toBe(true)
  expect(new Set(writes.map((call) => call.idempotencyKey)).size).toBe(3)
})

test('a decision made on an old screen does nothing and says what changed; the page hears the change by itself', async ({ page, api, signIn, reverb }) => {
  const { away, failed } = seed(api)
  await openSignedIn(page, signIn, '/couriers', manager({}))
  await expect(card(page, 'BORMA1')).toBeVisible()
  await expect.poll(() => reverb.subscribed).toContain('private-branch.1')

  await card(page, 'BORMA1').getByRole('button', { name: 'Qayta olib borish' }).click()
  // Meanwhile somebody else cancelled it
  Object.assign(failed.delivery, { state: 'canceled', version: failed.delivery.version + 1, flags: { ...failed.delivery.flags, return_pending: true } })
  const dialog = page.getByRole('alertdialog')
  await dialog.getByRole('button', { name: 'Qayta olib borish' }).click()
  await expect(dialog.getByRole('alert')).toContainText("Buyurtma o'zgargan. Hech narsa qilinmadi")
  await expect(dialog.getByRole('alert')).toContainText("Holati: «Yetkazib bo'lmadi» edi, endi «Bekor qilindi».")
  await dialog.getByRole('button', { name: 'Yopish' }).last().click()
  await expect(card(page, 'BORMA1')).toContainText('Bekor qilindi')

  Object.assign(away.delivery, { state: 'at_customer', version: 9 })
  reverb.emit('private-branch.1', 'delivery.updated', { delivery: { uuid: away.delivery.uuid, state: 'at_customer', version: 9 } })
  await expect(card(page, 'YOLDA1')).toContainText('Kuryer mijoz oldida', { timeout: 8_000 })
})

test('each person sees only the decisions of their permissions', async ({ page, api, signIn, reverb }) => {
  void reverb
  seed(api)
  api.couriers.addIssue({ reason: 'order_canceled', decisions: ['cash_kept', 'cash_returned', 'dismiss'] })
  await openSignedIn(page, signIn, '/couriers', manager({ permissions: ['orders.view', 'orders.assign_courier'] }))
  await expect(card(page, 'BORMA1').getByRole('button', { name: 'Qayta olib borish' })).toBeVisible()
  await expect(card(page, 'BORMA1').getByRole('button', { name: 'Buyurtmani bekor qilish' })).toHaveCount(0)
  await expect(page.getByRole('tab')).toHaveCount(0)

  await page.context().clearCookies()
  await openSignedIn(page, signIn, '/couriers', manager({ id: 9, permissions: ['orders.view', 'orders.cancel'] }))
  await expect(page.getByText('Bekor qilingan buyurtma topshirilgan')).toBeVisible()
  await expect(page.getByTestId(/^delivery-/)).toHaveCount(0)
})

test('issues and settings are done with the keyboard', async ({ page, api, signIn, reverb }) => {
  void reverb
  seed(api)
  const issue = api.couriers.addIssue({ order_code: 'KECH01' })
  await openSignedIn(page, signIn, '/couriers')
  await page.getByRole('tab', { name: 'Hozir' }).focus()
  await page.keyboard.press('Tab')
  await page.keyboard.press('Enter')
  await expect(page.getByRole('tab', { name: 'Muammolar' })).toHaveAttribute('aria-selected', 'true')
  await page.getByRole('group', { name: 'KECH01: qaror' }).getByRole('button', { name: 'Yetkazildi deb belgilash' }).focus()
  await page.keyboard.press('Enter')
  const dialog = page.getByRole('alertdialog')
  await expect(dialog).toContainText('Buyurtma yetkazilgan deb yopiladi.')
  await dialog.getByRole('button', { name: 'Yetkazildi deb belgilash' }).press('Enter')
  await expect(page.getByText('KECH01: hal qilindi.')).toBeVisible()
  expect(issue.decision).toBe('mark_delivered')
  await page.getByRole('button', { name: 'Hal qilingan', exact: true }).press('Enter')
  await expect(page.getByText(/Yetkazildi deb belgilash\. Olim Egamov/)).toBeVisible()

  await page.getByRole('tab', { name: 'Sozlamalar' }).click()
  await page.getByRole('checkbox', { name: /Mijozdan kod so'raladi/ }).press('Space')
  await page.getByLabel('Kuryer eshik oldida kutadigan vaqt').fill('7')
  await page.keyboard.press('Enter')
  await expect(page.getByText('Sozlamalar saqlandi.')).toBeVisible()
  expect(api.callsTo('PUT', '/v1/dispatch/settings')[0].body).toEqual({ confirmation: 'code', fail_wait_s: 420 })
})

test('without a connection the page says so and a press is not lost', async ({ page, context, api, signIn, reverb }) => {
  void reverb
  const { away } = seed(api)
  away.delivery.state = 'accepted'
  await openSignedIn(page, signIn, '/couriers')
  await card(page, 'YOLDA1').getByRole('button', { name: 'Kuryer olib ketdi' }).click()
  await context.setOffline(true)
  await expect(page.getByText("Internet yo'q: ko'rsatilgan ma'lumot eski")).toBeVisible()
  const dialog = page.getByRole('alertdialog')
  await dialog.getByRole('button', { name: 'Kuryer olib ketdi' }).click()
  await expect(dialog.getByRole('alert')).toContainText('ish ikki marta bajarilmaydi')
  await context.setOffline(false)
  await dialog.getByRole('button', { name: 'Kuryer olib ketdi' }).click()
  await expect(page.getByText("YOLDA1: bajarildi. Endi: Kuryer yo'lda.")).toBeVisible()
  expect(away.delivery.version).toBe(4)
})

test('cancelling an order on the board warns when a courier holds the food', async ({ page, api, signIn, reverb }) => {
  void reverb
  const { away } = seed(api)
  await openSignedIn(page, signIn, '/orders')
  await page.getByRole('article', { name: '#YOLDA1' }).getByRole('button').first().click()
  await page.getByRole('dialog').getByRole('button', { name: 'Bekor qilish' }).click()
  const dialog = page.getByRole('alertdialog')
  await expect(dialog).toContainText('Ovqat hozir kuryerda (Sardor Aliyev)')
  await expect(dialog).toContainText("qaytariladigan pul yo'q")
  expect(await unreadable(page)).toEqual([])
  if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/panel-cancel.png` })
  await dialog.getByRole('radio').first().check()
  await dialog.getByRole('button', { name: 'Bekor qilish' }).last().click()
  await expect.poll(() => away.order.status).toBe('canceled')
})

for (const { width, theme } of [
  { width: 1360, theme: 'light' },
  { width: 360, theme: 'dark' },
] as const) {
  test(`a store that follows its couriers: who can be reached, a fake location and the map, ${width} px, ${theme}`, async ({ page, api, signIn, reverb }) => {
    void reverb
    seed(api)
    // The contract's tracked store
    const tracked = courierFixture('dispatch.couriers_live.tracking').response.data as unknown as typeof api.couriers.couriers
    api.couriers.couriers = [...tracked, { ...tracked[0]!, courier: { id: 46, name: 'Olim Saidov' }, active_deliveries: 1, position: { lat: 41.291, lng: 69.222, age_s: 20 } }]
    await page.setViewportSize({ width, height: 900 })
    await page.emulateMedia({ colorScheme: theme })
    await openSignedIn(page, signIn, '/couriers')
    const one = (name: string) => page.getByRole('list', { name: 'Smenadagi kuryerlar' }).getByRole('listitem').filter({ hasText: name })
    await expect(one('Dilshod Karimov')).toContainText("Aloqa yo'q")
    await expect(one('Dilshod Karimov')).toContainText('Oxirgi aloqa: 10 daqiqa oldin')
    await expect(one('Aziz Rahimov')).toContainText('Soxta joylashuv yoqilgan')
    await expect(one('Bekzod Umarov')).toContainText('Aloqada')
    const map = page.getByRole('region', { name: 'Kuryerlar xaritada' })
    await expect(map.locator('path.rz-courier')).toHaveCount(2)
    for (const name of ['Sardor Aliyev', 'Olim Saidov']) await expect(map.locator('.leaflet-tooltip', { hasText: name })).toBeVisible()
    await expect(map.getByRole('button', { name: 'Kattalashtirish' })).toBeVisible()
    expect(await fits(page)).toBe(true)
    expect(await unreadable(page)).toEqual([])
    if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/panel-tracked-${width}-${theme}.png`, fullPage: true, animations: 'disabled' })
  })
}

test('with letters twice as large a delivery still has room for its text', async ({ page, api, signIn, reverb }) => {
  void reverb
  seed(api)
  await page.setViewportSize({ width: 360, height: 900 })
  await openSignedIn(page, signIn, '/couriers')
  await page.addStyleTag({ content: 'html { font-size: 200% }' })
  const line = card(page, 'YOLDA1').locator('dl > div').first()
  const [label, text] = [await line.locator('dt').boundingBox(), await line.locator('dd').boundingBox()]
  expect(text!.y).toBeGreaterThanOrEqual(label!.y + label!.height - 1)
  if (process.env.SHOTS) await card(page, 'YOLDA1').screenshot({ path: `${process.env.SHOTS}/panel-large-text.png` })
})

for (const { width, theme } of [
  { width: 1360, theme: 'light' },
  { width: 360, theme: 'light' },
  { width: 360, theme: 'dark' },
] as const) {
  test(`every part fits and reads at ${width} px, ${theme}`, async ({ page, api, signIn, reverb }) => {
    void reverb
    seed(api)
    api.couriers.addDelivery({ order_code: 'QAYTAR1', state: 'canceled', courier: JASUR, flags: { disputed: false, far_from_dropoff: false, handover_pending: false, return_pending: true, unpaid_online: false } })
    api.couriers.addDelivery({ order_code: 'BOSH01', state: 'released', courier: null })
    api.couriers.addIssue({ reason: 'order_canceled', order_code: 'MUAMMO1', decisions: ['cash_kept', 'cash_returned', 'dismiss'] })
    // A store whose couriers are tracked: the settings with the two switches of the location
    api.couriers.settings = courierFixture('dispatch.settings.tracking').response.data as unknown as typeof api.couriers.settings
    await page.setViewportSize({ width, height: 900 })
    await page.emulateMedia({ colorScheme: theme })
    await openSignedIn(page, signIn, '/couriers')
    const shot = async (name: string) => {
      expect(await fits(page), `${name} is wider than the screen`).toBe(true)
      expect(await unreadable(page), name).toEqual([])
      // For somebody to look at: a dialog as it stands on the screen, a page whole
      if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/panel-${name}-${width}-${theme}.png`, fullPage: (await page.getByRole('alertdialog').count()) === 0, animations: 'disabled' })
    }
    await expect(card(page, 'QAYTAR1')).toBeVisible()
    await shot('now')
    await card(page, 'BORMA1').getByRole('button', { name: 'Buyurtmani bekor qilish' }).click()
    await shot('cancel')
    await page.keyboard.press('Escape')
    await card(page, 'BOSH01').getByRole('button', { name: 'Kuryer tanlash' }).click()
    await expect(page.getByRole('radio')).toHaveCount(3)
    await shot('choose')
    await page.keyboard.press('Escape')
    await page.getByRole('tab', { name: 'Muammolar' }).click()
    await expect(page.getByText('MUAMMO1')).toBeVisible()
    await shot('issues')
    await page.getByRole('tab', { name: 'Sozlamalar' }).click()
    await expect(page.getByRole('button', { name: 'Saqlash' })).toBeVisible()
    await expect(page.getByRole('checkbox', { name: /^Joylashuvsiz smena boshlanmaydi/ })).toBeVisible()
    await shot('settings')
  })
}
