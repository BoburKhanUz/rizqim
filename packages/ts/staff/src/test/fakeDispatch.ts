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
  // Couriers who declined it: the server does not hand it to them again
  declinedBy: number[];
}

const PAGE = 50;
const OWN_FIELDS = ['branch_id', 'held', 'declinedBy'];
const FINAL: readonly DeliveryState[] = ['delivered', 'canceled'];
const BEFORE_PICKUP: readonly DeliveryState[] = ['offered', 'accepted'];
const AWAY: readonly DeliveryState[] = ['picked_up', 'at_customer', 'failed'];
const NO_FLAGS: Delivery['flags'] = { disputed: false, far_from_dropoff: false, handover_pending: false, return_pending: false, unpaid_online: false };

const ok = (data: unknown): DispatchReply => ({ status: 200, body: { success: true, message: 'OK', data } });
const refuse = (status: number, message: string, data: unknown = null): DispatchReply => ({ status, body: { success: false, message, data } });

export class FakeDispatch {
  // The store's `courier_app` feature
  on = false;
  deliveries: FakeDelivery[] = [];
  couriers: LiveCourier[] = [];
  issues: CourierIssue[] = [];
  settings: DispatchSettings;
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

  // --- Answers ----------------------------------------------------------------------------------------------------

  handle(req: DispatchRequest, person: DispatchPerson): DispatchReply | null {
    if (!req.path.startsWith('/v1/dispatch/')) return null;
    if (!this.on) return this.refusal('error.403.courier_app_off');
    const path = req.path.slice('/v1/dispatch'.length);
    const may = (...any: string[]) => any.some((permission) => person.permissions.includes(permission));
    const read = req.method === 'GET';

    if (path === '/couriers/live' && read) return may('orders.assign_courier') ? ok(this.live()) : this.forbidden();
    if (path === '/deliveries' && read) return may('orders.assign_courier') ? this.list(req.query, person) : this.forbidden();
    if (path === '/issues' && read) return may('orders.cancel') ? ok({ issues: this.issues.filter((issue) => (issue.resolved_at !== null) === (req.query.resolved === '1')), next_cursor: null }) : this.forbidden();
    if (path === '/settings' && read) return may('staff.manage') ? ok(this.settings) : this.forbidden();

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
      deliveries: rows.slice(from, from + PAGE).map((one) => Object.fromEntries(Object.entries(one).filter(([key]) => !OWN_FIELDS.includes(key)))),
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
        return done({ courier: next.courier, state: 'picked_up', fail: null, flags: { ...one.flags, handover_pending: true }, handover: one.courier && { role: 'from', name: one.courier.name ?? '', phone: '+998907778899' } });
      }
      case 'pickup':
        // The contract's fixture of `invalid_state` belongs to `returned`; the reason is the same, the sentence differs
        if (!BEFORE_PICKUP.includes(one.state)) return refuse(409, "Yetkazishning hozirgi holatida bunday qilib bo'lmaydi.", { reason: 'invalid_state' });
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
        return done({ state: 'delivered', held: false, times: { ...one.times, completed_at: now } });
      case 'returned':
        if (body.result !== 'received') return this.refusal('dispatch.returned.422.decision_not_allowed');
        if (!(one.state === 'failed' || one.state === 'canceled') || !(one.held || one.flags.return_pending)) return this.refusal('dispatch.returned.409.invalid_state');
        return done({ held: false, flags: { ...one.flags, return_pending: false }, times: { ...one.times, returned_at: one.times.returned_at ?? now } });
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
}
