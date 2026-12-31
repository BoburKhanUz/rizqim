// The till of the real server, for the specs of both builds: the shared fake keeps no idempotency keys and knows no
// GET /checkout/attempts/{key}. The rules of the keys are ../src/test/orderKeys.ts, the ones the unit tests use too
import type { Page } from '@playwright/test'
import { OrderKeys, type Claim, type Reply } from '../src/test/orderKeys'
import { pause } from './cartFlow'
import { unreadable } from './catalogFlow'
import type { FakeApi } from './fakeApi'
import { expect } from './fixtures'

export interface Till {
  /**
   * What becomes of the next POST /orders: 'answered', or the connection is cut and it was written ('committed'), never
   * came ('lost'), is at work until finish() ('working'), or comes only with arrive() ('late').
   */
  next: 'answered' | 'committed' | 'lost' | 'working' | 'late'
  /** The payment page of the orders placed from now on, which are then paid online (`click`); null: none, as asked for. */
  paymentUrl: string | null
  /** The keys that reached the server, and the keys asked about. */
  sent: string[]
  asked: string[]
  /** What the 'working' request ends with, and what the 'late' one is answered when it comes. */
  finish: () => Reply
  arrive: () => Reply
}

type Args = Parameters<FakeApi['handle']>

const isReply = (value: Claim | Reply): value is Reply => 'status' in value

export async function installTill(page: Page, api: FakeApi): Promise<Till> {
  const keys = new OrderKeys()
  const nothing = (): Reply => {
    throw new Error('no such request')
  }
  const till: Till = { next: 'answered', paymentUrl: null, sent: [], asked: [], finish: nothing, arrive: nothing }
  const handle = api.handle.bind(api)

  // The order as it is by the time somebody asks, with its payment page while it can still be paid
  const now = (uuid: string, url: string | null) => () => {
    const order = api.orders.find((one) => one.uuid === uuid)
    if (!order) throw new Error(`no order ${uuid}`)
    const payable = url !== null && order.payment_status === 'pending' && !['canceled', 'rejected', 'refunded', 'delivered'].includes(order.status)
    return { order_uuid: uuid, order_number: order.short_code ?? '', status: order.status, ...(payable ? { payment_url: url } : {}) }
  }

  // Refused by the shop's own rules: the key is free again
  class Refused extends Error {
    reply: Reply
    constructor(reply: Reply) {
      super('refused')
      this.reply = reply
    }
  }

  const place = (claim: Claim, args: Args): Reply => {
    try {
      return keys.place(claim, () => {
        // Online from the first moment: the page reads its orders as soon as it has the answer
        const [method, path, query, body, ...rest] = args
        const reply = handle(method, path, query, till.paymentUrl && body ? { ...body, payment_method: 'click' } : body, ...rest)
        if (reply.status !== 201) throw new Refused(reply)
        const data = (reply.body as { data: { order_uuid: string; payment_url?: string | null } }).data
        if (till.paymentUrl) data.payment_url = till.paymentUrl
        return { reply, now: now(data.order_uuid, till.paymentUrl) }
      })
    } catch (error) {
      if (!(error instanceof Refused)) throw error
      keys.release(claim)
      return error.reply
    }
  }

  const order = (args: Args): { end: () => Reply } => {
    const key = args[5] as string
    till.sent.push(key)
    const claim = keys.arrive(key, args[3])
    return isReply(claim) ? { end: () => claim } : { end: () => place(claim, args) }
  }

  api.handle = (...args) => {
    const [method, path, , , , key] = args
    const asked = /^\/checkout\/attempts\/(.+)$/.exec(path)
    if (method === 'GET' && asked) {
      till.asked.push(asked[1])
      return keys.lookup(asked[1])
    }
    if (method !== 'POST' || path !== '/orders' || !key) return handle(...args)
    return order(args).end()
  }

  await page.route('**/api/v1/orders', async (route) => {
    const request = route.request()
    if (request.method() !== 'POST' || till.next === 'answered') return route.fallback()
    const outcome = till.next
    till.next = 'answered'
    const args: Args = ['POST', '/orders', {}, request.postDataJSON() as Record<string, unknown>, await request.headerValue('authorization'), await request.headerValue('idempotency-key')]
    if (outcome === 'committed') order(args).end()
    if (outcome === 'working') till.finish = order(args).end
    if (outcome === 'late') till.arrive = () => order(args).end()
    await route.abort('connectionreset')
  })
  return till
}

export async function choosePickup(page: Page): Promise<void> {
  await page.getByRole('button', { name: /Olib ketish/ }).click()
  await page.getByText('Chilonzor filiali').waitFor()
  await pause(page)
}

export const orderButton = (page: Page) => page.getByRole('button', { name: /^Buyurtma berish/ })

/**
 * Every word of the screen can be read, and axe finds nothing serious (./catalogFlow.ts).
 * APP_SHOTS_DIR=<dir> also saves the screen there.
 */
export async function look(page: Page, name: string): Promise<void> {
  expect(await unreadable(page), name).toEqual([])
  const dir = process.env.APP_SHOTS_DIR
  if (dir) await page.screenshot({ path: `${dir}/${name}.png` })
}
