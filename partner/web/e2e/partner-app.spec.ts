import type { Page } from '@playwright/test'
import { unreadable } from './axe'
import { expect, openSignedIn, OWNER, test, type Account } from './fixtures'
import type { FakeBackend } from './fake/backend'

// Phase 8 (H1-W): what the partner app adds to the order board: "Ko'rdim" on an order that accepted itself, and the warning
// that no phone would ring. The server is held against the contract's fixtures (fake/partner.ts). SHOTS=<dir> also saves
// the pictures.

const ALERTS = '/v1/staff/alerts'
const TITLE = "Buyurtmani qabul qilishga tayyor telefon yo'q"
const card = (page: Page, code: string) => page.getByRole('article', { name: `#${code}` })
const seen = (page: Page, code: string) => card(page, code).getByRole('button', { name: "Ko'rdim" })
const warning = (page: Page) => page.getByRole('region', { name: TITLE })
const answers = (api: FakeBackend) => api.callsTo('POST', /^\/v1\/staff\/alerts\/\d+\/ack$/)
const asked = (api: FakeBackend) => api.calls.filter((call) => call.path.startsWith(ALERTS) || call.path === '/v1/staff/app/bootstrap').map((call) => `${call.method} ${call.path}`)
const person = (over: Partial<Account>): Account => ({ ...OWNER, id: 8, name: 'Dilshod Menejer', role: 'manager', branchId: 1, branchName: 'Chilonzor', ...over })
const fits = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)

test('a store without the partner app has nothing new, and is asked one question', async ({ page, api, signIn, reverb }) => {
  api.partner.addPaidOrder({ short_code: 'PUL1' })
  api.partner.silent = [1, 2]
  await openSignedIn(page, signIn, '/orders')
  await expect(card(page, 'PUL1')).toBeVisible()
  await expect.poll(() => asked(api)).toEqual([`GET ${ALERTS}`])
  // The board reads its orders again: the store is not asked again
  await expect.poll(() => reverb.subscribed).toContain('private-store.1')
  const reads = api.callsTo('GET', '/v1/staff/orders').length
  const other = api.orders.add({ short_code: 'YANGI1' })
  reverb.emitOrder('order.created', { uuid: other.uuid, status: 'new', branch_id: 1 }, ['private-store.1'])
  await expect(card(page, 'YANGI1')).toBeVisible()
  expect(api.callsTo('GET', /^\/v1\/staff\/orders/).length).toBeGreaterThan(reads)
  await expect(seen(page, 'PUL1')).toHaveCount(0)
  await expect(card(page, 'PUL1').getByRole('status')).toHaveCount(0)
  await expect(warning(page)).toHaveCount(0)
  expect(asked(api)).toEqual([`GET ${ALERTS}`])
})

test('"Ko\'rdim" pressed twice is one record, says who, and goes when the order moves on', async ({ page, api, signIn, reverb }) => {
  api.partner.on = true
  const { order, alert } = api.partner.addPaidOrder({ short_code: 'PUL1' })
  const { version } = alert
  api.partner.addPaidOrder({ short_code: 'PUL2' })
  await openSignedIn(page, signIn, '/orders')
  await seen(page, 'PUL1').dblclick()
  await expect(card(page, 'PUL1').getByRole('status')).toHaveText("Ko'rdi: Olim Egamov")
  await expect(seen(page, 'PUL1')).toHaveCount(0)
  await expect(seen(page, 'PUL2')).toBeVisible()
  // The card did not open the order
  await expect(page.getByRole('dialog')).toHaveCount(0)
  expect(answers(api)).toHaveLength(1)
  expect(alert).toMatchObject({ state: 'acked', version: version + 1, answer: { acked_by: { id: OWNER.id, name: OWNER.name }, ack_via: 'web' } })

  order.status = 'preparing'
  reverb.emitOrder('order.status_changed', { uuid: order.uuid, status: 'preparing', branch_id: 1 }, ['private-store.1'])
  await expect(page.getByRole('region', { name: /Tayyorlanmoqda/ }).getByRole('article', { name: '#PUL1' }).or(card(page, 'PUL1'))).toBeVisible()
  await expect(card(page, 'PUL1').getByRole('status')).toHaveCount(0)
})

test('a late second press lands on nothing: not on the next step that would have moved into its place', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.on = true
  const { order } = api.partner.addPaidOrder({ short_code: 'PUL1' })
  await page.setViewportSize({ width: 360, height: 900 })
  await openSignedIn(page, signIn, '/orders')
  await seen(page, 'PUL1').scrollIntoViewIfNeeded()
  const { x, y, width, height } = (await seen(page, 'PUL1').boundingBox())!
  // The finger may land anywhere on the button
  for (const part of [0.5, 0.05, 0.95]) {
    await page.mouse.click(x + width / 2, y + height * part)
    await expect(card(page, 'PUL1').getByRole('status')).toHaveText("Ko'rdi: Olim Egamov")
  }
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(page.getByRole('alertdialog')).toHaveCount(0)
  expect(api.callsTo('POST', /^\/v1\/staff\/orders\//)).toHaveLength(0)
  expect(order.status).toBe('accepted')
})

test('somebody else saw it first: the press says who, and their answer is heard without a press', async ({ page, api, signIn, reverb }) => {
  api.partner.on = true
  const first = api.partner.addPaidOrder({ short_code: 'PUL1' })
  const second = api.partner.addPaidOrder({ short_code: 'PUL2' })
  await openSignedIn(page, signIn, '/orders')
  await expect(seen(page, 'PUL2')).toBeVisible()
  await expect.poll(() => reverb.subscribed).toContain('private-store.1')

  const dilnoza = { id: 9, name: 'Dilnoza Karimova' }
  api.partner.answerBy(first.alert, dilnoza)
  const answered = first.alert.version
  await seen(page, 'PUL1').click()
  await expect(card(page, 'PUL1').getByRole('status')).toHaveText("Ko'rdi: Dilnoza Karimova")
  expect(first.alert.version).toBe(answered)

  api.partner.answerBy(second.alert, dilnoza)
  reverb.emit('private-store.1', 'alert.closed', { alert_id: second.alert.id, order_uuid: second.order.uuid, state: 'acked', version: second.alert.version })
  await expect(seen(page, 'PUL2')).toHaveCount(0)
  expect(answers(api)).toHaveLength(1)
})

test('an answer lost on the way is asked for again and is still one record', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.on = true
  const { alert } = api.partner.addPaidOrder({ short_code: 'PUL1' })
  let lost = false
  await page.route('**/v1/staff/alerts/*/ack', async (route) => {
    if (route.request().method() !== 'POST' || lost) return route.fallback()
    lost = true
    await route.fetch()
    await route.abort('connectionreset')
  })
  await openSignedIn(page, signIn, '/orders')
  await seen(page, 'PUL1').click()
  await expect(card(page, 'PUL1').getByRole('status')).toHaveText('Javob kelmadi. Yana bir marta bosing.')
  const recorded = structuredClone(alert)
  expect(recorded.answer.acked_by).toEqual({ id: OWNER.id, name: OWNER.name })
  await seen(page, 'PUL1').click()
  await expect(card(page, 'PUL1').getByRole('status')).toHaveText("Ko'rdi: Olim Egamov")
  expect(alert).toEqual(recorded)
})

test('somebody who may not accept orders is shown and asks nothing', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.on = true
  api.partner.silent = [1, 2]
  api.partner.addPaidOrder({ short_code: 'PUL1' })
  await openSignedIn(page, signIn, '/orders', person({ permissions: ['orders.view'] }))
  await expect(card(page, 'PUL1')).toBeVisible()
  await page.waitForLoadState('networkidle')
  await expect(seen(page, 'PUL1')).toHaveCount(0)
  await expect(warning(page)).toHaveCount(0)
  expect(asked(api)).toEqual([])
})

test("the warning names the person's own branches and goes when a phone is ready", async ({ page, api, signIn, reverb }) => {
  api.partner.on = true
  api.partner.silent = [1, 2]
  await openSignedIn(page, signIn, '/orders')
  await expect(warning(page)).toContainText('Filiallar: Chilonzor, Yunusobod.')
  await expect(warning(page)).toContainText('«Signalni sinash»')

  // One phone is ready: the board's next reads say so, without the page being opened again
  api.partner.silent = [2]
  const order = api.orders.add({ short_code: 'YANGI1' })
  await expect(async () => {
    reverb.emitOrder('order.status_changed', { uuid: order.uuid, status: 'new', branch_id: 1 }, ['private-store.1'])
    await expect(warning(page)).toContainText('Filial: Yunusobod.', { timeout: 1_000 })
  }).toPass({ timeout: 30_000 })

  // The manager of Chilonzor has a ready phone; the other branch is not theirs to mend
  await page.context().clearCookies()
  await openSignedIn(page, signIn, '/orders', person({}))
  await expect.poll(() => api.callsTo('GET', '/v1/staff/app/bootstrap').length).toBeGreaterThan(1)
  await page.waitForLoadState('networkidle')
  await expect(warning(page)).toHaveCount(0)
})

test('a cashier marks orders but is not warned about phones', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.partner.on = true
  api.partner.silent = [1, 2]
  api.partner.addPaidOrder({ short_code: 'PUL1' })
  await openSignedIn(page, signIn, '/orders', person({ name: 'Kamola Kassir', role: 'cashier', permissions: ['orders.view', 'orders.manage'] }))
  await seen(page, 'PUL1').press('Enter')
  await expect(card(page, 'PUL1').getByRole('status')).toHaveText("Ko'rdi: Kamola Kassir")
  await expect(warning(page)).toHaveCount(0)
  expect(api.callsTo('GET', '/v1/staff/app/bootstrap')).toHaveLength(0)
})

for (const { width, theme, language, button } of [
  { width: 1360, theme: 'light', language: 'uz', button: "Ko'rdim" },
  { width: 360, theme: 'light', language: 'uz', button: "Ko'rdim" },
  { width: 360, theme: 'dark', language: 'uz', button: "Ko'rdim" },
  { width: 360, theme: 'light', language: 'ru', button: 'Просмотрено' },
  { width: 360, theme: 'dark', language: 'en', button: 'Seen' },
] as const) {
  test(`the board fits and reads at ${width} px, ${theme}, ${language}`, async ({ page, context, api, signIn, reverb }) => {
    void reverb
    api.partner.on = true
    api.partner.silent = [1, 2]
    api.partner.addPaidOrder({ short_code: 'PUL2' })
    const { alert } = api.partner.addPaidOrder({ short_code: 'PUL1' })
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    await page.setViewportSize({ width, height: 900 })
    await page.emulateMedia({ colorScheme: theme })
    await openSignedIn(page, signIn, '/orders')
    const press = card(page, 'PUL1').getByRole('button', { name: button, exact: true })
    await expect(press).toBeVisible()
    await expect(page.getByRole('region').filter({ hasText: 'Yunusobod' }).first()).toBeVisible()
    expect((await press.boundingBox())!.height).toBeGreaterThanOrEqual(48)
    api.partner.answerBy(alert, { id: 9, name: 'Muhammadyusufxon Abdurahmonov-Toshmuhammadov' })
    await press.click()
    await expect(card(page, 'PUL1').getByRole('status')).toContainText('Muhammadyusufxon')
    expect(await fits(page), 'wider than the screen').toBe(true)
    expect(await unreadable(page)).toEqual([])
    if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/panel-board-${width}-${theme}-${language}.png`, fullPage: true, animations: 'disabled' })
  })
}
