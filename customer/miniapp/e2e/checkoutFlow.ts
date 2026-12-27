// A server that loses its answer, for the specs of both builds: the shared fake keeps no idempotency keys and knows no
// GET /checkout/attempts/{key} (the shape of packages/api-spec/fixtures/customer/attempts.*)
import type { Page } from '@playwright/test'
import { unreadable } from './catalogFlow'
import type { FakeApi } from './fakeApi'
import { expect } from './fixtures'

export interface Till {
  /** What becomes of the next POST /orders: 'answered', or cut off after ('committed') or before ('lost') it is written. */
  next: 'answered' | 'committed' | 'lost'
  /** The payment page of the orders placed from now on; null: none. */
  paymentUrl: string | null
  /** The keys that reached the server, and the keys asked about. */
  sent: string[]
  asked: string[]
}

type Reply = ReturnType<FakeApi['handle']>

export async function installTill(page: Page, api: FakeApi): Promise<Till> {
  const till: Till = { next: 'answered', paymentUrl: null, sent: [], asked: [] }
  const placed = new Map<string, Reply>()
  const handle = api.handle.bind(api)
  api.handle = (...args) => {
    const [method, path, , , , key] = args
    const asked = /^\/checkout\/attempts\/(.+)$/.exec(path)
    if (method === 'GET' && asked) {
      till.asked.push(asked[1])
      const order = placed.get(asked[1])
      return order
        ? { status: 200, body: { success: true, message: '', data: { state: 'placed', ...(order.body as { data: object }).data } } }
        : { status: 404, body: { success: false, message: '', data: { reason: 'not_found' } } }
    }
    if (method !== 'POST' || path !== '/orders' || !key) return handle(...args)
    till.sent.push(key)
    const before = placed.get(key)
    if (before) return before
    const reply = handle(...args)
    const data = (reply.body as { data?: { payment_url?: string | null } }).data
    if (data && till.paymentUrl) data.payment_url = till.paymentUrl
    if (reply.status === 201) placed.set(key, reply)
    return reply
  }

  await page.route('**/api/v1/orders', async (route) => {
    const request = route.request()
    if (request.method() !== 'POST' || till.next === 'answered') return route.fallback()
    const outcome = till.next
    till.next = 'answered'
    if (outcome === 'committed') {
      const key = await request.headerValue('idempotency-key')
      api.handle('POST', '/orders', {}, request.postDataJSON() as Record<string, unknown>, await request.headerValue('authorization'), key)
    }
    await route.abort('connectionreset')
  })
  return till
}

export async function choosePickup(page: Page): Promise<void> {
  await page.getByRole('button', { name: /Olib ketish/ }).click()
  await page.getByText('Chilonzor filiali').waitFor()
}

export const orderButton = (page: Page) => page.getByRole('button', { name: /^Buyurtma berish/ })

/**
 * Every word of the screen can be read, and nothing serious is found by axe where it is around (AXE_PATH, ./catalogFlow.ts).
 * APP_SHOTS_DIR=<dir> also saves the screen there.
 */
export async function look(page: Page, name: string): Promise<void> {
  // unreadable() does not know a <label for>: the browser is asked which fields have one with words in it
  const labelled = await page.evaluate(() =>
    [...document.querySelectorAll('input, textarea')].filter((field) => [...((field as HTMLInputElement).labels ?? [])].some((label) => label.textContent?.trim())).map((field) => field.id),
  )
  const found = (await unreadable(page)).filter((problem) => !labelled.some((id) => id && problem.startsWith('no name: <') && problem.includes(` id="${id}"`)))
  expect(found, name).toEqual([])
  const dir = process.env.APP_SHOTS_DIR
  if (dir) await page.screenshot({ path: `${dir}/${name}.png` })
}
