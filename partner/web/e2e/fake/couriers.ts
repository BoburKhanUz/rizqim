// Phase 7 (K1): /v1/dispatch/* of the panel's fake backend. The server itself is the shared one of @rizqim/staff, held against
// the frozen fixtures of the contract; here it is joined to the panel's accounts and orders.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import type { CourierFixture } from '../../../../packages/ts/staff/src/test/courierFixtures'
import { FakeDispatch, type DispatchPerson, type DispatchReply, type DispatchRequest, type FakeDelivery } from '../../../../packages/ts/staff/src/test/fakeDispatch'
import { FakeCourierCash } from './courierCash'
import type { FakeBackend } from './backend'
import type { FakeOrder } from './orders'
import type { FakeRequest, Reply } from './types'

const FIXTURES = join(__dirname, '../../../../packages/api-spec/fixtures/courier')
export const courierFixture = (name: string) => JSON.parse(readFileSync(join(FIXTURES, `${name}.json`), 'utf8')) as CourierFixture

export class FakeCouriers extends FakeDispatch {
  /** The couriers' accounts (K2), answered only where the store has the courier app on */
  readonly cash = new FakeCourierCash(this)

  constructor(private readonly backend: FakeBackend) {
    super(courierFixture)
    this.onOrder = (uuid, status) => {
      const order = backend.orders.find(uuid)
      if (order) order.status = status
    }
  }

  /** An order that is with a courier, on the board and among the deliveries. */
  addOrder(over: Partial<FakeDelivery> = {}, order: Partial<FakeOrder> = {}): { delivery: FakeDelivery; order: FakeOrder } {
    const delivery = this.addDelivery(over)
    const status = { offered: 'courier_assigned', accepted: 'courier_assigned', released: 'ready' }[delivery.state as string] ?? 'on_the_way'
    const row = this.backend.orders.add({
      uuid: delivery.order_uuid,
      short_code: delivery.order_code,
      type: 'delivery',
      status: status as FakeOrder['status'],
      branch_id: delivery.branch_id,
      total_price: delivery.payment.total,
      courier: delivery.courier && { id: delivery.courier.id, name: delivery.courier.name, phone: null },
      ...order,
    })
    return { delivery, order: row }
  }

  orderCode(uuid: string): string | null {
    return this.backend.orders.find(uuid)?.short_code ?? null
  }

  override handle(req: DispatchRequest, person: DispatchPerson): DispatchReply | null {
    return (this.on ? this.cash.handle(req, person) : null) ?? super.handle(req, person)
  }

  handleRequest(req: FakeRequest, body: Record<string, unknown> | null): Reply | null {
    const { account } = this.backend
    return this.handle(
      { method: req.method, path: req.path, query: req.query, body, idempotencyKey: req.idempotencyKey },
      { id: account.id, name: account.name, permissions: account.permissions, branchId: account.branchId },
    )
  }
}
