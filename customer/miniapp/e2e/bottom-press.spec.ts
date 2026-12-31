import type { Locator, Page } from '@playwright/test'
import { addLavashToCart, addressRow, mainButton, pause, productCard } from './cartFlow'
import { expect, test, userStorageKey } from './fixtures'
import { hostedByTelegram } from './telegramHost'

// What stands at the bottom comes, goes and moves with the page, and the finger of a double tap stays where it was. A press
// there is taken only for what was there already when the finger came down the first time (src/hooks/pressGuard.ts).

test.use({ locale: 'uz-UZ', viewport: { width: 390, height: 844 } })

const HOME = { id: 1, title: 'Uy', address: 'Chilonzor 9, 14-uy', lat: 41.2856, lng: 69.2037, is_default: true }

test.beforeEach(async ({ page, api }) => {
  void api // it opens the launch first
  if (test.info().project.name !== 'app') await hostedByTelegram(page)
  await page.addInitScript(({ key, address }) => {
    if (!localStorage.getItem(key)) localStorage.setItem(key, JSON.stringify({ state: { addresses: [address], selectedAddressId: 1 }, version: 1 }))
  }, { key: userStorageKey('address-storage'), address: HOME })
})

const tabs = (page: Page) => page.getByTestId('bottom-dock').getByRole('navigation')
const noticeX = (page: Page) => page.getByTestId('consent-notice').getByRole('button')
const closeNotice = async (page: Page) => {
  await pause(page)
  await noticeX(page).click()
  await expect(page.getByTestId('consent-notice')).toHaveCount(0)
}

/** Taps at one place of the screen, whatever stands there by then. */
async function tapAt(page: Page, target: Locator, gaps: number[], along = 0.5) {
  const { x, y, width, height } = (await target.boundingBox())!
  const [left, top] = [x + width * along, y + height / 2]
  await page.touchscreen.tap(left, top)
  for (const gap of gaps) {
    await page.waitForTimeout(gap)
    await page.touchscreen.tap(left, top)
  }
}

for (const gap of [150, 300, 500]) {
  test(`the X of the notice tapped twice, ${gap} ms apart, orders nothing`, async ({ page, api }) => {
    await addLavashToCart(page)
    await expect(mainButton(page)).toBeEnabled()
    await pause(page)
    await tapAt(page, noticeX(page), [gap])
    await expect(page.getByTestId('consent-notice')).toHaveCount(0)
    await page.waitForTimeout(700)
    expect(api.callsTo('POST', '/orders')).toHaveLength(0)
    // Nothing is stuck: one careful tap orders
    await tapAt(page, mainButton(page), [])
    await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()
    expect(api.callsTo('POST', '/orders')).toHaveLength(1)
  })
}

for (const notice of [true, false]) {
  for (const along of [0.15, 0.4, 0.65, 0.9]) {
    test(`a step's button tapped twice at ${along}: the tabs that come back ${notice ? 'and the notice ' : ''}are not pressed`, async ({ page, api }) => {
      await addLavashToCart(page)
      if (!notice) await closeNotice(page)
      const steps: [string, () => Promise<void>][] = [
        ['Tayyor', () => page.getByRole('button', { name: /^Promo-kod/ }).click()],
        ['Manzilni saqlash', async () => {
          await addressRow(page).click()
          await page.getByRole('button', { name: 'Manzilni tahrirlash: Uy' }).click()
        }],
      ]
      for (const [name, open] of steps) {
        await open()
        await expect(mainButton(page)).toHaveText(name)
        await pause(page)
        await tapAt(page, mainButton(page), [250], along)
        await expect(tabs(page)).toBeVisible()
        await page.waitForTimeout(500)
        await expect(page).toHaveURL(/\/cart$/)
        await expect(page.getByTestId('consent-notice')).toHaveCount(notice ? 1 : 0)
        expect(page.context().pages()).toHaveLength(1)
      }
      expect(api.callsTo('POST', '/orders')).toHaveLength(0)
    })
  }
}

test("the way to the cart on a shop's page tapped twice opens the cart and nothing after it", async ({ page, api }) => {
  await page.goto(`/store/${api.store.uuid}`)
  await productCard(page, 'Lavash').getByRole('button', { name: /^Qo'shish/ }).click()
  const bar = page.getByTestId('cart-bar').getByRole('link')
  await expect(bar).toBeVisible()
  for (const along of [0.15, 0.4, 0.65, 0.9]) {
    await page.goto(`/store/${api.store.uuid}`)
    await expect(bar).toBeVisible()
    await pause(page)
    await tapAt(page, bar, [250], along)
    await page.waitForTimeout(800)
    await expect(page).toHaveURL(/\/cart$/)
  }
  expect(api.callsTo('POST', '/orders')).toHaveLength(0)
})

test('"Buyurtma berish" tapped twice: the order is confirmed on the screen and the way on is not taken', async ({ page, api }) => {
  await addLavashToCart(page)
  await closeNotice(page)
  await expect(mainButton(page)).toBeEnabled()
  await pause(page)
  await tapAt(page, mainButton(page), [350])
  await page.waitForTimeout(700)
  await expect(page.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeVisible()
  expect(api.callsTo('POST', '/orders')).toHaveLength(1)
  await page.getByRole('link', { name: 'Buyurtmani kuzatish' }).tap()
  await expect(page).toHaveURL(/\/orders/)
})

test('who taps on and on gets through', async ({ page }) => {
  await addLavashToCart(page)
  await closeNotice(page)
  await page.getByRole('button', { name: /^Promo-kod/ }).click()
  await expect(mainButton(page)).toHaveText('Tayyor')
  await pause(page)
  // The first tab stands under the button's left end
  await tapAt(page, mainButton(page), [250, 250, 350], 0.02)
  await expect(page).not.toHaveURL(/\/cart/)
})

test('two quick taps on tabs that did not move both work', async ({ page }) => {
  await page.goto('/')
  await closeNotice(page)
  await pause(page)
  const tab = (name: string) => tabs(page).getByRole('link', { name })
  const [orders, profile] = [(await tab('Buyurtmalar').boundingBox())!, (await tab('Profil').boundingBox())!]
  await page.touchscreen.tap(orders.x + orders.width / 2, orders.y + orders.height / 2)
  await expect(page).toHaveURL(/\/orders$/)
  await page.touchscreen.tap(profile.x + profile.width / 2, profile.y + profile.height / 2)
  await expect(page).toHaveURL(/\/profile$/)
})

test('the keyboard and a screen reader press at once what has just come', async ({ page }) => {
  await addLavashToCart(page)
  await page.getByRole('button', { name: /^Promo-kod/ }).tap()
  await expect(mainButton(page)).toHaveText('Tayyor')
  await mainButton(page).press('Enter')
  await expect(page).toHaveURL(/\/cart$/)
  await tabs(page).getByRole('link', { name: 'Profil' }).press('Enter')
  await expect(page).toHaveURL(/\/profile$/)
})

/** Two taps as the phone makes them, whether or not the page can hear them at that moment. */
async function handTaps(page: Page, taps: [number, number][], gap: number) {
  const phone = await page.context().newCDPSession(page)
  const sent: Promise<unknown>[] = []
  for (const [i, [x, y]] of taps.entries()) {
    if (i > 0) await new Promise((next) => setTimeout(next, gap))
    sent.push(phone.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] }), phone.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }))
  }
  await Promise.all(sent)
}
const middle = async (target: Locator): Promise<[number, number]> => {
  const { x, y, width, height } = (await target.boundingBox())!
  return [x + width / 2, y + height / 2]
}

for (const freeze of [750, 900]) {
  test(`the page does not answer for ${freeze} ms after the X: the second tap of a double one still orders nothing`, async ({ page, api }) => {
    await addLavashToCart(page)
    await expect(mainButton(page)).toBeEnabled()
    await pause(page)
    const at = await middle(noticeX(page))
    await page.evaluate((ms) => document.addEventListener('click', () => {
      setTimeout(() => { for (const start = performance.now(); performance.now() - start < ms;); }, 30)
    }, { once: true }), freeze)
    await handTaps(page, [at, at], 250)
    await expect(page.getByTestId('consent-notice')).toHaveCount(0)
    await page.waitForTimeout(700)
    expect(api.callsTo('POST', '/orders')).toHaveLength(0)
  })
}

for (const [times, gap] of [[1, 250], [1, 550], [2, 250]] as const) {
  test(`"+" ${times === 1 ? 'once' : 'twice'}, then the cart bar that has just come ${gap} ms later: the cart opens`, async ({ page, api }) => {
    await page.goto(`/store/${api.store.uuid}`)
    const plus = await middle(productCard(page, 'Lavash').getByRole('button', { name: /^Qo'shish/ }))
    await handTaps(page, Array(times).fill(plus), 250)
    const bar = page.getByTestId('cart-bar').getByRole('link')
    await page.waitForTimeout(gap)
    const [x, y] = await middle(bar)
    await page.touchscreen.tap(x, y)
    await expect(page).toHaveURL(/\/cart$/)
  })
}
