import { expect, test, type Page } from '@playwright/test'
import { accountOf, logSize, moveOrder, smsCodeFor } from '../support/backend'
import { APP_ORIGIN, CustomerApp } from '../support/customerApp'
import { loadSeed, stack } from '../support/env'

// Phase 9, C1-I: the installed customer app's whole way against the real server: somebody nobody knows signs in with the
// SMS code, finds a dish, orders it for pickup, sees the store accept it, opens the app again and deletes the account.
// The page is at https://localhost, as in the phone (support/customerApp.ts). The stack has no payment provider: the way
// to a payment page and back is on the fake server, customer/miniapp/e2e/app/journey.spec.ts.

const PHONE = '+998901000077'

// The certificate of the socket's TLS end is this run's own (scripts/e2e-stack.sh)
test.use({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, locale: 'uz-UZ', ignoreHTTPSErrors: true })

/** Nothing of what the phone keeps to itself is anywhere a script of the page can read it. */
async function expectNoRefreshToken(page: Page, app: CustomerApp): Promise<void> {
  const kept = await page.evaluate(() => JSON.stringify([{ ...localStorage }, { ...sessionStorage }, document.cookie]))
  expect(app.refreshTokens.length).toBeGreaterThan(0)
  for (const token of app.refreshTokens) expect(kept).not.toContain(token)
}

test('the installed app against the real server: sign-in, order, its progress, a second start, deletion', async ({ page }) => {
  test.setTimeout(180_000)
  const seed = loadSeed()
  const app = await CustomerApp.install(page)
  const problems: string[] = []
  const sockets: string[] = []
  page.on('pageerror', (error) => problems.push(error.message))
  page.on('console', (message) => {
    // What the server's lists or the page's own policy refused is said on the console only
    if (message.type() === 'error' && /CORS|Content Security Policy/i.test(message.text())) problems.push(message.text())
  })
  page.on('websocket', (socket) => socket.on('framereceived', (frame) => sockets.push(String(frame.payload))))

  await test.step('a new number and the code of the SMS', async () => {
    const sinceLog = logSize()
    await page.goto(APP_ORIGIN)
    await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
    await page.getByLabel('Telefon raqamingiz').fill(PHONE.slice(4))
    // The server sends one code a minute to one address, and the specs before this one asked from the same one
    await expect(async () => {
      await page.getByRole('button', { name: 'Kod olish', exact: true }).click()
      await expect(page.getByLabel('SMS kod')).toBeVisible({ timeout: 3_000 })
    }).toPass({ intervals: [10_000], timeout: 80_000 })
    await page.getByLabel('SMS kod').fill(await smsCodeFor(PHONE, sinceLog))
    // Nobody knows the person yet
    await page.getByRole('textbox', { name: 'Ism' }).fill('Lola')
    await page.getByRole('button', { name: 'Saqlash', exact: true }).click()
    await expect(page.getByRole('navigation')).toBeVisible()
    expect(app.signedIn).toBe(true)
    expect(await accountOf(app.token!)).toEqual({ status: 200, phone: PHONE })
    await expectNoRefreshToken(page, app)
  })

  let uuid = ''
  await test.step('from the catalogue to a placed order', async () => {
    await page.getByRole('heading', { name: seed.store.name, level: 3 }).click()
    const dish = page
      .getByRole('listitem')
      .filter({ has: page.getByRole('heading', { name: 'Lavash', exact: true }) })
      .filter({ has: page.getByRole('button', { name: /^Qo'shish/ }) })
    await dish.getByRole('button', { name: /^Qo'shish/ }).click()
    await page.getByRole('link', { name: /Savatni ko'rish/ }).click()
    await page.getByRole('button', { name: /Olib ketish/ }).click()
    await expect(page.getByTestId('checkout-total')).toHaveText(/25\s000/)
    const placed = page.waitForResponse((response) => response.request().method() === 'POST' && response.url() === `${stack.backend}/api/v1/orders`)
    await page.getByRole('button', { name: /Buyurtma berish/ }).click()
    const answer = await placed
    expect(answer.status()).toBe(201)
    uuid = ((await answer.json()) as { data: { order_uuid: string } }).data.order_uuid
    // Cash: nothing for the phone to open
    expect(app.opened).toEqual([])
  })

  await test.step('the store accepts it and the app says so', async () => {
    await page.getByRole('navigation').getByRole('link', { name: 'Buyurtmalarim' }).click()
    await expect(page.getByText('Kutilmoqda').first()).toBeVisible()
    await expect.poll(() => sockets.some((frame) => frame.includes('subscription_succeeded')), { message: 'the socket takes the page of the app' }).toBe(true)
    await moveOrder(seed, uuid, 'accepted')
    await expect(page.getByText('Qabul qilindi').first()).toBeVisible()
    await moveOrder(seed, uuid, 'preparing', 'ready', 'delivered')
  })

  await test.step('opened again: still signed in, no second code', async () => {
    const asked = app.asked.filter(({ path }) => path === '/auth/phone/verify').length
    await page.goto(`${APP_ORIGIN}/profile`)
    await expect(page.getByRole('button', { name: "Hisobni o'chirish" })).toBeVisible()
    expect(app.asked.filter(({ path }) => path === '/auth/phone/verify')).toHaveLength(asked)
    await expectNoRefreshToken(page, app)
  })

  await test.step('the account is deleted: the server ends every session of it', async () => {
    const before = app.token!
    await page.getByRole('button', { name: "Hisobni o'chirish" }).click()
    const dialog = page.getByRole('dialog')
    const sinceLog = logSize()
    const consent = dialog.getByRole('checkbox')
    if (await consent.isVisible()) await consent.check()
    await dialog.getByRole('button', { name: 'Davom etish' }).click()
    await dialog.getByRole('textbox').fill(await smsCodeFor(PHONE, sinceLog))
    await expect(dialog).toContainText("So'rovingiz qabul qilindi")
    await dialog.getByRole('button', { name: 'Tushunarli' }).click()
    await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
    await expect.poll(() => app.signedIn).toBe(false)
    expect((await accountOf(before)).status).toBe(401)
  })

  expect(problems).toEqual([])
  app.close()
})
