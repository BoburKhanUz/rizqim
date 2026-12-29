// Phase 7 (K2): the couriers' accounts of the panel's fake backend, /v1/dispatch/cash* and the two decisions about a delivery
// that touch them (a pickup above the limit, lost food). Shapes and refusals are the contract's fixtures; the sums follow
// docs/PHASE7_PLAN.md 5.4: B the balance, H the goods in hand, L the limit, S the cash of an order.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import type { DispatchPerson, DispatchReply, DispatchRequest, FakeDelivery } from '../../../../packages/ts/staff/src/test/fakeDispatch'
import type { FakeCouriers } from './couriers'

const FIXTURES = join(__dirname, '../../../../packages/api-spec/fixtures/courier')
const MANAGE = 'courier_cash.manage'
const PAGE = 50

interface Entry {
  uuid: string
  type: string
  amount: string
  balance_after: string
  order_uuid: string | null
  order_code: string | null
  note: string | null
  created_at: string
}
export interface FakeCashAccount {
  id: number
  name: string
  active: boolean
  balance: number
  /** Their own limit; null: the store's */
  limit: number | null
  lastReceivedAt: string | null
  entries: Entry[]
}

const sum = (value: number) => value.toFixed(2)
const ok = (data: unknown): DispatchReply => ({ status: 200, body: { success: true, message: 'OK', data } })

export class FakeCourierCash {
  accounts: FakeCashAccount[] = []
  /** Refusals to give before anything is done, in order: `busy` as a till would cause it */
  busy = 0
  private readonly answers = new Map<string, { request: string; reply: DispatchReply }>()
  private counter = 0

  constructor(private readonly dispatch: FakeCouriers) {}

  addAccount(id: number, name: string, over: Partial<FakeCashAccount> = {}): FakeCashAccount {
    const account: FakeCashAccount = { id, name, active: true, balance: 0, limit: null, lastReceivedAt: null, entries: [], ...over }
    this.accounts.push(account)
    return account
  }

  /** A booking: the balance moves by `amount` and the entry says so. */
  book(account: FakeCashAccount, type: string, amount: number, over: Partial<Entry> = {}): Entry {
    account.balance += amount
    const entry: Entry = {
      uuid: `0198c0de-5555-7000-8000-${String(++this.counter).padStart(12, '0')}`,
      type,
      amount: sum(amount),
      balance_after: sum(account.balance),
      order_uuid: null,
      order_code: null,
      note: null,
      created_at: new Date().toISOString(),
      ...over,
    }
    account.entries.unshift(entry)
    return entry
  }

  handle(req: DispatchRequest, person: DispatchPerson): DispatchReply | null {
    const path = req.path.slice('/v1/dispatch'.length)
    const manages = person.permissions.includes(MANAGE)
    if (path === '/cash' && req.method === 'GET') return manages ? ok(this.accounts.map((one) => this.row(one))) : this.refusal('dispatch.issues.403.forbidden')

    if (path === '/earnings' && req.method === 'GET') return manages ? ok({ from: req.query.from, to: req.query.to, couriers: [] }) : this.refusal('dispatch.issues.403.forbidden')

    const route = /^\/cash\/(\d+)\/(entries|receive|payout|shortage|charge|non-cash|limit)$/.exec(path)
    if (route) {
      if (!person.permissions.includes(route[2] === 'limit' ? 'staff.manage' : MANAGE)) return this.refusal('dispatch.issues.403.forbidden')
      const account = this.accounts.find((one) => one.id === Number(route[1]))
      if (!account) return this.refusal('dispatch.cash.404.not_found')
      if (req.method === 'GET') return this.entries(account, req.query.cursor)
      return this.once(req, person, () => this.write(account, route[2]!, req.body ?? {}))
    }

    const move = /^\/deliveries\/([^/]+)\/(pickup|returned)$/.exec(path)
    const delivery = move && this.dispatch.deliveries.find((one) => one.uuid === move[1])
    const account = delivery && this.accounts.find((one) => one.id === delivery.courier?.id)
    if (!move || !delivery || !account || !person.permissions.includes('orders.assign_courier')) return null
    if (move[2] === 'pickup' && delivery.state === 'accepted') {
      if (req.body?.override_limit === true) return manages ? null : this.refusal('dispatch.issues.403.forbidden')
      const due = account.balance + this.held(account) + this.cashOf(delivery) - this.limitOf(account)
      return this.cashOf(delivery) > 0 && due > 0 ? this.refusal('dispatch.pickup.409.cash_limit', { due: sum(due), delivery_uuid: delivery.uuid, courier_id: account.id }) : null
    }
    if (move[2] === 'returned' && req.body?.result === 'lost') {
      if (!manages) return this.refusal('dispatch.issues.403.forbidden')
      return this.once(req, person, () => {
        if (!delivery.held) return this.refusal('dispatch.returned.409.invalid_state')
        const worth = this.cashOf(delivery)
        if (worth > 0) this.book(account, 'goods_lost', worth, { order_uuid: delivery.order_uuid, order_code: delivery.order_code, note: String(req.body?.note ?? '') })
        Object.assign(delivery, { held: false, flags: { ...delivery.flags, return_pending: false }, version: delivery.version + 1 })
        return ok({ uuid: delivery.uuid, state: delivery.state, version: delivery.version })
      })
    }
    return null
  }

  private cashOf = (delivery: FakeDelivery): number => (delivery.payment.method === 'cash' && !delivery.payment.paid ? Number(delivery.payment.cash_to_collect) : 0)
  private limitOf = (account: FakeCashAccount): number => account.limit ?? Number(this.dispatch.settings.cash_limit)
  private of = (account: FakeCashAccount): FakeDelivery[] => this.dispatch.deliveries.filter((one) => one.courier?.id === account.id)
  private held = (account: FakeCashAccount): number => this.of(account).filter((one) => one.held).reduce((all, one) => all + this.cashOf(one), 0)
  private waiting = (account: FakeCashAccount): FakeDelivery[] => this.of(account).filter((one) => one.state === 'accepted' && this.cashOf(one) > 0)

  private bounds(account: FakeCashAccount): { receivable: number; payout: number } {
    const before = this.waiting(account).reduce((all, one) => all + this.cashOf(one), 0)
    return {
      receivable: Math.max(0, account.balance + this.held(account) + before),
      payout: Math.max(0, Math.min(-account.balance, this.limitOf(account) - account.balance - this.held(account))),
    }
  }

  private row(account: FakeCashAccount) {
    const { receivable, payout } = this.bounds(account)
    const free = this.limitOf(account) - account.balance - this.held(account)
    return {
      courier: { id: account.id, name: account.name, active: account.active },
      balance: sum(account.balance),
      held: sum(this.held(account)),
      limit: sum(this.limitOf(account)),
      limit_own: account.limit !== null,
      max_receivable: sum(receivable),
      max_payout: sum(payout),
      due_orders: this.waiting(account)
        .map((one) => ({ order_code: one.order_code, delivery_uuid: one.uuid, due: sum(this.cashOf(one) - free) }))
        .filter((one) => Number(one.due) > 0),
      last_received_at: account.lastReceivedAt,
    }
  }

  private entries(account: FakeCashAccount, cursor: string | undefined): DispatchReply {
    const from = Number(cursor ?? 0)
    return ok({ entries: account.entries.slice(from, from + PAGE), next_cursor: account.entries.length > from + PAGE ? String(from + PAGE) : null })
  }

  private write(account: FakeCashAccount, what: string, body: Record<string, unknown>): DispatchReply {
    if (this.busy > 0) {
      this.busy -= 1
      return this.refusal('dispatch.cash_receive.409.busy')
    }
    const note = String(body.note ?? body.reason ?? '') || null
    const amount = Number(body.counted_amount ?? body.amount)
    const { receivable, payout } = this.bounds(account)
    const uuid = `0198c0de-6666-7000-8000-${String(++this.counter).padStart(12, '0')}`
    switch (what) {
      case 'limit':
        account.limit = body.cash_limit === null ? null : Number(body.cash_limit)
        return ok({ limit: sum(this.limitOf(account)) })
      case 'receive':
        if (receivable === 0) return this.refusal('dispatch.cash_receive.422.nothing_to_hand_over')
        if (amount > receivable) return this.refusal('dispatch.cash_receive.422.exceeds_due', { max: sum(receivable) })
        this.book(account, 'handover', -amount, { note })
        account.lastReceivedAt = new Date().toISOString()
        return ok({ handover_uuid: uuid, balance: sum(account.balance), held: sum(this.held(account)) })
      case 'payout':
        if (amount > payout) return this.refusal('dispatch.cash_payout.422.exceeds_credit', { max: sum(payout) })
        this.book(account, 'payout', amount, { note })
        return ok({ handover_uuid: uuid, balance: sum(account.balance) })
      case 'shortage':
        if (amount > account.balance) return this.refusal('dispatch.cash_shortage.422.exceeds_balance', { max: sum(Math.max(0, account.balance)) })
        this.book(account, 'shortage', -amount, { note })
        return ok({ balance: sum(account.balance) })
      case 'charge':
        this.book(account, 'charge', amount, { note })
        return ok({ balance: sum(account.balance) })
      default: {
        const taken = account.entries.find((one) => one.type === 'collected' && one.order_uuid === body.order_uuid)
        if (!taken) return this.refusal('dispatch.cash_non_cash.422.not_collected')
        if (account.entries.some((one) => one.type === 'non_cash' && one.order_uuid === taken.order_uuid)) return this.refusal('dispatch.cash_non_cash.409.already_reversed')
        this.book(account, 'non_cash', -Number(taken.amount), { order_uuid: taken.order_uuid, order_code: taken.order_code, note })
        return ok({ balance: sum(account.balance) })
      }
    }
  }

  private refusal(name: string, data: Record<string, unknown> = {}): DispatchReply {
    const { status, response } = JSON.parse(readFileSync(join(FIXTURES, `${name}.json`), 'utf8')) as { status: number; response: { data: object | null } }
    return { status, body: { ...response, data: response.data && { ...response.data, ...data } } }
  }

  // As FakeDispatch.once(): a success is answered again to the same key and does nothing twice, another request with it is refused
  private once(req: DispatchRequest, person: DispatchPerson, work: () => DispatchReply): DispatchReply {
    if (!req.idempotencyKey?.trim()) return { status: 400, body: { success: false, message: 'Idempotency-Key', data: { reason: 'idempotency_key_required' } } }
    const key = `${person.id}:${req.idempotencyKey}`
    const request = JSON.stringify([req.method, req.path, req.body])
    const known = this.answers.get(key)
    if (known && known.request !== request) return { status: 409, body: { success: false, message: 'Idempotency-Key', data: [] } }
    const reply = known?.reply ?? work()
    if (reply.status < 300) this.answers.set(key, { request, reply: structuredClone(reply) })
    return structuredClone(reply)
  }
}
