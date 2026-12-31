import { expect, test, type Browser, type BrowserContext, type Page } from '@playwright/test'
import { ApiError, artisan, logSize, partner, placeCustomerOrder, signedInitData, smsCodeFor } from '../support/backend'
import { loadSeed, stack, type Seed } from '../support/env'

// Phase 8, H2: a branch's pause ("Band") through the pages' own code and the real server. The manager starts it in the partner
// web; the customer's Mini App says closed on the store's card, on its menu and in a cart filled before; the owner's Mini App
// shows it on the page of the branches, and a form opened there during the pause and saved after it does not close the branch
// again. The pause ends by the scheduler's command, then once more by hand. The store gets the partner app for this file only:
// the order journey after it runs as before.

let seed: Seed
let web: Page
let customer: Page
let owner: Page
const contexts: BrowserContext[] = []
let codeAskedAt = 0

async function miniApp(browser: Browser, user: { id: string; first_name: string }): Promise<Page> {
  const context = await browser.newContext({ baseURL: stack.miniApp, viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 })
  contexts.push(context)
  await context.addInitScript((data) => {
    const key = '__telegram__initParams'
    if (sessionStorage.getItem(key) === null) {
      sessionStorage.setItem(key, JSON.stringify({ tgWebAppData: data, tgWebAppVersion: '8.0', tgWebAppPlatform: 'web' }))
    }
  }, signedInitData(user))
  return context.newPage()
}

const NOT_ACCEPTING = 'Hozir buyurtma qabul qilmayapti'
const branchRow = () => web.getByRole('listitem').filter({ has: web.getByRole('heading', { name: seed.branch.name }) })
const storeCard = () => customer.getByRole('link').filter({ has: customer.getByRole('heading', { name: seed.store.name }) }).first()
const add = () =>
  customer
    .getByRole('listitem')
    .filter({ has: customer.getByRole('heading', { name: 'Lavash', exact: true }) })
    .getByRole('button', { name: /^Qo'shish/ })
const order = () => customer.getByRole('button', { name: /^Buyurtma berish/ })
// What cannot be undone does not answer a press within 0.7 s of its appearing or of another press (useMainButton.ts and
// useSettled.ts in customer/miniapp/src/hooks)
const settled = () => customer.waitForTimeout(750)

async function pause(minutes: string): Promise<void> {
  await branchRow().getByRole('button', { name: `${seed.branch.name}: pauza qo'yish` }).click()
  const dialog = web.getByRole('dialog', { name: `${seed.branch.name}: pauza` })
  await dialog.getByRole('radio', { name: minutes }).check()
  await dialog.getByRole('button', { name: "Pauza qo'yish" }).click()
  await expect(dialog).toHaveCount(0)
  await expect(branchRow()).toContainText('gacha pauza')
}

async function customerSees(open: boolean): Promise<void> {
  await customer.goto('/')
  await expect(storeCard()).toBeVisible()
  await expect(storeCard().getByText(/^(Yopiq|Hozir buyurtma qabul qilmayapti)$/)).toHaveCount(open ? 0 : 1)
  await customer.goto(`/store/${seed.store.uuid}`)
  await expect(customer.getByRole('heading', { name: seed.store.name, level: 1 })).toBeVisible()
  await expect(customer.getByRole('status').filter({ hasText: /qabul qil/ })).toHaveCount(open ? 0 : 1)
  await customer.goto('/cart')
  await customer.getByRole('button', { name: /Olib ketish/ }).click()
  if (open) await expect(order()).toBeEnabled()
  else {
    await expect(customer.getByRole('alert').filter({ hasText: NOT_ACCEPTING })).toBeVisible()
    await expect(order()).toHaveCount(0)
  }
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async ({ browser }) => {
  seed = loadSeed()
  partner('on', seed.store.id)
  const context = await browser.newContext({ baseURL: stack.partnerWeb, viewport: { width: 1360, height: 900 } })
  contexts.push(context)
  web = await context.newPage()
  customer = await miniApp(browser, { id: seed.customer.telegram_id, first_name: 'Aziz' })
  owner = await miniApp(browser, { id: seed.owner.telegram_id, first_name: 'Olim' })
})

test.afterEach(async ({}, testInfo) => {
  if (testInfo.status === testInfo.expectedStatus) return
  for (const [name, page] of [['partner-web', web], ['customer', customer], ['owner', owner]] as const) {
    if (page && !page.isClosed()) await testInfo.attach(name, { body: await page.screenshot(), contentType: 'image/png' })
  }
})

test.afterAll(async () => {
  for (const context of contexts) await context.close()
  partner('off', seed.store.id)
  // One sign-in code a minute from one address: the owner asks for theirs in the order journey, next
  await new Promise((resolve) => setTimeout(resolve, Math.max(0, codeAskedAt + 62_000 - Date.now())))
})

test('before the pause: the manager is in the partner web, the customer has a cart that can be ordered', async () => {
  const sinceLog = logSize()
  await web.goto('/login')
  await web.getByLabel('Telefon raqami').fill('901000002')
  codeAskedAt = Date.now()
  await web.getByRole('button', { name: 'Kod yuborish' }).click()
  await web.getByLabel('SMS kod').fill(await smsCodeFor(seed.manager.phone, sinceLog))
  await web.getByRole('button', { name: 'Kirish' }).click()
  await expect(web).toHaveURL(/\/dashboard/)
  await web.getByRole('navigation').getByRole('link', { name: 'Filiallar', exact: true }).click()
  await expect(branchRow()).toBeVisible()

  await customer.goto(`/store/${seed.store.uuid}`)
  await add().click()
  await settled()
  await customer.getByRole('link', { name: /^Savat, 1 ta taom/ }).click()
  await customerSees(true)
})

test('paused in the partner web: the card, the menu, the cart and the checkout of the Mini App say closed', async () => {
  // The cart is on the screen already and knows nothing yet: the server refuses the order and says why
  await expect(order()).toBeEnabled()
  await pause('30 daqiqa')
  await settled()
  await order().click()
  await expect(customer.getByText(/hozir ishlamayapti|hozir yopiq|qabul qilmayapti/).first()).toBeVisible()
  await expect(customer.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toHaveCount(0)
  await customerSees(false)
  await expect(placeCustomerOrder(seed, [{ product: 'Lavash', quantity: 1 }])).rejects.toThrow(ApiError)
})

test('the Mini App of the staff shows the pause; its form, opened before the end and saved after it, leaves the branch open', async () => {
  await owner.goto('/admin/branches')
  await expect(owner.getByText('Pauzada', { exact: true })).toBeVisible()
  await expect(owner.getByText(/^\d\d:\d\d gacha pauza$/)).toBeVisible()
  await owner.getByRole('button', { name: `${seed.branch.name}: ish vaqtini tahrirlash` }).click()
  // The form names the state as it is: only another one, chosen by the person, would end the pause
  await expect(owner.getByRole('button', { name: 'Pauzada', exact: true })).toHaveAttribute('aria-pressed', 'true')

  partner('passes', seed.branch.id)
  artisan('branches:end-pauses')
  await owner.getByRole('button', { name: 'Saqlash' }).click()
  await expect(owner.getByRole('button', { name: 'Saqlash' })).toHaveCount(0)
  await expect(owner.getByText('Hozir ochiq')).toBeVisible()

  await customerSees(true)
  // The partner web reads the branch again by itself
  await expect(branchRow()).not.toContainText('gacha pauza', { timeout: 75_000 })
})

test('paused again and opened by hand: the customer orders', async () => {
  await pause('15 daqiqa')
  await customerSees(false)
  await branchRow().getByRole('button', { name: `${seed.branch.name}: hozir ochish` }).click()
  await expect(web.getByText(`${seed.branch.name} ochildi, buyurtma qabul qiladi.`)).toBeVisible()
  await customerSees(true)
  await settled()
  await order().click()
  await expect(customer.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()

  // Taken back: the order journey starts from an empty board
  await settled()
  await customer.getByRole('link', { name: 'Buyurtmani kuzatish' }).click()
  const active = customer.getByRole('region', { name: 'Faol buyurtmalar' })
  await active.getByRole('link', { name: /: batafsil$/ }).first().click()
  await settled()
  await customer.getByRole('button', { name: /Bekor qilish/ }).click()
  await settled()
  await customer.getByRole('dialog').getByRole('button', { name: 'Bekor qilish', exact: true }).click()
  await expect(customer.getByTestId('order-status')).toHaveText('Bekor qilindi')
  await customer.goto('/orders')
  await expect(customer.getByRole('region', { name: 'Buyurtmalar tarixi' })).toBeVisible()
  await expect(active).toHaveCount(0)
})
