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
