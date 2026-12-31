import type { Page } from '@playwright/test'
import { unreadable } from './axe'
import { OWNER, OWNER_PERMISSIONS, type FakeBackend } from './fake/backend'
import { fakeLine, paperPicture, LOCKED, SPENT, TWICE } from './fake/stockphoto'
import { expect, openSignedIn, test } from './fixtures'

// A stock receipt from a photo of an invoice or of the market list (/stock/receipts/photo): the photo, ONE list in which only what is
// doubtful is yellow, and one button. SHOTS=<dir> also saves the pictures.

const PHONE = { width: 390, height: 844 }
const COMPUTER = { width: 1280, height: 800 }
const STOREKEEPER = { ...OWNER, permissions: [...OWNER_PERMISSIONS, 'stock.view', 'stock.manage', 'costs.view', 'costs.manage'] }

const shot = async (page: Page, name: string, fullPage = false) => {
  if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/${name}.png`, fullPage, animations: 'disabled' })
}
const button = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: typeof name === 'string' })
const row = (page: Page, name: string) => page.locator('[data-line]').filter({ has: page.getByRole('button', { name: `${name}: tuzatish`, exact: true }) })
// Greens a store keeps in kilos, by the bunch: both fields are on the screen then
const byTheBunch = (page: Page) => page.locator('[data-line="1-4"]').getByRole('group').getByRole('button').last().click()
const enter = (page: Page) => button(page, 'Omborga kirim qilish')
// What sticks out at the side, by its class
const noSideways = async (page: Page) =>
  expect(
    await page.evaluate(() => {
      const width = document.documentElement.clientWidth
      return document.documentElement.scrollWidth <= width ? [] : [...document.querySelectorAll('body *')].filter((one) => one.getBoundingClientRect().right > width + 0.5).map((one) => `${one.tagName} ${one.className}`)
    }),
  ).toEqual([])
const applied = (api: FakeBackend) => api.callsTo('POST', /\/apply$/)
type Body = { lines: Array<Record<string, unknown>>; seen_jumps: string[]; paper: Record<string, unknown> }

test.beforeEach(({ reverb, api }) => {
  void reverb
  api.stockPhoto.on = true
  api.team.branches.length = 1
})

test('a phone: from the photo of an invoice to the stock with three presses', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  await openSignedIn(page, signIn, '/stock/receipts', STOREKEEPER)
  await expect(page.getByText("Nakladnoyni yoki bozorchi yozgan ro'yxatni rasmga oling.")).toBeVisible()
  await expect(page.getByText('5 ta masalliq')).toBeVisible()
  await shot(page, 'phone-receipts')
  expect(await unreadable(page)).toEqual([])

  await page.getByRole('link', { name: 'Rasmdan kiritish' }).click()
  await expect(page.getByRole('heading', { name: "Qog'ozni rasmga oling", level: 1 })).toBeVisible()
  await shot(page, 'phone-choose-empty')
  await page.getByTestId('photo-files').setInputFiles(paperPicture(1))
  await expect(page.getByRole('img', { name: "Qog'ozning 1-rasmi" })).toBeVisible()
  await shot(page, 'phone-choose')
  expect(await unreadable(page)).toEqual([])
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
  await shot(page, 'phone-reading')

  // Nobody has to wait: the page of the receipts tells
  await page.getByRole('link', { name: 'Kirimga qaytish' }).last().click()
  await expect(page.getByRole('link', { name: "Rasmlar o'qilmoqda" })).toBeVisible()
  await shot(page, 'phone-receipts-reading')
  api.stockPhoto.finish(1)
  await page.getByRole('link', { name: '7 ta masalliq omborga kirishni kutmoqda' }).click()

  await expect(page.getByRole('heading', { name: "7 ta masalliq o'qildi", level: 1 })).toBeVisible()
  await expect(page.getByText("Sariq qatorlarni bir ko'rib qo'ying.")).toBeVisible()
  await expect(row(page, 'Piyoz')).toContainText("Qo'lda 28 ga tuzatilgan")
  await expect(row(page, 'Un (oliy nav)')).toContainText(/Narxiga qarab 1 qop = 50\skg/)
  await expect(row(page, "Go'sht (mol, suyaksiz)")).toContainText(/Kilosi 102\s000, avval 95\s000/)
  await expect(page.getByText(/Qog'ozda 3\s434\s000\sso'm\.\sPiyoz 2\skg kam kelgan\./)).toBeAttached()
  await shot(page, 'phone-check')
  await shot(page, 'phone-check-all', true)
  expect(await unreadable(page)).toEqual([])

  // As it is, with one button; however fast it is pressed
  await enter(page).dblclick()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  await expect(page.getByText(/^Jami\s3\s426\s000\sso'm$/)).toBeVisible()
  await expect(page).toHaveURL(/\/stock\/receipts$/)
  await expect(page.getByText(/^Bugun, \d\d:\d\d$/)).toBeVisible()
  await shot(page, 'phone-done')
  expect(await unreadable(page)).toEqual([])
  expect(applied(api)).toHaveLength(1)
  expect(applied(api)[0].idempotencyKey).toBeTruthy()
  const body = applied(api)[0].body as unknown as Body
  expect(body.paper).toEqual({ number: '418', date: '2026-12-30', supplier: 'OOO «Namuna Savdo»' })
  expect(body.lines).toHaveLength(7)
  expect(body.lines).toEqual(
    expect.arrayContaining([
      { key: '1-4', ingredient_id: 14, quantity: '28', unit: 'kg', amount: '112000', stock_quantity: '28' },
      { key: '1-6', new: { name: 'Tomat pastasi', base_unit: 'kg', unit: 'kg' }, quantity: '4.8', unit: 'kg', amount: '144000', pack_each: '0.8', stock_quantity: '4.8' },
      { key: '1-7', ingredient_id: 16, quantity: '50', unit: 'kg', amount: '300000', pack_each: '50', stock_quantity: '50' },
    ]),
  )

  // What the paper says of itself stands in the receipt
  await button(page, /^Bugun/).click()
  await expect(page.getByText(/№ 418, 30-dek.*Namuna Savdo/)).toBeVisible()
  await shot(page, 'phone-receipt-open')
  expect(await unreadable(page)).toEqual([])
  await page.reload()
  await expect(page.getByText('7 ta masalliq', { exact: true })).toBeVisible()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeHidden()
})

test('the market list: the one thing nobody wrote down is asked in its row, by the bunch or by the kilo', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.market()
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(page.getByRole('heading', { name: "5 ta masalliq o'qildi", level: 1 })).toBeVisible()
  await expect(row(page, "Go'sht (mol, suyaksiz)")).toContainText(/95\s000\sso'mdan/)
  const greens = row(page, "Ko'kat")
  await expect(greens).toContainText('Qancha keldi?')
  // Both units are read whole
  expect(await greens.getByRole('button', { name: "bog'lam", exact: true }).evaluate((one) => one.scrollWidth <= one.clientWidth)).toBe(true)
  await shot(page, 'phone-market')
  expect(await unreadable(page)).toEqual([])

  // By the bunch a store that keeps greens in kilos has to know what a bunch weighs
  await expect(button(page, 'Yana 1 ta joy qoldi')).toBeVisible()
  await greens.getByRole('button', { name: "bog'lam", exact: true }).click()
  await button(page, 'Yana 2 ta joy qoldi').click()
  const count = page.getByRole('textbox', { name: "Ko'kat: Qancha keldi?" })
  await expect(count).toBeFocused()
  await page.keyboard.type('3')
  await page.keyboard.press('Enter')
  const weight = page.getByRole('textbox', { name: "Ko'kat: 1 bog'lam necha gramm?" })
  await expect(weight).toBeFocused()
  await page.keyboard.type('100')
  await shot(page, 'phone-market-bunches')
  await expect(enter(page)).toBeVisible()

  // By the kilo it is one field; the last Enter leads to the button
  await greens.getByRole('button', { name: 'kg', exact: true }).click()
  await expect(weight).toBeHidden()
  await count.fill('0,5')
  await expect(count).toHaveValue('0,5')
  await count.press('Enter')
  await expect(enter(page)).toBeFocused()
  await shot(page, 'phone-market-kilos')
  expect(await unreadable(page)).toEqual([])
  await page.keyboard.press('Enter')
  await expect(page.getByText('5 ta masalliq omborga kirdi')).toBeVisible()
  expect((applied(api)[0].body as unknown as Body).lines).toContainEqual({ key: '1-4', ingredient_id: 17, quantity: '0.5', unit: 'kg', amount: '15000', stock_quantity: '0.5' })
})

test('what was said of a name is remembered: the unit, the weight of a bunch, the ingredient, the size of a sack', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.market()
  Object.assign(api.stockPhoto.paper.lines[4], { ingredient: null, new: { name: 'Osh tuzi', base_unit: 'kg', unit: 'kg' } })
  api.stockPhoto.paper.lines.push(fakeLine('1-6', 0, 'Un', 16, null, 300000, { ask: 'pack', pack: { count: '1', unit: 'sack', label: 'qop', each: null } }))
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  const greens = row(page, "Ko'kat")
  const count = page.getByRole('textbox', { name: "Ko'kat: Qancha keldi?" })
  await expect(greens.getByRole('button', { name: 'kg', exact: true })).toHaveAttribute('aria-pressed', 'true')
  await greens.getByRole('button', { name: "bog'lam", exact: true }).click()
  await count.fill('3')
  await page.getByRole('textbox', { name: "Ko'kat: 1 bog'lam necha gramm?" }).fill('100')
  await page.getByRole('textbox', { name: 'Un (oliy nav): 1 qop necha kilo?' }).fill('50')
  await expect(row(page, 'Osh tuzi')).toContainText('yangi')
  await enter(page).click()
  await expect(page.getByText('6 ta masalliq omborga kirdi')).toBeVisible()

  // The next paper: only how many bunches came is asked
  api.stockPhoto.ready()
  await page.goto('/stock/receipts/photo')
  await expect(greens.getByRole('button', { name: "bog'lam", exact: true })).toHaveAttribute('aria-pressed', 'true')
  await expect(page.getByRole('textbox')).toHaveCount(1)
  await expect(row(page, 'Osh tuzi')).not.toContainText('yangi')
  await expect(row(page, 'Un (oliy nav)')).toContainText(/50\skg/)
  await count.fill('2')
  await expect(greens).toContainText(/Omborga 0,2\skg kiradi/)
  await shot(page, 'phone-remembered')
  expect(await unreadable(page)).toEqual([])
  await enter(page).click()
  await expect(page.getByText('6 ta masalliq omborga kirdi')).toBeVisible()
  expect((applied(api)[1].body as unknown as Body).lines).toContainEqual(expect.objectContaining({ key: '1-4', quantity: '2', unit: 'bunch', stock_quantity: '0.2' }))
})

test('a manager who may not see costs: their own paper with its sums, no earlier price, no guess of a sack, no paper of a colleague', async ({ page, api, signIn }) => {
  const MANAGER = { ...OWNER, id: 8, name: 'Dilnoza Rahimova', role: 'manager', phone: '+998901234568', permissions: ['stock.view', 'stock.manage'] }
  await page.setViewportSize(PHONE)
  const colleague = api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', MANAGER)
  await expect(page.getByRole('heading', { name: "Qog'ozni rasmga oling", level: 1 })).toBeVisible()
  await page.getByTestId('photo-files').setInputFiles(paperPicture(1))
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
  api.stockPhoto.finish(1, null, 1, MANAGER.id)
  const flour = page.getByRole('textbox', { name: 'Un (oliy nav): 1 qop necha kilo?' })
  await expect(flour).toBeVisible()
  await expect(row(page, "Go'sht (mol, suyaksiz)")).toContainText(/1\s530\s000/)
  await expect(page.getByText(/avval|Narxiga qarab/)).toHaveCount(0)
  await shot(page, 'phone-no-costs')
  expect(await unreadable(page)).toEqual([])
  await flour.fill('50')
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect(colleague.status).toBe('ready')

  // Of what is in stock no sum is shown
  await expect(button(page, /^Bugun, /)).toContainText('Dilnoza Rahimova')
  await expect(page.getByRole('region', { name: 'Oxirgi kirimlar' }).getByText(/so'm/)).toHaveCount(0)
  await shot(page, 'phone-no-costs-receipts')
})

test('a sum of a billion is typed whole', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Guruch (lazer): tuzatish').click()
  const sum = page.getByRole('dialog').getByLabel("Summasi, so'm")
  await sum.fill('')
  await sum.pressSequentially('1530000000')
  await expect(sum).toHaveValue(/^1\s530\s000\s000$/)
})

test('a sack nobody knows the weight of', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  Object.assign(api.stockPhoto.paper.lines[6], { marks: [], options: [], ask: 'pack', quantity: null, pack: { count: '1', unit: 'sack', label: 'qop', each: null } })
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Yana 1 ta joy qoldi').click()
  const field = page.getByRole('textbox', { name: 'Un (oliy nav): 1 qop necha kilo?' })
  await expect(field).toBeFocused()
  await expect(field).toBeInViewport()
  await shot(page, 'phone-sack')
  await field.fill('50')
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect((applied(api)[0].body as unknown as Body).lines).toContainEqual({ key: '1-7', ingredient_id: 16, quantity: '50', unit: 'kg', amount: '300000', pack_each: '50', stock_quantity: '50' })
})

test('two readings of what a sack weighs: one press answers the question', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  const flour = { quantity: null, amount: '300000.00', ask: 'pack', marks: ['unsure'], pack: { count: '1', unit: 'sack', label: 'qop', each: null } } as const
  Object.assign(api.stockPhoto.paper.lines[6], flour, { options: [{ quantity: '50', amount: '300000.00' }, { quantity: '25', amount: '300000.00' }] })
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  const sack = row(page, 'Un (oliy nav)')
  await expect(sack.getByRole('textbox')).toBeVisible()
  await shot(page, 'phone-two-weights')
  expect(await unreadable(page)).toEqual([])
  await page.setViewportSize(COMPUTER)
  await shot(page, 'computer-two-weights')
  await page.setViewportSize(PHONE)
  await sack.getByRole('button', { name: '25 kg' }).click()
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect((applied(api)[0].body as unknown as Body).lines).toContainEqual({ key: '1-7', ingredient_id: 16, quantity: '25', unit: 'kg', amount: '300000', pack_each: '25', stock_quantity: '25' })
})

test('eggs by the pack: how many pieces one holds is asked in words of its own', async ({ page, api, signIn }) => {
  api.stockPhoto.paper.lines.push(fakeLine('88-14', 0.68, 'Яйцо куриное', 'Tuxum', null, 180000, { unit: 'piece', unit_label: 'dona', units: [{ unit: 'piece', label: 'dona', each: '1' }], new: { name: 'Tuxum', base_unit: 'piece', unit: 'piece' }, printed_pack: '6 упак', ask: 'pack', pack: { count: '6', unit: 'pack', label: 'paket', each: null }, photo: 1 }))
  api.stockPhoto.ready()
  for (const [name, size, colorScheme] of [['computer', COMPUTER, 'light'], ['dark', PHONE, 'dark'], ['phone', PHONE, 'light']] as const) {
    await page.emulateMedia({ colorScheme })
    await page.setViewportSize(size)
    if (name === 'computer') await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
    await expect(row(page, 'Tuxum')).toContainText('1 upakovkada necha dona?')
    await shot(page, `${name}-eggs`)
    expect(await unreadable(page)).toEqual([])
  }
  await page.getByRole('textbox', { name: 'Tuxum: 1 upakovkada necha dona?' }).fill('30')
  await enter(page).click()
  await expect(page.getByText('8 ta masalliq omborga kirdi')).toBeVisible()
  expect((applied(api)[0].body as unknown as Body).lines).toContainEqual({ key: '88-14', new: { name: 'Tuxum', base_unit: 'piece', unit: 'piece' }, quantity: '180', unit: 'piece', amount: '180000', pack_each: '30', stock_quantity: '180' })
})

test('what a sack held the last time and what the price says now: one press chooses', async ({ page, api, signIn }) => {
  Object.assign(api.stockPhoto.paper.lines[6], { marks: ['pack_differs'], quantity: '25', options: [{ quantity: '25', amount: '300000.00' }, { quantity: '50', amount: '300000.00' }], pack: { count: '1', unit: 'sack', label: 'qop', each: '25' } })
  api.stockPhoto.ready()
  const sack = row(page, 'Un (oliy nav)')
  for (const [name, size, colorScheme] of [['computer', COMPUTER, 'light'], ['dark', PHONE, 'dark'], ['phone', PHONE, 'light']] as const) {
    await page.emulateMedia({ colorScheme })
    await page.setViewportSize(size)
    if (name === 'computer') await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
    if (name === 'dark') await button(page, 'Un (oliy nav): tuzatish').click()
    await expect(sack).toContainText(/Avval 1 qop 25\skg edi, narxiga qarab 50\skg/)
    await expect(sack.getByRole('button', { name: '50 kg' })).toBeVisible()
    await sack.scrollIntoViewIfNeeded()
    await shot(page, `${name}-pack-differs`)
    expect(await unreadable(page)).toEqual([])
  }
  await sack.getByRole('button', { name: '50 kg' }).click()
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect((applied(api)[0].body as unknown as Body).lines).toContainEqual({ key: '1-7', ingredient_id: 16, quantity: '50', unit: 'kg', amount: '300000', pack_each: '50', stock_quantity: '50' })
})

test('goods that went back, never came or cost nothing are left out with the reason, and one press takes them in', async ({ page, api, signIn }) => {
  const { lines } = api.stockPhoto.paper
  Object.assign(lines[3], { marks: [], options: [], quantity: null, amount: null, unit_price: null, ask: 'quantity', leave_out: 'return' })
  Object.assign(lines[4], { quantity: null, amount: null, unit_price: null, ask: 'quantity', leave_out: 'nothing' })
  Object.assign(lines[2], { amount: null, unit_price: null, leave_out: 'free' })
  api.stockPhoto.ready()
  for (const [name, size, colorScheme] of [['computer', COMPUTER, 'light'], ['dark', PHONE, 'dark'], ['phone', PHONE, 'light']] as const) {
    await page.emulateMedia({ colorScheme })
    await page.setViewportSize(size)
    if (name === 'computer') await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
    await expect(page.getByRole('listitem').filter({ hasText: 'Piyoz' })).toContainText("Qog'ozda qaytarilgan deb yozilgan")
    await expect(page.locator('[data-line]')).toHaveCount(4)
    await shot(page, `${name}-left-out`, true)
    expect(await unreadable(page)).toEqual([])
  }
  // Nothing of them is asked while they are left out
  await expect(enter(page)).toBeVisible()
  await button(page, "O'simlik yog'i: Kiritish").click()
  await expect(row(page, "O'simlik yog'i")).toContainText('Tekin kelgan deb kiritiladi')
  await button(page, 'Sabzi: Kiritish').click()
  await expect(button(page, 'Yana 1 ta joy qoldi')).toBeVisible()
  await page.getByRole('textbox', { name: 'Sabzi: Qancha keldi?' }).fill('4')
  await shot(page, 'phone-taken-in', true)
  await enter(page).click()
  await expect(page.getByText('6 ta masalliq omborga kirdi')).toBeVisible()
  const sent = (applied(api)[0].body as unknown as Body).lines
  expect(sent).toContainEqual(expect.objectContaining({ key: '1-3', quantity: '20', amount: null, free: true }))
  expect(sent.map((line) => line.key)).not.toContain('1-4')
})

test('a photo taken again while the list was on its way: the list is new, and that is said in one line', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  const opened = api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Un (oliy nav): tuzatish').click()
  await row(page, 'Un (oliy nav)').getByRole('button', { name: '25 kg' }).click()
  api.stockPhoto.meanwhile = () => {
    opened.lines = opened.lines.map((line, index) => ({ ...line, key: `9107-${index + 1}` }))
  }
  await enter(page).click()
  await expect(page.getByText("ro'yxat yangilandi", { exact: false })).toBeInViewport()
  await expect(page.getByText("Bu qator rasmda yo'q", { exact: false })).toHaveCount(0)
  await expect(page.locator('[data-line="9107-7"]')).toBeVisible()
  await shot(page, 'phone-list-changed')
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  // The choice belonged to the list before
  expect((applied(api)[1].body as unknown as Body).lines).toContainEqual(expect.objectContaining({ key: '9107-7', quantity: '50' }))
})

test('a very long paper: what did not fit and what is too much for one receipt is said before the button is pressed', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  Object.assign(api.stockPhoto.ready(), { lines_cut: 12, lines_max: 6 })
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(page.getByText("Qog'ozda yana 12 ta qator bor", { exact: false })).toBeInViewport()
  const many = page.getByText("Bir kirimda ko'pi bilan 6 ta qator bo'ladi", { exact: false })
  await expect(many.first()).toBeInViewport()
  await shot(page, 'phone-long')
  expect(await unreadable(page)).toEqual([])
  await button(page, 'Guruch (lazer): tuzatish').click()
  await button(page, 'Bu qatorni kiritmaslik').click()
  await expect(many).toHaveCount(0)
  await enter(page).click()
  await expect(page.getByText('6 ta masalliq omborga kirdi')).toBeVisible()
})

test('the same picture chosen twice: which one, in one sentence', async ({ page, signIn }) => {
  await page.setViewportSize(PHONE)
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await page.getByTestId('photo-files').setInputFiles([paperPicture(1), paperPicture(1)])
  await expect(page.getByRole('img', { name: "Qog'ozning 2-rasmi" })).toBeVisible()
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByText(`2-rasm: ${TWICE}`, { exact: true })).toBeVisible()
  await shot(page, 'phone-twice')
})

test('rows with two sums: the quantity is read, the reason is no pillar of letters, and the row stays low', async ({ page, api, signIn }) => {
  const { lines } = api.stockPhoto.paper
  Object.assign(lines[4], { marks: ['sum'], quantity: '20', amount: '1100000.00', options: [{ quantity: '20', amount: '1100000.00' }, { quantity: '20', amount: '1000000.00' }] })
  Object.assign(lines[0], { marks: ['unsure', 'price'], options: [{ quantity: '15', amount: '1530000.00' }, { quantity: '15', amount: '1530000000.00' }] })
  api.stockPhoto.ready()
  const sums = [row(page, 'Sabzi'), row(page, "Go'sht (mol, suyaksiz)")]
  for (const width of [700, 1024, 1280, 1440]) {
    await page.setViewportSize({ width, height: 900 })
    if (width === 700) await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
    for (const [one, quantity] of [[sums[0], /^20\skg$/], [sums[1], /^15\skg$/]] as const) {
      await expect(one.getByText(quantity)).toBeVisible()
      expect((await one.boundingBox())!.height, `a row at ${width}`).toBeLessThan(220)
      const reason = one.getByText(/chiqadi, qog'ozda|bir ko'ring/)
      expect((await reason.boundingBox())!.width, `the reason at ${width}`).toBeGreaterThan(110)
    }
    await noSideways(page)
    await shot(page, `${width}-two-sums`)
    expect(await unreadable(page)).toEqual([])
  }
  // Neither of the two offered numbers: the one that was typed stands in the row
  await page.setViewportSize(COMPUTER)
  await button(page, 'Piyoz: tuzatish').click()
  await page.getByRole('dialog').getByLabel('Miqdori').fill('27')
  await page.keyboard.press('Escape')
  await expect(row(page, 'Piyoz').getByText(/^27\skg$/)).toBeVisible()
  await shot(page, 'computer-third-number')
})

test('cabbages of a known weight, by the piece: what goes into the stock is said, and that is what goes', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.paper.lines.push(fakeLine('5-8', 0.68, 'Капуста', 18, null, 250000, { ask: 'pack', printed_pack: '25 мешок', pack: { count: '25', unit: 'sack', label: 'qop', each: null }, units: [{ unit: 'kg', label: 'kg', each: '1' }, { unit: 'piece', label: 'dona', each: '2.5' }], photo: 1, last_price: null }))
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Pomidor: tuzatish').click({ position: { x: 24, y: 20 } })
  const sheet = page.getByRole('dialog', { name: 'Qatorni tuzatish' })
  await sheet.getByRole('button', { name: 'dona', exact: true }).click()
  await sheet.getByLabel('Miqdori').fill('25')
  await button(page, 'Saqlash').click()
  await expect(row(page, 'Pomidor')).toContainText(/Omborga 62,5\skg kiradi/)
  await shot(page, 'phone-pieces-weighed')
  // By the kilo it is dearer than the last time: asked once, as at any other row
  await enter(page).click()
  await expect(page.getByRole('alert').filter({ hasText: /Narxi keskin o'zgargan/ })).toBeVisible()
  await enter(page).click()
  await expect(page.getByText('8 ta masalliq omborga kirdi')).toBeVisible()
  expect(api.stockPhoto.receipts[0].lines).toContainEqual(expect.objectContaining({ ingredient_id: 18, quantity: '62.5', base_unit: 'kg' }))
})

test('a number that was emptied leaves no button that asks for what is not on the screen', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Guruch (lazer): tuzatish').click()
  const quantity = page.getByRole('dialog').getByLabel('Miqdori')
  await quantity.fill('')
  await expect(quantity).toHaveValue('')
  await button(page, 'Saqlash').click()
  await expect(page.getByText('Miqdorini yozing')).toBeVisible()
  await button(page, 'Bu qatorni kiritmaslik').click()
  await button(page, 'Guruch (lazer): qaytarish').click()
  await expect(row(page, 'Guruch (lazer)')).toContainText(/50\skg/)
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
})

test('a quantity that came out otherwise at the server: the list is read again and it is said, nothing is booked', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(enter(page)).toBeVisible()
  const before = api.stockPhoto.receipts.length
  const words = 'Miqdor ekrandagidan boshqacha chiqdi. Sahifani yangilang.'
  await page.route(/\/apply$/, (route) => route.fulfill({ status: 422, json: { success: false, message: words, errors: { 'lines.1.quantity': [words] } } }), { times: 1 })
  const reads = () => api.calls.filter((call) => call.method === 'GET' && /\/stock\/imports\/\d+$/.test(call.path)).length
  await enter(page).click()
  await expect(page.getByRole('alert').filter({ hasText: /miqdori ekrandagidan boshqacha chiqdi/ })).toContainText("Ro'yxat yangilandi")
  await expect(page.getByText('Sahifani yangilang.')).toHaveCount(0)
  // Once before it was sent, and once after the refusal
  expect(reads()).toBeGreaterThanOrEqual(2)
  expect(api.stockPhoto.receipts).toHaveLength(before)
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
})

test('after a press that failed the keyboard is still at the button', async ({ page, api, signIn }) => {
  await page.setViewportSize(COMPUTER)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await page.route(/\/apply$/, (route) => route.abort())
  await enter(page).press('Enter')
  await expect(page.getByRole('alert').filter({ hasText: 'Javob kelmadi' })).toBeVisible()
  await expect(enter(page)).toBeFocused()
  await page.unroute(/\/apply$/)
  await page.keyboard.press('Enter')
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
})

test('corrections of a list that is not open any more never lead into it: it is a colleague who goes on with it', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  const opened = api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(enter(page)).toBeVisible()
  // The server says that nothing of one's own is open; by its number the list can still be looked at
  await page.route(/\/imports\/open/, (route) => route.fulfill({ json: { success: true, data: null } }))
  await page.reload()
  await expect(page.getByRole('heading', { name: "Qog'ozni rasmga oling", level: 1 })).toBeVisible()
  expect(opened.status).toBe('ready')
})

test('a photo for an expense while another paper is open: that is said, and new photos keep their expense', async ({ page, api, signIn }) => {
  const uuid = '6f1c1a52-5b0e-4a53-9d0e-1c2b3a4d5e6f'
  await page.setViewportSize(PHONE)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, `/stock/receipts/photo?branch=1&expense=${uuid}`, STOREKEEPER)
  const said = page.getByText(/Ilgari boshlangan qog'oz ochiq: № 418, 30-dek/)
  await expect(said).toBeVisible()
  await shot(page, 'phone-other-paper')
  expect(await unreadable(page)).toEqual([])

  // Its own photos: nothing to say; they fail, and new ones are taken from the page without the expense in its address
  api.stockPhoto.imports.clear()
  await page.reload()
  await page.getByTestId('photo-files').setInputFiles(paperPicture(1))
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
  await expect(said).toHaveCount(0)
  api.stockPhoto.finish(1, 'unreadable')
  await page.goto('/stock/receipts/photo')
  await button(page, 'Boshqa rasmlarni tanlash').click()
  await expect(page.getByRole('heading', { name: "Qog'ozni rasmga oling", level: 1 })).toBeVisible()
  await page.getByTestId('photo-files').setInputFiles(paperPicture(2))
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
  const sent = api.callsTo('POST', '/v1/owner/stock/imports')
  expect(sent.map((call) => (call.body as { cash_movement_uuid?: string }).cash_movement_uuid)).toEqual([uuid, uuid])
})

test('a yellow row opens its two choices in place; any other row its sheet', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Piyoz: tuzatish').click()
  const onion = row(page, 'Piyoz')
  await expect(onion.getByRole('button', { name: /^28\skg$/ })).toHaveAttribute('aria-pressed', 'true')
  await shot(page, 'phone-options')
  expect(await unreadable(page)).toEqual([])
  await onion.getByRole('button', { name: /^30\skg$/ }).click()
  await expect(onion.getByRole('button', { name: /^30\skg$/ })).toBeHidden()
  await expect(onion).toContainText(/120\s000/)
  await expect(page.getByText("Qog'ozdagi jami bilan bir xil.")).toBeAttached()

  // "Boshqa": the sheet, with the line of the paper
  await button(page, 'Piyoz: tuzatish').click()
  await onion.getByRole('button', { name: 'Boshqa' }).click()
  const sheet = page.getByRole('dialog', { name: 'Qatorni tuzatish' })
  await expect(sheet.getByRole('combobox', { name: 'Masalliq' })).toHaveValue('Piyoz')
  await expect(sheet.getByLabel("Summasi, so'm")).toHaveValue(/^120\s000$/)
  await shot(page, 'phone-sheet')
  expect(await unreadable(page)).toEqual([])
  await sheet.getByLabel('Miqdori').fill('27,5')
  await sheet.getByLabel("Summasi, so'm").fill('110000')
  await button(page, 'Saqlash').click()
  await expect(onion).toContainText(/27,5\skg/)
  await expect(onion).not.toContainText('tuzatilgan')

  // Another ingredient of the store, found by a part of its name
  await button(page, 'Tomat pastasi: tuzatish').click()
  await sheet.getByRole('combobox', { name: 'Masalliq' }).fill('pomi')
  await expect(sheet.getByRole('option', { name: 'Pomidor' })).toBeVisible()
  await shot(page, 'phone-sheet-search')
  expect(await unreadable(page)).toEqual([])
  await page.keyboard.press('ArrowDown')
  await page.keyboard.press('Enter')
  await expect(sheet.getByRole('combobox', { name: 'Masalliq' })).toHaveValue('Pomidor')
  await button(page, 'Saqlash').click()
  await expect(row(page, 'Pomidor')).not.toContainText('yangi')

  // A name of the list that is only half typed is no choice
  await button(page, 'Sabzi: tuzatish').click()
  await sheet.getByRole('combobox', { name: 'Masalliq' }).fill('Turp')
  await button(page, 'Saqlash').click()
  await expect(sheet.getByText("Ro'yxatdan tanlang yoki yangi masalliq qilib qo'shing")).toBeVisible()
  await sheet.getByRole('option', { name: 'Yangi masalliq: Turp' }).click()
  await button(page, 'Saqlash').click()
  await expect(row(page, 'Turp')).toContainText("Yangi masalliq bo'lib qo'shiladi")

  // Left out, and back again; what was corrected is still there after a reload
  await button(page, 'Guruch (lazer): tuzatish').click()
  await button(page, 'Bu qatorni kiritmaslik').click()
  await expect(row(page, 'Guruch (lazer)')).toHaveCount(0)
  await page.reload()
  await expect(row(page, 'Turp')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Kiritilmaydi' })).toBeVisible()
  await shot(page, 'phone-skipped', true)
  expect(await unreadable(page)).toEqual([])
  await button(page, 'Guruch (lazer): qaytarish').click()
  await expect(row(page, 'Guruch (lazer)')).toBeVisible()
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect((applied(api)[0].body as unknown as Body).lines).toEqual(expect.arrayContaining([expect.objectContaining({ key: '1-4', quantity: '27.5', amount: '110000' }), expect.objectContaining({ key: '1-5', new: { name: 'Turp', base_unit: 'kg', unit: 'kg' } }), expect.objectContaining({ key: '1-6', ingredient_id: 18 })]))
})

test('a number that was typed in the sheet stays when the sheet is closed another way', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Sabzi: tuzatish').click()
  await page.getByLabel('Miqdori').fill('22')
  await page.keyboard.press('Escape')
  await expect(row(page, 'Sabzi')).toContainText(/22\skg/)
})

test('a computer: the photo at the left, the choices in their rows', async ({ page, api, signIn }) => {
  await page.setViewportSize(COMPUTER)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts', STOREKEEPER)
  await expect(page.getByRole('link', { name: '7 ta masalliq omborga kirishni kutmoqda' })).toBeVisible()
  await shot(page, 'computer-receipts')
  expect(await unreadable(page)).toEqual([])
  await page.goto('/stock/receipts/photo')
  await expect(page.getByRole('heading', { name: 'Kirimni tekshirish', level: 1 })).toBeVisible()
  await expect(row(page, 'Piyoz')).toContainText("Qo'lda 30 dan 28 ga tuzatilgan")
  await expect(enter(page)).toBeInViewport()
  await shot(page, 'computer-check')
  expect(await unreadable(page)).toEqual([])

  // The line the person is at is marked on the photo
  await row(page, 'Un (oliy nav)').getByRole('button', { name: /^25\skg$/ }).click()
  await expect(page.getByTestId('line-mark')).toBeVisible()
  await expect(row(page, 'Un (oliy nav)')).toContainText(/1 qop = 25\skg/)
  await button(page, 'Piyoz: tuzatish').click()
  await expect(page.getByRole('dialog', { name: 'Qatorni tuzatish' })).toBeVisible()
  await shot(page, 'computer-sheet')
  expect(await unreadable(page)).toEqual([])
  await page.keyboard.press('Escape')
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  await shot(page, 'computer-done')
})

test('a price far from the usual one turns its row yellow; the next press sends it as seen', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await button(page, 'Sabzi: tuzatish').click()
  await page.getByLabel('Miqdori').fill('2')
  await button(page, 'Saqlash').click()
  await enter(page).click()
  await expect(page.getByText("Narxi keskin o'zgargan qatorlar sariq bo'ldi.", { exact: false })).toBeVisible()
  await expect(row(page, 'Sabzi')).toContainText(/Kilosi 50\s000, avval 5\s000\. To'g'rimi\?/)
  await expect(row(page, 'Sabzi')).toBeInViewport()
  await shot(page, 'phone-jump')
  expect(await unreadable(page)).toEqual([])
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect(applied(api).map((call) => (call.body as unknown as Body).seen_jumps)).toEqual([[], ['1-5']])
  expect(applied(api)[0].idempotencyKey).not.toBe(applied(api)[1].idempotencyKey)
})

test('a refused name stands at its row, and typing afterwards is not disturbed; a lost answer is asked for again', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.market()
  api.stockPhoto.paper.lines[4] = { ...api.stockPhoto.paper.lines[4], ingredient: null, new: { name: 'Tuz <dona>', base_unit: 'kg', unit: 'kg' }, last_price: null }
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await row(page, "Ko'kat").getByRole('button', { name: 'kg', exact: true }).click()
  const count = page.getByRole('textbox', { name: "Ko'kat: Qancha keldi?" })
  await count.fill('1')
  // The kitchen began to make it itself after the paper was read
  api.stockPhoto.ingredients.push({ id: 80, name: 'Tuz <dona>', base_unit: 'kg', price: null, prepared: true })
  await enter(page).click()
  await expect(row(page, 'Tuz <dona>').getByRole('alert')).toBeInViewport()
  await expect(row(page, 'Tuz <dona>').getByRole('alert')).toContainText("buni oshxona o'zi tayyorlaydi")
  await expect(button(page, 'Tuz <dona>: tuzatish')).toBeFocused()
  await shot(page, 'phone-refused')
  await count.click()
  await page.keyboard.type('25')
  await expect(count).toBeFocused()

  await button(page, 'Tuz <dona>: tuzatish').click()
  await page.getByRole('combobox', { name: 'Masalliq' }).fill('Osh tuzi')
  await button(page, 'Saqlash').click()
  // The server did it, the answer did not come: it is asked, and nothing is written twice
  api.stockPhoto.loseAnswers = 1
  await enter(page).click()
  await expect(page.getByText('5 ta masalliq omborga kirdi')).toBeVisible()
  expect(api.stockPhoto.receipts).toHaveLength(4)
})

test('no answer, and meanwhile somebody else wrote other numbers: that is said, and nothing is sent again', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  const opened = api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await page.route(/\/apply$/, (route) => route.abort())
  await enter(page).click()
  // Beside the button that was pressed, however long the list is
  const trouble = page.getByRole('alert').filter({ hasText: 'Javob kelmadi' })
  await expect(trouble).toBeInViewport()
  const [said, pressed] = [(await trouble.boundingBox())!, (await enter(page).boundingBox())!]
  expect(pressed.y - said.y - said.height).toBeLessThan(24)
  await shot(page, 'phone-lost')
  await page.unroute(/\/apply$/)
  api.stockPhoto.apply(opened, { lines: [{ key: '1-1', ingredient_id: 11, quantity: '14', unit: 'kg', amount: '1530000' }] })
  await enter(page).click()
  await expect(page.getByText("sizning ro'yxatingizdagidan farq qiladi")).toBeVisible()
  expect(applied(api)).toHaveLength(0)
  await shot(page, 'phone-applied-other')
  await button(page, 'Kirimga qaytish').click()
  await expect(page).toHaveURL(/\/stock\/receipts$/)
  await expect(page.getByText('masalliq omborga kirdi')).toBeHidden()
})

test('photos that are thrown away while they are read are not asked about any more', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  const opened = api.stockPhoto.start()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda" })).toBeVisible()
  let answer = () => {}
  const held = new Promise<void>((resolve) => (answer = resolve))
  await page.route(/\/stock\/imports\/\d+$/, async (route) => {
    if (route.request().method() !== 'DELETE') return route.continue()
    // The server did it at once, its answer takes longer than the next question would
    const done = await route.fetch()
    await held
    await route.fulfill({ response: done })
  })
  await button(page, 'Bekor qilish').click()
  await button(page, 'Voz kechish').click()
  await expect.poll(() => opened.status).toBe('discarded')
  const asked = api.callsTo('GET', /\/stock\/imports\/\d+$/).length
  await page.waitForTimeout(3500)
  expect(api.callsTo('GET', /\/stock\/imports\/\d+$/)).toHaveLength(asked)
  answer()
  await expect(page).toHaveURL(/\/stock\/receipts$/)
})

test('somebody else was quicker: that is said, and nothing is called done by us', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  const opened = api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(enter(page)).toBeVisible()
  api.stockPhoto.apply(opened, { lines: [{ key: '1-1', ingredient_id: 11, quantity: '15', unit: 'kg', amount: '1530000' }] })
  await enter(page).click()
  await expect(page.getByRole('heading', { name: "Bu kirim allaqachon omborga yozilgan" })).toBeVisible()
  expect(applied(api)).toHaveLength(0)
  await shot(page, 'phone-applied')
  await button(page, 'Kirimga qaytish').click()
  await expect(page.getByText('masalliq omborga kirdi')).toBeHidden()

  // The same with the way out: what is in stock is not thrown away
  const other = api.stockPhoto.ready()
  await page.goto('/stock/receipts/photo')
  await button(page, 'Bu rasmlardan voz kechish').click()
  api.stockPhoto.apply(other, { lines: [{ key: '1-1', ingredient_id: 11, quantity: '15', unit: 'kg', amount: '1530000' }] })
  await button(page, 'Voz kechish').click()
  await expect(page.getByRole('heading', { name: "Bu kirim allaqachon omborga yozilgan" })).toBeVisible()
})

test('a store of two branches: each has its own paper, and the page says whose it is', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.team.branches.push({ ...api.team.branches[0], id: 2, name: 'Yunusobod' })
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts', STOREKEEPER)
  await expect(page.getByRole('link', { name: '7 ta masalliq omborga kirishni kutmoqda' })).toBeVisible()
  await page.locator('main').getByLabel('Filial').last().selectOption({ label: 'Yunusobod' })
  await expect(page.getByRole('link', { name: '7 ta masalliq omborga kirishni kutmoqda' })).toBeHidden()
  await shot(page, 'phone-two-branches')
  await page.getByRole('link', { name: 'Rasmdan kiritish' }).click()
  await expect(page.getByText('Filial: Yunusobod.')).toBeVisible()
  await page.getByTestId('photo-files').setInputFiles(paperPicture(1))
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
  api.stockPhoto.finish(1, null, 2)
  await expect(page.getByText('Filial: Yunusobod.')).toBeVisible()
  await enter(page).click()
  // Back on the page of that very branch
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  await expect(page.locator('main').getByLabel('Filial').last()).toHaveValue('2')
  await expect(button(page, /^Bugun, /)).toBeVisible()
  expect(api.stockPhoto.open(1)).not.toBeNull()
})

test('a receipt that may be this very paper is one line, not a refusal', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.sameAs = { uuid: 'r-3', received_at: '2026-12-29T04:12:00Z', created_by: 'Aziz Karimov' }
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(page.getByText(/Shunga o'xshash kirim bor: .*Aziz Karimov/)).toBeVisible()
  await shot(page, 'phone-same')
  expect(await unreadable(page)).toEqual([])
  // It was said before the press: it is not said again
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect(applied(api)).toHaveLength(1)
  expect(applied(api)[0].body).toMatchObject({ seen_same_as: 'r-3' })
})

test('a colleague booked this very paper meanwhile: that is said beside the button, and the next press goes on', async ({ page, api, signIn }) => {
  api.stockPhoto.ready()
  const said = page.getByText(/kirim bor: .*Dilnoza Rahimova.*tugmani yana bosing/)
  for (const [name, size, colorScheme] of [['phone', PHONE, 'light'], ['dark', PHONE, 'dark'], ['computer', COMPUTER, 'light']] as const) {
    await page.emulateMedia({ colorScheme })
    await page.setViewportSize(size)
    if (name === 'phone') {
      await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
      api.stockPhoto.meanwhile = () => {
        api.stockPhoto.sameAs = { uuid: 'c-7', received_at: '2026-12-30T05:20:00Z', created_by: 'Dilnoza Rahimova' }
      }
      await enter(page).click()
    }
    await expect(said).toBeInViewport()
    await shot(page, `${name}-same-paper`)
    expect(await unreadable(page)).toEqual([])
  }
  expect(applied(api)[0].body).not.toHaveProperty('seen_same_as')
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
  expect(applied(api)[1].body).toMatchObject({ seen_same_as: 'c-7' })
})

test('a limit is said in its own words, and the chosen photos stay', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await page.getByTestId('photo-files').setInputFiles(paperPicture(1))
  api.stockPhoto.spent = true
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByText(SPENT)).toBeVisible()
  // Too many in a minute has no reason and an English word: a sentence of ours
  api.stockPhoto.uploadsLeft = 0
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByText("So'rovlar juda ko'p. Birozdan keyin qayta urinib ko'ring.")).toBeVisible()
  await expect(page.getByRole('img', { name: "Qog'ozning 1-rasmi" })).toBeVisible()
  Object.assign(api.stockPhoto, { uploadsLeft: 1, spent: false })
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
})

test('an unpaid subscription: said in the words of the server at the photos; what was read is still entered', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.locked = true
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await page.getByTestId('photo-files').setInputFiles(paperPicture(1))
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByText(LOCKED)).toBeVisible()
  await expect(page.getByRole('img', { name: "Qog'ozning 1-rasmi" })).toBeVisible()
  await shot(page, 'phone-locked')

  api.stockPhoto.ready()
  await page.reload()
  await enter(page).click()
  await expect(page.getByText('7 ta masalliq omborga kirdi')).toBeVisible()
})

test('every photo that failed is named, and the rest is kept', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.start(3)
  api.stockPhoto.finish(1)
  api.stockPhoto.finish(2, 'unreadable')
  api.stockPhoto.finish(3, 'unreadable')
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(page.getByRole('heading', { name: "2- va 3-rasmlarni o'qib bo'lmadi", level: 1 })).toBeVisible()
  await shot(page, 'phone-failed-two')
  expect(await unreadable(page)).toEqual([])
  await button(page, '1-rasm bilan davom etish').click()
  await expect(page.getByRole('heading', { name: "7 ta masalliq o'qildi", level: 1 })).toBeVisible()
})

test('a paper that could not be read is taken again', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.stockPhoto.start()
  api.stockPhoto.finish(1, 'unreadable')
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await expect(page.getByRole('heading', { name: "1-rasmni o'qib bo'lmadi", level: 1 })).toBeVisible()
  await expect(page.getByText("rasmda masalliqlar ro'yxati yo'q", { exact: false })).toBeVisible()
  await shot(page, 'phone-failed')
  expect(await unreadable(page)).toEqual([])
  await page.getByTestId('photo-files').setInputFiles(paperPicture(1))
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
  api.stockPhoto.finish(1)
  await expect(page.getByRole('heading', { name: "7 ta masalliq o'qildi", level: 1 })).toBeVisible()
})

test('without the feature the page is as it was; with it an expense leads to the photo with its number', async ({ page, api, signIn }) => {
  const uuid = '6f1c1a52-5b0e-4a53-9d0e-1c2b3a4d5e6f'
  api.stockPhoto.purchases = [{ uuid, category: 'market', note: 'Ali bozorga', created_at: '2026-12-30T05:00:00Z', user_name: 'Ali', amount: '911000.00', received_amount: '0.00', remaining_amount: '911000.00', received: false, receipts: 0, suggested_ingredient_id: null }]
  api.stockPhoto.on = false
  await page.setViewportSize(COMPUTER)
  await openSignedIn(page, signIn, '/stock/receipts', STOREKEEPER)
  await expect(button(page, 'Yangi kirim')).toBeVisible()
  await expect(button(page, 'Kirim qilish')).toBeVisible()
  await expect(page.getByText('Rasmdan kiritish')).toHaveCount(0)
  await shot(page, 'computer-off')
  await page.goto('/stock/receipts/photo')
  await expect(page.getByText('Kirimni rasmdan kiritish hozircha ochilmagan')).toBeVisible()

  api.stockPhoto.on = true
  api.stockPhoto.market()
  await page.goto('/stock/receipts')
  const expense = page.getByRole('row', { name: /Ali bozorga/ })
  await expect(expense).toBeVisible()
  await shot(page, 'computer-expense')
  expect(await unreadable(page)).toEqual([])
  await expense.getByRole('link', { name: 'Rasmdan kiritish' }).click()
  await page.getByTestId('photo-files').setInputFiles(paperPicture(2))
  await button(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Qog'oz o'qilmoqda", level: 1 })).toBeVisible()
  expect(api.callsTo('POST', '/v1/owner/stock/imports')[0].body).toMatchObject({ cash_movement_uuid: uuid, branch_id: '1' })
})

for (const [width, height] of [[320, 568], [360, 740], [768, 1024], [1024, 768]]) {
  test(`every step fits ${width} pixels${width < 1024 ? ', also with large text' : ''}`, async ({ page, api, signIn }) => {
    await page.setViewportSize({ width, height })
    await openSignedIn(page, signIn, '/stock/receipts', STOREKEEPER)
    await expect(page.getByRole('link', { name: 'Rasmdan kiritish' })).toBeVisible()
    await noSideways(page)
    await shot(page, `${width}-receipts`)
    for (const paper of ['invoice', 'market']) {
      if (paper === 'market') api.stockPhoto.market()
      api.stockPhoto.ready()
      await page.goto('/stock/receipts/photo')
      if (paper === 'market') await byTheBunch(page)
      await expect(paper === 'market' ? button(page, 'Yana 2 ta joy qoldi') : enter(page)).toBeInViewport()
      await noSideways(page)
      await shot(page, `${width}-${paper}`, true)
      if (width >= 1024) continue
      const large = await page.addStyleTag({ content: 'html { font-size: 200% } :root { --text-footnote: 26px; --text-footnote--line-height: 36px; --text-body: 30px; --text-body--line-height: 40px; --text-headline: 34px; --text-headline--line-height: 44px }' })
      await shot(page, `${width}-${paper}-large`, true)
      await noSideways(page)
      await large.evaluate((style) => style.parentNode?.removeChild(style))
    }
  })
}

test('the dark theme', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  await page.emulateMedia({ colorScheme: 'dark' })
  await openSignedIn(page, signIn, '/stock/receipts', STOREKEEPER)
  await expect(page.getByText('5 ta masalliq')).toBeVisible()
  await shot(page, 'dark-receipts')
  expect(await unreadable(page)).toEqual([])
  for (const paper of ['invoice', 'market']) {
    if (paper === 'market') api.stockPhoto.market()
    api.stockPhoto.ready()
    await page.setViewportSize(PHONE)
    await page.goto('/stock/receipts/photo')
    await expect(page.locator('[data-line]').first()).toBeVisible()
    await shot(page, `dark-${paper}`, true)
    expect(await unreadable(page)).toEqual([])
    await page.setViewportSize(COMPUTER)
    await expect(page.getByRole('heading', { name: 'Kirimni tekshirish' })).toBeVisible()
    await shot(page, `dark-computer-${paper}`)
    expect(await unreadable(page)).toEqual([])
  }
})

for (const [language, left] of [['ru', 'Осталось заполнить: 2'], ['en', 'Places left: 2']]) {
  test(`in ${language} every step fits a narrow phone`, async ({ page, api, context, signIn }) => {
    await page.setViewportSize({ width: 360, height: 740 })
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    await openSignedIn(page, signIn, '/stock/receipts', STOREKEEPER)
    await expect(page.locator('main li').first()).toBeVisible()
    await noSideways(page)
    await shot(page, `${language}-receipts`)
    for (const paper of ['invoice', 'market']) {
      if (paper === 'market') api.stockPhoto.market()
      api.stockPhoto.ready()
      await page.goto('/stock/receipts/photo')
      await expect(page.locator('[data-line]').first()).toBeVisible()
      if (paper === 'market') await byTheBunch(page)
      if (paper === 'market') await expect(button(page, left)).toBeInViewport()
      await noSideways(page)
      await shot(page, `${language}-${paper}`, true)
      expect(await unreadable(page)).toEqual([])
    }
  })
}

test('the main button, the field and the sheet stay above the keyboard of a phone', async ({ page, api, signIn }) => {
  await page.setViewportSize({ width: 320, height: 640 })
  // The keyboard of an iPhone: the page keeps its size, only the part of it that is seen gets smaller
  await page.addInitScript(() => {
    const view = Object.assign(new EventTarget(), { height: 640, offsetTop: 0, scale: 1 })
    Object.defineProperty(window, 'visualViewport', { value: view })
  })
  const keyboard = (covered: number) =>
    page.evaluate((height) => {
      Object.assign(window.visualViewport!, { height: 640 - height })
      window.visualViewport!.dispatchEvent(new Event('resize'))
    }, covered)
  const bottom = async (name: string) => {
    const box = (await button(page, name).boundingBox())!
    return box.y + box.height
  }
  api.stockPhoto.market()
  api.stockPhoto.ready()
  await openSignedIn(page, signIn, '/stock/receipts/photo', STOREKEEPER)
  await byTheBunch(page)
  await keyboard(260)
  await button(page, 'Yana 2 ta joy qoldi').click()
  const field = page.getByRole('textbox', { name: "Ko'kat: Qancha keldi?" })
  await expect(field).toBeFocused()
  expect(await bottom('Yana 2 ta joy qoldi')).toBeLessThanOrEqual(640 - 260)
  await expect.poll(async () => { const box = (await field.boundingBox())!; return box.y + box.height }).toBeLessThanOrEqual((await button(page, 'Yana 2 ta joy qoldi').boundingBox())!.y)
  await shot(page, 'phone-keyboard')
  await button(page, 'Tuz: tuzatish').click()
  await expect.poll(() => bottom('Saqlash')).toBeLessThanOrEqual(640 - 260)
  for (const name of ['Masalliq', 'Miqdori', "Summasi, so'm"]) {
    const typed = page.getByRole('dialog').getByRole(name === 'Masalliq' ? 'combobox' : 'textbox', { name })
    await typed.focus()
    // The whole field stands above the button
    await expect.poll(async () => { const box = (await typed.boundingBox())!; return box.y + box.height }).toBeLessThanOrEqual((await button(page, 'Saqlash').boundingBox())!.y)
  }
  await shot(page, 'phone-sheet-keyboard')
})
