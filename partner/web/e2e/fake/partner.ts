// Phase 8 (H1-W, H2-W): the partner app's routes the panel uses (/v1/staff/alerts*, /v1/staff/app/bootstrap, a branch's pause) in its fake backend. The
// server itself is the shared one of @rizqim/staff, held against the frozen fixtures of the contract; here it is joined to the
// panel's accounts, orders and branches.
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { FakePartner, type FakeAlert } from '../../../../packages/ts/staff/src/test/fakePartner'
import type { PartnerFixture } from '../../../../packages/ts/staff/src/test/partnerFixtures'
import type { FakeBackend } from './backend'
import type { FakeOrder } from './orders'
import type { FakeBranch } from './team'
import type { FakeRequest, Reply } from './types'

const FIXTURES = join(__dirname, '../../../../packages/api-spec/fixtures/partner')
const partnerFixture = (name: string) => JSON.parse(readFileSync(join(FIXTURES, `${name}.json`), 'utf8')) as PartnerFixture

export class FakePartnerApp extends FakePartner {
  /** The branches of the store without a phone that would ring. */
  silent: number[] = []

  constructor(private readonly backend: FakeBackend) {
    super(partnerFixture)
    this.statusOf = (uuid) => backend.orders.find(uuid)?.status
  }

  /** An order paid online that accepted itself: it is on the board, and somebody has to have seen it. */
  addPaidOrder(over: Partial<FakeOrder> = {}): { order: FakeOrder; alert: FakeAlert } {
    const order = this.backend.orders.add({ status: 'accepted', accepted_at: new Date().toISOString(), payment_method: 'payme', payment_status: 'paid', ...over })
    return { order, alert: this.addAlert({ order_uuid: order.uuid, branch_id: order.branch_id }) }
  }

  /** A colleague pauses a branch on their phone. */
  pauseBranch(id: number, minutes: 15 | 30 | 60 | 120): void {
    const until = new Date(Date.parse(this.time()) + minutes * 60_000).toISOString()
    Object.assign(this.branch(id), { status: 'temporarily_closed', is_open_now: false, pause: { until } })
  }

  branch(id: number): FakeBranch {
    return this.backend.team.branches.find((branch) => branch.id === id)!
  }

  override endPauses(): void {
    this.premises = this.backend.team.branches
    super.endPauses()
  }

  handleRequest(req: FakeRequest): Reply | null {
    const { account, team } = this.backend
    this.premises = team.branches
    this.branches = team.branches.map(({ id, name, status }) => ({ id, name, status, alert_ready: !this.silent.includes(id) }))
    return this.handle(
      { method: req.method, path: req.path, query: req.query, body: req.body instanceof FormData ? null : req.body },
      { id: account.id, name: account.name, role: account.role, permissions: account.permissions, branchId: account.branchId },
    )
  }
}
