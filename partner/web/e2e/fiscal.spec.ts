import type { Page } from '@playwright/test'
import { expect, openSignedIn, test } from './fixtures'

// Fiskal tayyorlik: the products without an MXIK are filled in the table and saved in one go. The fake backend refuses a code
// that is not 17 digits, as the real one does, and a saved product leaves the list.

const MXIK_OSH = '10202001001000000'
const MXIK_LAGMON = '10202001002000000'

test('the MXIK codes of the menu are filled in one table and saved together', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.menu.addProduct({ name: 'Somsa', variants: [{ name: 'dona', price: '8000.00' }] })
  await openSignedIn(page, signIn, '/fiscal')

  await expect(page.getByRole('heading', { name: 'Fiskal', level: 1 })).toBeVisible()
  await expect(page.getByText("MXIK'siz taom va xizmat: 3")).toBeVisible()
  await expect(page.getByLabel('Osh: MXIK kodi')).toBeVisible()

  // A short code is refused on the spot and the row cannot be saved
  await page.getByLabel('Osh: MXIK kodi').fill('12345')
  await expect(page.getByText("MXIK kodi 17 ta raqamdan iborat bo'lishi kerak.")).toBeVisible()
  await expect(page.getByRole('button', { name: 'Osh: saqlash' })).toBeDisabled()

  await page.getByLabel('Osh: MXIK kodi').fill(MXIK_OSH)
  await page.getByLabel('Lagmon: MXIK kodi').fill(MXIK_LAGMON)
  await page.getByLabel('Lagmon: qadoq kodi').fill('1234567')
  await expect(page.getByRole('button', { name: 'Hammasini saqlash (2)' })).toBeEnabled()
  await page.getByRole('button', { name: 'Hammasini saqlash (2)' }).click()

  await expect(page.getByText('2 ta taom saqlandi.')).toBeVisible()
  await expect(page.getByText("MXIK'siz taom va xizmat: 1")).toBeVisible()
  await expect(page.getByLabel('Osh: MXIK kodi')).toHaveCount(0)
  await expect(page.getByLabel('Somsa: MXIK kodi')).toBeVisible()

  // P3-26: only the fiscal fields went out (PATCH /owner/products/{id}/fiscal); the rest of each product is untouched
  expect(api.calls.filter((call) => call.method === 'POST' && /^\/v1\/owner\/products\/\d+$/.test(call.path))).toHaveLength(0)
  const saves = api.calls.filter((call) => call.method === 'PATCH' && /^\/v1\/owner\/products\/\d+\/fiscal$/.test(call.path))
  expect(saves).toHaveLength(2)
  const bodies = saves.map((call) => call.body)
  expect(bodies).toContainEqual({ mxik_code: MXIK_OSH })
  expect(bodies).toContainEqual({ mxik_code: MXIK_LAGMON, package_code: '1234567' })
  expect(api.menu.products.find((product) => product.name === 'Osh')).toMatchObject({ mxik_code: MXIK_OSH })
  expect(api.menu.products.find((product) => product.name === 'Lagmon')?.variants).toHaveLength(2)
  expect(api.menu.products.find((product) => product.name === 'Osh')).toMatchObject({ name: 'Osh', category_id: 2, is_active: true })
})

test("the server's reason for a refused row stays in the row, and the other rows are saved", async ({ page, api, signIn, reverb }) => {
  void reverb
  await openSignedIn(page, signIn, '/fiscal')
  await page.getByLabel('Osh: MXIK kodi').fill('00000000000000000')
  await page.getByLabel('Lagmon: MXIK kodi').fill(MXIK_LAGMON)
  await page.getByRole('button', { name: 'Hammasini saqlash (2)' }).click()

  await expect(page.getByText("1 ta taom saqlandi.")).toBeVisible()
  await expect(page.getByText("1 ta taom saqlanmadi: sababi qatorda ko'rsatilgan.")).toBeVisible()
  await expect(page.getByText("Bu MXIK tasnifda yo'q.")).toBeVisible()
  await expect(page.getByLabel('Osh: MXIK kodi')).toHaveValue('00000000000000000')
  await expect(page.getByLabel('Lagmon: MXIK kodi')).toHaveCount(0)

  // Fix the refused one and save it by itself
  await page.getByLabel('Osh: MXIK kodi').fill(MXIK_OSH)
  await page.getByRole('button', { name: 'Osh: saqlash' }).click()
  await expect(page.getByText('Hamma taomda MXIK bor')).toBeVisible()
  expect(api.menu.products.map((product) => product.mxik_code)).toEqual([MXIK_OSH, MXIK_LAGMON])
})

test('the fiscal settings show the driver as a test one and save a charge code', async ({ page, api, signIn, reverb }) => {
  void reverb
  await openSignedIn(page, signIn, '/fiscal')
  await page.getByRole('tab', { name: 'Soliq sozlamalari' }).click()
  await expect(page.getByText(/Hozir cheklar haqiqiy soliq tizimiga yuborilmaydi/)).toBeVisible()
  await expect(page.getByText(/buxgalter bilan tasdiqlanmagan/)).toBeVisible()
  await page.getByLabel('Xona puli: MXIK').fill('1234')
  await page.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page.getByText("MXIK kodi 17 ta raqamdan iborat bo'lishi kerak.")).toBeVisible()
  await page.getByLabel('Xona puli: MXIK').fill('10202002001000000')
  await page.getByRole('button', { name: 'Saqlash' }).click()
  await expect(page.getByText('Fiskal sozlamalar saqlandi.')).toBeVisible()
  expect(api.fiscal.charges.room_fee.mxik).toBe('10202002001000000')
  expect(api.callsTo('PUT', '/v1/owner/fiscal/settings')[0].body).toEqual({ fiscal_settings: { enabled: true, charges: { room_fee: { mxik: '10202002001000000' } } } })
})

test('a failed receipt is opened and sent again', async ({ page, api, signIn, reverb }) => {
  void reverb
  const receipt = api.fiscal.addReceipt({ status: 'failed', error: 'Provayder javob bermadi', attempts: 3 })
  await openSignedIn(page, signIn, '/fiscal')
  await page.getByRole('tab', { name: 'Fiskal cheklar' }).click()
  await page.getByRole('button', { name: /Chekni ochish/ }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByText('Provayder javob bermadi')).toBeVisible()
  await dialog.getByRole('button', { name: 'Qayta yuborish' }).click()
  await expect(dialog.getByText('Chek qayta yuborildi.')).toBeVisible()
  expect(receipt.status).toBe('issued')
})

// The ways out of a refused receipt, on the owner's phone (360 px wide) and on a desktop
const overflow = (page: Page) =>
  page.evaluate(() => {
    const dialog = document.querySelector('[role=dialog]')!
    const edge = Math.min(dialog.getBoundingClientRect().right, window.innerWidth)
    // On a desktop the table of lines scrolls inside its own box; on a phone its rows are cards and its head is hidden
    const cut = [...dialog.querySelectorAll('*')].filter((el) => !el.closest('thead') && (window.innerWidth < 640 || !el.closest('table')) && el.getBoundingClientRect().right > edge + 1)
    return [...(document.documentElement.scrollWidth > window.innerWidth ? ['the page'] : []), ...cut.map((el) => el.outerHTML.slice(0, 120))]
  })
const REFUSED = {
  status: 'failed',
  non_fiscal: false,
  error: `Sinov provayderi chekni rad etdi: 1-qator "Osh", MXIK ${MXIK_OSH} noto'g'ri (sandbox: reject_mxik).`,
  failure_kind: 'refused',
  may_be_registered: false,
  can_rebuild: true,
  revisions: [],
} as const

for (const [name, viewport] of [['phone', { width: 360, height: 800 }], ['desktop', { width: 1360, height: 900 }]] as const) {
  test(`a refused receipt is put right and sent again (${name})`, async ({ page, api, signIn, reverb, context }) => {
    void reverb
    await page.setViewportSize(viewport)
    const osh = api.menu.products.find((product) => product.name === 'Osh')!
    osh.mxik_code = MXIK_OSH
    const receipt = api.fiscal.addReceipt({ ...REFUSED, revisions: [] })
    await openSignedIn(page, signIn, '/fiscal')
    await page.getByRole('tab', { name: 'Fiskal cheklar' }).click()
    await expect(page.getByText('Rad etilgan')).toBeVisible()
    await page.getByRole('button', { name: /Chekni ochish/ }).click()
    const dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('alert')).toContainText('Chek rad etildi: Sinov provayderi')
    expect(await overflow(page)).toEqual([])

    await dialog.getByRole('button', { name: 'Qayta yuborish' }).click()
    await expect(dialog.getByText("Chek ma'lumoti o'zgarmagan.", { exact: false })).toBeVisible()
    await expect(dialog.getByText('Xato shu qatorda')).toBeVisible()
    // The dish opens in a window of its own; the code is put right there
    const [dish] = await Promise.all([context.waitForEvent('page'), dialog.getByRole('link', { name: /MXIKni tuzatish/ }).click()])
    expect(new URL(dish.url()).pathname).toBe(`/menu/${osh.id}`)
    await dish.close()
    osh.mxik_code = MXIK_LAGMON
    await dialog.getByRole('button', { name: "Ma'lumotni yangilash" }).click()
    await expect(dialog.getByText(MXIK_LAGMON)).toBeVisible()
    await expect(dialog.getByText(MXIK_OSH)).toBeVisible()
    expect(await overflow(page)).toEqual([])

    await dialog.getByRole('button', { name: 'Tuzatib qayta yuborish' }).click()
    await expect(dialog.getByText("Chek ro'yxatdan o'tdi.")).toBeVisible()
    await expect(dialog.getByRole('region', { name: 'Avvalgi yuborishlar' })).toContainText('Aziza')
    expect(await overflow(page)).toEqual([])
    expect(receipt.status).toBe('issued')
  })
}

test('a receipt made on another till is marked by hand, with a second yes when ours may be registered (phone)', async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize({ width: 360, height: 800 })
  const receipt = api.fiscal.addReceipt({ ...REFUSED, status: 'pending', failure_kind: 'unanswered', may_be_registered: true, can_rebuild: false, error: 'timeout', revisions: [] })
  await openSignedIn(page, signIn, '/fiscal')
  await page.getByRole('tab', { name: 'Fiskal cheklar' }).click()
  await page.getByRole('button', { name: /Chekni ochish/ }).click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.getByText("Fiskal xizmatdan hali javob yo'q.")).toBeVisible()
  await dialog.getByRole('button', { name: 'Chek boshqa kassada chiqarilgan' }).click()
  await dialog.getByLabel('Kassa (terminal) raqami').fill('EP000111')
  await dialog.getByLabel('Chek raqami').fill('4217')
  await dialog.getByLabel('Chek vaqti').fill('2026-12-01T10:30')
  await dialog.getByLabel('Chek summasi').fill('70 000')
  await dialog.getByLabel('Chek rasmi').setInputFiles({ name: 'chek.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('jpg') })
  await dialog.getByLabel('Sabab').fill("Internet yo'q edi")
  await dialog.getByRole('checkbox').check()
  expect(await overflow(page)).toEqual([])
  await dialog.getByRole('button', { name: 'Belgilash' }).click()
  await dialog.getByRole('checkbox', { name: 'Tushundim, baribir belgilansin' }).check()
  expect(await overflow(page)).toEqual([])
  await dialog.getByRole('button', { name: 'Baribir belgilash' }).click()
  await expect(dialog.getByText("Chek qo'lda belgilandi. Rizqim uni boshqa yubormaydi.")).toBeVisible()
  await expect(dialog.getByText("Qo'lda belgilangan", { exact: true })).toBeVisible()
  expect(receipt).toMatchObject({ status: 'issued', provider: 'manual', receipt_number: '4217' })
  const facts = dialog.getByRole('region', { name: 'Boshqa kassadagi chek' })
  await expect(facts).toContainText('EP000111')
  await expect(facts).toContainText('Unda summa ikki marta hisoblangan.')
  await expect(facts.getByRole('img', { name: 'Chek rasmi' })).toBeVisible()
  expect(await facts.getByRole('img').evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(900)
  expect(await overflow(page)).toEqual([])
})

test("a receipt goes under the regime of the sale's day unless the owner chooses today's (phone)", async ({ page, api, signIn, reverb }) => {
  void reverb
  await page.setViewportSize({ width: 360, height: 800 })
  api.fiscal.taxRegime = 'turnover'
  const receipt = api.fiscal.addReceipt({ ...REFUSED, tax_regime: 'vat', revisions: [] })
  await openSignedIn(page, signIn, '/fiscal')
  await page.getByRole('tab', { name: 'Fiskal cheklar' }).click()
  await page.getByRole('button', { name: /Chekni ochish/ }).click()
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('button', { name: 'Qayta yuborish' }).click()
  await expect(dialog.getByText("Soliq rejimi sotuvdan keyin o'zgargan.")).toBeVisible()
  await expect(dialog.getByRole('radio', { name: /^Sotuv kunidagi rejim bilan/ })).toBeChecked()
  await dialog.getByRole('radio', { name: /^Bugungi rejim bilan/ }).check()
  expect(await overflow(page)).toEqual([])
  await dialog.getByRole('button', { name: /qayta yuborish/i }).click()
  await expect(dialog.getByText("Chek ro'yxatdan o'tdi.")).toBeVisible()
  expect(receipt).toMatchObject({ status: 'issued', tax_regime: 'turnover' })
})
