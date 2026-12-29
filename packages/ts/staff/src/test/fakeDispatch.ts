import type { CashEntry, CashEntryType, CourierCashAccount } from '../api/courierCash';
import type { CourierIssue, CourierIssueDecision, Delivery, DeliveryState, DispatchSettings, LiveCourier } from '../api/dispatch';
import type { CourierFixture } from './courierFixtures';

// The staff's side of the courier server (/v1/dispatch/*) for the browser tests of the panel and the Mini App. The refusals
// and the shapes are the frozen fixtures of the contract (packages/api-spec/fixtures/courier); the checks are made in the
// server's order (routes/api_dispatch.php, StaffDeliveries, StaffIssues, StaffCouriers): the store's feature, the
// permission, the Idempotency-Key, the record, the version, the state. Off by default, as in every store. Only types are
// imported, so Playwright can run it without the package's build.

export interface DispatchRequest {
  method: string;
  // /v1/dispatch/... without the query
  path: string;
  query: Record<string, string>;
  body: Record<string, unknown> | null;
  idempotencyKey: string | null;
}

export interface DispatchPerson {
  id: number;
  name: string;
  permissions: readonly string[];
  // The branch a branch-bound person works in
  branchId: number | null;
}

export interface DispatchReply {
  status: number;
  body: unknown;
}

export interface FakeDelivery extends Delivery {
  branch_id: number;
  // deliveries.cash_held_by: the food is still a courier's until the staff confirm it is back
  held: boolean;
  // deliveries.cash_held_by when it is somebody else than the delivery's courier (a hand-over on the way)
  heldBy?: number;
  // Couriers who declined it: the server does not hand it to them again
  declinedBy: number[];
}

const PAGE = 50;
const OWN_FIELDS = ['branch_id', 'held', 'heldBy', 'declinedBy'];
const FINAL: readonly DeliveryState[] = ['delivered', 'canceled'];
const BEFORE_PICKUP: readonly DeliveryState[] = ['offered', 'accepted'];
const AWAY: readonly DeliveryState[] = ['picked_up', 'at_customer', 'failed'];
const NO_FLAGS: Delivery['flags'] = { disputed: false, far_from_dropoff: false, handover_pending: false, return_pending: false, unpaid_online: false };

// K2: one courier's cash account. Amounts are counted in tiyin.
interface FakeAccount {
  balance: number;
  limit: number | null;
  lastReceivedAt: string | null;
  // The newest first, as the server answers them
  entries: CashEntry[];
}
const CASH = 'courier_cash.manage';
const tiyin = (amount: unknown): number => Math.round(Number(amount) * 100);
const sum = (amount: number): string => (amount / 100).toFixed(2);

const ok = (data: unknown): DispatchReply => ({ status: 200, body: { success: true, message: 'OK', data } });
const refuse = (status: number, message: string, data: unknown = null): DispatchReply => ({ status, body: { success: false, message, data } });

export class FakeDispatch {
  // The store's `courier_app` feature
  on = false;
  deliveries: FakeDelivery[] = [];
  couriers: LiveCourier[] = [];
  issues: CourierIssue[] = [];
  settings: DispatchSettings;
  // K2: whether the server keeps the couriers' cash. Off: every answer is wave K1's, and the cash routes answer 501
  cash = false;
  // The delivery fee the courier keeps out of a cash order (`pay_mode` delivery_fee), in tiyin; 0: this store pays another way
  fee = 0;
  // GET /courier/earnings: what the courier earned on the asked days
  earnings = { total: '0.00', deliveries: 0, cash_collected: '0.00' };
  private accounts = new Map<number, FakeAccount>();
  // Called when a move changes the order itself (delivered, canceled, on_the_way)
  onOrder: (orderUuid: string, status: 'delivered' | 'canceled' | 'on_the_way') => void = () => {};
  // The successes already given, by person and key, with the request they answered: the same key is answered the same and does
  // nothing twice
  private answers = new Map<string, { request: string; reply: DispatchReply }>();
  private counter = 0;
  private readonly fixture: (name: string) => CourierFixture;

  constructor(fixture: (name: string) => CourierFixture) {
    this.fixture = fixture;
    this.settings = fixture('dispatch.settings').response.data as unknown as DispatchSettings;
  }

  // --- What a test starts from ----------------------------------------------------------------------------------

  // A courier of the store, on shift unless told otherwise
  addCourier(id: number, name: string, over: Partial<LiveCourier> = {}): LiveCourier {
    const [sample] = this.fixture('dispatch.couriers_live').response.data as unknown as LiveCourier[];
    const courier = { ...sample!, courier: { id, name }, active_deliveries: 0, ...over };
    this.couriers.push(courier);
    return courier;
  }

  // A delivery like the contract's first one (cash, picked up), changed by `over`
  addDelivery(over: Partial<FakeDelivery> = {}): FakeDelivery {
    const [sample] = this.fixture('dispatch.deliveries').response.data.deliveries as Delivery[];
    const n = String(++this.counter).padStart(12, '0');
    const minutesAgo = (minutes: number) => new Date(Date.now() - minutes * 60_000).toISOString();
    const delivery: FakeDelivery = {
      ...sample!,
      uuid: `0198c0de-1111-7000-8000-${n}`,
      order_uuid: `5f0c7a52-8d1b-4a53-9a55-${n}`,
      order_code: `KURYER${this.counter}`,
      flags: { ...NO_FLAGS },
      times: { ...sample!.times, assigned_at: minutesAgo(24), accepted_at: minutesAgo(23), picked_up_at: minutesAgo(12) },
      branch_id: 1,
      held: true,
      declinedBy: [],
      ...over,
    };
    if (BEFORE_PICKUP.includes(delivery.state) || delivery.state === 'released') {
      delivery.times = { ...delivery.times, picked_up_at: null };
      delivery.held = over.held ?? false;
    }
    if (delivery.state === 'released') delivery.courier = null;
    if (delivery.state === 'failed' && !delivery.fail) delivery.fail = { reason: 'absent', note: null, failed_at: minutesAgo(3), can_return_at: minutesAgo(-17) };
    this.deliveries.unshift(delivery);
    return delivery;
  }

  addIssue(over: Partial<CourierIssue> = {}): CourierIssue {
    const [sample] = this.fixture('dispatch.issues').response.data.issues as CourierIssue[];
    const issue = { ...sample!, uuid: `0198c0de-3333-7000-8000-${String(++this.counter).padStart(12, '0')}`, created_at: new Date(Date.now() - 30 * 60_000).toISOString(), ...over };
    this.issues.push(issue);
    return issue;
  }

  // K2: what the server keeps about a courier's cash. A courier without an account has a zero one.
  account(courierId: number): FakeAccount {
    const account = this.accounts.get(courierId) ?? { balance: 0, limit: null, lastReceivedAt: null, entries: [] };
    this.accounts.set(courierId, account);
    return account;
  }

  // One line of the account; the balance is the sum of its lines
  book(courierId: number, type: CashEntryType, amount: string, over: { order?: FakeDelivery; note?: string | null } = {}): void {
    const account = this.account(courierId);
    account.balance += tiyin(amount);
    account.entries.unshift({
      uuid: `0198c0de-5555-7000-8000-${String(++this.counter).padStart(12, '0')}`,
      type,
      amount: sum(tiyin(amount)),
      balance_after: sum(account.balance),
      order_code: over.order?.order_code ?? null,
      note: over.note ?? null,
      created_at: new Date().toISOString(),
      order_uuid: over.order?.order_uuid ?? null,
    });
  }

  // The order's status changed outside /dispatch (POST /orders/{uuid}/status, /complete): 409 `cash_limit` when the courier has to
  // pay in first, else null and the food is on its way, or handed over
  movedByOrder(orderUuid: string, to: 'on_the_way' | 'delivered'): DispatchReply | null {
    const one = this.deliveries.find((delivery) => delivery.order_uuid === orderUuid);
    if (!this.on || !one) return null;
    if (to === 'on_the_way') {
      const refused = BEFORE_PICKUP.includes(one.state) ? this.overLimit(one) : null;
      if (refused) return refused;
      if (BEFORE_PICKUP.includes(one.state)) Object.assign(one, { state: 'picked_up', held: true, version: one.version + 1 });
    } else if (!FINAL.includes(one.state)) this.handOver(one);
    return null;
  }

  // --- Answers ----------------------------------------------------------------------------------------------------

  handle(req: DispatchRequest, person: DispatchPerson): DispatchReply | null {
    if (!req.path.startsWith('/v1/dispatch/')) return null;
    if (!this.on) return this.refusal('error.403.courier_app_off');
    const path = req.path.slice('/v1/dispatch'.length);
    const may = (...any: string[]) => any.some((permission) => person.permissions.includes(permission));
    const read = req.method === 'GET';

    if (path === '/couriers/live' && read) return may('orders.assign_courier') ? ok(this.live().map((one) => (this.cash && may(CASH) ? { ...one, cash_balance: sum(this.account(one.courier.id).balance) } : one))) : this.forbidden();
    if (path === '/deliveries' && read) return may('orders.assign_courier') ? this.list(req.query, person) : this.forbidden();
    if (path === '/issues' && read) return may('orders.cancel') ? ok({ issues: this.issues.filter((issue) => (issue.resolved_at !== null) === (req.query.resolved === '1')), next_cursor: null }) : this.forbidden();
    if (path === '/settings' && read) return may('staff.manage') ? ok(this.settings) : this.forbidden();
    if (path === '/cash' || path.startsWith('/cash/')) return this.cashRoute(req, path, person, may);
    // What the couriers earned for the store: nobody anything yet
    if (path === '/earnings' && read) return !may(CASH) ? this.forbidden() : this.cash ? ok({ from: req.query.from, to: req.query.to, couriers: [] }) : this.notBuilt();

    const shift = /^\/couriers\/(\d+)\/shift\/end$/.exec(path);
    if (shift && req.method === 'POST') return may('orders.assign_courier') ? this.once(req, person, () => this.endShift(Number(shift[1]))) : this.forbidden();
    if (path === '/settings' && req.method === 'PUT') return may('staff.manage') ? this.once(req, person, () => ok((this.settings = { ...this.settings, ...req.body }))) : this.forbidden();
    const issue = /^\/issues\/([^/]+)\/resolve$/.exec(path);
    if (issue && req.method === 'POST') return may('orders.cancel') ? this.once(req, person, () => this.resolve(issue[1]!, req.body ?? {}, person)) : this.forbidden();
    const move = /^\/deliveries\/([^/]+)\/(reassign|pickup|release|override-confirm|returned|resolve-failure)$/.exec(path);
    if (move && req.method === 'POST') {
      const allowed = move[2] === 'resolve-failure' ? may('orders.assign_courier', 'orders.cancel') : may('orders.assign_courier');
      return allowed ? this.once(req, person, () => this.move(move[1]!, move[2]!, req.body ?? {}, person)) : this.forbidden();
    }
    return null;
  }

  private forbidden = (): DispatchReply => this.refusal('dispatch.issues.403.forbidden');

  private refusal(name: string, data: Record<string, unknown> = {}): DispatchReply {
    const { status, response } = this.fixture(name);
    return { status, body: { ...response, data: response.data === null && Object.keys(data).length === 0 ? null : { ...response.data, ...data } } };
  }

  // idempotency.required: 400 without a key. IdempotencyService: a success again with the same key, 409 when the key comes with
  // another request to the same route (another record or body), and a key whose request was refused is free again
  private once(req: DispatchRequest, person: DispatchPerson, work: () => DispatchReply): DispatchReply {
    if (!req.idempotencyKey?.trim()) return refuse(400, "Idempotency-Key sarlavhasi shart: har amal uchun yangi UUID, qayta yuborishda o'sha kalit.", { reason: 'idempotency_key_required' });
    const route = req.path.replace(/^(\/v1\/dispatch\/\w+)\/[^/]+\//, '$1/*/');
    const key = `${person.id}:${req.method} ${route}:${req.idempotencyKey}`;
    const request = JSON.stringify([req.method, req.path, Object.entries(req.body ?? {}).sort(([a], [b]) => (a < b ? -1 : 1))]);
    const known = this.answers.get(key);
    if (known && known.request !== request) return refuse(409, "Bu Idempotency-Key boshqa so'rov uchun ishlatilgan. Yangi so'rov uchun yangi kalit yuboring.", []);
    const reply = known?.reply ?? work();
    if (reply.status < 300) this.answers.set(key, { request, reply: structuredClone(reply) });
    return structuredClone(reply);
  }

  private live(): LiveCourier[] {
    const active = (id: number) => this.deliveries.filter((one) => one.courier?.id === id && !FINAL.includes(one.state) && one.state !== 'released').length;
    return this.couriers
      .map((one) => ({ ...one, active_deliveries: Math.max(one.active_deliveries, active(one.courier.id)) }))
      .sort((a, b) => Number(b.on_shift) - Number(a.on_shift) || a.courier.name.localeCompare(b.courier.name));
  }

  private list(query: Record<string, string>, person: DispatchPerson): DispatchReply {
    const held = query.held === '1' || query.held === 'true';
    const rows = this.deliveries.filter(
      (one) =>
        (person.branchId === null || one.branch_id === person.branchId) &&
        (!query.branch_id || one.branch_id === Number(query.branch_id)) &&
        (!held || one.held) &&
        (!query.order_uuid || one.order_uuid === query.order_uuid) &&
        (query.state ? one.state === query.state : held || query.order_uuid !== undefined || !FINAL.includes(one.state)),
    );
    const from = query.cursor ? Number(query.cursor) : 0;
    return ok({
      // The server's row names neither its branch id nor who holds the food
      deliveries: rows.slice(from, from + PAGE).map((one) => Object.fromEntries(Object.entries({ ...one, payment: this.paymentOf(one) }).filter(([key]) => !OWN_FIELDS.includes(key)))),
      next_cursor: rows.length > from + PAGE ? String(from + PAGE) : null,
    });
  }

  private endShift(courierId: number): DispatchReply {
    const courier = this.couriers.find((one) => one.courier.id === courierId);
    if (!courier) return this.refusal('dispatch.shift_end.404.not_found');
    const away = this.deliveries.filter((one) => one.courier?.id === courierId && AWAY.includes(one.state));
    if (courier.on_shift && away.length > 0) {
      return this.refusal('dispatch.shift_end.409.active_deliveries', { deliveries: away.map(({ uuid, order_code, state }) => ({ uuid, order_code, state })) });
    }
    Object.assign(courier, { on_shift: false, online: false, needs_reassign: false, active_deliveries: 0 });
    return ok(this.fixture('dispatch.shift_end').response.data);
  }

  private resolve(uuid: string, body: Record<string, unknown>, person: DispatchPerson): DispatchReply {
    const issue = this.issues.find((one) => one.uuid === uuid);
    if (!issue) return this.refusal('dispatch.issue_resolve.404.not_found');
    if (issue.resolved_at !== null) return this.refusal('dispatch.issue_resolve.409.already_resolved');
    const decision = body.decision as CourierIssueDecision;
    if (!issue.decisions.includes(decision)) return this.refusal('dispatch.issue_resolve.422.decision_not_allowed', { decisions: issue.decisions });
    if (this.cash && decision.startsWith('cash_')) {
      if (!person.permissions.includes(CASH)) return this.forbidden();
      const order = this.deliveries.find((one) => one.uuid === issue.delivery_uuid);
      if (decision === 'cash_kept' && order && issue.courier) this.book(issue.courier.id, 'collected', order.payment.total, { order });
    }
    if (decision === 'mark_delivered') this.onOrder(issue.order_uuid ?? '', 'delivered');
    Object.assign(issue, { resolved_at: new Date().toISOString(), decision, resolved_by: { id: person.id, name: person.name }, note: typeof body.note === 'string' ? body.note : null });
    return ok(issue);
  }

  private move(uuid: string, kind: string, body: Record<string, unknown>, person: DispatchPerson): DispatchReply {
    const one = this.deliveries.find((candidate) => candidate.uuid === uuid && (person.branchId === null || candidate.branch_id === person.branchId));
    if (!one) return this.refusal('dispatch.delivery.404.not_found');
    const permission = kind === 'resolve-failure' && body.decision === 'cancel' ? 'orders.cancel' : 'orders.assign_courier';
    if (!person.permissions.includes(permission)) return this.refusal('dispatch.resolve_failure.403.forbidden');
    if (body.version !== undefined && body.version !== null && body.version !== one.version) return this.refusal('dispatch.delivery.409.version_conflict', { version: one.version, state: one.state });

    const final = FINAL.includes(one.state);
    const done = (change: Partial<FakeDelivery>): DispatchReply => {
      Object.assign(one, change, { version: one.version + 1 });
      return ok({ uuid: one.uuid, state: one.state, version: one.version });
    };
    const now = new Date().toISOString();
    switch (kind) {
      case 'reassign': {
        if (final) return this.refusal('dispatch.reassign.409.final_state');
        const next = this.live().find((courier) => courier.courier.id === body.courier_id);
        if (!next || one.declinedBy.includes(next.courier.id) || next.active_deliveries >= this.settings.max_active) return this.refusal('dispatch.reassign.422.courier_unavailable');
        if (!AWAY.includes(one.state)) return done({ courier: next.courier, state: this.settings.offer_mode === 'offer' ? 'offered' : 'accepted' });
        // The food is off their hands (lost, or back): the next one is taken from the store
        if (!one.held && one.times.returned_at !== null) return done({ courier: next.courier, state: 'picked_up', fail: null, flags: { ...one.flags, handover_pending: true }, handover: null, times: { ...one.times, returned_at: null }, food_lost_at: null });
        return done({ courier: next.courier, state: 'picked_up', fail: null, flags: { ...one.flags, handover_pending: true }, handover: one.courier && { role: 'from', name: one.courier.name ?? '', phone: '+998907778899' } });
      }
      case 'pickup':
        // The contract's fixture of `invalid_state` belongs to `returned`; the reason is the same, the sentence differs
        if (!BEFORE_PICKUP.includes(one.state)) return refuse(409, "Yetkazishning hozirgi holatida bunday qilib bo'lmaydi.", { reason: 'invalid_state' });
        if (body.override_limit === true && this.cash && !person.permissions.includes(CASH)) return this.forbidden();
        if (body.override_limit !== true) {
          const refused = this.overLimit(one);
          if (refused) return refused;
        }
        this.onOrder(one.order_uuid, 'on_the_way');
        return done({ state: 'picked_up', held: true, times: { ...one.times, picked_up_at: now } });
      case 'release':
        if (final) return this.refusal('dispatch.override_confirm.409.final_state');
        if (one.state === 'released') return ok({ uuid: one.uuid, state: one.state, version: one.version });
        if (AWAY.includes(one.state)) return this.refusal('dispatch.release.409.already_picked_up');
        return done({ state: 'released', courier: null });
      case 'override-confirm':
        if (final) return this.refusal('dispatch.override_confirm.409.final_state');
        if (!AWAY.includes(one.state)) return refuse(409, "Yetkazishning hozirgi holatida bunday qilib bo'lmaydi.", { reason: 'invalid_state' });
        // CourierDeliveryTracker::refuseUnconfirmed: whoever carries it needs the customer's code, whatever else they may do
        if (one.confirmation === 'code' && one.courier?.id === person.id) return refuse(409, "Kodni ilova yoki Mini App'da kiriting.", { reason: 'confirmation_required' });
        this.onOrder(one.order_uuid, 'delivered');
        this.handOver(one);
        return ok({ uuid: one.uuid, state: one.state, version: one.version });
      case 'returned':
        if (body.result !== 'received' && !this.cash) return this.refusal('dispatch.returned.422.decision_not_allowed');
        if (body.result !== 'received' && !person.permissions.includes(CASH)) return this.forbidden();
        if (body.result !== 'received' && !body.note) return refuse(422, 'Izoh yozing.', null);
        if (!(one.state === 'failed' || one.state === 'canceled' || (one.state === 'delivered' && one.held)) || !(one.held || one.flags.return_pending)) return this.refusal('dispatch.returned.409.invalid_state');
        if (body.result === 'lost' && this.cashOf(one) > 0) this.book(this.holder(one), 'goods_lost', sum(this.cashOf(one)), { order: one, note: String(body.note) });
        return done({ held: false, flags: { ...one.flags, return_pending: false }, times: { ...one.times, returned_at: one.times.returned_at ?? now }, food_lost_at: body.result === 'lost' ? now : null });
      default:
        if (one.state !== 'failed') return this.refusal('dispatch.resolve_failure.409.not_failed');
        if (body.decision === 'cancel') {
          this.onOrder(one.order_uuid, 'canceled');
          return done({ state: 'canceled', flags: { ...one.flags, return_pending: one.held && one.times.returned_at === null }, times: { ...one.times, ended_at: now } });
        }
        if (one.times.returned_at !== null) return this.refusal('dispatch.resolve_failure.409.already_returned');
        return done({ state: 'picked_up', fail: null });
    }
  }

  // --- The couriers' cash (K2, docs/PHASE7_PLAN.md 5.4) ---------------------------------------------------------------

  // S: what the courier owes for the order, their fee left out
  private cashOf = (one: FakeDelivery): number => (one.payment.method === 'cash' && !one.payment.paid ? Math.max(0, tiyin(one.payment.cash_to_collect) - this.fee) : 0);
  private holder = (one: FakeDelivery): number => one.heldBy ?? one.courier?.id ?? 0;
  private heldValue = (courierId: number): number => this.deliveries.filter((one) => one.held && this.holder(one) === courierId).reduce((all, one) => all + this.cashOf(one), 0);
  private limitOf = (courierId: number): number => this.account(courierId).limit ?? tiyin(this.settings.cash_limit);
  private waitingFor = (courierId: number): FakeDelivery[] => this.deliveries.filter((one) => one.courier?.id === courierId && one.state === 'accepted' && this.cashOf(one) > 0);

  // B + H + S - L; 0: nothing is due
  private dueOf(one: FakeDelivery): number {
    const courierId = one.courier?.id;
    if (!this.cash || courierId === undefined || this.cashOf(one) === 0) return 0;
    return Math.max(0, this.account(courierId).balance + this.heldValue(courierId) + this.cashOf(one) - this.limitOf(courierId));
  }

  private paymentOf = (one: FakeDelivery): FakeDelivery['payment'] => ({ ...one.payment, due_at_pickup: BEFORE_PICKUP.includes(one.state) ? sum(this.dueOf(one)) : '0.00' });

  private overLimit(one: FakeDelivery): DispatchReply | null {
    const due = this.dueOf(one);
    return due > 0 ? this.refusal('dispatch.pickup.409.cash_limit', { due: sum(due), delivery_uuid: one.uuid, courier_id: one.courier?.id }) : null;
  }

  private handOver(one: FakeDelivery): void {
    const cash = this.cashOf(one);
    if (this.cash && cash > 0 && one.courier) {
      this.book(one.courier.id, 'collected', one.payment.cash_to_collect, { order: one });
      if (this.fee > 0) this.book(one.courier.id, 'fee_kept', sum(-this.fee), { order: one });
    }
    Object.assign(one, { state: 'delivered', held: false, version: one.version + 1, times: { ...one.times, completed_at: new Date().toISOString() } });
  }

  private maxima(courierId: number): { receive: number; payout: number } {
    const { balance } = this.account(courierId);
    const held = this.heldValue(courierId);
    const waiting = this.waitingFor(courierId).reduce((all, one) => all + this.cashOf(one), 0);
    return { receive: Math.max(0, balance + held + waiting), payout: Math.max(0, Math.min(-balance, this.limitOf(courierId) - balance - held)) };
  }

  private cashAccounts(): CourierCashAccount[] {
    return this.couriers.map(({ courier: { id, name } }) => {
      const account = this.account(id);
      const { receive, payout } = this.maxima(id);
      return {
        courier: { id, name: name ?? '', active: true },
        balance: sum(account.balance),
        held: sum(this.heldValue(id)),
        limit: sum(this.limitOf(id)),
        limit_own: account.limit !== null,
        max_receivable: sum(receive),
        max_payout: sum(payout),
        due_orders: this.waitingFor(id)
          .filter((one) => this.dueOf(one) > 0)
          .map((one) => ({ order_code: one.order_code, delivery_uuid: one.uuid, due: sum(this.dueOf(one)) })),
        last_received_at: account.lastReceivedAt,
      };
    });
  }

  private entriesPage(courierId: number, cursor: string | undefined): { entries: CashEntry[]; next_cursor: string | null } {
    const { entries } = this.account(courierId);
    const from = cursor ? Number(cursor) : 0;
    return {
      entries: entries.slice(from, from + PAGE),
      next_cursor: entries.length > from + PAGE ? String(from + PAGE) : null,
    };
  }

  private notBuilt = (): DispatchReply => refuse(501, 'Bu imkoniyat hali tayyor emas.', { reason: 'not_implemented' });

  private cashRoute(req: DispatchRequest, path: string, person: DispatchPerson, may: (...any: string[]) => boolean): DispatchReply | null {
    const [, , id, action] = path.split('/');
    if (!may(action === 'limit' ? 'staff.manage' : CASH)) return this.forbidden();
    if (!this.cash) return this.notBuilt();
    if (id === undefined) return req.method === 'GET' ? ok(this.cashAccounts()) : null;
    const courierId = Number(id);
    if (!this.couriers.some((one) => one.courier.id === courierId)) return this.refusal('dispatch.cash.404.not_found');
    if (action === 'entries' && req.method === 'GET') return ok(this.entriesPage(courierId, req.query.cursor));
    return this.once(req, person, () => this.moveCash(courierId, action ?? '', req.body ?? {}, person));
  }

  private moveCash(courierId: number, action: string, body: Record<string, unknown>, person: DispatchPerson): DispatchReply {
    const account = this.account(courierId);
    const { receive, payout } = this.maxima(courierId);
    const uuid = `0198c0de-6666-7000-8000-${String(++this.counter).padStart(12, '0')}`;
    const note = typeof body.note === 'string' ? body.note : null;
    switch (action) {
      case 'limit':
        account.limit = body.cash_limit === null ? null : tiyin(body.cash_limit);
        return ok({ limit: sum(this.limitOf(courierId)) });
      case 'receive': {
        if (courierId === person.id) return this.refusal('dispatch.cash_receive.422.self_receive');
        if (receive === 0) return this.refusal('dispatch.cash_receive.422.nothing_to_hand_over');
        const amount = tiyin(body.counted_amount);
        if (amount > receive) return this.refusal('dispatch.cash_receive.422.exceeds_due', { max: sum(receive) });
        this.book(courierId, 'handover', sum(-amount), { note });
        account.lastReceivedAt = new Date().toISOString();
        return ok({ handover_uuid: uuid, balance: sum(account.balance), held: sum(this.heldValue(courierId)) });
      }
      case 'payout':
        if (tiyin(body.amount) > payout) return this.refusal('dispatch.cash_payout.422.exceeds_credit', { max: sum(payout) });
        this.book(courierId, 'payout', String(body.amount), { note });
        return ok({ handover_uuid: uuid, balance: sum(account.balance) });
      case 'non-cash': {
        const lines = account.entries.filter((entry) => entry.order_uuid === body.order_uuid);
        const collected = lines.find((entry) => entry.type === 'collected');
        if (!collected) return this.refusal('dispatch.cash_non_cash.422.not_collected');
        if (lines.some((entry) => entry.type === 'non_cash')) return this.refusal('dispatch.cash_non_cash.409.already_reversed');
        this.book(courierId, 'non_cash', sum(-tiyin(collected.amount)), { order: this.deliveries.find((one) => one.order_uuid === body.order_uuid), note });
        return ok({ balance: sum(account.balance) });
      }
      case 'charge': {
        const about: readonly CashEntryType[] = ['adjustment', 'non_cash', 'collected', 'goods_lost'];
        if (body.order_uuid && account.entries.some((entry) => about.includes(entry.type) && entry.order_uuid === body.order_uuid)) return this.refusal('dispatch.cash_charge.409.already_charged');
        this.book(courierId, 'adjustment', String(body.amount), { order: this.deliveries.find((one) => one.order_uuid === body.order_uuid), note: String(body.reason) });
        account.entries[0]!.order_uuid = typeof body.order_uuid === 'string' ? body.order_uuid : null;
        return ok({ balance: sum(account.balance) });
      }
      default:
        if (tiyin(body.amount) > account.balance) return this.refusal('dispatch.cash_shortage.422.exceeds_balance', { max: sum(Math.max(0, account.balance)) });
        this.book(courierId, 'shortage', sum(-tiyin(body.amount)), { note: String(body.reason) });
        return ok({ balance: sum(account.balance) });
    }
  }

  // The courier's own reads (/v1/courier/*), as far as the Mini App asks them
  handleCourier(req: DispatchRequest, courierId: number): DispatchReply | null {
    if (!req.path.startsWith('/v1/courier/') || req.method !== 'GET') return null;
    if (!this.on) return this.refusal('error.403.courier_app_off');
    const path = req.path.slice('/v1/courier'.length);
    if (path === '/deliveries') {
      const [sample] = this.fixture('courier.deliveries.active').response.data.deliveries as Record<string, unknown>[];
      return ok({
        ...this.fixture('courier.deliveries.active').response.data,
        deliveries: this.deliveries
          .filter((one) => one.courier?.id === courierId && !FINAL.includes(one.state) && one.state !== 'released')
          .map((one) => ({
            ...sample,
            uuid: one.uuid,
            order_uuid: one.order_uuid,
            order_code: one.order_code,
            state: one.state,
            version: one.version,
            payment: this.paymentOf(one),
          })),
      });
    }
    if (!this.cash) return path === '/cash' || path === '/earnings' ? this.notBuilt() : null;
    if (path === '/earnings') return ok({ ...this.earnings, days: this.earnings.deliveries > 0 ? [{ date: req.query.to, deliveries: this.earnings.deliveries, amount: this.earnings.total }] : [] });
    if (path !== '/cash') return null;
    const { balance } = this.account(courierId);
    return ok({ balance: sum(balance), held: sum(this.heldValue(courierId)), limit: sum(this.limitOf(courierId)), max_payout: sum(this.maxima(courierId).payout), ...this.entriesPage(courierId, req.query.cursor) });
  }
}
