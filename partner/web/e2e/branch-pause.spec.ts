import type { Page } from '@playwright/test'
import { unreadable } from './axe'
import { expect, openSignedIn, OWNER, test, type Account } from './fixtures'
import type { FakeBackend } from './fake/backend'

// Phase 8 (H2-W): a branch's pause on the branch page and on the orders board. The server is held against the contract's fixtures
// (fake/partner.ts) and its clock is in another year than this machine's. SHOTS=<dir> also saves the pictures.

const NOW = '2027-01-15T08:00:00.000Z'
const TITLE = 'Yangi onlayn buyurtmalar kelmayapti: filial pauzada'
const PAUSE = /^\/v1\/owner\/branches\/\d+\/pause$/
const branchCard = (page: Page, name = 'Chilonzor') => page.getByRole('listitem').filter({ has: page.getByRole('heading', { name }) })
const strip = (page: Page) => page.getByRole('region', { name: TITLE })
const pauses = (api: FakeBackend) => api.calls.filter((call) => PAUSE.test(call.path)).map((call) => `${call.method} ${JSON.stringify(call.body)}`)
const reads = (api: FakeBackend) => api.callsTo('GET', '/v1/owner/branches').length
const person = (over: Partial<Account>): Account => ({ ...OWNER, id: 8, name: 'Dilshod Menejer', role: 'manager', branchId: 1, branchName: 'Chilonzor', ...over })
const fits = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)
const go = (page: Page, name: string) => page.getByRole('navigation').getByRole('link', { name, exact: true }).click()

test.beforeEach(({ api }) => {
  api.partner.on = true
  api.partner.setTime(NOW)
})

test('a store without the partner app has nothing new and is asked nothing more', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.on = false
  api.partner.branch(1).status = 'temporarily_closed'
  await openSignedIn(page, signIn, '/branches')
  await expect(branchCard(page).getByText('Vaqtincha yopiq')).toBeVisible()
  await expect(branchCard(page).getByRole('button', { name: 'Chilonzor: tahrirlash' })).toBeVisible()
  await expect(page.getByRole('button', { name: /pauza/i })).toHaveCount(0)
  await go(page, 'Buyurtmalar')
  await expect(page.getByTestId('board')).toBeVisible()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('region', { name: /pauzada/ })).toHaveCount(0)
  // The page's list and the branch picker's, as ever
  expect(reads(api)).toBe(2)
  expect(pauses(api)).toEqual([])
})

test('started on the branch page, seen on the board, ended there with one tap', async ({ page, api, signIn, reverb }) => {
  void reverb
  await openSignedIn(page, signIn, '/branches')
  await branchCard(page).getByRole('button', { name: "Chilonzor: pauza qo'yish" }).click()
  const dialog = page.getByRole('dialog', { name: 'Chilonzor: pauza (band)' })
  await dialog.getByRole('radio', { name: '1 soat' }).check()
  await dialog.getByRole('button', { name: "Pauza qo'yish" }).click()
  await expect(dialog).toHaveCount(0)
  await expect(branchCard(page)).toContainText('14:00 gacha pauza')
  await expect(branchCard(page)).toContainText('1 soat qoldi')

  await go(page, 'Buyurtmalar')
  await expect(strip(page)).toContainText('Chilonzor')
  await expect(strip(page)).toContainText('14:00 gacha pauza')
  await strip(page).getByRole('button', { name: 'Chilonzor: hozir ochish' }).click()
  await expect(page.getByText('Chilonzor ochildi, buyurtma qabul qiladi.')).toBeVisible()
  await expect(strip(page)).toHaveCount(0)
  expect(pauses(api)).toEqual(['POST {"minutes":60}', 'DELETE null'])
  expect(api.partner.branch(1).status).toBe('active')
})

test('a pause of a colleague is noticed on the board, and its end by itself too', async ({ page, api, signIn, reverb }) => {
  await page.clock.install()
  await openSignedIn(page, signIn, '/orders', person({ permissions: ['orders.view', 'orders.manage'] }))
  await expect(page.getByTestId('board')).toBeVisible()
  await expect.poll(() => reverb.subscribed.length).toBeGreaterThan(0)
  await expect(strip(page)).toHaveCount(0)
  api.partner.pauseBranch(1, 15)
  await page.clock.runFor(61_000)
  await expect(strip(page)).toContainText('13:15 gacha pauza')
  // A cashier or a manager without the right sees why, and has no button
  await expect(strip(page).getByRole('button')).toHaveCount(0)
  api.partner.setTime('2027-01-15T08:16:00.000Z')
  api.partner.endPauses()
  await page.clock.runFor(21_000)
  await expect(strip(page)).toHaveCount(0)
})

test('an answer lost on the way: the branch is read again and the page says how it is', async ({ page, api, signIn, reverb }) => {
  void reverb
  const lose = { POST: true, DELETE: true } as Record<string, boolean>
  await page.route(/\/owner\/branches\/1\/pause$/, async (route) => {
    const method = route.request().method()
    if (!lose[method]) return route.fallback()
    lose[method] = false
    // The start is made and only its answer is lost; the end never gets there
    if (method === 'POST') await route.fetch()
    await route.abort('connectionreset')
  })
  await openSignedIn(page, signIn, '/branches')
  await branchCard(page).getByRole('button', { name: "Chilonzor: pauza qo'yish" }).click()
  await page.getByRole('dialog').getByRole('button', { name: "Pauza qo'yish" }).click()
  await expect(page.getByText("Javob kelmadi, holat qayta o'qildi. Chilonzor: 13:30 gacha pauza.")).toBeVisible()
  await expect(page.getByRole('dialog')).toHaveCount(0)
  const end = branchCard(page).getByRole('button', { name: 'Chilonzor: hozir ochish' })
  await end.click()
  await expect(branchCard(page).getByRole('alert')).toContainText("Chilonzor: 13:30 gacha pauza. Kerak bo'lsa, yana bosing.")
  await end.press('Enter')
  await expect(page.getByText('Chilonzor ochildi, buyurtma qabul qiladi.')).toBeVisible()
  expect(pauses(api)).toEqual(['POST {"minutes":30}', 'DELETE null'])
})

test('a status changed by hand ends the pause: neither the page nor the board shows the old one', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.pauseBranch(1, 60)
  await openSignedIn(page, signIn, '/branches')
  await expect(branchCard(page)).toContainText('14:00 gacha pauza')
  await branchCard(page).getByRole('button', { name: 'Chilonzor: tahrirlash' }).click()
  const form = page.getByRole('dialog')
  await expect(form).toContainText("Holatni o'zgartirsangiz, pauza tugaydi")
  await form.getByLabel('Holati').selectOption('inactive')
  await form.getByRole('button', { name: 'Saqlash' }).click()
  await expect(form).toHaveCount(0)
  await expect(branchCard(page)).toContainText('Faol emas')
  await expect(branchCard(page)).not.toContainText('gacha pauza')
  await go(page, 'Buyurtmalar')
  await expect(page.getByTestId('board')).toBeVisible()
  await expect(strip(page)).toHaveCount(0)
  expect(api.partner.branch(1)).toMatchObject({ status: 'inactive' })
})

test('closed by hand during a pause: the pause ends and the branch stays closed', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.pauseBranch(1, 60)
  await openSignedIn(page, signIn, '/branches')
  await branchCard(page).getByRole('button', { name: 'Chilonzor: tahrirlash' }).click()
  const form = page.getByRole('dialog')
  await form.getByLabel('Holati').selectOption({ label: 'Vaqtincha yopiq' })
  await form.getByRole('button', { name: 'Saqlash' }).click()
  await expect(form).toHaveCount(0)
  await expect(branchCard(page)).toContainText('Vaqtincha yopiq')
  await expect(branchCard(page)).not.toContainText('gacha pauza')
  expect(api.partner.branch(1)).toMatchObject({ status: 'temporarily_closed' })
})

test('refused until the closing outside the working hours, in plain words', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.branch(1).working_hours = { open: '18:00', close: '03:00', all_day: false, overnight: true, timezone: 'Asia/Tashkent' }
  await openSignedIn(page, signIn, '/branches')
  await branchCard(page).getByRole('button', { name: "Chilonzor: pauza qo'yish" }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('radio', { name: 'Filial yopilguncha (03:00)' }).check()
  await dialog.getByRole('button', { name: "Pauza qo'yish" }).click()
  await expect(dialog.getByRole('alert')).toHaveText('Filial hozir ish vaqtida emas. Daqiqani tanlang.')
  await expect(branchCard(page)).not.toContainText('gacha pauza')
})

for (const { width, theme, language } of [
  { width: 1360, theme: 'light', language: 'uz' },
  { width: 360, theme: 'light', language: 'ru' },
  { width: 360, theme: 'dark', language: 'uz' },
  { width: 412, theme: 'dark', language: 'en' },
] as const) {
  test(`the page, the dialog and the board fit and read at ${width} px, ${theme}, ${language}`, async ({ page, context, api, signIn, reverb }) => {
    void reverb
    api.partner.branch(1).name = 'Mirzo Ulug\'bek, Buyuk Ipak Yo\'li ko\'chasi'
    api.partner.pauseBranch(1, 120)
    const shot = async (name: string) => {
      expect(await fits(page), 'wider than the screen').toBe(true)
      expect(await unreadable(page)).toEqual([])
      if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/${name}-${width}-${theme}-${language}.png`, fullPage: true, animations: 'disabled' })
    }
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    await page.setViewportSize({ width, height: 800 })
    await page.emulateMedia({ colorScheme: theme })
    await openSignedIn(page, signIn, '/branches')
    const card = branchCard(page, api.partner.branch(1).name)
    await expect(card).toContainText('15:00')
    await expect(card).toContainText(/2 (soat|ч|h)/)
    await shot('page')
    const buttons = card.getByRole('button').filter({ hasText: /./ })
    await expect(buttons).toHaveCount(2)
    for (const button of await buttons.all()) expect((await button.boundingBox())!.height).toBeGreaterThanOrEqual(44)
    await buttons.last().click()
    await expect(page.getByRole('radio')).toHaveCount(5)
    await shot('dialog')
    api.partner.pauseBranch(2, 30)
    await page.goto('/orders')
    const paused = page.getByRole('region').filter({ hasText: '15:00' }).first()
    await expect(paused.getByRole('button')).toHaveCount(2)
    await expect(paused).toContainText(/30 (daqiqa|мин|min)/)
    await shot('board')
  })
}
