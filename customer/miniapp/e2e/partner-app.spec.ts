import type { Page } from '@playwright/test'
import { unreadable } from './catalogFlow'
import type { FakeApi } from './fakeApi'
import { expect, test } from './fixtures'

// Phase 8 (H1-W): what the partner app adds to the staff part of the Mini App: "Ko'rdim" on an order that accepted itself
// because it was paid online. PARTNER_SHOTS=<dir> also saves the pictures.

const card = (page: Page, code: string) => page.getByRole('article', { name: `Buyurtma #${code}` })
const paid = (api: FakeApi, short_code: string) => api.addOrder({ status: 'accepted', order_type: 'pickup', type: 'pickup', payment_method: 'payme', payment_status: 'paid', short_code })
const asked = (api: FakeApi) => api.calls.filter((call) => call.path.startsWith('/staff/alerts')).map((call) => `${call.method} ${call.path}`)

test.use({ viewport: { width: 360, height: 740 } })

test('without the partner app nothing is new, and the store is asked one question', async ({ page, api }) => {
  api.signInAs('manager')
  const order = paid(api, 'P300')
  api.partner.alertOf(order)
  await page.goto('/manager')
  await expect(card(page, 'P300')).toBeVisible()
  await expect.poll(() => asked(api)).toEqual(['GET /staff/alerts'])
  await page.getByRole('button', { name: '#P300 buyurtmasi: batafsil' }).click()
  await expect(page.getByRole('heading', { name: 'Buyurtma #P300' })).toBeVisible()
  await expect(page.getByRole('button', { name: "Ko'rdim" })).toHaveCount(0)
  expect(asked(api)).toEqual(['GET /staff/alerts'])
  expect(api.callsTo('GET', '/me/permissions')).toHaveLength(0)
})

test('somebody without the right does not get the button', async ({ page, api }) => {
  api.signInAs('manager')
  api.partner.on = true
  api.partner.permissions = ['orders.view']
  api.partner.alertOf(paid(api, 'P301'))
  await page.goto('/manager')
  await expect(card(page, 'P301')).toBeVisible()
  await expect.poll(() => asked(api)).toEqual(['GET /staff/alerts'])
  await expect(page.getByRole('button', { name: "Ko'rdim" })).toHaveCount(0)
})

test('pressed twice it is one record; the order screen says who saw it, until the order moves on', async ({ page, api }) => {
  const me = api.signInAs('manager')
  api.partner.on = true
  const alert = api.partner.alertOf(paid(api, 'P302'))
  const { version } = alert
  await page.goto('/manager')
  await card(page, 'P302').getByRole('button', { name: "Ko'rdim" }).dblclick()
  await expect(card(page, 'P302').getByRole('status')).toHaveText(`Ko'rdi: ${me.name}`)
  expect(asked(api).filter((call) => call.startsWith('POST'))).toHaveLength(1)
  expect(alert).toMatchObject({ version: version + 1, answer: { acked_by: { id: me.id }, ack_via: 'miniapp' } })

  await page.getByRole('button', { name: '#P302 buyurtmasi: batafsil' }).click()
  await expect(page.getByText(`Ko'rdi: ${me.name}`)).toBeVisible()
  await page.getByRole('button', { name: 'Tayyorlashni boshlash' }).click()
  await expect(page.getByRole('button', { name: "Tayyor bo'ldi" })).toBeVisible()
  await expect(page.getByText(`Ko'rdi: ${me.name}`)).toHaveCount(0)
})

for (const screen of ['card', 'order screen'] as const) {
  test(`a second press, at once or late, lands on nothing on the ${screen}`, async ({ page, api }) => {
    const me = api.signInAs('manager')
    api.partner.on = true
    const order = paid(api, 'P306')
    api.partner.alertOf(order)
    await page.goto('/manager')
    if (screen === 'order screen') {
      await page.getByRole('button', { name: '#P306 buyurtmasi: batafsil' }).click()
      await expect(page.getByRole('heading', { name: 'Buyurtma #P306' })).toBeVisible()
    }
    const button = page.getByRole('button', { name: "Ko'rdim" })
    await button.scrollIntoViewIfNeeded()
    const strip = button.locator('xpath=..')
    const before = { button: (await button.boundingBox())!, strip: (await strip.boundingBox())! }
    const text = page.getByText(`Ko'rdi: ${me.name}`)
    const middle = { x: before.button.x + before.button.width / 2, y: before.button.y + before.button.height / 2 }
    // At once, where the first press was (the sound hint above the orders is gone by then and everything has moved up)
    await page.touchscreen.tap(middle.x, middle.y)
    await page.touchscreen.tap(middle.x, middle.y)
    await expect(text).toBeVisible()
    // Later, anywhere the button was: never on the next step that would have moved into its place
    await page.waitForTimeout(700)
    for (const part of [0.05, 0.5, 0.95]) {
      const now = (await text.locator('xpath=..').boundingBox())!
      await page.touchscreen.tap(middle.x, now.y + before.button.y - before.strip.y + before.button.height * part)
      await expect(text).toBeVisible()
    }
    await page.waitForLoadState('networkidle')
    expect(api.calls.filter((call) => call.method === 'POST' && call.path.startsWith('/staff/orders'))).toHaveLength(0)
    expect(order.status).toBe('accepted')
  })
}

test('an answer lost on the way is asked for again, on the order screen too', async ({ page, api }) => {
  const me = api.signInAs('manager')
  api.partner.on = true
  const alert = api.partner.alertOf(paid(api, 'P303'))
  const { version } = alert
  let lost = false
  await page.route('**/staff/alerts/*/ack', async (route) => {
    if (lost) return route.fallback()
    lost = true
    api.partner.answerBy(alert, { id: me.id, name: me.name ?? '' }, 'miniapp')
    await route.abort('connectionreset')
  })
  await page.goto('/manager')
  await page.getByRole('button', { name: '#P303 buyurtmasi: batafsil' }).click()
  const button = page.getByRole('button', { name: "Ko'rdim" })
  await button.click()
  await expect(page.getByText('Javob kelmadi. Yana bir marta bosing.')).toBeVisible()
  await button.click()
  await expect(page.getByText(`Ko'rdi: ${me.name}`)).toBeVisible()
  expect(alert.version).toBe(version + 1)
})

for (const scheme of ['light', 'dark'] as const) {
  test(`the card and the order screen fit and read, ${scheme}`, async ({ page, api }) => {
    api.signInAs('manager')
    api.partner.on = true
    api.partner.alertOf(paid(api, 'P305'))
    const alert = api.partner.alertOf(paid(api, 'P304'))
    await page.emulateMedia({ colorScheme: scheme })
    await page.goto('/manager')
    const look = async (name: string) => {
      // Colours are read once the screen has faded in
      await page.evaluate(() => Promise.all(document.getAnimations().filter((animation) => animation.effect?.getTiming().iterations !== Infinity).map((animation) => animation.finished.catch(() => null))))
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), `${name} is wider than the screen`).toBe(true)
      expect(await unreadable(page), name).toEqual([])
      if (process.env.PARTNER_SHOTS) await page.screenshot({ path: `${process.env.PARTNER_SHOTS}/miniapp-${name}-${scheme}.png`, fullPage: true, animations: 'disabled' })
    }
    const button = card(page, 'P304').getByRole('button', { name: "Ko'rdim" })
    await expect(button).toBeVisible()
    expect((await button.boundingBox())!.height).toBeGreaterThanOrEqual(48)
    api.partner.answerBy(alert, { id: 9, name: 'Muhammadyusufxon Abdurahmonov-Toshmuhammadov' })
    await button.click()
    await expect(card(page, 'P304').getByRole('status')).toContainText('Muhammadyusufxon')
    await look('list')
    await page.getByRole('button', { name: '#P305 buyurtmasi: batafsil' }).click()
    await expect(page.getByRole('button', { name: "Ko'rdim" })).toBeVisible()
    await look('order')
  })
}
