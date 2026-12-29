import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { CashMove } from '../api/courierCash';
import type { Delivery } from '../api/dispatch';
import { StaffApiError } from '../api/errors';
import { courierFixture } from '../test/courierFixtures';
import { FakeDispatch } from '../test/fakeDispatch';
import { json, makeQueryClient, mockFetch, testApi, wrapperFor } from '../test/helpers';
import { CashMoveUnansweredError, rereadCourierCash, sendCashMove, useCashKept, useCashMove, useCourierCashAccounts, useOpenDeliveries, useOwnCash, useSetCourierCashLimit } from './courierCash';
import { useCourierApp, useDeliveryDecision, useLiveCouriers, withActionKey } from './dispatch';

const D = '/api/v1/dispatch';
const RECEIVE = `POST ${D}/cash/41/receive`;
const ALL = ['orders.assign_courier', 'orders.cancel', 'staff.manage', 'courier_cash.manage'];
const PERSON = { id: 3, name: 'Aziz Karimov', permissions: ALL, branchId: null };
const answer = (name: string) => {
  const fixture = courierFixture(name);
  return json(fixture.response, fixture.status);
};
const receive = (amount = '50000.00'): CashMove => ({ kind: 'receive', amount });
const keysOf = (calls: Request[]) => calls.map((call) => call.headers.get('Idempotency-Key'));

afterEach(() => {
  vi.unstubAllGlobals();
  vi.useRealTimers();
});

// The shared fake server behind fetch; `drop`: the request arrives, its answer does not
function serve(fake: FakeDispatch, drop: () => boolean = () => false) {
  const calls: Request[] = [];
  vi.stubGlobal('fetch', async (request: Request) => {
    calls.push(request.clone());
    const url = new URL(request.url);
    const text = request.method === 'GET' ? '' : await request.text();
    const asked = { method: request.method, path: url.pathname.replace('/api', ''), query: Object.fromEntries(url.searchParams), body: text ? JSON.parse(text) : null, idempotencyKey: request.headers.get('Idempotency-Key') };
    const reply = fake.handle(asked, PERSON) ?? { status: 404, body: {} };
    if (request.method !== 'GET' && drop()) throw new TypeError('Failed to fetch');
    return json(reply.body, reply.status);
  });
  return calls;
}
function owing(amount = '200000.00') {
  const fake = new FakeDispatch(courierFixture);
  fake.on = true;
  fake.cash = true;
  fake.addCourier(41, 'Sardor Aliyev');
  fake.book(41, 'collected', amount);
  return fake;
}

describe('a movement of cash', () => {
  it('pressed twice at once is one request', async () => {
    const fake = owing();
    const calls = serve(fake);
    const queryClient = makeQueryClient();
    const [first, second] = await Promise.all([sendCashMove(queryClient, testApi(), 41, receive()), sendCashMove(queryClient, testApi(), 41, receive())]);
    expect(first).toEqual(second);
    expect(calls).toHaveLength(1);
    expect(fake.account(41).balance).toBe(150_000_00);
  });

  it('goes again with the same key after a lost answer, and changes the balance once', async () => {
    const fake = owing();
    let lost = 1;
    const calls = serve(fake, () => lost-- > 0);
    const queryClient = makeQueryClient();
    await expect(sendCashMove(queryClient, testApi(), 41, receive())).rejects.toThrow(TypeError);
    // It was written, and nobody here knows: another amount has to wait
    expect(fake.account(41).balance).toBe(150_000_00);
    await expect(sendCashMove(queryClient, testApi(), 41, receive('60000.00'))).rejects.toThrow(CashMoveUnansweredError);
    // A dialog opened anew is told what is open
    const open = (kind: CashMove['kind']) => renderHook(() => useCashMove(41, kind), { wrapper: wrapperFor(queryClient) }).result.current.lost;
    expect(open('receive')).toEqual(receive());
    expect(open('shortage')).toBeNull();
    await expect(sendCashMove(queryClient, testApi(), 41, receive())).resolves.toMatchObject({ balance: '150000.00' });
    expect(fake.account(41).balance).toBe(150_000_00);
    expect(new Set(keysOf(calls)).size).toBe(1);
    expect(open('receive')).toBeNull();
    // Answered: the same amount once more is another payment
    await sendCashMove(queryClient, testApi(), 41, receive());
    expect(fake.account(41).balance).toBe(100_000_00);
    expect(new Set(keysOf(calls)).size).toBe(2);
  });

  it('keeps its key while the account is busy, and lets another amount go', async () => {
    let busy = 2;
    const { calls } = mockFetch({ [RECEIVE]: () => answer(busy-- > 0 ? 'dispatch.cash_receive.409.busy' : 'dispatch.cash_receive') });
    const queryClient = makeQueryClient();
    await expect(sendCashMove(queryClient, testApi(), 41, receive())).rejects.toThrow(StaffApiError);
    await expect(sendCashMove(queryClient, testApi(), 41, receive())).rejects.toThrow(StaffApiError);
    await sendCashMove(queryClient, testApi(), 41, receive('60000.00'));
    const keys = keysOf(calls);
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).not.toBe(keys[0]);
  });

  it('forgets its key after a refusal, and after a while of a busy account', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    const replies: Array<() => Response> = [() => answer('dispatch.cash_receive.422.exceeds_due'), () => answer('dispatch.cash_receive.409.busy'), () => answer('dispatch.cash_receive')];
    const { calls } = mockFetch({ [RECEIVE]: () => replies.shift()!() });
    const queryClient = makeQueryClient();
    await expect(sendCashMove(queryClient, testApi(), 41, receive())).rejects.toThrow(StaffApiError);
    await expect(sendCashMove(queryClient, testApi(), 41, receive())).rejects.toThrow(StaffApiError);
    vi.setSystemTime(Date.now() + 6 * 60_000);
    await sendCashMove(queryClient, testApi(), 41, receive());
    expect(new Set(keysOf(calls)).size).toBe(3);
  });

  it('is nobody else’s: couriers and kinds do not share a key', async () => {
    const down = () => json({}, 503);
    const { calls } = mockFetch({ [RECEIVE]: down, [`POST ${D}/cash/42/receive`]: down, [`POST ${D}/cash/41/shortage`]: down });
    const queryClient = makeQueryClient();
    await Promise.allSettled([sendCashMove(queryClient, testApi(), 41, receive()), sendCashMove(queryClient, testApi(), 42, receive()), sendCashMove(queryClient, testApi(), 41, { kind: 'shortage', amount: '50000.00', reason: 'x' })]);
    expect(new Set(keysOf(calls)).size).toBe(3);
  });

  it('has the accounts on screen read again', async () => {
    const fake = owing();
    serve(fake);
    const { result } = renderHook(() => ({ accounts: useCourierCashAccounts(), move: useCashMove(41, 'receive') }), { wrapper: wrapperFor(makeQueryClient()) });
    await waitFor(() => expect(result.current.accounts.data?.[0]?.balance).toBe('200000.00'));
    await act(() => result.current.move.mutateAsync(receive()));
    await waitFor(() => expect(result.current.accounts.data?.[0]?.balance).toBe('150000.00'));
  });

  it("reads again what the courier's orders still ask for, so an order that is paid for says so at once", async () => {
    const fake = owing();
    const order = fake.addDelivery({ state: 'accepted', held: false, courier: { id: 41, name: 'Sardor Aliyev' } });
    serve(fake);
    const { result } = renderHook(() => ({ open: useOpenDeliveries(), move: useCashMove(41, 'receive') }), { wrapper: wrapperFor(makeQueryClient()) });
    const due = () => result.current.open.data?.find((one) => one.uuid === order.uuid)?.payment.due_at_pickup;
    await waitFor(() => expect(Number(due())).toBeGreaterThan(0));
    await act(async () => void (await result.current.move.mutateAsync(receive(due()))));
    await waitFor(() => expect(due()).toBe('0.00'));
  });
});

describe('a pickup of a courier whose account is busy', () => {
  it('is sent again with the same key', async () => {
    const { calls } = mockFetch({ [`POST ${D}/x`]: () => answer('dispatch.cash_receive.409.busy') });
    const queryClient = makeQueryClient();
    const press = () => withActionKey(queryClient, ['delivery', 'x'], async (key) => {
      await testApi().client.POST(`/v1/dispatch/x` as never, { headers: { 'Idempotency-Key': key } } as never);
      throw new StaffApiError(409, courierFixture('dispatch.cash_receive.409.busy').response);
    });
    await expect(press()).rejects.toThrow();
    await expect(press()).rejects.toThrow();
    expect(new Set(keysOf(calls)).size).toBe(1);
  });
});

describe('useCashKept', () => {
  const kept = (queryClient = makeQueryClient()) => ({ queryClient, wrapper: wrapperFor(queryClient) });

  it('is learned from the question a store is asked anyway, and asks nothing itself', async () => {
    for (const [name, expected] of [['dispatch.couriers_live.cash', true], ['dispatch.couriers_live', false]] as const) {
      const { calls } = mockFetch({ [`GET ${D}/couriers/live`]: () => answer(name) });
      const { result } = renderHook(() => ({ kept: useCashKept(), app: useCourierApp(null) }), kept());
      expect(result.current.kept).toBeUndefined();
      await waitFor(() => expect(result.current.kept).toBe(expected));
      expect(calls).toHaveLength(1);
    }
  });

  it('is said by the courier app itself: on, it is kept, also when the answer does not name the cash; off, it is not', async () => {
    let asked = () => json({ success: true, message: '', data: [] });
    mockFetch({ [`GET ${D}/couriers/live`]: () => asked(), [`GET ${D}/settings`]: () => answer('dispatch.settings') });
    const learn = async (permissions: string[] | null, expected: boolean) => {
      const { result } = renderHook(() => ({ kept: useCashKept(), app: useCourierApp(permissions) }), kept());
      await waitFor(() => expect(result.current.app.loading).toBe(false));
      expect(result.current.kept).toBe(expected);
    };
    await learn(null, true);
    await learn(['staff.manage'], true);
    asked = () => answer('error.403.courier_app_off');
    await learn(null, false);
  });

  it('is not said by an empty list of couriers', async () => {
    mockFetch({ [`GET ${D}/couriers/live`]: () => json({ success: true, message: '', data: [] }) });
    const { result } = renderHook(() => ({ kept: useCashKept(), live: useLiveCouriers() }), kept());
    await waitFor(() => expect(result.current.live.isSuccess).toBe(true));
    expect(result.current.kept).toBeUndefined();
  });

  it('is learned from an event, from a pickup above the limit, and unlearned from the cash route itself', async () => {
    const { queryClient, wrapper } = kept();
    const { result } = renderHook(() => ({ kept: useCashKept(), decide: useDeliveryDecision() }), { wrapper });
    await act(() => rereadCourierCash(queryClient));
    await waitFor(() => expect(result.current.kept).toBe(true));

    mockFetch({ [`GET ${D}/cash`]: () => json({ success: false, message: '', data: { reason: 'not_implemented' } }, 501) });
    const accounts = renderHook(() => useCourierCashAccounts(), { wrapper });
    await waitFor(() => expect(accounts.result.current.isError).toBe(true));
    await waitFor(() => expect(result.current.kept).toBe(false));
    accounts.unmount();

    const [delivery] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];
    mockFetch({ [`POST ${D}/deliveries/${delivery!.uuid}/pickup`]: () => answer('dispatch.pickup.409.cash_limit') });
    await act(() => result.current.decide.mutateAsync({ delivery: delivery!, decision: { kind: 'pickup' } }).catch(() => {}));
    await waitFor(() => expect(result.current.kept).toBe(true));
  });

  it('is asked once when it is off for the courier themselves', async () => {
    const { calls } = mockFetch({ 'GET /api/v1/courier/cash': () => answer('error.403.courier_app_off') });
    const { result } = renderHook(() => ({ kept: useCashKept(), own: useOwnCash() }), kept());
    await waitFor(() => expect(result.current.kept).toBe(false));
    expect(calls).toHaveLength(1);
  });
});

it('a cash route that says the store left the courier app says it for every screen', async () => {
  let on = true;
  mockFetch({ [`GET ${D}/couriers/live`]: () => answer('dispatch.couriers_live.cash'), [`GET ${D}/cash`]: () => answer(on ? 'dispatch.cash' : 'error.403.courier_app_off') });
  const { result } = renderHook(() => ({ app: useCourierApp(null), accounts: useCourierCashAccounts() }), { wrapper: wrapperFor(makeQueryClient()) });
  await waitFor(() => expect(result.current).toMatchObject({ app: { on: true }, accounts: { isSuccess: true } }));
  on = false;
  await act(() => result.current.accounts.refetch());
  await waitFor(() => expect(result.current.app.on).toBe(false));
});

it('a limit is saved with a key of its own on every press', async () => {
  const { calls } = mockFetch({ [`PUT ${D}/cash/41/limit`]: () => answer('dispatch.cash_limit') });
  const { result } = renderHook(() => useSetCourierCashLimit(), { wrapper: wrapperFor(makeQueryClient()) });
  await act(() => result.current.mutateAsync({ courierId: 41, limit: '200000.00' }));
  await act(() => result.current.mutateAsync({ courierId: 41, limit: '200000.00' }));
  expect(new Set(keysOf(calls)).size).toBe(2);
});
