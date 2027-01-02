import { addDish, begin, button, CODE, expect, fixture, internet, PHOTO, press, test, uuidOf } from './fixtures'
import type { Page } from '@playwright/test'

test.use({ viewport: { width: 360, height: 740 } })
// The presses are as slow as a person's: fixtures.ts press()
test.slow()

const step = (page: Page, title: string) => expect(page.getByRole('heading', { name: title })).toBeVisible()
const DISHES = [['Osh', '45000'], ["Lag'mon", '38000'], ['Somsa', '9000']] as const

async function about(page: Page): Promise<void> {
  await button(page, 'Choyxona').click()
  await expect(page.getByText("Navoiy ko'chasi, 24")).toBeVisible()
  await page.getByLabel("Tashqi ko'rinishi rasmi").setInputFiles(PHOTO)
  await press(page, 'Davom etish')
}

async function consent(page: Page): Promise<void> {
  await page.getByLabel('Restoran egasining telefoni').fill('901234567')
  await press(page, 'Kod yuborish')
  await page.getByLabel('6 xonali kod').fill(CODE)
  await press(page, 'Tasdiqlash')
}

async function menu(page: Page): Promise<void> {
  await button(page, 'Taom yozish').click()
  for (const [name, price] of DISHES) await addDish(page, name, price)
  await button(page, 'Yopish').click()
  await expect(page.getByText('Menyuda 3 ta taom')).toBeVisible()
  await press(page, 'Davom etish')
}

async function work(page: Page): Promise<void> {
  await button(page, /Buyurtma kimga keladi/).click()
  await button(page, "Restoran egasining o'zi").click()
  await page.waitForTimeout(750) // as press()
  await button(page, 'Tayyor').click()
}

test('from a name to a place that works', async ({ page, api }) => {
  const uuid = await begin(page)
  await about(page)
  await consent(page)
  await step(page, 'Birinchi taomni yozing')
  await menu(page)
  await work(page)
  await press(page, 'Tekshirishga yuborish')
  await expect(page.getByText('Choyxona Namuna yuborildi')).toBeVisible()

  const place = api.places.get(uuid)
  expect(place).toMatchObject({ name: 'Choyxona Namuna', kind: 'teahouse', address: "Navoiy ko'chasi, 24", lat: 41.2761, owner_phone: '+998901234567', step: 'in_review', district: { name: 'Chilonzor tumani' } })
  expect(place.menu.map(({ name, price }: { name: string; price: number }) => [name, String(Number(price))])).toEqual(DISHES.map((dish) => [...dish]))
  expect(place.work.staff).toMatchObject({ self: true })
  expect(api.sent('POST', /\/photo$/)).toHaveLength(1)
  for (const once of [/\/consent$/, /\/submit$/]) expect(api.sent('POST', once)[0].key).toBeTruthy()

  // The office says yes; the agent goes there
  const ready = fixture('agents.place.approved').response.data
  Object.assign(place, { step: 'approved', step_label: "Tekshiruvdan o'tdi", editable: false, checks: ready.checks })
  await page.goto(`/agents/joylar/${uuid}`)
  await page.getByRole('link', { name: 'Joyni ochish' }).click()
  await page.getByRole('checkbox', { name: "Xodim qabul qilishni o'rgandi" }).click()
  await expect(page.getByRole('checkbox')).toBeChecked()
  await page.getByLabel('QR stend rasmi').setInputFiles(PHOTO)
  await press(page, 'Sinov buyurtma yuborish')
  await expect(page.getByText('Xodim qabul qilishini kutyapmiz')).toBeVisible()
  api.acceptTest(uuid)
  await press(page, 'Joyni ochish')
  await expect(page.getByText("Endi mijozlarga ko'rinadi")).toBeVisible()
  expect(api.places.get(uuid).step).toBe('open')
})

test('what is typed outlives the app being closed, and no internet stops only the code', async ({ page, api }) => {
  const uuid = await begin(page)
  await button(page, 'Kafe').click()
  await expect(page.getByText("Navoiy ko'chasi, 24")).toBeVisible()
  await expect.poll(() => api.places.get(uuid)?.version).toBeGreaterThan(0)

  await internet(page, api, false)
  await expect(page.getByText("Internet yo'q.")).toBeVisible()
  await page.getByLabel('Restoran egasining ismi').fill('Karim aka')
  await page.getByLabel("Tashqi ko'rinishi rasmi").setInputFiles(PHOTO)
  await press(page, 'Davom etish')
  await page.getByLabel('Restoran egasining telefoni').fill('901234567')
  await expect(page.getByTestId('bottom-dock').getByRole('button')).toBeDisabled()
  await button(page, "Internet kelguncha menyuni to'ldirish").click()
  await button(page, 'Taom yozish').click()
  await addDish(page, 'Osh', '45000')
  // A dish half written, and the app is closed
  await page.getByRole('dialog').getByLabel('Nomi').fill('Chala yozilgan')
  await page.waitForTimeout(400)
  expect(api.places.get(uuid).menu).toEqual([])

  await internet(page, api, true)
  await page.reload()
  await expect(page.getByRole('dialog').getByLabel('Nomi')).toHaveValue('Chala yozilgan')
  await expect.poll(() => api.places.get(uuid).menu.length).toBe(1)
  await expect.poll(() => api.places.get(uuid).owner_name).toBe('Karim aka')
  await expect.poll(() => api.sent('POST', /\/photo$/).length).toBe(1)
  expect(api.places.get(uuid).owner_phone).toBe('+998901234567')
})

test('sent without internet, it goes by itself when the internet is back', async ({ page, api }) => {
  const uuid = await begin(page)
  await about(page)
  await consent(page)
  await menu(page)
  await work(page)
  await expect.poll(() => api.places.get(uuid).work?.staff).toBeTruthy()
  await internet(page, api, false)
  await expect(page.getByText("Internet yo'q.")).toBeVisible()
  await press(page, 'Tekshirishga yuborish')
  await expect(page.getByText('Choyxona Namuna saqlandi')).toBeVisible()
  await expect(page.getByText('Internet kelganda yuboriladi.')).toBeVisible()
  expect(api.places.get(uuid).step).toBe('agreed')

  await internet(page, api, true)
  await expect(page.getByText('Choyxona Namuna yuborildi')).toBeVisible()
  expect(api.places.get(uuid).step).toBe('in_review')
  expect(api.sent('POST', /\/submit$/)).toHaveLength(1)
})

test('another agent was first: it is said, and what is typed stays', async ({ page, api }) => {
  const uuid = await begin(page)
  await about(page)
  await page.getByLabel('Restoran egasining telefoni').fill('901234567')
  api.next.set('POST /places/:uuid/consent/send', 'agents.consent_send.409.phone_reserved')
  await press(page, 'Kod yuborish')
  await expect(page.getByRole('alert')).toContainText('Bu restoran egasi boshqa agentga rozilik bergan.')
  await expect(page.getByLabel('Restoran egasining telefoni')).toHaveValue('90 123 45 67')
  await press(page, 'Kod yuborish')
  await page.getByLabel('6 xonali kod').fill(CODE)
  api.next.set('POST /places/:uuid/consent', 'agents.consent.409.phone_reserved')
  await press(page, 'Tasdiqlash')
  await expect(page.getByRole('alert')).toContainText('Bu restoran egasi boshqa agentga rozilik bergan.')
  expect(api.places.get(uuid).name).toBe('Choyxona Namuna')
})

test('another phone changed the place: both changes are kept', async ({ page, api }) => {
  const uuid = uuidOf(1)
  await page.goto(`/agents/joylar/${uuid}/1`)
  await expect(page.getByLabel('Joyning nomi')).toBeVisible()
  const place = api.places.get(uuid)
  Object.assign(place, { version: place.version + 1, owner_name: 'Olim aka' })
  await page.getByLabel('Joyning nomi').fill('Yangi nom')
  await expect.poll(() => api.places.get(uuid).name).toBe('Yangi nom')
  await expect(page.getByLabel('Restoran egasining ismi')).toHaveValue('Olim aka')
  expect(api.places.get(uuid).owner_name).toBe('Olim aka')
})

test('returned by the office: the reason stands above every step until it is sent again', async ({ page, api }) => {
  const uuid = uuidOf(5)
  const { return_reason: reason } = api.places.get(uuid)
  await page.goto('/agents/')
  await page.getByText(/^Qaytarildi: /).click()
  await expect(page.getByText(reason)).toBeVisible()
  for (const at of [1, 2, 3, 4]) {
    await page.goto(`/agents/joylar/${uuid}/${at}`)
    await expect(page.getByText(reason)).toBeVisible()
  }
  await press(page, 'Tekshirishga yuborish')
  await expect(page.getByText('yuborildi', { exact: false }).first()).toBeVisible()
  expect(api.places.get(uuid).step).toBe('in_review')
})

test('the test order was not accepted in time: it can be sent again', async ({ page, api }) => {
  const uuid = uuidOf(6)
  await page.goto(`/agents/joylar/${uuid}/ochish`)
  api.next.set('POST /places/:uuid/test-order', 'agents.test_order.409.store_closed_now')
  await press(page, 'Sinov buyurtma yuborish')
  await expect(page.getByRole('alert')).toContainText('ish vaqtida yuboring')
  await press(page, 'Sinov buyurtma yuborish')
  await expect(page.getByText('kutyapmiz')).toBeVisible()
  api.places.get(uuid).checks.test_order = { state: 'not_accepted', expires_at: null, passed_at: null }
  await press(page, 'Sinovni qayta yuborish')
  await expect(page.getByText('kutyapmiz')).toBeVisible()
  expect(api.sent('POST', /\/test-order$/)).toHaveLength(3)
})
