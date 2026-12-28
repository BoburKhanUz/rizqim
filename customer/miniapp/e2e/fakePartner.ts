// Phase 8 (H1-W): the partner app's alerts (/staff/alerts*) in the Mini App's fake backend: the shared fake server of
// @rizqim/staff, held there against the frozen fixtures of the contract. Off, as in every store, until a test switches `on`.
import { FakePartner, type FakeAlert } from '../../../packages/ts/staff/src/test/fakePartner'
import type { PartnerFixture } from '../../../packages/ts/staff/src/test/partnerFixtures'
import type { ApiUser, Order } from '../src/types'
import { serverFixture } from './serverFixtures'

const partnerFixture = (name: string) => serverFixture<PartnerFixture>('partner', name)

export class FakePartnerApp extends FakePartner {
  /** What the person may do; a test takes `orders.manage` away */
  permissions = ['orders.view', 'orders.manage']

  constructor(orders: () => Order[]) {
    super(partnerFixture)
    this.statusOf = (uuid) => orders().find((order) => order.uuid === uuid)?.status
  }

  /** Somebody has to have seen this order */
  alertOf(order: Order): FakeAlert {
    return this.addAlert({ order_uuid: order.uuid, branch_id: order.branch_id ?? 1 })
  }

  answer(method: string, path: string, query: Record<string, string>, user: ApiUser): { status: number; body: unknown } | null {
    return this.handle(
      { method, path: `/v1${path}`, query },
      { id: user.id, name: user.name ?? '', role: user.role, permissions: this.permissions, branchId: user.role === 'owner' ? null : user.branch_id },
      'miniapp',
    )
  }
}
