import type { Page } from '@playwright/test'
import { unreadable } from './axe'
import type { FakeBackend } from './fake/backend'
import { fail } from './fake/types'
import { menuPicture } from './fake/menuphoto'
import { expect, openSignedIn, test } from './fixtures'

// Entering the menu from photos of the paper one (/menu/photo): the photos are chosen and made smaller in the browser, read by the
// server while the person does something else, checked (only the prices the paper does not tell are asked), and put on the menu once.
// SHOTS=<dir> also saves the pictures.

// The text of the browser twice as large
const LARGE = 'html { font-size: 200% } :root { --text-footnote: 26px; --text-footnote--line-height: 36px; --text-body: 30px; --text-body--line-height: 40px; --text-headline: 34px; --text-headline--line-height: 44px }'
const PHONE = { width: 390, height: 844 }
const COMPUTER = { width: 1280, height: 800 }

const shot = async (page: Page, name: string, fullPage = false) => {
  if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/${name}.png`, fullPage, animations: 'disabled' })
}

const main = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: typeof name === 'string' })

/** The store of the drawings: its categories, two dishes that the paper has too, and the feature switched on. */
function choyxona(api: FakeBackend): void {
  api.menuPhoto.on = true
  for (const [id, name] of [[4, "Sho'rvalar"], [5, 'Kaboblar'], [6, 'Salatlar'], [7, 'Non']] as const) api.menu.addCategory(id, name)
  api.menu.products = []
  api.menu.addProduct({ name: "Lag'mon", categoryId: 2, variants: [{ name: '', price: '38000.00' }] })
  api.menu.addProduct({ name: 'Manti, 5 dona', categoryId: 2, variants: [{ name: '', price: '35000.00' }] })
}

const noSideways = async (page: Page) => expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0)

test.beforeEach(({ reverb }) => void reverb)

test('a phone: from the photos of two pages to nineteen dishes on the menu', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  await openSignedIn(page, signIn, '/menu')
  await expect(page.getByRole('link', { name: "Taom qo'shish" })).toBeVisible()
  await shot(page, 'phone-menu')

  // --- The photos
  await page.getByRole('link', { name: 'Rasmdan kiritish' }).click()
  await expect(page.getByRole('heading', { name: 'Menyu rasmlari', level: 1 })).toBeVisible()
  await shot(page, 'phone-choose-empty')
  expect(await unreadable(page)).toEqual([])
  await page.getByTestId('photo-files').setInputFiles([menuPicture(1), menuPicture(2)])
  await expect(page.getByRole('img', { name: 'Menyuning 2-rasmi' })).toBeVisible()
  await shot(page, 'phone-choose')
  expect(await unreadable(page)).toEqual([])
  await main(page, "O'qishni boshlash").click()

  // --- They are being read; nobody has to wait
  await expect(page.getByRole('heading', { name: "Menyu o'qilmoqda", level: 1 })).toBeVisible()
  api.menuPhoto.finish(1)
  await expect(page.getByText('12 ta taom topildi')).toBeVisible()
  await shot(page, 'phone-reading')
  expect(await unreadable(page)).toEqual([])
  await page.getByRole('link', { name: 'Menyuga qaytish' }).last().click()
  await expect(page.getByRole('link', { name: "Rasmlar o'qilmoqda" })).toBeVisible()
  await shot(page, 'phone-menu-reading')
  api.menuPhoto.finish(2)
  await page.getByRole('link', { name: '21 ta taom tekshirishni kutmoqda' }).click()

  // --- Only the prices the paper does not tell are asked
  await expect(page.getByRole('heading', { name: '21 ta taom topildi', level: 1 })).toBeVisible()
  await expect(page.getByRole('heading', { name: "3 ta narxni o'zingiz ko'ring" })).toBeVisible()
  await expect(page.getByText("50 000 deb o'qildi, yonidagilar 5 000–15 000")).toBeVisible()
  await shot(page, 'phone-check')
  await shot(page, 'phone-check-all', true)
  expect(await unreadable(page)).toEqual([])

  // The button leads to the first one; Enter goes on to the next
  await main(page, 'Yana 3 ta narx qoldi').click()
  const mastava = page.getByRole('group', { name: /^Mastava/ })
  await expect(mastava.getByRole('textbox')).toBeFocused()
  await page.keyboard.type('28000')
  await expect(mastava.getByRole('textbox')).toHaveValue(/^28\s000$/)
  await shot(page, 'phone-check-typed')
  await page.keyboard.press('Enter')
  await expect(page.getByRole('group', { name: /^Qo'y go'shti shashlik/ })).toBeFocused()
  await main(page, '28 000').click()
  await expect(page.getByRole('group', { name: /^Qora choy/ })).toBeFocused()

  // What was said is still there after a reload
  await page.reload()
  await expect(main(page, 'Yana 1 ta narx qoldi')).toBeVisible()
  await main(page, 'Boshqa').click()
  await expect(page.getByRole('group', { name: /^Qora choy/ }).getByRole('textbox')).toBeFocused()
  await page.keyboard.type('6000')
  await main(page, 'Tayyor').click()
  await expect(page.getByRole('heading', { name: 'Hamma narx joyida' })).toBeFocused()
  await page.evaluate(() => window.scrollTo(0, 0))
  await shot(page, 'phone-list')
  await shot(page, 'phone-list-all', true)
  expect(await unreadable(page)).toEqual([])

  // --- A dish is corrected, another one left out, a third gets the price of the paper
  await main(page, /To'y oshi/).click()
  const sheet = page.getByRole('dialog', { name: 'Taomni tuzatish' })
  await expect(sheet.getByLabel('Nomi')).toHaveValue("To'y oshi")
  await shot(page, 'phone-dish')
  expect(await unreadable(page)).toEqual([])
  await sheet.getByLabel('Nomi').fill('Osh')
  await sheet.getByLabel("Narxi, so'm: Yarim").fill('25000')
  await main(page, 'Saqlash').click()
  await expect(main(page, /^Osh.*25 000.*38 000/)).toBeVisible()
  await main(page, /^Dimlama/).click()
  await main(page, "Bu taomni qo'shmaslik").click()
  await expect(main(page, "18 ta taomni qo'shish")).toBeVisible()
  await main(page, 'Dimlama: qaytarish').click()
  await expect(page.getByText('narxi bir xil')).toBeVisible()
  await expect(page.getByRole('radio', { name: '38 000 qolsin' })).toBeChecked()
  await page.getByText("35 000 bo'lsin").click()

  // --- On the menu, once
  await main(page, "19 ta taomni qo'shish").dblclick()
  await expect(page.getByText("19 ta taom qo'shildi")).toBeVisible()
  await expect(page.getByText("1 ta taom narxi o'zgardi")).toBeVisible()
  await expect(page).toHaveURL(/\/menu$/)
  await expect(page.getByText('Mastava')).toBeVisible()
  await shot(page, 'phone-done')
  expect(await unreadable(page)).toEqual([])
  const sent = api.callsTo('POST', /\/apply$/)
  expect(sent).toHaveLength(1)
  expect(sent[0].idempotencyKey).toBeTruthy()
  expect(sent[0].body).toMatchObject({ prices: [{ price: 35000, was: 38000 }] })
  expect((sent[0].body as { items: unknown[] }).items).toEqual(
    expect.arrayContaining([
      { key: '1-1', name: 'Mastava', category_id: 4, variants: [{ name: null, unit: 'piece', price: 28000 }] },
      { key: '1-5', name: 'Osh', category_id: 2, variants: [{ name: 'Yarim', unit: 'piece', price: 25000 }, { name: "To'liq", unit: 'piece', price: 38000 }] },
      { key: '1-7', name: 'Qozon kabob', category_id: 2, variants: [{ name: null, unit: 'kg', price: 190000 }] },
      { key: '2-5', name: 'Qora choy', category_id: 3, variants: [{ name: null, unit: 'piece', price: 6000 }] },
    ]),
  )
  // Said once
  await page.reload()
  await expect(page.getByText('Mastava')).toBeVisible()
  await expect(page.getByText("19 ta taom qo'shildi")).toBeHidden()
})

test('a computer: the photo beside the list, and Enter from one price to the next', async ({ page, api, signIn }) => {
  await page.setViewportSize(COMPUTER)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu')
  await expect(page.getByRole('link', { name: '21 ta taom tekshirishni kutmoqda' })).toBeVisible()
  await shot(page, 'computer-menu')
  await page.goto('/menu/photo')
  await expect(page.getByRole('heading', { name: '21 ta taom topildi', level: 1 })).toBeVisible()
  const mark = page.getByTestId('line-mark')
  await expect(mark).toBeVisible()
  await shot(page, 'computer-check')
  expect(await unreadable(page)).toEqual([])

  const field = (name: string) => page.getByRole('group', { name: new RegExp(`^${name}`) }).getByRole('textbox')
  await field('Mastava').fill('28000')
  const first = (await mark.boundingBox())!.y
  await page.keyboard.press('Enter')
  await expect(field("Qo'y go'shti shashlik")).toBeFocused()
  await expect.poll(async () => (await mark.boundingBox())!.y).toBeGreaterThan(first + 50)
  await page.keyboard.type('28000')
  await page.keyboard.press('Enter')
  // The second page comes up with its own dish
  await expect(field('Qora choy')).toBeFocused()
  await expect(main(page, '2-rasm')).toHaveAttribute('aria-pressed', 'true')
  await main(page, '5 000').click()
  await expect(main(page, "19 ta taomni qo'shish")).toBeVisible()
  await shot(page, 'computer-list')
  expect(await unreadable(page)).toEqual([])

  // A price that is emptied is open again
  const manti = page.getByRole('textbox', { name: "Dimlama: Narxi, so'm" })
  await manti.fill('')
  await main(page, 'Yana 1 ta narx qoldi').click()
  await expect(manti).toBeFocused()
  await manti.fill('41000')
  await main(page, "Olivye: qo'shmaslik").click()
  await main(page, "18 ta taomni qo'shish").click()
  await expect(page.getByText("18 ta taom qo'shildi")).toBeVisible()
  await shot(page, 'computer-done')
})

test('an empty menu offers it first; without the feature nothing of it is seen', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  api.menu.products = []
  await openSignedIn(page, signIn, '/menu')
  await expect(page.getByRole('link', { name: "Taom qo'shish" }).first()).toBeVisible()
  await expect(page.getByText('Rasmdan kiritish')).toBeHidden()
  await page.goto('/menu/photo')
  await expect(page.getByText('Menyuni rasmdan kiritish hozircha ochilmagan')).toBeVisible()

  api.menuPhoto.on = true
  await page.goto('/menu')
  await expect(page.getByRole('heading', { name: 'Menyungizni rasmga oling' })).toBeVisible()
  await shot(page, 'phone-offer')
  expect(await unreadable(page)).toEqual([])
  await expect(page.getByRole('link', { name: "Qo'lda kiritish" })).toHaveAttribute('href', '/menu/new')
  await page.setViewportSize(COMPUTER)
  await shot(page, 'computer-offer')
})

test('a blurred photo is taken again, or the work goes on without it', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.start()
  api.menuPhoto.finish(1)
  api.menuPhoto.finish(2, 'unreadable')
  await openSignedIn(page, signIn, '/menu/photo')
  await expect(page.getByRole('heading', { name: "2-rasmni o'qib bo'lmadi", level: 1 })).toBeVisible()
  await expect(page.getByText(/^.*1-\u2060?rasmdagi 12 ta taom tayyor/)).toBeVisible()
  await expect(page.getByRole('img', { name: 'Menyuning 2-rasmi' })).toBeVisible()
  await shot(page, 'phone-failed')
  expect(await unreadable(page)).toEqual([])

  await page.getByTestId('photo-files').setInputFiles(menuPicture(2))
  await expect(page.getByRole('heading', { name: "Menyu o'qilmoqda", level: 1 })).toBeFocused()
  api.menuPhoto.finish(2, 'unreadable')
  await main(page, '1-rasm bilan davom etish').click()
  await expect(page.getByRole('heading', { name: '12 ta taom topildi', level: 1 })).toBeVisible()
  expect(api.callsTo('DELETE', /\/photos\/2$/)).toHaveLength(1)
})

test('the reading service did not answer: the same photos are read again', async ({ page, api, signIn }) => {
  choyxona(api)
  api.menuPhoto.start()
  api.menuPhoto.finish(1, 'unavailable')
  api.menuPhoto.finish(2, 'unavailable')
  await openSignedIn(page, signIn, '/menu/photo')
  await main(page, "Qayta o'qish").click()
  await expect(page.getByRole('heading', { name: "Menyu o'qilmoqda", level: 1 })).toBeVisible()
  await shot(page, 'computer-reading')
  expect(api.callsTo('POST', /\/photos\/[12]$/)).toHaveLength(2)
})

test('dishes under a heading that is no category get one with a single choice', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  for (const dish of api.menuPhoto.dishes.get(2)!) if (dish.heading === 'SALATLAR') Object.assign(dish, { heading: 'GARNIRLAR', category_id: null })
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await expect(main(page, '3 ta narx va 1 ta kategoriya qoldi')).toBeVisible()
  for (const [name, price] of [['Mastava', '28000'], ["Qo'y go'shti", ''], ['Qora choy', '']]) {
    const group = page.getByRole('group', { name: new RegExp(`^${name}`) })
    if (price) {
      await group.getByRole('textbox').fill(price)
      await group.getByRole('textbox').press('Enter')
    } else await group.getByRole('button').first().click()
  }
  const choice = page.getByLabel('GARNIRLAR: qaysi kategoriyaga?')
  await expect(choice).toBeFocused()
  await expect(main(page, 'Yana 1 ta kategoriya qoldi')).toBeVisible()
  await shot(page, 'phone-group')
  expect(await unreadable(page)).toEqual([])
  await choice.selectOption({ label: 'Salatlar' })
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText("19 ta taom qo'shildi")).toBeVisible()
  const items = (api.callsTo('POST', /\/apply$/)[0].body as { items: Array<{ name: string; category_id: number }> }).items
  expect(items.filter((item) => item.category_id === 6).map((item) => item.name)).toEqual(['Achchiq-chuchuk', 'Olivye', 'Bahor salati'])
})

/** Every doubtful price said, as if the person had just done it. */
async function allSaid(page: Page): Promise<void> {
  await page.getByRole('group', { name: /^Mastava/ }).getByRole('textbox').fill('28000')
  await main(page, 'Tayyor').click()
  await main(page, '28 000').click()
  await main(page, '5 000').click()
}

test('a price that changed meanwhile, a refused name and a lost answer', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await allSaid(page)
  await page.getByText("35 000 bo'lsin").click()
  api.menu.products[0].variants[0].price = '40000.00'
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText("Bu taomning menyudagi narxi hozir 40 000 bo'lib qolgan.")).toBeInViewport()
  await expect(page.getByRole('radio', { name: '40 000 qolsin' })).toBeChecked()
  await shot(page, 'phone-price-changed')
  await page.getByText("35 000 bo'lsin").click()

  await main(page, /^Dimlama/).click()
  await page.getByLabel('Nomi').fill('Dimlama <katta>')
  await main(page, 'Saqlash').click()
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText("Taom nomida < va > belgilari bo'lmasin.")).toBeInViewport()
  await expect(main(page, /^Dimlama/)).toBeFocused()
  await shot(page, 'phone-refused')
  await main(page, /^Dimlama/).click()
  await page.getByLabel('Nomi').fill('Dimlama')
  await main(page, 'Saqlash').click()

  // The server did it, the answer did not come: it is asked, and nothing is added twice
  api.menuPhoto.loseAnswers = 1
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText("19 ta taom qo'shildi")).toBeVisible()
  expect(api.menu.products).toHaveLength(21)
  expect(api.menu.products[0].variants[0].price).toBe('35000.00')
})

test('somebody else added the dishes meanwhile, or dropped the photos', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const opened = api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await expect(page.getByRole('heading', { name: '21 ta taom topildi' })).toBeVisible()
  api.menuPhoto.apply(opened, { items: [], prices: [] })
  await page.reload()
  await expect(page.getByRole('heading', { name: "Bu taomlar menyuga qo'shib bo'lingan" })).toBeVisible()
  await shot(page, 'phone-applied')
  await main(page, 'Menyuga qaytish').click()
  await expect(page).toHaveURL(/\/menu$/)

  api.menuPhoto.ready()
  await page.goto('/menu/photo')
  await main(page, 'Bu rasmlardan voz kechish').click()
  await main(page, 'Voz kechish').click()
  await expect(page).toHaveURL(/\/menu$/)
  await page.goto('/menu/photo')
  await expect(page.getByRole('heading', { name: 'Menyu rasmlari' })).toBeVisible()
})

test('the whole photo is opened, made larger and closed', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await main(page, "Mastava: rasmda ko'rish").click()
  const viewer = page.getByRole('dialog', { name: '1-rasm' })
  await expect(viewer.getByTestId('photo-mark')).toBeVisible()
  await shot(page, 'phone-photo')
  expect(await unreadable(page)).toEqual([])
  const image = viewer.getByRole('img')
  const width = async () => (await image.boundingBox())!.width
  const whole = await width()
  await page.keyboard.press('+')
  await expect.poll(width).toBeGreaterThan(whole * 1.4)
  await viewer.getByTestId('photo-stage').dblclick()
  await expect.poll(width).toBeCloseTo(whole, 0)
  await viewer.getByRole('button', { name: '2-rasm' }).click()
  await expect(page.getByRole('dialog', { name: '2-rasm' }).getByTestId('photo-mark')).toBeHidden()
  await page.keyboard.press('Escape')
  await expect(main(page, "Mastava: rasmda ko'rish")).toBeFocused()
})

test('what cannot be opened is said, and more than eight photos are not taken', async ({ page, api, signIn }) => {
  choyxona(api)
  await openSignedIn(page, signIn, '/menu/photo')
  const files = page.getByTestId('photo-files')
  await files.setInputFiles({ name: 'menyu.heic', mimeType: 'image/heic', buffer: Buffer.from('not a picture') })
  await expect(page.getByText('menyu.heic ochilmadi.')).toBeVisible()
  await files.setInputFiles(menuPicture(1))
  await expect(page.getByRole('img', { name: 'Menyuning 1-rasmi' })).toBeVisible()
  await files.setInputFiles(Array.from({ length: 9 }, () => menuPicture(2)))
  await expect(page.getByText("Bir martada ko'pi bilan 8 ta rasm o'qiladi.")).toBeVisible()
  await expect(page.getByRole('img', { name: /^Menyuning \d-rasmi/ })).toHaveCount(8)
  await expect(main(page, 'Yana rasm')).toBeHidden()
  await shot(page, 'computer-choose')
  await main(page, '1-rasmni olib tashlash').click()
  await expect(page.getByRole('img', { name: /^Menyuning \d-rasmi/ })).toHaveCount(7)

  // Photos somebody added meanwhile are not dropped without a word
  api.menuPhoto.ready()
  await main(page, "O'qishni boshlash").click()
  await expect(page.getByRole('alertdialog', { name: 'Tekshirilmagan rasmlar bor' })).toBeVisible()
  await shot(page, 'computer-other')
  await main(page, "Oldingilarini ko'rish").click()
  await expect(page.getByRole('heading', { name: '21 ta taom topildi' })).toBeVisible()
})

for (const [width, height] of [[320, 568], [360, 740], [768, 1024], [1024, 768]]) {
  test(`every step fits ${width} pixels${width < 1024 ? ', also with large text' : ''}`, async ({ page, api, signIn }) => {
    await page.setViewportSize({ width, height })
    choyxona(api)
    for (const dish of api.menuPhoto.dishes.get(2)!) if (dish.heading === 'NON') dish.category_id = null
    await openSignedIn(page, signIn, '/menu')
    await expect(page.getByRole('link', { name: 'Rasmdan kiritish' })).toBeVisible()
    await noSideways(page)
    await shot(page, `${width}-menu`)
    await page.goto('/menu/photo')
    await page.getByTestId('photo-files').setInputFiles([menuPicture(1), menuPicture(2)])
    await expect(main(page, "O'qishni boshlash")).toBeInViewport()
    await noSideways(page)
    await shot(page, `${width}-choose`)
    api.menuPhoto.ready()
    await page.reload()
    await expect(main(page, '3 ta narx va 1 ta kategoriya qoldi')).toBeInViewport()
    await noSideways(page)
    await shot(page, `${width}-check`)
    // A computer with larger text has a narrower page by the browser's own count: it gets the layout of a phone
    if (width >= 1024) return
    const large = await page.addStyleTag({ content: LARGE })
    await noSideways(page)
    await shot(page, `${width}-check-large`)
    await large.evaluate((style) => style.parentNode?.removeChild(style))
  })
}

test('the dark theme', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  await page.emulateMedia({ colorScheme: 'dark' })
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await expect(page.getByRole('heading', { name: '21 ta taom topildi' })).toBeVisible()
  await shot(page, 'dark-check')
  expect(await unreadable(page)).toEqual([])
  await allSaid(page)
  await page.evaluate(() => window.scrollTo(0, 0))
  await shot(page, 'dark-list')
  expect(await unreadable(page)).toEqual([])
  await page.setViewportSize(COMPUTER)
  await shot(page, 'dark-computer')
  expect(await unreadable(page)).toEqual([])
})

for (const [language, left] of [['ru', 'Осталось цен: 3'], ['en', 'Prices left: 3']]) {
  test(`in ${language} every step fits a narrow phone`, async ({ page, api, context, signIn }) => {
    await page.setViewportSize({ width: 360, height: 740 })
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    choyxona(api)
    api.menuPhoto.start()
    await openSignedIn(page, signIn, '/menu/photo')
    await expect(page.getByRole('listitem')).toHaveCount(2)
    await noSideways(page)
    await shot(page, `${language}-reading`)
    api.menuPhoto.finish(1)
    api.menuPhoto.finish(2, 'unreadable')
    await expect(page.getByRole('img')).toBeVisible()
    await noSideways(page)
    await shot(page, `${language}-failed`)
    api.menuPhoto.ready()
    await page.goto('/menu')
    await noSideways(page)
    await shot(page, `${language}-menu`)
    await page.goto('/menu/photo')
    await expect(main(page, left)).toBeInViewport()
    await noSideways(page)
    await shot(page, `${language}-check`, true)
  })
}

test('the main button and the sheet stay above the keyboard of a phone', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  // The keyboard of an iPhone: the page keeps its size, only the part of it that is seen gets smaller
  await page.addInitScript(() => {
    const view = Object.assign(new EventTarget(), { height: 844, offsetTop: 0, scale: 1 })
    Object.defineProperty(window, 'visualViewport', { value: view })
  })
  const keyboard = (height: number) =>
    page.evaluate((covered) => {
      Object.assign(window.visualViewport!, { height: 844 - covered })
      window.visualViewport!.dispatchEvent(new Event('resize'))
    }, height)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await main(page, 'Yana 3 ta narx qoldi').click()
  await keyboard(336)
  const bottom = async (name: string) => {
    const box = (await main(page, name).boundingBox())!
    return box.y + box.height
  }
  expect(await bottom('Yana 3 ta narx qoldi')).toBeLessThanOrEqual(844 - 336)
  await keyboard(0)
  expect(await bottom('Yana 3 ta narx qoldi')).toBeGreaterThan(800)
  await main(page, /^To'y oshi/).click()
  await keyboard(336)
  await expect.poll(() => bottom('Saqlash')).toBeLessThanOrEqual(844 - 336)
  await shot(page, 'phone-dish-keyboard')
})

test('three hundred dishes are typed into without waiting', async ({ page, api, signIn }) => {
  await page.setViewportSize(COMPUTER)
  choyxona(api)
  for (const n of [1, 2]) {
    const own = api.menuPhoto.dishes.get(n)!
    api.menuPhoto.dishes.set(n, Array.from({ length: 150 }, (_, index) => ({ ...own[index % own.length], key: `${n}-${index + 1}`, name: `Taom ${n}-${index + 1}` })))
  }
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await expect(page.getByRole('heading', { name: '300 ta taom topildi' })).toBeVisible()
  const price = page.getByRole('textbox', { name: "Taom 2-150: Narxi, so'm" })
  await price.scrollIntoViewIfNeeded()
  await price.fill('')
  const began = Date.now()
  for (let press = 0; press < 5; press++) {
    await price.pressSequentially('12345678')
    await price.fill('')
  }
  const each = (Date.now() - began) / 45
  if (process.env.SHOTS) console.log(`one key press in a list of 300 dishes: ${Math.round(each)} ms`)
  expect(each).toBeLessThan(150)
})

// --- What an independent look at the screens found ------------------------------------------------------------------------

/** The person comes back to the page, from the camera or another app: everything on it is asked again. */
const comeBack = (page: Page) => page.evaluate(() => window.dispatchEvent(new Event('visibilitychange')))
const broken = () => fail(500, 'Server Error')
const opensImport = async (page: Page) => expect(page.getByRole('heading', { name: '21 ta taom topildi' })).toBeVisible()

test('a refused name is corrected where it stands, also with another refusal below it', async ({ page, api, signIn }) => {
  await page.setViewportSize(COMPUTER)
  choyxona(api)
  for (const dish of api.menuPhoto.dishes.get(1)!) if (['1-7', '1-8'].includes(dish.key)) dish.name += ' <x>'
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await page.getByRole('group', { name: /^Mastava/ }).getByRole('textbox').fill('28000')
  await page.keyboard.press('Enter')
  await main(page, '28 000').click()
  await main(page, '5 000').click()
  await main(page, "19 ta taomni qo'shish").click()
  const name = (key: string) => page.locator(`[data-dish="${key}"]`).getByRole('textbox', { name: 'Nomi' })
  await expect(name('1-7')).toBeFocused()
  await name('1-7').press('ControlOrMeta+a')
  await page.keyboard.type('Osh palov')
  await expect(name('1-7')).toHaveValue('Osh palov')
  await expect(name('1-8')).toHaveValue('Dimlama <x>')
})

test('the chosen photos outlive a failed question to the server', async ({ page, api, signIn }) => {
  choyxona(api)
  await openSignedIn(page, signIn, '/menu/photo')
  await page.getByTestId('photo-files').setInputFiles(menuPicture(1))
  const chosen = page.getByRole('img', { name: 'Menyuning 1-rasmi' })
  await expect(chosen).toBeVisible()
  // Small copies stand here: eight whole photos are more than a phone can hold open
  expect(await chosen.evaluate((image: HTMLImageElement) => Math.max(image.naturalWidth, image.naturalHeight))).toBeLessThanOrEqual(480)
  let asked = 0
  api.menuPhoto.before = (req) => (req.path.endsWith('/open') && ++asked ? broken() : null)
  await comeBack(page)
  // The first time and its repeats
  await expect.poll(() => asked, { timeout: 15_000 }).toBeGreaterThan(0)
  await page.waitForTimeout(8_000)
  await expect(chosen).toBeVisible()
  api.menuPhoto.before = () => null
  await main(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Menyu o'qilmoqda" })).toBeVisible()
  expect(api.callsTo('GET', /\/photos\/1$/)).toHaveLength(0)
})

test('of two doubtful prices of a dish none is lost, retyped or half typed', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const osh = api.menuPhoto.dishes.get(1)!.find((dish) => dish.key === '1-5')!
  for (const variant of osh.variants) Object.assign(variant, { price: null, reason: 'unreadable' })
  api.menuPhoto.dishes.set(1, [osh])
  api.menuPhoto.dishes.set(2, [])
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  const half = page.getByRole('group', { name: "To'y oshi, Yarim" }).getByRole('textbox')
  const whole = page.getByRole('group', { name: "To'y oshi, To'liq" }).getByRole('textbox')
  await half.fill('24000')
  await half.press('Enter')
  await half.fill('2')
  await expect(main(page, 'Yana 2 ta narx qoldi')).toBeVisible()
  await whole.fill('38000')
  await whole.press('Enter')
  await expect(main(page, 'Yana 1 ta narx qoldi')).toBeVisible()
  await half.fill('25000')
  await whole.fill('39000')
  await whole.press('Enter')
  await main(page, "1 ta taomni qo'shish").click()
  await expect(page.getByText("1 ta taom qo'shildi")).toBeVisible()
  expect(api.callsTo('POST', /\/apply$/)[0].body).toMatchObject({ items: [{ variants: [{ price: 25000 }, { price: 39000 }] }] })
})

test('what somebody else added is not told as our own work', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const added = page.getByRole('heading', { name: "Bu taomlar menyuga qo'shib bo'lingan" })
  let opened = api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await allSaid(page)
  // Before the button is pressed: nothing is sent
  api.menuPhoto.apply(opened, { items: [], prices: [] })
  await main(page, "19 ta taomni qo'shish").click()
  await expect(added).toBeVisible()
  expect(api.callsTo('POST', /\/apply$/)).toHaveLength(0)

  // At the same moment
  opened = api.menuPhoto.ready()
  await page.goto('/menu/photo')
  await allSaid(page)
  api.menuPhoto.before = (req) => {
    if (req.path.endsWith('/apply')) api.menuPhoto.apply(opened, { items: [], prices: [] })
    return null
  }
  await main(page, "19 ta taomni qo'shish").click()
  await expect(added).toBeVisible()
  await main(page, 'Menyuga qaytish').click()
  await expect(page).toHaveURL(/\/menu$/)
  await expect(page.getByText(/ta taom qo'shildi/)).toBeHidden()

  // At the same moment, and the server breaks down right after it said so
  opened = api.menuPhoto.ready()
  await page.goto('/menu/photo')
  await allSaid(page)
  let told = false
  api.menuPhoto.before = (req) => {
    if (req.path.endsWith('/apply')) {
      api.menuPhoto.apply(opened, { items: [], prices: [] })
      told = true
    }
    return told && req.method === 'GET' && req.path.endsWith(`/${opened.id}`) ? broken() : null
  }
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText('Xatolik yuz berdi.')).toBeVisible({ timeout: 20_000 })
  api.menuPhoto.before = () => null
  await comeBack(page)
  await expect(added).toBeVisible()
  await expect(page.getByText(/ta taom qo'shildi/)).toBeHidden()
})

test('photos whose dishes are on the menu already are not said to be dropped', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const opened = api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await opensImport(page)
  await main(page, 'Bu rasmlardan voz kechish').click()
  api.menuPhoto.apply(opened, { items: [], prices: [] })
  await main(page, 'Voz kechish').click()
  await expect(page.getByRole('heading', { name: "Bu taomlar menyuga qo'shib bo'lingan" })).toBeVisible()
})

test('every photo that failed is named, and each can be taken again', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.start(3)
  api.menuPhoto.finish(1)
  api.menuPhoto.finish(2, 'unreadable')
  api.menuPhoto.finish(3, 'unavailable')
  await openSignedIn(page, signIn, '/menu/photo')
  await expect(page.getByRole('heading', { name: "2- va 3-rasmlarni o'qib bo'lmadi", level: 1 })).toBeVisible()
  const rows = page.getByRole('main').getByRole('listitem')
  await expect(rows).toHaveCount(2)
  await shot(page, 'phone-failed-two')
  expect(await unreadable(page)).toEqual([])

  // The limit of one import is said in the server's words
  api.menuPhoto.before = (req) => (req.method === 'POST' ? fail(429, "Bitta ro'yxatda ko'pi bilan 16 marta rasm o'qiladi.", undefined, { reason: 'menu_photo_limit' }) : null)
  await rows.last().getByRole('button', { name: "Qayta o'qish" }).click()
  await expect(page.getByText("Bitta ro'yxatda ko'pi bilan 16 marta rasm o'qiladi.")).toBeVisible()
  api.menuPhoto.before = () => null

  await main(page, '1-rasm bilan davom etish').click()
  await expect(page.getByRole('heading', { name: '12 ta taom topildi' })).toBeVisible()
  expect(api.callsTo('DELETE', /\/photos\/[23]$/)).toHaveLength(2)
})

test('while the photos are read: a broken server is not a missing internet, and there is a way out', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const opened = api.menuPhoto.start()
  await openSignedIn(page, signIn, '/menu/photo')
  await expect(page.getByRole('heading', { name: "Menyu o'qilmoqda" })).toBeVisible()
  api.menuPhoto.before = (req) => (req.method === 'GET' && req.path.endsWith(`/${opened.id}`) ? broken() : null)
  await expect(page.getByText('Xatolik yuz berdi.')).toBeVisible({ timeout: 20_000 })
  await expect(page.getByText("Internet yo'q.")).toBeHidden()
  api.menuPhoto.before = () => null
  await main(page, 'Bekor qilish').click()
  await shot(page, 'phone-reading-cancel')
  await page.getByRole('alertdialog').getByRole('button', { name: "Yo'q, qolsin" }).click()
  await main(page, 'Bekor qilish').click()
  await main(page, 'Voz kechish').click()
  await expect(page).toHaveURL(/\/menu$/)
  expect(opened.status).toBe('discarded')
})

test('a photo taken again on another phone is shown as it is now', async ({ page, api, signIn }) => {
  await page.setViewportSize(COMPUTER)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await opensImport(page)
  const image = page.getByRole('button', { name: /^Menyuning 1-rasmi/ }).locator('img')
  await expect(image).toBeVisible()
  const size = () => image.evaluate(async (one: HTMLImageElement) => (await (await fetch(one.src)).blob()).size)
  const before = await size()
  api.menuPhoto.pictures.set(1, menuPicture(2))
  await comeBack(page)
  // Asked in the very moment the old picture is given up, its address answers nothing: asked again
  await expect.poll(() => size().catch(() => before)).not.toBe(before)
})

test('a photo taken again while the dishes were on their way: the list is new, and that is said in one line', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const opened = api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await allSaid(page)
  api.menuPhoto.before = (req) => {
    if (!req.path.endsWith('/apply')) return null
    api.menuPhoto.before = () => null
    opened.items = opened.items.map((item, index) => ({ ...item, key: `9107-${index + 1}` }))
    const told = "Bu taom ro'yxatda yo'q. Sahifani yangilang."
    return { status: 422, body: { success: false, message: told, errors: { 'items.0.key': [told] } } }
  }
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText("ro'yxat yangilandi", { exact: false })).toBeInViewport()
  await expect(page.getByText("Bu taom ro'yxatda yo'q", { exact: false })).toHaveCount(0)
})

test('a colleague set the price of the paper already: there is nothing to choose again', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await allSaid(page)
  await page.getByText("35 000 bo'lsin").click()
  api.menu.products[0].variants[0].price = '35000.00'
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText('Bu taomning menyudagi narxi hozir shu.')).toBeInViewport()
  await expect(page.getByText('qayta tanlang')).toBeHidden()
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText("19 ta taom qo'shildi")).toBeVisible()
})

test('nothing is changed while the dishes are being sent', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await allSaid(page)
  let answer = () => {}
  const held = new Promise<void>((resolve) => (answer = resolve))
  await page.route(/\/apply$/, async (route) => {
    await held
    await route.continue()
  })
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.locator('[inert]').getByText('Dimlama')).toBeVisible()
  await page.getByText('Dimlama').click({ force: true })
  await expect(page.getByRole('dialog')).toBeHidden()
  answer()
  await expect(page.getByText("19 ta taom qo'shildi")).toBeVisible()
})

test('a price with a zero missing is asked about where it is typed', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  const mastava = page.getByRole('group', { name: /^Mastava/ })
  await mastava.getByRole('textbox').fill('2800')
  await mastava.getByRole('textbox').press('Enter')
  await expect(mastava.getByText("28 000 yoki 2 800 so'mmi?")).toBeVisible()
  await shot(page, 'phone-zero')
  expect(await unreadable(page)).toEqual([])
  // The button at the bottom does not take it over either
  await main(page, 'Yana 3 ta narx qoldi').click()
  await expect(mastava.getByRole('button', { name: '28 000', exact: true })).toBeVisible()
  await mastava.getByRole('button', { name: '28 000', exact: true }).click()
  await expect(main(page, 'Yana 2 ta narx qoldi')).toBeVisible()
  const choy = page.getByRole('group', { name: /^Qora choy/ })
  await choy.getByRole('button', { name: 'Boshqa' }).click()
  await choy.getByRole('textbox').fill('150000000')
  await choy.getByRole('textbox').press('Enter')
  await expect(choy.getByText("Narx 100 000 000 so'mdan oshmasin")).toBeVisible()

  // In the sheet of a dish
  await main(page, /^Dimlama/).click()
  const sheet = page.getByRole('dialog', { name: 'Taomni tuzatish' })
  await sheet.getByLabel("Narxi, so'm: ").fill('3000')
  await main(page, 'Saqlash').click()
  await expect(sheet.getByText("30 000 yoki 3 000 so'mmi?", { exact: true })).toBeVisible()
  await sheet.getByRole('button', { name: '3 000', exact: true }).click()
  await main(page, 'Saqlash').click()
  await expect(main(page, /^Dimlama.*3\s000/)).toBeVisible()
  await expect(main(page, 'Yana 2 ta narx qoldi')).toBeVisible()

  // In a row of a computer
  await page.setViewportSize(COMPUTER)
  const row = page.locator('[data-dish="1-3"]')
  await row.getByRole('textbox', { name: "Moshxo'rda: Narxi, so'm" }).fill('260')
  await expect(main(page, 'Yana 3 ta narx qoldi')).toBeVisible()
  await page.keyboard.press('Enter')
  await expect(row.getByText("26 000, 260 000 yoki 260 so'mmi?")).toBeVisible()
  await shot(page, 'computer-zero')
  expect(await unreadable(page)).toEqual([])
  await row.getByRole('button', { name: '26 000', exact: true }).click()
  await expect(main(page, 'Yana 2 ta narx qoldi')).toBeVisible()
})

for (const large of [false, true]) {
  test(`the price that is typed is seen above the keyboard of a small phone${large ? ' with large text' : ''}`, async ({ page, api, signIn }) => {
    await page.setViewportSize({ width: 320, height: 568 })
    await page.addInitScript(() => {
      const view = Object.assign(new EventTarget(), { height: 568, offsetTop: 0, scale: 1 })
      Object.defineProperty(window, 'visualViewport', { value: view })
    })
    choyxona(api)
    for (const dish of api.menuPhoto.dishes.get(2)!) if (dish.heading === 'NON') dish.category_id = null
    api.menuPhoto.ready()
    await openSignedIn(page, signIn, '/menu/photo')
    if (large) await page.addStyleTag({ content: LARGE })
    const button = main(page, '3 ta narx va 1 ta kategoriya qoldi')
    await button.click()
    const field = page.getByRole('group', { name: /^Mastava/ }).getByRole('textbox')
    await expect(field).toBeFocused()
    await page.evaluate(() => {
      Object.assign(window.visualViewport!, { height: 568 - 253 })
      window.visualViewport!.dispatchEvent(new Event('resize'))
    })
    await expect
      .poll(async () => {
        const [box, below] = [(await field.boundingBox())!, (await button.boundingBox())!]
        return box.y >= 0 && box.y + box.height <= below.y && below.y + below.height <= 568 - 253
      })
      .toBe(true)
    await shot(page, `320-keyboard${large ? '-large' : ''}`)
    // What stands still leaves most of the screen to the dishes
    await page.evaluate(() => {
      Object.assign(window.visualViewport!, { height: 568 })
      window.visualViewport!.dispatchEvent(new Event('resize'))
      window.scrollTo(0, 600)
    })
    await expect(page.getByRole('link', { name: 'Menyuga qaytish' })).not.toBeInViewport()
  })
}

test('a price written short, a size of its own and a part of a kilo are shown as the server gives them', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const [soup, , , , osh, , kabob, stew, kebab] = api.menuPhoto.dishes.get(1)!
  Object.assign(soup.variants[0], { reason: 'zeros', options: [32500] })
  Object.assign(stew.variants[0], { price: null, reason: 'zeros', options: [25000, 25] })
  Object.assign(kabob.variants[0], { name: '0,5 kg', unit: 'piece', price: 95000 })
  osh.variants = [osh.variants[0]]
  api.menu.addProduct({ name: "To'y oshi", variants: [{ name: "to'liq", unit: 'piece', price: '38000.00' }] })
  api.menu.addProduct({ name: "Mol go'shti shashlik", variants: [{ name: '1 six', price: '22000.00' }, { name: '2 six', price: '40000.00' }] })
  api.menuPhoto.dishes.set(1, [soup, osh, kabob, stew, kebab])
  api.menuPhoto.dishes.set(2, [])
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  const mastava = page.getByRole('group', { name: /^Mastava/ })
  await expect(mastava.getByText("Narxi qisqa yozilgan. To'lig'i shumi?")).toBeVisible()
  await expect(mastava.getByRole('button')).toHaveText([/32\s500/, 'Boshqa'])
  // 25 so'm is no price: only what it stands for is offered
  const short = page.getByRole('group', { name: /^Dimlama/ })
  await expect(short.getByRole('button')).toHaveText([/25\s000/, 'Boshqa'])
  await expect(page.getByText('0,5 kg')).toBeVisible()
  // The menu has another size of it: no price of the one is offered to the other, and it is said what becomes of this one
  await expect(page.getByText(/bo'lsin/)).toHaveCount(0)
  const separate = page.locator('[data-dish="1-5"]').getByText("Menyuda «To'y oshi» bor (to'liq). Bu alohida taom bo'lib qo'shiladi.")
  await expect(separate).toBeVisible()
  // Of the kebab the menu has two sizes, and this may be one of them: it is not added
  await expect(page.locator('[data-dish="1-9"]')).toContainText("Mol go'shti shashlik")
  await expect(page.getByRole('heading', { name: "Menyuda bor, qayta qo'shilmaydi" })).toBeVisible()
  await shot(page, 'phone-short')
  expect(await unreadable(page)).toEqual([])
  await page.setViewportSize(COMPUTER)
  await expect(separate).toBeVisible()
  await shot(page, 'computer-separate')
  await page.setViewportSize(PHONE)
  await mastava.getByRole('button').first().click()
  await short.getByRole('button').first().click()
  await main(page, "4 ta taomni qo'shish").click()
  await expect(page.getByText("4 ta taom qo'shildi")).toBeVisible()
  expect(api.menu.products.filter((product) => product.name === "To'y oshi").map((product) => Number(product.variants[0].price)).sort()).toEqual([24000, 38000])
})

test('too many uploads in a minute: it is said, and the photos stay', async ({ page, api, signIn }) => {
  choyxona(api)
  api.menuPhoto.uploadsLeft = 0
  await openSignedIn(page, signIn, '/menu/photo')
  await page.getByTestId('photo-files').setInputFiles(menuPicture(1))
  await main(page, "O'qishni boshlash").click()
  await expect(page.getByText("So'rovlar juda ko'p. Birozdan keyin qayta urinib ko'ring.")).toBeVisible()
  await expect(page.getByRole('img', { name: 'Menyuning 1-rasmi' })).toBeVisible()
  api.menuPhoto.uploadsLeft = 10
  await main(page, "O'qishni boshlash").click()
  await expect(page.getByRole('heading', { name: "Menyu o'qilmoqda" })).toBeVisible()
})

test('numbers that were read and may be no price are shown and asked about', async ({ page, api, signIn }) => {
  await page.setViewportSize({ width: 320, height: 720 })
  choyxona(api)
  const [soup, broth, noodles, , , , kabob] = api.menuPhoto.dishes.get(1)!
  Object.assign(soup.variants[0], { reason: 'unreadable', options: [2024] })
  Object.assign(broth.variants[0], { price: null, reason: 'zeros', options: [800, 800000] })
  Object.assign(noodles.variants[0], { price: null, reason: 'corrected', options: [800, 500, 300, 800000, 500000, 300000] })
  Object.assign(kabob.variants[0], { name: '0,5 kg', unit: 'piece', price: null, reason: 'unreadable', options: [190000] })
  api.menuPhoto.dishes.set(1, [soup, broth, noodles, kabob])
  api.menuPhoto.dishes.set(2, [])
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  const group = (name: string) => page.getByRole('group', { name: new RegExp(`^${name}`) })
  await expect(group('Mastava')).toContainText("2 024 deb o'qildi. Narxi shumi?")
  await expect(group('Mastava').getByRole('button')).toHaveText([/2\s024/, 'Boshqa'])
  await expect(group("Sho'rva")).toContainText("800 deb o'qildi")
  await expect(group("Moshxo'rda").getByRole('button')).toHaveCount(7)
  await expect(group('Qozon kabob')).toContainText("190 000 deb o'qildi. Narxi shumi?")
  await expect(page.getByText("Narxi rasmda ko'rinmayapti")).toHaveCount(0)
  await noSideways(page)
  await group("Moshxo'rda").scrollIntoViewIfNeeded()
  await shot(page, '320-numbers')
  await group('Mastava').getByRole('button').first().click()
  await expect(main(page, 'Yana 3 ta narx qoldi')).toBeVisible()
})

// --- What the second look found ------------------------------------------------------------------------------------------

/** A list with every price said, on a phone. */
async function checked(page: Page, api: FakeBackend, signIn: Parameters<typeof openSignedIn>[1]) {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const opened = api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await allSaid(page)
  return opened
}
const byHand = (api: FakeBackend, name: string, size = '', price = '40000.00') => api.menu.addProduct({ name, variants: [{ name: size, price }] })
const applied = (api: FakeBackend) => api.callsTo('POST', /\/apply$/)

test('what went wrong stands beside the button, wherever the list is', async ({ page, api, signIn }) => {
  const opened = await checked(page, api, signIn)
  await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight))
  const trouble = page.getByRole('alert').filter({ hasText: /\S/ })
  api.menuPhoto.before = (req) => (req.method === 'GET' && req.path.endsWith(`/${opened.id}`) ? broken() : null)
  await main(page, "19 ta taomni qo'shish").click()
  await expect(trouble).toHaveText('Xatolik yuz berdi. Qayta urinib ko\'ring.')
  await expect(trouble).toBeInViewport({ ratio: 1 })
  await shot(page, 'phone-trouble')
  api.menuPhoto.before = (req) => (req.path.endsWith('/apply') ? broken() : null)
  await main(page, "19 ta taomni qo'shish").click()
  await expect(trouble).toHaveText("Server javob bermadi. Tugmani yana bosing: taomlar ikki marta qo'shilmaydi.")
  await expect(trouble).toBeInViewport({ ratio: 1 })
  await page.setViewportSize(COMPUTER)
  await expect(trouble).toBeInViewport({ ratio: 1 })
  await shot(page, 'computer-trouble')
})

test('dishes added by hand meanwhile leave the list by name, and nothing is sent before that is seen', async ({ page, api, signIn }) => {
  await checked(page, api, signIn)
  await main(page, /^Dimlama/).click()
  await page.getByLabel('Nomi').fill('Dimlama katta')
  await main(page, 'Saqlash').click()
  await main(page, /^Olivye/).click()
  await page.getByLabel('Nomi').fill('Olivye salati')
  await main(page, 'Saqlash').click()
  byHand(api, "Sho'rva")
  // By the name that was typed, in any spelling; the paper's own name is another dish now
  byHand(api, 'Димлама (катта)')
  byHand(api, 'Olivye')
  // Another size is another dish
  byHand(api, 'Tovuq shashlik', '2 six')
  byHand(api, 'Jigar shashlik', '2 six')
  byHand(api, 'Jigar shashlik', '1 six')
  await main(page, "19 ta taomni qo'shish").click()
  const told = page.getByText(/ro'yxatdan olindi\.$/)
  await expect(told).toHaveText("«Sho'rva», «Dimlama katta», «Jigar shashlik» menyuga qo'shib bo'lingan, ro'yxatdan olindi.")
  await expect(told).toBeInViewport({ ratio: 1 })
  expect(applied(api)).toHaveLength(0)
  await shot(page, 'phone-taken')
  await main(page, "16 ta taomni qo'shish").click()
  await expect(page.getByText("16 ta taom qo'shildi")).toBeVisible()
  const names = (applied(api)[0].body as { items: Array<{ name: string }> }).items.map((item) => item.name)
  expect(names).toContain('Olivye salati')
  expect(names).toContain('Tovuq shashlik')
  expect(names).not.toContain('Dimlama katta')
})

test('a dish that shows up on the menu while the list is open is named too, and the marks of the list stay', async ({ page, api, signIn }) => {
  await page.clock.install()
  await checked(page, api, signIn)
  await main(page, /^Dimlama/).click()
  await page.getByLabel('Nomi').fill('Dimlama <katta>')
  await main(page, 'Saqlash').click()
  await main(page, "19 ta taomni qo'shish").click()
  const refused = page.getByText("Taom nomida < va > belgilari bo'lmasin.")
  await expect(refused).toBeVisible()
  byHand(api, "Sho'rva")
  byHand(api, 'Tovuq shashlik', '2 six')
  // What was asked a moment ago is not asked again
  await page.clock.fastForward(16_000)
  await comeBack(page)
  await expect(page.getByText("«Sho'rva» menyuga qo'shib bo'lingan, ro'yxatdan olindi.")).toBeInViewport({ ratio: 1 })
  await expect(page.getByText("Menyuda «Tovuq shashlik» bor (2 six). Bu alohida taom bo'lib qo'shiladi.")).toBeVisible()
  await expect(refused).toBeVisible()
})

test('after an error with nothing saved the menu is looked at again before the second try', async ({ page, api, signIn }) => {
  await checked(page, api, signIn)
  api.menuPhoto.before = (req) => (req.path.endsWith('/apply') ? broken() : null)
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText('Server javob bermadi.')).toBeVisible()
  api.menuPhoto.before = () => null
  byHand(api, 'Dimlama')
  await main(page, "19 ta taomni qo'shish").click()
  await expect(page.getByText("«Dimlama» menyuga qo'shib bo'lingan, ro'yxatdan olindi.")).toBeVisible()
  await main(page, "18 ta taomni qo'shish").click()
  await expect(page.getByText("18 ta taom qo'shildi")).toBeVisible()
  expect(api.menu.products.filter((product) => product.name === 'Dimlama')).toHaveLength(1)
})

for (const press of [true, false]) {
  test(`a price changed after the lost answer is not said to be on the menu${press ? '' : ', also when the page finds out by itself'}`, async ({ page, api, signIn }) => {
    const opened = await checked(page, api, signIn)
    api.menuPhoto.loseAnswers = 1
    api.menuPhoto.before = (req) => (opened.status === 'applied' && req.method === 'GET' && req.path.endsWith(`/${opened.id}`) ? broken() : null)
    await main(page, "19 ta taomni qo'shish").click()
    await expect(page.getByText('Server javob bermadi.')).toBeVisible()
    await main(page, /^Dimlama/).click()
    await page.getByLabel("Narxi, so'm: ").fill('45000')
    await main(page, 'Saqlash').click()
    api.menuPhoto.before = () => null
    if (press) await main(page, "19 ta taomni qo'shish").click()
    else await comeBack(page)
    await expect(page.getByRole('heading', { name: "Bu taomlar menyuga qo'shib bo'lingan" })).toBeVisible()
    await expect(page.getByText("Keyingi o'zgarishlaringiz menyuga tushmagan bo'lishi mumkin. Narxlarni Menyu sahifasida to'g'rilang.")).toBeVisible()
    await main(page, 'Menyuga qaytish').click()
    await expect(page).toHaveURL(/\/menu$/)
    await expect(page.getByText(/ta taom qo'shildi/)).toBeHidden()
  })
}

test('the reading ends while the photos are being thrown away: it is back to the menu all the same', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  const opened = api.menuPhoto.start()
  await openSignedIn(page, signIn, '/menu/photo')
  let answer = () => {}
  const held = new Promise<void>((resolve) => (answer = resolve))
  await page.route(new RegExp(`/menu-imports/${opened.id}$`), async (route) => {
    if (route.request().method() === 'DELETE') await held
    await route.continue()
  })
  await main(page, 'Bekor qilish').click()
  await main(page, 'Voz kechish').click()
  api.menuPhoto.finish(1)
  api.menuPhoto.finish(2)
  // Longer than the page waits between two questions
  await page.waitForTimeout(4_000)
  await expect(page.getByRole('alertdialog')).toBeVisible()
  answer()
  await expect(page).toHaveURL(/\/menu$/)
  expect(opened.status).toBe('discarded')
})

test('why a photo was not taken is said at that photo', async ({ page, api, signIn }) => {
  await page.setViewportSize(PHONE)
  choyxona(api)
  api.menuPhoto.start()
  api.menuPhoto.finish(1, 'unavailable')
  api.menuPhoto.finish(2, 'unavailable')
  api.menuPhoto.uploadsLeft = 1
  await openSignedIn(page, signIn, '/menu/photo')
  await main(page, "Qayta o'qish").click()
  await expect(page.getByRole('heading', { name: "Menyu o'qilmoqda", level: 1 })).toBeVisible()
  const rows = page.getByRole('main').getByRole('listitem')
  await expect(rows.nth(1)).toContainText("So'rovlar juda ko'p.")
  await expect(rows.nth(0)).not.toContainText("So'rovlar juda ko'p.")
  await shot(page, 'phone-photo-refused')
})

test('with large text on a small phone a price keeps its room, and the question about its zeros is seen', async ({ page, api, signIn }) => {
  await page.setViewportSize({ width: 320, height: 568 })
  choyxona(api)
  api.menuPhoto.ready()
  await openSignedIn(page, signIn, '/menu/photo')
  await page.addStyleTag({ content: LARGE })
  const mastava = page.getByRole('group', { name: /^Mastava/ })
  const field = mastava.getByRole('textbox')
  await field.fill('2800')
  expect((await field.boundingBox())!.width).toBeGreaterThan(180)
  await field.press('Enter')
  const question = mastava.getByText("28 000 yoki 2 800 so'mmi?")
  await expect.poll(async () => {
    const [box, bar] = [(await question.boundingBox())!, (await main(page, 'Yana 3 ta narx qoldi').boundingBox())!]
    return box.y >= 0 && box.y + box.height <= bar.y
  }).toBe(true)
  await noSideways(page)
  await shot(page, '320-zero-large')
})
