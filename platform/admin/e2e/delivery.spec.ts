import type { Page } from '@playwright/test'
import { expect, NEXT_CODE, openSignedIn, setSessionCookie, test, VALID_CODE } from './fixtures'
import { lastWeek } from './fake/delivery'

// PHASE8 2D Yetkazish: a whole week of RIZQIM's own couriers. A courier is added and let in, a zone is drawn and priced, the courier
// carries orders, one person makes the week's list, another approves it, and the courier is marked as paid.

async function confirmStepUp(page: Page, code = VALID_CODE) {
  const stepUp = page.getByRole('alertdialog', { name: 'Amalni tasdiqlang' })
  await stepUp.getByLabel('6 xonali kod').fill(code)
  await stepUp.getByRole('button', { name: 'Tasdiqlash' }).click()
}

test('a week: a courier, a zone with its prices, deliveries, the list, a second person, paid', async ({ page, api, context, signIn }) => {
  api.delivery.enabled = true
  api.delivery.addCourier({ name: 'Sherzod Umarov', phone: '+998935550011', state: 'approved', onShift: true })
  api.delivery.counts = { orders: 14, courier: 11, restaurant: 2, searching: 1 }
  await openSignedIn(page, signIn, '/today')
  await page.getByRole('link', { name: 'Yetkazish' }).click()
  await expect(page.getByRole('heading', { name: 'Yetkazish', level: 1 })).toBeVisible()
  await expect(page.getByText('Sherzod Umarov')).toBeVisible()

  // The courier: phone and name, then let in
  await page.getByRole('tab', { name: 'Kuryerlar' }).click()
  await page.getByRole('button', { name: "Kuryer qo'shish" }).click()
  const add = page.getByRole('dialog', { name: "Kuryer qo'shish" })
  await add.getByLabel('Ism familiya').fill('Bekzod Aliyev')
  await add.getByLabel('Telefon').fill('+998 90 123 45 67')
  await add.getByRole('button', { name: "Kuryer qo'shish" }).click()
  await confirmStepUp(page)
  const card = page.getByRole('dialog', { name: 'Bekzod Aliyev' })
  await card.getByRole('button', { name: 'Ishga ruxsat berish' }).click()
  await expect(card.getByText('Ishlayapti')).toBeVisible()

  // The name was written wrong
  await card.getByRole('button', { name: "Ism va telefonni o'zgartirish" }).click()
  const edit = page.getByRole('dialog', { name: "Ism va telefonni o'zgartirish" })
  await edit.getByLabel('Ism familiya').fill('Bekzod Valiyev')
  await edit.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page.getByRole('dialog', { name: 'Bekzod Valiyev' })).toBeVisible()
  await page.getByRole('dialog', { name: 'Bekzod Valiyev' }).getByRole('button', { name: "Ism va telefonni o'zgartirish" }).click()
  await edit.getByLabel('Ism familiya').fill('Bekzod Aliyev')
  await edit.getByRole('button', { name: 'Saqlash' }).click()
  await expect(card).toBeVisible()
  await card.getByRole('button', { name: 'Yopish' }).click()

  // The zone: three points on the map, a name, the prices with their example, then open
  await page.getByRole('tab', { name: 'Hudud va tarif' }).click()
  await page.getByRole('button', { name: "Hudud qo'shish" }).click()
  await page.getByLabel('Hudud nomi').fill('Chilonzor')
  const map = page.locator('.leaflet-container')
  for (const position of [{ x: 200, y: 120 }, { x: 420, y: 160 }, { x: 300, y: 360 }]) await map.click({ position })
  await page.getByRole('button', { name: "Chizib bo'ldim" }).click()
  await page.getByRole('button', { name: 'Saqlash', exact: true }).click()
  await expect(page.getByText("Narxi yo'q")).toBeVisible()
  const prices = page.getByRole('form', { name: 'Narxlar' })
  await prices.getByLabel("Asosiy narx, so'm").fill('13500')
  await prices.getByLabel('Asosiy narxga kiradi, km').fill('2')
  await prices.getByLabel("Keyingi har km, so'm").fill('2500')
  await prices.getByLabel("Eng ko'p narx, so'm").fill('31500')
  await expect(page.getByTestId('tariff-example')).toContainText(/3,5 km\. Mijoz 17\s500\sso'm to'laydi, kuryer 14\s875\sso'm oladi/)
  await prices.getByRole('button', { name: 'Narxlarni saqlash' }).click()
  await page.getByRole('switch', { name: 'Chilonzor: ochiq' }).click()
  await expect(page.getByRole('switch', { name: 'Chilonzor: ochiq' })).toBeChecked()
  expect(api.delivery.zones[0]).toMatchObject({ is_open: true, geometry: { type: 'Polygon' } })

  // Works there, and carried two orders last week
  await page.getByRole('tab', { name: 'Kuryerlar' }).click()
  await page.getByRole('button', { name: /Bekzod Aliyev/ }).click()
  await card.getByLabel('Ishlaydigan hududi').selectOption('Chilonzor')
  await expect.poll(() => api.delivery.couriers[1]?.zoneId).toBe(api.delivery.zones[0]!.id)
  const bekzod = api.delivery.couriers[1]!.id
  api.delivery.deliver(bekzod, 14_875)
  api.delivery.deliver(bekzod, 11_475.5)
  await card.getByLabel('Sanadan').fill(lastWeek().from)
  await expect(card.getByText("Jami to'lanmagan pul").locator('xpath=following-sibling::*')).toHaveText(/26\s350,50\sso'm/)
  await card.getByRole('button', { name: 'Yopish' }).click()
  await page.reload()
  await expect(page.getByRole('button', { name: /Bekzod Aliyev/ })).toContainText('Chilonzor')

  // One person makes the list and cannot approve it
  await page.getByRole('tab', { name: "To'lovlar" }).click()
  await expect(page.getByText(/1 kuryerga 26\s350,50\sso'm/)).toBeVisible()
  await page.getByRole('button', { name: "Ro'yxat tuzish" }).click()
  const list = page.getByRole('dialog', { name: /uchun ro'yxat/ })
  await expect(list.getByText(/boshqa xodim tasdiqlaydi/)).toBeVisible()
  await expect(list.getByRole('button', { name: 'Tasdiqlash' })).toHaveCount(0)

  // Another opens it by the link of Bugun, approves, sends the money by hand and marks it
  api.addMember({ name: 'Nodira Moliya', email: 'nodira@rizqim.uz', platform_role: 'finance', twoFactor: true })
  await setSessionCookie(context, api.seedSession('nodira@rizqim.uz'))
  await page.goto(`/delivery?tab=payouts&list=${api.delivery.lists[0]!.id}`)
  await list.getByRole('button', { name: 'Tasdiqlash' }).click()
  await confirmStepUp(page, NEXT_CODE)
  await expect(list.getByText('Tasdiqladi: Nodira Moliya')).toBeVisible()
  await list.getByRole('button', { name: "Bekzod Aliyev: to'landi deb belgilash" }).click()
  const pay = page.getByRole('dialog', { name: /Bekzod Aliyev: 26\s350,50\sso'm/ })
  await pay.getByLabel("O'tkazma raqami").fill('88123')
  await pay.getByRole('button', { name: "To'landi" }).click()
  await expect(list.getByText(/Kartaga, № 88123 · Nodira Moliya/)).toBeVisible()
  await expect(list.getByRole('button', { name: /to'landi deb belgilash/ })).toHaveCount(0)
  const file = page.waitForEvent('download')
  await list.getByRole('button', { name: "Excel yuklab olish" }).click()
  expect((await file).suggestedFilename()).toBe('rizqim-kuryer-tolovlari.xlsx')
  await list.getByRole('button', { name: 'Yopish' }).click()
  await expect(page.getByText("1 / 1 kuryerga to'landi")).toBeVisible()
  // The link opened the list once: elsewhere and back again, it stays closed
  await page.getByRole('link', { name: 'Moliya' }).click()
  await expect(page.getByRole('heading', { name: 'Moliya', level: 1 })).toBeVisible()
  await page.goBack()
  await expect(page.getByText("1 / 1 kuryerga to'landi")).toBeVisible()
  await expect(list).toHaveCount(0)
  await expect(page.getByText("Bu haftaning ro'yxati tuzilgan")).toBeVisible()
})

test('switched off: no section, but what is owed can still be paid', async ({ page, api, signIn }) => {
  await openSignedIn(page, signIn, '/today')
  await expect(page.getByRole('link', { name: 'Moliya' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Yetkazish' })).toHaveCount(0)

  const courier = api.delivery.addCourier({ name: 'Bekzod Aliyev', phone: '+998901234567', state: 'approved' })
  api.delivery.deliver(courier.id, 14_450)
  await page.goto('/delivery')
  await expect(page.getByRole('tab')).toHaveText(["To'lovlar"])
  await expect(page.getByRole('button', { name: "Ro'yxat tuzish" })).toBeVisible()
})

test('the row of Bugun opens the list that waits for approval, once', async ({ page, api, signIn }) => {
  api.delivery.enabled = true
  const courier = api.delivery.addCourier({ name: 'Bekzod Aliyev', phone: '+998901234567', state: 'approved' })
  api.delivery.lists.push({ id: 7, state: 'pending', by: { id: 99, name: 'Nodira Moliya' }, decided: null, payouts: [{ id: 8, courierId: courier.id, tiyin: 1_445_000, deliveries: 1, paid: null }], createdAt: new Date().toISOString() })
  api.today.groups = [
    {
      kind: 'fleet_payout_approval', label: "Kuryerlarga to'lov", severity: 'warning', permission: 'admin.payouts.approve', count: 1,
      items: [{ kind: 'fleet_payout_approval', severity: 'warning', title: "Kuryerlarga to'lov", subtitle: "14 450 so'm", href: '/delivery?tab=payouts&list=7', since: new Date().toISOString(), store_id: null }],
    },
  ]
  await openSignedIn(page, signIn, '/today')
  await page.getByRole('link', { name: /Kuryerlarga to'lov/ }).click()
  const list = page.getByRole('dialog', { name: /uchun ro'yxat/ })
  await expect(list.getByRole('button', { name: 'Tasdiqlash' })).toBeVisible()
  await list.getByRole('button', { name: 'Yopish' }).click()
  await expect(list).toHaveCount(0)
  await page.getByRole('link', { name: 'Moliya' }).click()
  await expect(page.getByRole('heading', { name: 'Moliya', level: 1 })).toBeVisible()
  await page.goBack()
  await expect(page.getByText("0 / 1 kuryerga to'landi")).toBeVisible()
  await expect(list).toHaveCount(0)
})
