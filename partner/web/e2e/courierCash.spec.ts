import type { Page } from '@playwright/test'
import { unreadable } from './axe'
import { expect, openSignedIn, OWNER, test, type Account } from './fixtures'
import type { FakeBackend } from './fake/backend'

// The couriers' money on "Kuryerlar" (Phase 7, K2): paying in before the pickup, the limit, a debt taken, paid back or written
// off, an order paid by transfer, lost food. The server's shapes and refusals are the contract's fixtures (fake/courierCash.ts).

const SARDOR = { id: 41, name: 'Sardor Aliyev' }
const BOSS: Account = { ...OWNER, permissions: [...OWNER.permissions, 'courier_cash.manage'] }
const NO_FLAGS = { disputed: false, far_from_dropoff: false, handover_pending: false, return_pending: false, unpaid_online: false }

function seed(api: FakeBackend) {
  const { couriers } = api
  const { money: cash } = couriers
  couriers.on = true
  couriers.addCourier(SARDOR.id, SARDOR.name)
  const sardor = cash.addAccount(SARDOR.id, SARDOR.name)
  const jasur = cash.addAccount(42, 'Jasur Tursunov', { limit: 200_000 })
  cash.book(jasur, 'fee_kept', -15_000, { order_code: 'ONLAYN1' })
  const bekzod = cash.addAccount(43, 'Bekzod Rahimov', { active: false })
  const waiting = couriers.addOrder({ order_code: 'NAQD01', courier: SARDOR, state: 'accepted' })
  return { cash, sardor, jasur, bekzod, waiting, due: Number(waiting.delivery.payment.cash_to_collect) }
}
const account = (page: Page, id: number) => page.getByTestId(`cash-${id}`)
const openMoney = (page: Page) => page.getByRole('tab', { name: 'Pul', exact: true }).click()
const fits = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)
const som = (value: number) => `${String(value).replace(/\B(?=(\d{3})+$)/g, ' ')} so'm`

for (const { width, theme } of [
  { width: 1360, theme: 'light' },
  { width: 360, theme: 'light' },
  { width: 360, theme: 'dark' },
] as const) {
  test(`the money of a day at ${width} px, ${theme}`, async ({ page, api, signIn, reverb }) => {
    void reverb
    const { cash, sardor, bekzod, waiting, due } = seed(api)
    cash.book(bekzod, 'collected', 60_000, { order_uuid: 'e5a1c0de-0000-4000-8000-000000000001', order_code: 'ESKI01' })
    cash.book(bekzod, 'something_new', 5_000)
    await page.setViewportSize({ width, height: 900 })
    await page.emulateMedia({ colorScheme: theme })
    await openSignedIn(page, signIn, '/couriers', BOSS)
    const dialog = page.getByRole('alertdialog')
    const shot = async (name: string) => {
      expect(await fits(page), `${name} is wider than the screen`).toBe(true)
      expect(await unreadable(page), name).toEqual([])
      if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/cash-${name}-${width}-${theme}.png`, fullPage: (await dialog.or(page.getByRole('dialog')).count()) === 0, animations: 'disabled' })
    }

    // The courier has not paid in for the order: the server says how much, and the food stays
    const card = page.getByTestId('delivery-NAQD01')
    await card.getByRole('button', { name: 'Kuryer olib ketdi' }).click()
    await dialog.getByRole('button', { name: 'Kuryer olib ketdi' }).click()
    await expect(dialog.getByRole('alert')).toContainText(`Kuryer avval ${som(due)} to'lashi kerak.`)
    await shot('limit')
    await dialog.getByRole('button', { name: 'Orqaga' }).click()
    expect(waiting.delivery.state).toBe('accepted')

    // The account is in use at the first try: the same press goes through later, once
    await openMoney(page)
    await expect(account(page, SARDOR.id)).toContainText(`NAQD01: ${som(due)}`)
    await expect(account(page, 43)).toContainText('Hozir ishlamaydi')
    await shot('balances')
    cash.busy = 1
    await account(page, SARDOR.id).getByRole('button', { name: 'Pul olish' }).click()
    await dialog.getByRole('button', { name: 'Pulni oldim' }).click()
    await expect(dialog.getByRole('alert')).toContainText('hech narsa yozilmadi')
    await shot('receive')
    await dialog.getByRole('button', { name: 'Pulni oldim' }).click()
    await expect(page.getByText(new RegExp(`^Sardor Aliyev: .* olindi`))).toBeVisible()
    const paid = api.callsTo('POST', `/v1/dispatch/cash/${SARDOR.id}/receive`)
    expect(paid.map((call) => call.status)).toEqual([409, 200])
    expect(new Set(paid.map((call) => call.idempotencyKey)).size).toBe(1)
    expect(sardor.balance).toBe(-due)
    await expect(account(page, SARDOR.id)).toContainText(`Restoran unga ${som(due)} berishi kerak`)

    // Paid in: the food leaves
    await page.getByRole('tab', { name: 'Hozir' }).click()
    await card.getByRole('button', { name: 'Kuryer olib ketdi' }).click()
    await dialog.getByRole('button', { name: 'Kuryer olib ketdi' }).click()
    await expect(page.getByText("NAQD01: bajarildi. Endi: Kuryer yo'lda.")).toBeVisible()

    // A former courier: an entry of an unknown kind, an order paid by transfer, the rest written off
    await openMoney(page)
    await account(page, 43).getByRole('button', { name: 'Tarix' }).click()
    await expect(page.getByRole('dialog')).toContainText('Boshqa yozuv')
    await shot('history')
    await page.getByRole('button', { name: "ESKI01: naqd emas, o'tkazma ekan" }).click()
    await dialog.getByLabel('Pul qayerga tushgan').fill('Humo kartaga')
    await shot('transfer')
    await dialog.getByRole('button', { name: 'Qarzdan chiqarish' }).click()
    await expect(account(page, 43)).toContainText("Restoranga qarzi 5 000 so'm")
    await account(page, 43).getByRole('button', { name: 'Qarzdan kechish' }).click()
    await dialog.getByLabel('Kechiladigan summa').fill('5 000')
    await dialog.getByLabel('Sababi').fill('Ega qarori')
    await shot('write-off')
    await dialog.getByRole('button', { name: 'Qarzdan kechish' }).click()
    await expect(account(page, 43)).toContainText("Qarz yo'q")
    expect(bekzod.entries.map((one) => one.type)).toEqual(['shortage', 'non_cash', 'something_new', 'collected'])

    // The other way: a fee is paid out, a limit is set, a debt is put on by hand
    await account(page, 42).getByRole('button', { name: 'Pul berish' }).click()
    await dialog.getByRole('button', { name: 'Pulni berdim' }).click()
    await expect(account(page, 42)).toContainText("Qarz yo'q")
    await account(page, SARDOR.id).getByRole('button', { name: "Limitni o'zgartirish" }).click()
    await dialog.getByRole('radio', { name: 'Shu kuryerga alohida limit' }).check()
    await dialog.getByRole('textbox', { name: 'Limit' }).fill('100 000')
    await shot('limit-own')
    await dialog.getByRole('button', { name: 'Saqlash' }).click()
    await expect(account(page, SARDOR.id)).toContainText("100 000 so'm gacha pul to'lamasdan olib ketadi")
    await account(page, 42).getByRole('button', { name: 'Qarz yozish' }).click()
    await dialog.getByLabel('Qarzga yoziladigan summa').fill('20 000')
    await dialog.getByLabel('Sababi').fill("Ovqatni yo'qotgan")
    await shot('charge')
    await dialog.getByRole('button', { name: 'Qarzga yozish' }).click()
    await expect(account(page, 42)).toContainText("Restoranga qarzi 20 000 so'm")

    await page.getByRole('tab', { name: 'Sozlamalar' }).click()
    await expect(page.getByRole('heading', { name: 'Kuryerlar puli' })).toBeVisible()
    await page.getByRole('radio', { name: /Har yetkazishga bir xil summa/ }).check()
    await shot('settings')
  })
}

test('an answer lost on the way books the money once', async ({ page, api, signIn, reverb }) => {
  void reverb
  const { jasur } = seed(api)
  await openSignedIn(page, signIn, '/couriers', BOSS)
  await openMoney(page)
  await account(page, 42).getByRole('button', { name: 'Pul berish' }).click()
  // The server books it, the page never hears of it
  let lost = 0
  await page.route('**/v1/dispatch/cash/42/payout', async (route) => {
    if (route.request().method() !== 'POST' || lost++ > 0) return route.fallback()
    await route.fetch()
    await route.abort()
  })
  const dialog = page.getByRole('alertdialog')
  await dialog.getByRole('textbox', { name: 'Beriladigan pul' }).fill('10 000')
  await dialog.getByRole('button', { name: 'Pulni berdim' }).click()
  await expect(dialog.getByRole('alert')).toContainText('pul ikki marta yozilmaydi')
  // Also after the page was opened anew: the dialog has nothing but that movement
  await page.reload()
  await openMoney(page)
  await expect(account(page, 42)).toContainText("5 000 so'm")
  await account(page, 42).getByRole('button', { name: 'Pul berish' }).click()
  await expect(dialog.getByRole('textbox', { name: 'Beriladigan pul' })).toHaveValue('10 000')
  await expect(dialog.getByRole('textbox', { name: 'Beriladigan pul' })).toBeDisabled()
  await expect(dialog.getByRole('alert')).toContainText('pul ikki marta yozilmaydi')
  await dialog.getByRole('button', { name: 'Pulni berdim' }).click()
  await expect(page.getByText(/^Jasur Tursunov: 10\s000\sso'm berildi\./)).toBeVisible()
  expect(jasur.entries.filter((one) => one.type === 'payout')).toHaveLength(1)
  expect(jasur.balance).toBe(-5_000)
})

test('food goes out above the limit only when told to, and lost food becomes a debt', async ({ page, api, signIn, reverb }) => {
  void reverb
  const { sardor, waiting, due } = seed(api)
  api.couriers.addDelivery({ order_code: 'YOQ01', courier: SARDOR, state: 'canceled', held: true, flags: { ...NO_FLAGS, return_pending: true } })
  await openSignedIn(page, signIn, '/couriers', BOSS)
  const dialog = page.getByRole('alertdialog')
  await page.getByTestId('delivery-NAQD01').getByRole('button', { name: 'Kuryer olib ketdi' }).click()
  await dialog.getByRole('button', { name: 'Kuryer olib ketdi' }).click()
  await dialog.getByRole('checkbox', { name: /Pul olmasdan beraman/ }).check()
  await dialog.getByRole('button', { name: 'Pul olmasdan beraman' }).click()
  await expect(page.getByText("NAQD01: bajarildi. Endi: Kuryer yo'lda.")).toBeVisible()
  expect(waiting.delivery.state).toBe('picked_up')

  await page.getByTestId('delivery-YOQ01').getByRole('button', { name: 'Ovqat qaytdi' }).click()
  await dialog.getByRole('radio', { name: "Yo'qoldi yoki buzildi" }).check()
  await dialog.getByLabel("Nima bo'lgani").fill("Yo'lda to'kilgan")
  await dialog.getByRole('button', { name: "Ovqat yo'qoldi" }).click()
  await expect(page.getByTestId('delivery-YOQ01')).toHaveCount(0)
  expect(sardor.balance).toBe(due)
  expect(sardor.entries[0]).toMatchObject({ type: 'goods_lost', note: "Yo'lda to'kilgan" })
})

test('somebody who has only the money starts there, and nothing is asked that is not theirs', async ({ page, api, signIn, reverb }) => {
  void reverb
  seed(api)
  await openSignedIn(page, signIn, '/', { ...OWNER, role: 'manager', permissions: ['courier_cash.manage'] })
  await expect(page).toHaveURL(/\/couriers$/)
  await expect(account(page, 42)).toContainText('Jasur Tursunov')
  await expect(page.getByRole('navigation').getByRole('link')).toHaveText(['Kuryerlar'])
  await account(page, 42).getByRole('button', { name: 'Qarz yozish' }).click()
  const dialog = page.getByRole('alertdialog')
  await expect(dialog.getByLabel(/Buyurtma raqami/)).toHaveCount(0)
  await dialog.getByLabel('Qarzga yoziladigan summa').fill('20 000')
  await dialog.getByLabel('Sababi').fill("Ovqatni yo'qotgan")
  await dialog.getByRole('button', { name: 'Qarzga yozish' }).click()
  await expect(account(page, 42)).toContainText("Restoranga qarzi 5 000 so'm")
  expect(api.calls.filter((call) => call.status === 403)).toEqual([])
})

test('without courier_cash.manage there is no money on the page and no request for it', async ({ page, api, signIn, reverb }) => {
  void reverb
  seed(api)
  await openSignedIn(page, signIn, '/couriers')
  await expect(page.getByTestId('delivery-NAQD01')).toBeVisible()
  await expect(page.getByRole('tab')).toHaveText(['Hozir', 'Muammolar', 'Sozlamalar'])
  await page.getByRole('tab', { name: 'Sozlamalar' }).click()
  await expect(page.getByRole('button', { name: 'Saqlash' })).toBeVisible()
  await expect(page.getByText('Kuryerlar puli')).toHaveCount(0)
  expect(api.calls.filter((call) => call.path.startsWith('/v1/dispatch/cash'))).toHaveLength(0)
})
