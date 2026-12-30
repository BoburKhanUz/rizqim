// Phase 7 (K1): the courier app's side of the Mini App's fake backend: /dispatch/* and /me/permissions for the staff, and the
// customer's code of POST /orders/{uuid}/complete. The dispatch server is the shared one of @rizqim/staff, held there against
// the frozen fixtures of the contract. Off, as in every store, until a test switches `on`.
import type { CourierFixture } from '../../../packages/ts/staff/src/test/courierFixtures'
import { FakeDispatch, type FakeDelivery } from '../../../packages/ts/staff/src/test/fakeDispatch'
import type { ApiUser, Order } from '../src/types'
import { serverFixture } from './serverFixtures'

const courierFixture = (name: string) => serverFixture<CourierFixture>('courier', name)

// What the managers and owners of a new store may do about couriers (App\Services\PermissionService)
const PERMISSIONS: Record<string, string[]> = {
  owner: ['orders.view', 'orders.assign_courier', 'orders.cancel', 'staff.manage'],
  manager: ['orders.view', 'orders.assign_courier', 'orders.cancel'],
}
const TRIES = 5

export interface CourierReply {
  status: number
  body: unknown
}
const refuse = (reason: string, message: string, data: Record<string, unknown> = {}): CourierReply => ({ status: 422, body: { success: false, message, data: { reason, ...data } } })

export class FakeCouriers extends FakeDispatch {
  // The codes of the orders whose store hands over by code, by order uuid
  readonly codes: Record<string, string> = {}
  // K2: whether the store's owners and managers are in charge of the couriers' cash (`cash` of the server: whether it is kept)
  cashRight = true
  private readonly wrong: Record<string, number> = {}

  constructor() {
    super(courierFixture)
  }

  // An order of the store that is with a courier, among the deliveries
  addFor(order: Order, over: Partial<FakeDelivery> = {}): FakeDelivery {
    return this.addDelivery({ order_uuid: order.uuid, order_code: order.short_code ?? '', ...over })
  }

  answer(method: string, path: string, query: Record<string, string>, body: Record<string, unknown> | null, idempotencyKey: string | null, user: ApiUser): CourierReply | null {
    const usual = PERMISSIONS[user.role] ?? []
    const permissions = this.cashRight && usual.length > 0 ? [...usual, 'courier_cash.manage'] : usual
    if (method === 'GET' && path === '/me/permissions') {
      return { status: 200, body: { success: true, message: '', data: { role: user.role, store_id: user.store_id, branch_id: user.branch_id, permissions } } }
    }
    const request = { method, path: `/v1${path}`, query, body, idempotencyKey }
    const own = user.role === 'courier' ? this.handleCourier(request, user.id) : null
    return own ?? this.handle(request, { id: user.id, name: user.name ?? '', permissions, branchId: user.role === 'owner' ? null : user.branch_id })
  }

  // HandoverCode::complete: the order's own courier needs the customer's code; null: the order may be handed over
  refuseCode(order: Order, user: ApiUser, code: unknown): CourierReply | null {
    const right = this.on && order.courier_id === user.id ? this.codes[order.uuid] : undefined
    if (right === undefined || code === right) return null
    const wrong = this.wrong[order.uuid] ?? 0
    if (wrong >= TRIES) return refuse('code_locked', "Kod 5 marta noto'g'ri kiritildi: restoranga qo'ng'iroq qiling.")
    if (typeof code !== 'string' || code === '') return refuse('confirmation_required', 'Mijozdan 4 xonali kodni oling.')
    this.wrong[order.uuid] = wrong + 1
    const left = TRIES - wrong - 1
    return left === 0
      ? refuse('code_locked', "Kod 5 marta noto'g'ri kiritildi: restoranga qo'ng'iroq qiling.")
      : refuse('code_invalid', `Kod noto'g'ri. Yana ${left} marta urinish mumkin.`, { attempts_left: left })
  }
}
