import { afterEach, describe, expect, it, vi } from 'vitest';
import { courierFixture } from '../test/courierFixtures';
import { json, mockFetch, testApi } from '../test/helpers';
import { cashLimitRefusal, cashMaximum, fetchCashEntries, fetchCourierCash, fetchOwnCash, fetchOwnDeliveries, fetchOwnEarnings, isCashBusy, isCourierCashOff, moveCourierCash, parseCashInput, setCourierCashLimit, type CashMove } from './courierCash';
import { decideDelivery } from './dispatch';
import { StaffApiError } from './errors';

const refusal = (name: string) => {
  const fixture = courierFixture(name);
  return new StaffApiError(fixture.status, fixture.response);
};
// The route of a frozen exchange, and what was sent to it
function serve(name: string) {
  const { request, response, status } = courierFixture(name);
  const { calls } = mockFetch({ [`${request.method} ${request.path}`]: () => json(response, status) });
  return { request, data: response.data as Record<string, unknown>, sent: async () => ({ body: await calls[0]!.json(), key: calls[0]!.headers.get('Idempotency-Key') }) };
}

afterEach(() => vi.unstubAllGlobals());

describe('the cash routes', () => {
  // What was sent is taken from the fixture: its amounts are the contract's to change
  it.each<[string, (body: Record<string, string>) => CashMove]>([
    ['dispatch.cash_receive', (body) => ({ kind: 'receive', amount: body.counted_amount! })],
    ['dispatch.cash_payout', (body) => ({ kind: 'payout', amount: body.amount!, note: body.note })],
    ['dispatch.cash_non_cash', (body) => ({ kind: 'non_cash', orderUuid: body.order_uuid!, note: body.note! })],
    ['dispatch.cash_shortage', (body) => ({ kind: 'shortage', amount: body.amount!, reason: body.reason! })],
    ['dispatch.cash_charge', (body) => ({ kind: 'charge', amount: body.amount!, reason: body.reason!, orderUuid: body.order_uuid })],
  ])('sends %s as the contract has it, with its key', async (name, move) => {
    const { request, data, sent } = serve(name);
    const answer = await moveCourierCash(testApi(), Number(/cash\/(\d+)/.exec(request.path)![1]), move(request.body as Record<string, string>), 'key-1');
    expect(answer).toEqual({ balance: data.balance, held: data.held ?? null });
    // A note that was not written is left out: the contract's null says the same
    expect(await sent()).toEqual({ body: Object.fromEntries(Object.entries(request.body!).filter(([, value]) => value !== null)), key: 'key-1' });
  });

  it('charges without an order too', async () => {
    const { sent } = serve('dispatch.cash_charge');
    await moveCourierCash(testApi(), 41, { kind: 'charge', amount: '1.00', reason: 'abc' }, 'k');
    expect(await sent()).toEqual({ body: { amount: '1.00', reason: 'abc' }, key: 'k' });
  });

  it('reads the accounts, their lines and what a courier sees of their own', async () => {
    let served = serve('dispatch.cash');
    expect(await fetchCourierCash(testApi())).toEqual(served.data);
    served = serve('dispatch.cash_entries');
    expect(await fetchCashEntries(testApi(), 41)).toEqual({ entries: served.data.entries, nextCursor: null });
    served = serve('courier.cash');
    expect(await fetchOwnCash(testApi())).toEqual(served.data);
    served = serve('courier.earnings');
    expect(await fetchOwnEarnings(testApi(), '2027-01-01', '2027-01-15')).toEqual(served.data);
    served = serve('courier.deliveries.active');
    expect(await fetchOwnDeliveries(testApi())).toEqual(served.data.deliveries);
  });

  it('sets a limit, hands food over above it and calls food lost', async () => {
    let served = serve('dispatch.cash_limit');
    expect(await setCourierCashLimit(testApi(), 41, '200000.00', 'k')).toBe('200000.00');
    expect(await served.sent()).toEqual({ body: served.request.body, key: 'k' });
    const uuid = '0198c0de-1111-7000-8000-000000000001';
    served = serve('dispatch.pickup.override_limit');
    await decideDelivery(testApi(), { uuid, version: 2 }, { kind: 'pickup', overrideLimit: true }, 'k');
    expect((await served.sent()).body).toEqual(served.request.body);
    served = serve('dispatch.returned.lost');
    await decideDelivery(testApi(), { uuid, version: 6 }, { kind: 'lost', note: "Kuryer yo'lda tushirib qo'ygan" }, 'k');
    expect((await served.sent()).body).toEqual(served.request.body);
  });
});

describe('the refusals', () => {
  it('say what is due, wherever the pickup was asked', () => {
    const said = (name: string) => courierFixture(name).response.data as Record<string, unknown>;
    for (const name of ['dispatch.pickup.409.cash_limit', 'order.status.409.cash_limit']) {
      const { due, assign_first, delivery_uuid, courier_id } = said(name);
      expect(cashLimitRefusal(refusal(name)), name).toEqual({ due, assignFirst: assign_first === true, deliveryUuid: delivery_uuid, courierId: courier_id });
    }
    // An order without a delivery yet
    expect(cashLimitRefusal(new StaffApiError(409, { data: { reason: 'cash_limit', due: '1.00', assign_first: true, delivery_uuid: null, courier_id: 41 } }))).toEqual({ due: '1.00', assignFirst: true, deliveryUuid: null, courierId: 41 });
    expect(cashLimitRefusal(refusal('dispatch.cash_receive.409.busy'))).toBeNull();
    expect(cashLimitRefusal(new TypeError('Failed to fetch'))).toBeNull();
  });

  it('name the most that is possible, a busy account and a server that keeps no cash', () => {
    for (const name of ['dispatch.cash_receive.422.exceeds_due', 'dispatch.cash_payout.422.exceeds_credit', 'dispatch.cash_shortage.422.exceeds_balance']) expect(cashMaximum(refusal(name)), name).toBe(courierFixture(name).response.data.max);
    expect(isCashBusy(refusal('dispatch.cash_receive.409.busy'))).toBe(true);
    expect(isCashBusy(new StaffApiError(409, { message: 'running' }))).toBe(false);
    expect([501, 403, 404].map((status) => isCourierCashOff(new StaffApiError(status, {})))).toEqual([true, true, true]);
    expect([500, 409, 422].map((status) => isCourierCashOff(new StaffApiError(status, {})))).toEqual([false, false, false]);
    expect(isCourierCashOff(new TypeError('Failed to fetch'))).toBe(false);
  });
});

describe('parseCashInput', () => {
  it.each([
    ['85000', '85000.00'],
    [' 85 000 ', '85000.00'],
    ['85\u00a0000,5', '85000.50'],
    ['0085.05', '85.05'],
    ['9999999999', '9999999999.00'],
  ])('reads %j', (text, amount) => expect(parseCashInput(text)).toBe(amount));

  it.each(['', '0', '0,00', '-5', '1.234', '12a', '1e5', '85,000,000', '10000000000', '9999999999.01'])('refuses %j', (text) => expect(parseCashInput(text)).toBeNull());
});
