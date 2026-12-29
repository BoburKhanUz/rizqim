import { describe, expect, it } from 'vitest';
import type { Delivery } from '../api/dispatch';
import { courierFixture } from './courierFixtures';
import { FakeDispatch, type DispatchReply, type DispatchRequest } from './fakeDispatch';

// The browser tests are only as good as the server they talk to: the fake is held against the frozen answers of the contract.

const ALL = { id: 3, name: 'Aziz Karimov', permissions: ['orders.assign_courier', 'orders.cancel', 'staff.manage'], branchId: null };
const [AWAY] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];

function start() {
  const fake = new FakeDispatch(courierFixture);
  fake.on = true;
  fake.addCourier(41, 'Sardor Aliyev', { active_deliveries: 2 });
  fake.addCourier(42, 'Jasur Tursunov', { on_shift: false, online: false });
  return fake;
}
const request = (name: string, over: Partial<DispatchRequest> = {}): DispatchRequest => {
  const { request: asked } = courierFixture(name);
  return { method: asked.method, path: asked.path.replace('/api', ''), query: {}, body: asked.body, idempotencyKey: asked.headers['Idempotency-Key'] ?? null, ...over };
};
// The type of every field, however deep: the fake's answer has the shape of the frozen one
const shape = (value: unknown): unknown => {
  if (Array.isArray(value)) return value.length ? [shape(value[0])] : [];
  if (value !== null && typeof value === 'object') return Object.fromEntries(Object.keys(value).sort().map((key) => [key, shape((value as Record<string, unknown>)[key])]));
  return value === null ? 'null' : typeof value;
};
const same = (reply: DispatchReply | null, name: string) => {
  const fixture = courierFixture(name);
  expect(reply?.status, name).toBe(fixture.status);
  expect(shape(reply?.body), name).toEqual(shape(fixture.response));
  if (fixture.status >= 400) {
    const reason = (body: unknown) => (body as { data?: { reason?: string } | null }).data?.reason;
    expect(reason(reply?.body), name).toBe(reason(fixture.response));
  }
};

describe('the dispatch server of the browser tests', () => {
  it('answers the reads and the moves of the contract in their frozen shape', () => {
    const fake = start();
    const delivery = fake.addDelivery(AWAY);
    same(fake.handle(request('dispatch.deliveries'), ALL), 'dispatch.deliveries');
    delivery.state = 'accepted';
    same(fake.handle(request('dispatch.couriers_live'), ALL), 'dispatch.couriers_live');
    fake.addIssue({ uuid: '0198c0de-3333-7000-8000-000000000001' });
    same(fake.handle(request('dispatch.issues'), ALL), 'dispatch.issues');
    same(fake.handle(request('dispatch.settings'), ALL), 'dispatch.settings');
    same(fake.handle(request('dispatch.settings_update'), ALL), 'dispatch.settings_update');
    same(fake.handle(request('dispatch.issue_resolve.422.decision_not_allowed'), ALL), 'dispatch.issue_resolve.422.decision_not_allowed');
    same(fake.handle(request('dispatch.reassign'), ALL), 'dispatch.reassign');
    same(fake.handle(request('dispatch.delivery.409.version_conflict', { idempotencyKey: 'another' }), ALL), 'dispatch.delivery.409.version_conflict');
  });

  it.each([
    ['dispatch.pickup', 'accepted'],
    ['dispatch.release', 'accepted'],
    ['dispatch.release.409.already_picked_up', 'picked_up'],
    ['dispatch.override_confirm', 'picked_up'],
    ['dispatch.override_confirm.409.final_state', 'delivered'],
    ['dispatch.reassign.409.final_state', 'delivered'],
    ['dispatch.resolve_failure', 'failed'],
    ['dispatch.resolve_failure.cancel', 'failed'],
    ['dispatch.resolve_failure.409.not_failed', 'picked_up'],
    ['dispatch.returned', 'canceled'],
    ['dispatch.returned.409.invalid_state', 'picked_up'],
    ['dispatch.returned.422.decision_not_allowed', 'canceled'],
  ] as const)('answers %s from %s', (name, state) => {
    const fake = start();
    const asked = request(name);
    fake.addDelivery({ ...AWAY!, uuid: asked.path.split('/')[4]!, state, version: (asked.body?.version as number | undefined) ?? 3 });
    same(fake.handle(asked, ALL), name);
  });

  it('refuses as the server does, in its order', () => {
    const fake = start();
    const delivery = fake.addDelivery({ state: 'accepted' });
    const pickup: DispatchRequest = { method: 'POST', path: `/v1/dispatch/deliveries/${delivery.uuid}/pickup`, query: {}, body: { version: delivery.version }, idempotencyKey: null };
    expect(fake.handle(pickup, ALL)?.status).toBe(400);
    expect(fake.handle(pickup, { ...ALL, permissions: ['orders.cancel'] })?.status).toBe(403);
    expect(fake.handle({ ...pickup, idempotencyKey: 'k' }, { ...ALL, branchId: 9 })?.status).toBe(404);
    // The same key is answered again and moves nothing
    const first = fake.handle({ ...pickup, idempotencyKey: 'k2' }, ALL);
    expect(fake.handle({ ...pickup, idempotencyKey: 'k2' }, ALL)).toEqual(first);
    expect(delivery.version).toBe(4);
    fake.on = false;
    expect(fake.handle(request('dispatch.settings'), ALL)).toMatchObject({ status: 403, body: { data: { reason: 'courier_app_off' } } });
  });

  it('treats a key as the server does: one request, and only a success is remembered', () => {
    const fake = start();
    const save = (max_active: number, key: string) => fake.handle({ method: 'PUT', path: '/v1/dispatch/settings', query: {}, body: { max_active }, idempotencyKey: key }, ALL);
    const first = save(4, 'k');
    fake.settings = { ...fake.settings, max_active: 3 };
    expect(save(4, 'k')).toEqual(first);
    expect(fake.settings.max_active).toBe(3);
    // Another request under the same key: 409 without a reason (IdempotencyService)
    const other = save(5, 'k');
    expect(other?.status).toBe(409);
    expect((other!.body as { data: unknown }).data).toEqual([]);
    // A refusal is not kept: the same request may succeed later
    const delivery = fake.addDelivery({ state: 'picked_up' });
    const pickup: DispatchRequest = { method: 'POST', path: `/v1/dispatch/deliveries/${delivery.uuid}/pickup`, query: {}, body: { version: delivery.version }, idempotencyKey: 'p' };
    expect(fake.handle(pickup, ALL)?.status).toBe(409);
    delivery.state = 'accepted';
    expect(fake.handle(pickup, ALL)?.status).toBe(200);
  });

  it("refuses the order's own courier who closes it without the code, and finds one order's delivery", () => {
    const fake = start();
    const mine = fake.addDelivery({ courier: { id: ALL.id, name: ALL.name }, confirmation: 'code' });
    const confirm = (person = ALL): DispatchReply | null =>
      fake.handle({ method: 'POST', path: `/v1/dispatch/deliveries/${mine.uuid}/override-confirm`, query: {}, body: { reason: 'oldi', version: mine.version }, idempotencyKey: 'c' }, person);
    expect(confirm()).toMatchObject({ status: 409, body: { data: { reason: 'confirmation_required' } } });
    expect(confirm({ ...ALL, id: 9 })?.status).toBe(200);
    fake.addDelivery();
    const found = fake.handle({ method: 'GET', path: '/v1/dispatch/deliveries', query: { order_uuid: mine.order_uuid }, body: null, idempotencyKey: null }, ALL);
    expect((found!.body as { data: { deliveries: Delivery[] } }).data.deliveries.map((one) => [one.uuid, one.state])).toEqual([[mine.uuid, 'delivered']]);
  });
});

describe("the couriers' cash of the fake server (K2)", () => {
  const CASHIER = { ...ALL, permissions: [...ALL.permissions, 'courier_cash.manage'] };
  const kept = () => {
    const fake = start();
    fake.cash = true;
    return fake;
  };
  const uuid = AWAY!.uuid;
  // The contract's own rule of comparing (its README): null fits anything, the keys are the same
  const fits = (one: unknown, other: unknown): boolean => {
    if (one === null || other === null) return true;
    if (Array.isArray(one) && Array.isArray(other)) return one.length === 0 || other.length === 0 || fits(one[0], other[0]);
    if (typeof one !== 'object' || typeof other !== 'object') return typeof one === typeof other;
    const [mine, theirs] = [one, other] as Record<string, unknown>[];
    return Object.keys(mine!).sort().join() === Object.keys(theirs!).sort().join() && Object.keys(mine!).every((key) => fits(mine![key], theirs![key]));
  };
  const alike = (reply: DispatchReply | null, name: string) => {
    const { status, response } = courierFixture(name);
    expect(reply?.status, name).toBe(status);
    expect(fits(reply?.body, response), `${name}: ${JSON.stringify(reply?.body)}`).toBe(true);
    expect((reply?.body as typeof response).data?.reason, name).toBe(response.data?.reason);
  };

  it('keeps none by default: the routes say so and nothing else changes', () => {
    const fake = start();
    expect(fake.handle(request('dispatch.cash'), CASHIER)).toMatchObject({ status: 501, body: { data: { reason: 'not_implemented' } } });
    expect(JSON.stringify(fake.handle(request('dispatch.couriers_live'), CASHIER)?.body)).not.toContain('cash_balance');
    fake.addDelivery({ state: 'accepted' });
    expect(fake.handle(request('dispatch.pickup', { path: `/v1/dispatch/deliveries/${fake.deliveries[0]!.uuid}/pickup`, body: {} }), ALL)?.status).toBe(200);
  });

  it('answers the frozen exchanges', () => {
    const fake = kept();
    fake.addCourier(43, 'Bekzod Rahimov');
    fake.fee = 10_000_00;
    const order = fake.addDelivery({ ...AWAY!, uuid, state: 'accepted', version: 2 });
    alike(fake.handle(request('dispatch.pickup.409.cash_limit'), CASHIER), 'dispatch.pickup.409.cash_limit');
    alike(fake.handle(request('dispatch.cash'), CASHIER), 'dispatch.cash');
    alike(fake.handle(request('dispatch.couriers_live.cash'), CASHIER), 'dispatch.couriers_live.cash');
    alike(fake.handle(request('dispatch.cash_receive.422.exceeds_due'), CASHIER), 'dispatch.cash_receive.422.exceeds_due');
    alike(fake.handle(request('dispatch.cash_receive'), CASHIER), 'dispatch.cash_receive');
    // Paid in: the food may go
    expect(fake.movedByOrder(order.order_uuid, 'on_the_way')).toBeNull();
    alike(fake.handle(request('dispatch.cash_receive.422.nothing_to_hand_over', { idempotencyKey: 'n' }), CASHIER), 'dispatch.cash_receive.422.nothing_to_hand_over');
    alike(fake.handle(request('dispatch.cash_non_cash.422.not_collected'), CASHIER), 'dispatch.cash_non_cash.422.not_collected');
    fake.movedByOrder(order.order_uuid, 'delivered');
    expect(fake.account(41).balance).toBe(0);
    alike(fake.handle(request('dispatch.cash_entries'), CASHIER), 'dispatch.cash_entries');
    alike(fake.handle(request('dispatch.cash_non_cash'), CASHIER), 'dispatch.cash_non_cash');
    alike(fake.handle(request('dispatch.cash_non_cash.409.already_reversed', { idempotencyKey: 'r' }), CASHIER), 'dispatch.cash_non_cash.409.already_reversed');
    // Enough for what the fixtures give and write off
    fake.book(42, 'fee_kept', `-${courierFixture('dispatch.cash_payout').request.body!.amount as string}`);
    alike(fake.handle(request('dispatch.cash_payout.422.exceeds_credit'), CASHIER), 'dispatch.cash_payout.422.exceeds_credit');
    alike(fake.handle(request('dispatch.cash_payout'), CASHIER), 'dispatch.cash_payout');
    fake.book(43, 'collected', courierFixture('dispatch.cash_shortage').request.body!.amount as string);
    alike(fake.handle(request('dispatch.cash_shortage.422.exceeds_balance'), CASHIER), 'dispatch.cash_shortage.422.exceeds_balance');
    alike(fake.handle(request('dispatch.cash_shortage'), CASHIER), 'dispatch.cash_shortage');
    alike(fake.handle(request('dispatch.cash_limit'), CASHIER), 'dispatch.cash_limit');
    alike(fake.handle(request('dispatch.cash.404.not_found', { method: 'GET', path: '/v1/dispatch/cash/999/entries' }), CASHIER), 'dispatch.cash.404.not_found');
    expect(fake.handle(request('dispatch.cash_receive.422.self_receive', { path: `/v1/dispatch/cash/41/receive` }), { ...CASHIER, id: 41 })?.status).toBe(422);
  });

  it('asks for the second permission, and books lost food once', () => {
    const fake = kept();
    fake.addDelivery({ ...AWAY!, uuid, state: 'accepted', version: 2 });
    expect(fake.handle(request('dispatch.pickup.override_limit'), ALL)?.status).toBe(403);
    alike(fake.handle(request('dispatch.pickup.override_limit'), CASHIER), 'dispatch.pickup.override_limit');
    expect(fake.handle(request('dispatch.cash'), ALL)?.status).toBe(403);
    Object.assign(fake.deliveries[0]!, { state: 'canceled', version: 6 });
    expect(fake.handle(request('dispatch.returned.lost'), ALL)?.status).toBe(403);
    alike(fake.handle(request('dispatch.returned.lost'), CASHIER), 'dispatch.returned.lost');
    fake.handle(request('dispatch.returned.lost'), CASHIER);
    expect(fake.account(41).balance).toBe(Math.round(Number(AWAY!.payment.cash_to_collect) * 100));
    // An order paid online: by hand, and once
    const charge = (idempotencyKey: string) => fake.handle(request('dispatch.cash_charge', { path: '/v1/dispatch/cash/42/charge', idempotencyKey }), CASHIER);
    alike(charge('c1'), 'dispatch.cash_charge');
    alike(charge('c2'), 'dispatch.cash_charge.409.already_charged');
    const own = (name: string) => fake.handleCourier(request(name), 41);
    alike(own('courier.cash'), 'courier.cash');
    fake.earnings = { total: '45000.00', deliveries: 3, cash_collected: '170000.00' };
    expect(own('courier.earnings')).toMatchObject({ status: 200, body: { data: fake.earnings } });
    fake.on = false;
    expect(own('courier.cash')?.status).toBe(403);
  });
});
