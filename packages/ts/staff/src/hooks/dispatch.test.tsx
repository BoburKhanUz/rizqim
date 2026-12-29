import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Delivery } from '../api/dispatch';
import { deliveryCodeProblem } from '../api/deliveryCode';
import { completeOrder } from '../api/orders';
import { courierFixture } from '../test/courierFixtures';
import { json, makeQueryClient, mockFetch, ok, testApi, wrapperFor } from '../test/helpers';
import { FakeDispatch } from '../test/fakeDispatch';
import { useCashKept } from './cashKept';
import { DeliveryChangedError, useCourierApp, useCourierIssues, useDeliveryBoard, useDeliveryDecision, useDispatchSettings, useEndCourierShift, useLiveCouriers, useOrderDelivery, useResolveCourierIssue, useSaveDispatchSettings, withActionKey } from './dispatch';

const answer = (name: string) => () => {
  const fixture = courierFixture(name);
  return json(fixture.response, fixture.status);
};
const D = '/api/v1/dispatch';
const deliveries = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];
const first = deliveries[0]!;
const OFF = () => json({ success: false, message: "Kuryer ilovasi yoqilmagan.", data: { reason: 'courier_app_off' } }, 403);
const FORBIDDEN = () => json({ success: false, message: 'Ruxsat etilmagan.', data: {} }, 403);

afterEach(() => vi.unstubAllGlobals());

const setup = <T,>(hook: () => T) => renderHook(hook, { wrapper: wrapperFor(makeQueryClient()) });

describe('useCourierApp', () => {
  it('asks the route the person may read', async () => {
    const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: answer('dispatch.couriers_live'), [`GET ${D}/issues`]: answer('dispatch.issues'), [`GET ${D}/settings`]: OFF });
    const live = setup(() => useCourierApp(['orders.view', 'orders.assign_courier']));
    await waitFor(() => expect(live.result.current.on).toBe(true));
    const issues = setup(() => useCourierApp(['orders.cancel']));
    await waitFor(() => expect(issues.result.current.on).toBe(true));
    const settings = setup(() => useCourierApp(['staff.manage']));
    await waitFor(() => expect(settings.result.current.on).toBe(false));
    expect(calls.map((call) => new URL(call.url).pathname)).toEqual([`${D}/couriers/live`, `${D}/issues`, `${D}/settings`]);
  });

  it("lets in somebody who has only the couriers' cash, by the one route they may read", async () => {
    let cash: () => Response = answer('dispatch.cash');
    const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: FORBIDDEN, [`GET ${D}/cash`]: () => cash(), 'GET /api/v1/me/permissions': () => ok({ role: 'manager', permissions: ['courier_cash.manage'] }) });
    const paths = () => calls.splice(0).map((call) => new URL(call.url).pathname);
    const open = (permissions: string[] | null) => setup(() => ({ app: useCourierApp(permissions), kept: useCashKept() }));
    const only = open(['orders.view', 'courier_cash.manage']);
    await waitFor(() => expect(only.result.current).toMatchObject({ app: { on: true }, kept: true }));
    expect(paths()).toEqual([`${D}/cash`]);
    const unknown = open(null);
    await waitFor(() => expect(unknown.result.current).toMatchObject({ app: { on: true }, kept: true }));
    expect(paths()).toEqual([`${D}/couriers/live`, '/api/v1/me/permissions', `${D}/cash`]);
    // A server that keeps no cash has nothing for them, and a store without the app neither
    cash = () => json({ success: false, message: 'x', data: { reason: 'not_implemented' } }, 501);
    const notKept = open(['courier_cash.manage']);
    await waitFor(() => expect(notKept.result.current).toMatchObject({ app: { on: false, failed: false }, kept: false }));
    cash = OFF;
    const off = open(['courier_cash.manage']);
    await waitFor(() => expect(off.result.current.app).toMatchObject({ on: false, failed: false }));
    expect(paths()).toEqual([`${D}/cash`, `${D}/cash`]);
  });

  it('asks nothing for somebody it does not concern, and takes no other failure for an answer', async () => {
    const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: FORBIDDEN });
    expect(setup(() => useCourierApp(['orders.view'])).result.current).toMatchObject({ on: false, loading: false });
    expect(calls).toHaveLength(0);
    const refused = setup(() => useCourierApp(['orders.assign_courier']));
    await waitFor(() => expect(refused.result.current.failed).toBe(true));
    expect(refused.result.current.on).toBeUndefined();
  });

  it('does not ask again on every screen after a refusal, and asks once more after a failure', async () => {
    let answers: Array<() => Response> = [];
    const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: () => (answers.shift() ?? FORBIDDEN)() });
    const queryClient = makeQueryClient();
    const open = () => renderHook(() => useCourierApp(['orders.assign_courier']), { wrapper: wrapperFor(queryClient) });
    for (let screen = 0; screen < 3; screen++) {
      const { result, unmount } = open();
      await waitFor(() => expect(result.current.failed).toBe(true));
      unmount();
    }
    expect(calls).toHaveLength(1);

    queryClient.clear();
    answers = [() => json({ message: 'x' }, 503), answer('dispatch.couriers_live')];
    const { result } = open();
    await waitFor(() => expect(result.current.on).toBe(true), { timeout: 3000 });
    expect(calls).toHaveLength(3);
  });

  it('learns the permissions of somebody unknown only when they are refused', async () => {
    let live = OFF;
    let permissions = ['orders.view'];
    const { calls } = mockFetch({
      [`GET ${D}/couriers/live`]: () => live(),
      [`GET ${D}/issues`]: answer('dispatch.issues'),
      'GET /api/v1/me/permissions': () => ok({ role: 'manager', permissions }),
    });
    const paths = () => calls.splice(0).map((call) => new URL(call.url).pathname);
    // A store without the app: one question, as ever
    const off = setup(() => useCourierApp(null));
    await waitFor(() => expect(off.result.current.on).toBe(false));
    expect(paths()).toEqual([`${D}/couriers/live`]);
    // Nothing of it is theirs: to them it is off
    live = FORBIDDEN;
    const none = setup(() => useCourierApp(null));
    await waitFor(() => expect(none.result.current.on).toBe(false));
    expect(paths()).toEqual([`${D}/couriers/live`, '/api/v1/me/permissions']);
    // They may read another part
    permissions = ['orders.cancel'];
    const other = setup(() => useCourierApp(null));
    await waitFor(() => expect(other.result.current.on).toBe(true));
    expect(paths()).toEqual([`${D}/couriers/live`, '/api/v1/me/permissions', `${D}/issues`]);
  });

  it('learns from any dispatch read that the app went off', async () => {
    let on = true;
    mockFetch({ [`GET ${D}/issues`]: () => (on ? answer('dispatch.issues')() : OFF()) });
    const { result } = setup(() => ({ app: useCourierApp(['orders.cancel']), issues: useCourierIssues(false) }));
    await waitFor(() => expect(result.current.app.on).toBe(true));
    await waitFor(() => expect(result.current.issues.isSuccess).toBe(true));
    on = false;
    await act(async () => void (await result.current.issues.refetch()));
    await waitFor(() => expect(result.current.app.on).toBe(false));
  });
});

describe('the lists', () => {
  it('reads the held food beside the list, with the branch and the state', async () => {
    const { calls } = mockFetch({ [`GET ${D}/deliveries`]: answer('dispatch.deliveries') });
    const { result } = setup(() => useDeliveryBoard({ state: null, branchId: 4 }));
    await waitFor(() => expect(result.current.rows).toBeDefined());
    const queries = calls.map((call) => new URL(call.url).search).sort();
    expect(queries).toEqual(['?branch_id=4', '?branch_id=4&held=1']);
    expect(result.current.rows!.every((row) => row.held)).toBe(true);
  });

  it("finds one order's delivery on a later page", async () => {
    mockFetch({
      [`GET ${D}/deliveries`]: (request) => {
        const query = new URL(request.url).searchParams;
        if (query.get('held')) return ok({ deliveries: [], next_cursor: null });
        return query.get('cursor') === 'p2' ? ok({ deliveries: [{ ...first, order_uuid: 'wanted' }], next_cursor: null }) : ok({ deliveries, next_cursor: 'p2' });
      },
    });
    const { result } = setup(() => useOrderDelivery('wanted'));
    await waitFor(() => expect(result.current.data?.order_uuid).toBe('wanted'));
  });
});

describe('more than a list can hold', () => {
  const endless = (request: Request) => ok({ deliveries: [{ ...first, uuid: `d-${new URL(request.url).searchParams.get('cursor') ?? '0'}` }], next_cursor: `${Number(new URL(request.url).searchParams.get('cursor') ?? 0) + 1}` });

  it('says that there is more held food than it shows', async () => {
    mockFetch({ [`GET ${D}/deliveries`]: endless });
    const { result } = setup(() => useDeliveryBoard({ state: null, branchId: null }));
    await waitFor(() => expect(result.current.rows).toBeDefined());
    expect(result.current.heldTruncated).toBe(true);
  });

  it("asks for the one order's delivery, and says it could not look through all when the server ignores that", async () => {
    const { calls } = mockFetch({ [`GET ${D}/deliveries`]: endless });
    const { result } = setup(() => useOrderDelivery('wanted'));
    await waitFor(() => expect(result.current.isError).toBe(true));
    expect(calls.every((call) => new URL(call.url).searchParams.get('order_uuid') === 'wanted')).toBe(true);
  });

  it('does not take a finished delivery whose food is back for an open one', async () => {
    mockFetch({ [`GET ${D}/deliveries`]: (request) => ok({ deliveries: new URL(request.url).searchParams.get('held') ? [] : [{ ...first, state: 'delivered' }], next_cursor: null }) });
    const { result } = setup(() => useOrderDelivery(first.order_uuid));
    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(result.current.data).toBeNull();
  });

  it('stops asking about an order that is over once nothing of it is left', async () => {
    let rows: Delivery[] = [{ ...first, state: 'canceled' }];
    const { calls } = mockFetch({ [`GET ${D}/deliveries`]: () => ok({ deliveries: rows, next_cursor: null }) });
    const { result } = setup(() => useOrderDelivery(first.order_uuid, { refetchInterval: 20, orderOver: true }));
    await waitFor(() => expect(calls.length).toBeGreaterThan(4));
    rows = [];
    await waitFor(() => expect(result.current.data).toBeNull());
    const asked = calls.length;
    await act(() => new Promise((done) => setTimeout(done, 120)));
    expect(calls).toHaveLength(asked);
  });
});

describe('a key never repeats an older success', () => {
  // The real order of things: the server carried it out, its answer got lost
  function server() {
    const fake = new FakeDispatch(courierFixture);
    fake.on = true;
    fake.addCourier(41, 'Sardor Aliyev');
    let lose = false;
    const person = { id: 3, name: 'Aziz', permissions: ['orders.assign_courier', 'orders.cancel', 'staff.manage'], branchId: null };
    const handle = async (request: Request) => {
      const url = new URL(request.url);
      const text = request.method === 'GET' ? '' : await request.text();
      const reply = fake.handle({ method: request.method, path: url.pathname.replace('/api', ''), query: Object.fromEntries(url.searchParams), body: text ? JSON.parse(text) : null, idempotencyKey: request.headers.get('Idempotency-Key') }, person)!;
      if (lose && request.method !== 'GET') {
        lose = false;
        throw new TypeError('Failed to fetch');
      }
      return json(reply.body, reply.status);
    };
    const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: handle, [`GET ${D}/settings`]: handle, [`PUT ${D}/settings`]: handle, [`POST ${D}/couriers/41/shift/end`]: handle });
    return { fake, calls, loseNext: () => (lose = true) };
  }

  it('ends the shift the courier has started since', async () => {
    const { fake, loseNext } = server();
    const { result } = setup(() => ({ live: useLiveCouriers(), end: useEndCourierShift() }));
    await waitFor(() => expect(result.current.live.data![0]!.on_shift).toBe(true));
    loseNext();
    await act(async () => void (await result.current.end.mutateAsync(41).catch(() => null)));
    await waitFor(() => expect(result.current.live.data![0]!.on_shift).toBe(false));
    fake.couriers[0]!.on_shift = true;
    await act(async () => void (await result.current.live.refetch()));
    await act(() => result.current.end.mutateAsync(41));
    expect(fake.couriers[0]!.on_shift).toBe(false);
  });

  it('keeps the key of the shift end while nothing was read since', async () => {
    const { calls } = mockFetch({
      [`POST ${D}/couriers/41/shift/end`]: () => {
        throw new TypeError('Failed to fetch');
      },
    });
    const { result } = setup(() => useEndCourierShift());
    for (let press = 0; press < 2; press++) await act(async () => void (await result.current.mutateAsync(41).catch(() => null)));
    const [a, b] = calls.map((call) => call.headers.get('Idempotency-Key'));
    expect(a).toBe(b);
  });

  it('saves the setting somebody changed back meanwhile, and reads the settings after a lost answer', async () => {
    const { fake, calls, loseNext } = server();
    const before = fake.settings.max_active;
    const { result } = setup(() => ({ read: useDispatchSettings(), save: useSaveDispatchSettings() }));
    await waitFor(() => expect(result.current.read.data).toBeDefined());
    loseNext();
    await act(async () => void (await result.current.save.mutateAsync({ max_active: before + 1 }).catch(() => null)));
    await waitFor(() => expect(result.current.read.data!.max_active).toBe(before + 1));
    // Changed back by somebody else, with or without this screen having read it
    fake.settings = { ...fake.settings, max_active: before };
    await act(() => result.current.save.mutateAsync({ max_active: before + 1 }));
    expect(fake.settings.max_active).toBe(before + 1);
    expect(calls.filter((call) => call.method === 'PUT')).toHaveLength(2);
  });
});

describe('decisions', () => {
  it.each([
    ['reassign', { kind: 'reassign', courierId: 42 }, 'dispatch.reassign', { courier_id: 42, version: first.version }],
    ['pickup', { kind: 'pickup' }, 'dispatch.pickup', { version: first.version }],
    ['release', { kind: 'release' }, 'dispatch.release', { version: first.version }],
    ['override-confirm', { kind: 'confirm', reason: 'Telefoni ochiq emas' }, 'dispatch.override_confirm', { reason: 'Telefoni ochiq emas', version: first.version }],
    ['returned', { kind: 'returned' }, 'dispatch.returned', { result: 'received', version: first.version }],
    ['resolve-failure', { kind: 'retry' }, 'dispatch.resolve_failure', { decision: 'retry', version: first.version }],
    ['resolve-failure', { kind: 'cancel' }, 'dispatch.resolve_failure.cancel', { decision: 'cancel', version: first.version }],
  ] as const)('%s carries the version it saw and an idempotency key', async (path, decision, fixture, body) => {
    const { calls } = mockFetch({ [`POST ${D}/deliveries/${first.uuid}/${path}`]: answer(fixture) });
    const { result } = setup(() => useDeliveryDecision());
    const done = await act(() => result.current.mutateAsync({ delivery: first, decision }));
    expect(done).toEqual(courierFixture(fixture).response.data);
    expect(await calls[0]!.json()).toEqual(body);
    expect(calls[0]!.headers.get('Idempotency-Key')).toMatch(/^[0-9a-f-]{36}$/);
  });

  it('repeats the same request with the same key while the first one is unanswered, and a new decision has a new key', async () => {
    let turn = 0;
    const { calls } = mockFetch({
      [`POST ${D}/deliveries/${first.uuid}/release`]: () => {
        turn += 1;
        if (turn === 1) throw new TypeError('Failed to fetch');
        if (turn === 2) return json({ success: false, message: 'busy' }, 503);
        return answer('dispatch.release')();
      },
    });
    const queryClient = makeQueryClient();
    // A dialog closed and opened again is a new hook over the same cache
    for (const fails of [true, true, false, false]) {
      const { result, unmount } = renderHook(() => useDeliveryDecision(), { wrapper: wrapperFor(queryClient) });
      const sent = act(() => result.current.mutateAsync({ delivery: first, decision: { kind: 'release' } }));
      if (fails) await expect(sent).rejects.toThrow();
      else await sent;
      unmount();
    }
    const keys = calls.map((call) => call.headers.get('Idempotency-Key'));
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).toBe(keys[0]);
    expect(keys[3]).not.toBe(keys[0]);
  });

  it('a version conflict reads the list again and says what changed', async () => {
    let changed = false;
    mockFetch({
      [`GET ${D}/deliveries`]: (request) =>
        ok({ deliveries: new URL(request.url).searchParams.get('held') ? [] : [changed ? { ...first, state: 'failed', version: first.version + 1, courier: { id: 42, name: 'Jasur' } } : first], next_cursor: null }),
      [`POST ${D}/deliveries/${first.uuid}/release`]: () => {
        changed = true;
        return answer('dispatch.delivery.409.version_conflict')();
      },
    });
    const { result } = setup(() => ({ board: useDeliveryBoard({ state: null, branchId: null }), decide: useDeliveryDecision() }));
    await waitFor(() => expect(result.current.board.rows).toHaveLength(1));
    let error: unknown;
    await act(async () => {
      error = await result.current.decide.mutateAsync({ delivery: first, decision: { kind: 'release' } }).catch((caught: unknown) => caught);
    });
    expect(error).toBeInstanceOf(DeliveryChangedError);
    expect((error as DeliveryChangedError).changes).toEqual([
      { kind: 'state', from: first.state, to: 'failed' },
      { kind: 'courier', from: first.courier!.name, to: 'Jasur' },
    ]);
    await waitFor(() => expect(result.current.board.rows![0]!.state).toBe('failed'));
  });

  it('ends a shift, decides an issue and saves the settings with a key', async () => {
    const { calls } = mockFetch({
      [`POST ${D}/couriers/41/shift/end`]: answer('dispatch.shift_end'),
      [`POST ${D}/issues/i-1/resolve`]: answer('dispatch.issue_resolve'),
      [`PUT ${D}/settings`]: answer('dispatch.settings_update'),
    });
    const { result } = setup(() => ({ end: useEndCourierShift(), issue: useResolveCourierIssue(), save: useSaveDispatchSettings() }));
    await act(async () => {
      await result.current.end.mutateAsync(41);
      await result.current.issue.mutateAsync({ issue: { uuid: 'i-1' }, decision: 'dismiss' });
      await result.current.save.mutateAsync({ max_active: 4 });
    });
    expect(calls.every((call) => /^[0-9a-f-]{36}$/.test(call.headers.get('Idempotency-Key') ?? ''))).toBe(true);
    expect(await calls[1]!.json()).toEqual({ decision: 'dismiss' });
    expect(await calls[2]!.json()).toEqual({ max_active: 4 });
  });
});

describe("the customer's code", () => {
  const refuse = (reason: string, data = {}) => () => json({ success: false, message: reason, data: { reason, ...data } }, 422);
  it('is sent only when given, and the refusals are read', async () => {
    let handler: () => Response = refuse('confirmation_required');
    const { calls } = mockFetch({ 'POST /api/v1/orders/o-1/complete': () => handler() });
    const send = (code?: string) => completeOrder(testApi(), 'o-1', code).then(() => null, deliveryCodeProblem);
    expect(await send()).toEqual({ kind: 'required' });
    expect(await calls[0]!.text()).toBe('');
    handler = refuse('code_invalid', { attempts_left: 4 });
    expect(await send('1111')).toEqual({ kind: 'invalid', attemptsLeft: 4 });
    expect(await calls[1]!.json()).toEqual({ code: '1111' });
    handler = refuse('code_locked');
    expect(await send('1111')).toEqual({ kind: 'locked' });
    // The staff's own route to "delivered" answers the same refusal as a 409
    handler = () => json({ success: false, message: 'x', data: { reason: 'confirmation_required' } }, 409);
    expect(await send()).toEqual({ kind: 'required' });
    handler = refuse('illegal');
    expect(await send('1111')).toBeNull();
  });
});

describe('withActionKey', () => {
  it('repeats an unanswered request with its key for a few minutes, not for ever', async () => {
    vi.useFakeTimers();
    const queryClient = makeQueryClient();
    const keys: string[] = [];
    const lost = async (key: string) => {
      keys.push(key);
      throw new TypeError('Failed to fetch');
    };
    const press = () => withActionKey(queryClient, ['shift-end', 41], lost).catch(() => null);
    await press();
    await press();
    vi.advanceTimersByTime(6 * 60_000);
    await press();
    vi.useRealTimers();
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).not.toBe(keys[0]);
  });
});

describe('useLiveCouriers, asked again only while the store follows its couriers', () => {
  it.each([
    ['dispatch.couriers_live', 1],
    ['dispatch.couriers_live.tracking', 3],
  ] as const)('%s', async (name, times) => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'] });
    try {
      const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: answer(name) });
      setup(() => useLiveCouriers({ refetchInterval: 10_000, onlyTracked: true }));
      await act(() => vi.advanceTimersByTimeAsync(25_000));
      expect(calls).toHaveLength(times);
    } finally {
      vi.useRealTimers();
    }
  });
});
