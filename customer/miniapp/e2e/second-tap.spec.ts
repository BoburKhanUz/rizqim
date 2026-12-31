import type { Locator, Page } from '@playwright/test'
import { installDeletion } from './deletionFlow'
import { expect, test } from './fixtures'
import { settled } from './settled'

// A finger that taps twice: the second tap lands on whatever stands there by then, and must not do what cannot be undone.
// The installed app's own steps: e2e/app/account-steps.spec.ts

const twice = async (page: Page, target: Locator, gap: number) => {
  await expect(target).toBeEnabled()
  await target.scrollIntoViewIfNeeded()
  await page.waitForTimeout(400) // the page has settled
  const box = (await target.boundingBox())!
  const [x, y] = [box.x + box.width / 2, box.y + box.height / 2]
  await page.touchscreen.tap(x, y)
  await page.waitForTimeout(gap)
  await page.touchscreen.tap(x, y)
}

for (const gap of [250, 400]) {
  test(`an account without a proved phone is not deleted by a double tap (${gap} ms)`, async ({ page, api }) => {
    installDeletion(api, '0.00')
    const handle = api.handle.bind(api)
    const asked: string[] = []
    api.handle = (...args) => {
      if (args[0] !== 'POST' || !args[1].startsWith('/me/deletion')) return handle(...args)
      asked.push(args[1])
      return args[1] === '/me/deletion/code'
        ? { status: 422, body: { success: false, message: 'x', data: { reason: 'phone_not_verified' } } }
        : { status: 403, body: { success: false, message: 'x', data: { reason: 'reauth_required' } } }
    }
    await page.goto('/profile/delete')
    const go = page.getByRole('button', { name: 'Davom etish' })
    const stood = (await go.boundingBox())!
    await twice(page, go, gap)
    const confirm = page.getByRole('button', { name: "O'chirishni so'rash" })
    await settled(page)
    expect(asked).toEqual(['/me/deletion/code'])

    // Under the finger is the way out or nothing, never the deletion
    if (await confirm.count()) {
      const box = (await confirm.boundingBox())!
      const y = stood.y + stood.height / 2
      expect(box.y > y || box.y + box.height < y, 'the red button is elsewhere').toBe(true)
      // Meant, it works at the first tap
      await confirm.tap()
      await expect.poll(() => asked).toEqual(['/me/deletion/code', '/me/deletion'])
    }
  })
}

test('the red button of the deletion waits after it appeared, and after any tap', async ({ page, api }) => {
  installDeletion(api, '0.00')
  const handle = api.handle.bind(api)
  let asked = 0
  api.handle = (...args) => {
    if (args[1] === '/me/deletion/code') return { status: 422, body: { success: false, message: 'x', data: { reason: 'phone_not_verified' } } }
    if (args[1] !== '/me/deletion') return handle(...args)
    asked++
    return { status: 403, body: { success: false, message: 'x', data: { reason: 'reauth_required' } } }
  }
  await page.goto('/profile/delete')
  await page.getByRole('button', { name: 'Davom etish' }).tap()
  const confirm = page.getByRole('button', { name: "O'chirishni so'rash" })
  await confirm.tap() // too early
  await settled(page)
  expect(asked).toBe(0)
  await page.getByRole('heading', { level: 1 }).tap()
  await confirm.tap() // right after another tap
  await settled(page)
  expect(asked).toBe(0)
  await confirm.tap()
  await expect.poll(() => asked).toBe(1)
})

test('an order is not cancelled before the question can be read', async ({ page, api }) => {
  const order = api.addOrder({ status: 'new', payment_status: 'pending' })
  const sent = () => api.callsTo('POST', `/orders/${order.uuid}/cancel`).length
  await page.goto(`/orders/${order.uuid}`)
  await page.getByRole('button', { name: 'Bekor qilish' }).tap()
  const confirm = page.getByRole('dialog').getByRole('button', { name: 'Bekor qilish' })
  await confirm.tap()
  await settled(page)
  expect(sent()).toBe(0)
  await confirm.tap()
  await expect.poll(sent).toBe(1)
})

test('a double tap on "rate" sends no five stars', async ({ page, api }) => {
  const order = api.addOrder({ status: 'delivered', payment_status: 'paid' })
  await page.goto(`/orders/${order.uuid}`)
  await twice(page, page.locator('a[href$="/rate"]'), 250)
  await settled(page)
  await expect(page).toHaveURL(/\/rate$/)
  expect(api.calls.filter(({ path }) => path.endsWith('/rate'))).toEqual([])
})

test('left while it is sent, the rating goes back once', async ({ page, api }) => {
  const order = api.addOrder({ status: 'delivered', payment_status: 'paid' })
  const handle = api.handle.bind(api)
  api.handle = (...args) => (args[1].endsWith('/rate') ? { status: 200, body: { success: true, message: '' } } : handle(...args))
  await page.route('**/stores/*/rate', async (route) => {
    await new Promise((done) => setTimeout(done, 1000))
    await route.fallback()
  })
  await page.goto('/profile')
  await page.goto('/orders')
  await page.locator(`a[href="/orders/${order.uuid}"]`).tap()
  await settled(page)
  await page.locator('a[href$="/rate"]').tap()
  await settled(page)
  const answered = page.waitForResponse('**/stores/*/rate')
  await page.getByRole('button', { name: 'Yuborish' }).tap()
  await page.goBack()
  await expect(page).toHaveURL(new RegExp(`/orders/${order.uuid}$`))
  await answered
  await page.waitForTimeout(500)
  await expect(page).toHaveURL(new RegExp(`/orders/${order.uuid}$`))
})
