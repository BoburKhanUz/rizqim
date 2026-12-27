import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { Delivery } from '../api/dispatch';
import { deliveryCodeProblem } from '../api/deliveryCode';
import { completeOrder } from '../api/orders';
import { courierFixture } from '../test/courierFixtures';
import { json, makeQueryClient, mockFetch, ok, testApi, wrapperFor } from '../test/helpers';
import { DeliveryChangedError, useCourierApp, useCourierIssues, useDeliveryBoard, useDeliveryDecision, useEndCourierShift, useOrderDelivery, useResolveCourierIssue, useSaveDispatchSettings, withActionKey } from './dispatch';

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

  it('asks nothing for somebody it does not concern, and takes no other failure for an answer', async () => {
    const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: FORBIDDEN });
    expect(setup(() => useCourierApp(['orders.view'])).result.current).toMatchObject({ on: false, loading: false });
    expect(calls).toHaveLength(0);
    const refused = setup(() => useCourierApp(['orders.assign_courier']));
    await waitFor(() => expect(refused.result.current.failed).toBe(true));
    expect(refused.result.current.on).toBeUndefined();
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
