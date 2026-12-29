import { describe, expect, it } from 'vitest';
import type { Delivery, DeliveryState } from '../api/dispatch';
import { StaffApiError } from '../api/errors';
import { courierFixture } from '../test/courierFixtures';
import { conflictState, courierCancelActions, courierNotOffered, courierOnCancel, deliveryChanges, deliveryWarnings, foodToReturn, getDeliveryDecisions, isStaleDecision, isUnansweredDecision, mainDecision, mergeDeliveries, moneyOnCancel, paymentOfOrder, type DeliveryRow } from './dispatch';

const [SAMPLE] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];
const refusal = (name: string) => {
  const fixture = courierFixture(name);
  return new StaffApiError(fixture.status, fixture.response);
};

let n = 0;
const delivery = (state: DeliveryState, over: Partial<Delivery> = {}): Delivery => ({ ...SAMPLE!, uuid: `d-${++n}`, state, version: 1, ...over });
const row = (state: DeliveryState, over: Partial<DeliveryRow> = {}): DeliveryRow => ({ ...delivery(state, over), held: false, ...over });
const back = { ...SAMPLE!.times, returned_at: '2027-01-15T10:00:00Z' };
const ALL = ['orders.assign_courier', 'orders.cancel', 'staff.manage'];

describe('mergeDeliveries', () => {
  it('puts the food nobody has given back first, the oldest at the top, then the ones that wait for the staff', () => {
    const canceled = delivery('canceled', { times: { ...SAMPLE!.times, ended_at: '2027-01-15T09:30:00Z' } });
    const failed = delivery('failed', { fail: { reason: 'absent', note: null, failed_at: '2027-01-15T09:10:00Z', can_return_at: '2027-01-15T09:30:00Z' } });
    const way = delivery('picked_up');
    const released = delivery('released');
    const offered = delivery('offered');
    const rows = mergeDeliveries([canceled, way, failed], [offered, way, released, failed]);
    expect(rows.map((one) => one.uuid)).toEqual([failed.uuid, canceled.uuid, released.uuid, offered.uuid, way.uuid]);
    expect(rows.map((one) => one.held)).toEqual([true, true, false, false, true]);
  });

  it('shows a delivery once, as the newer answer has it, and only the asked state', () => {
    const old = delivery('picked_up', { version: 3 });
    const now = { ...old, state: 'failed' as const, version: 4 };
    expect(mergeDeliveries([now], [old])).toEqual([{ ...now, held: true }]);
    expect(mergeDeliveries([now], [], 'offered')).toEqual([]);
  });
});

describe('getDeliveryDecisions', () => {
  it('offers what the server allows in each state', () => {
    expect(getDeliveryDecisions(row('offered'), ALL)).toEqual(['reassign', 'pickup', 'release']);
    expect(getDeliveryDecisions(row('accepted'), ALL)).toEqual(['reassign', 'pickup', 'release']);
    expect(getDeliveryDecisions(row('picked_up'), ALL)).toEqual(['reassign', 'confirm']);
    expect(getDeliveryDecisions(row('at_customer'), ALL)).toEqual(['reassign', 'confirm']);
    expect(getDeliveryDecisions(row('released'), ALL)).toEqual(['reassign']);
    expect(getDeliveryDecisions(row('failed'), ALL)).toEqual(['retry', 'reassign', 'returned', 'confirm', 'cancel']);
    expect(getDeliveryDecisions(row('delivered'), ALL)).toEqual([]);
    expect(getDeliveryDecisions(row('canceled'), ALL)).toEqual([]);
  });

  it('never sends out food that is back, and asks for the hand-over until the staff confirmed it', () => {
    // The courier says it is back, the staff have not confirmed
    expect(getDeliveryDecisions(row('failed', { times: back, held: true }), ALL)).toEqual(['returned', 'cancel']);
    expect(getDeliveryDecisions(row('failed', { times: back }), ALL)).toEqual(['cancel']);
    expect(getDeliveryDecisions(row('canceled', { held: true, times: back }), ALL)).toEqual(['returned']);
    expect(foodToReturn(row('canceled', { flags: { ...SAMPLE!.flags, return_pending: true } }))).toBe(true);
  });

  it('leaves out what the person may not do', () => {
    expect(getDeliveryDecisions(row('failed'), ['orders.cancel'])).toEqual(['cancel']);
    expect(getDeliveryDecisions(row('failed'), ['orders.assign_courier'])).toEqual(['retry', 'reassign', 'returned', 'confirm']);
    expect(getDeliveryDecisions(row('picked_up'), ['staff.manage'])).toEqual([]);
  });

  it("never offers the order's own courier to close it without the customer's code", () => {
    const mine = { courier: { id: 7, name: 'Bobur Menejer' }, confirmation: 'code' } as const;
    expect(getDeliveryDecisions(row('picked_up', mine), ALL, 7)).toEqual(['reassign']);
    expect(getDeliveryDecisions(row('at_customer', mine), ALL, 7)).toEqual(['reassign']);
    expect(getDeliveryDecisions(row('failed', mine), ALL, 7)).toEqual(['retry', 'reassign', 'returned', 'cancel']);
    // Anybody else may, and so may they where no code is asked
    expect(getDeliveryDecisions(row('picked_up', mine), ALL, 8)).toEqual(['reassign', 'confirm']);
    expect(getDeliveryDecisions(row('picked_up', { ...mine, confirmation: 'none' }), ALL, 7)).toEqual(['reassign', 'confirm']);
  });

  it('has a main one only where the staff are waited for', () => {
    const main = (one: DeliveryRow, permissions = ALL) => mainDecision(one, getDeliveryDecisions(one, permissions));
    expect([main(row('failed')), main(row('released')), main(row('canceled', { held: true }))]).toEqual(['retry', 'reassign', 'returned']);
    expect([main(row('accepted')), main(row('picked_up')), main(row('failed'), ['orders.cancel'])]).toEqual([null, null, null]);
  });
});

describe('moneyOnCancel', () => {
  // Amounts of its own: the fixtures' may change
  const payment = { ...SAMPLE!.payment, total: '85000.00', cash_to_collect: '85000.00' };
  it('says what becomes of the money', () => {
    expect(moneyOnCancel({ payment })).toEqual({ kind: 'cash_not_taken', amount: '85000.00' });
    expect(moneyOnCancel({ payment: { ...payment, method: 'payme', paid: true } })).toEqual({ kind: 'back', amount: '85000.00' });
    expect(moneyOnCancel({ payment: { ...payment, method: 'payme', paid: false } })).toEqual({ kind: 'not_paid_online', amount: '85000.00' });
    // Cash paid at the store beforehand, and keshbek: nobody waits for a card refund
    expect(moneyOnCancel({ payment: { ...payment, paid: true } }).kind).toBe('back_by_hand');
    expect(moneyOnCancel({ payment: { ...payment, method: 'keshbek', paid: true } }).kind).toBe('back_to_balance');
  });

  it("reads the same from the order's own fields", () => {
    const order = { payment_method: 'cash', payment_status: 'pending', total_price: '85000.00' };
    expect(moneyOnCancel({ payment: paymentOfOrder(order) })).toEqual({ kind: 'cash_not_taken', amount: '85000.00' });
    expect(moneyOnCancel({ payment: paymentOfOrder({ ...order, payment_method: 'payme', payment_status: 'paid' }) }).kind).toBe('back');
    expect(moneyOnCancel({ payment: paymentOfOrder({ ...order, payment_method: 'naqd', payment_status: 'paid' }) }).kind).toBe('back_by_hand');
  });
});

describe('a refused decision', () => {
  it('tells an out-of-date screen from an unanswered request', () => {
    expect(isStaleDecision(refusal('dispatch.delivery.409.version_conflict'))).toBe(true);
    expect(isStaleDecision(refusal('dispatch.resolve_failure.409.not_failed'))).toBe(true);
    expect(isStaleDecision(refusal('dispatch.reassign.422.courier_unavailable'))).toBe(false);
    expect(isStaleDecision(refusal('dispatch.resolve_failure.403.forbidden'))).toBe(false);
    expect(isUnansweredDecision(new TypeError('Failed to fetch'))).toBe(true);
    expect(isUnansweredDecision(new StaffApiError(503, {}))).toBe(true);
    expect(isUnansweredDecision(new StaffApiError(409, { message: 'running' }))).toBe(true);
    expect(isUnansweredDecision(refusal('dispatch.delivery.409.version_conflict'))).toBe(false);
    expect(conflictState(refusal('dispatch.delivery.409.version_conflict'))).toBe(courierFixture('dispatch.delivery.409.version_conflict').response.data.state);
  });

  it('names what changed', () => {
    const before = delivery('picked_up', { courier: { id: 1, name: 'Sardor' } });
    expect(deliveryChanges(before, { ...before, state: 'failed', courier: { id: 2, name: 'Jasur' } })).toEqual([
      { kind: 'state', from: 'picked_up', to: 'failed' },
      { kind: 'courier', from: 'Sardor', to: 'Jasur' },
    ]);
    expect(deliveryChanges(before, { ...before, version: 9 })).toEqual([{ kind: 'other' }]);
    expect(deliveryChanges(before, undefined, 'delivered')).toEqual([{ kind: 'state', from: 'picked_up', to: 'delivered' }]);
    expect(deliveryChanges(before, undefined)).toEqual([{ kind: 'gone' }]);
  });
});

describe('courierOnCancel', () => {
  it('knows where the food is', () => {
    expect(courierOnCancel({ status: 'ready', type: 'delivery' })).toBeNull();
    expect(courierOnCancel({ status: 'on_the_way', type: 'pickup' })).toBeNull();
    expect(courierOnCancel({ status: 'courier_assigned', type: 'delivery' })).toBe('asked');
    expect(courierOnCancel({ status: 'on_the_way', type: 'delivery' })).toBe('holds');
    expect(courierOnCancel({ status: 'on_the_way', type: 'delivery' }, delivery('failed'))).toBe('holds');
    expect(courierOnCancel({ status: 'on_the_way', type: 'delivery' }, delivery('failed', { times: back }))).toBeNull();
  });
});

describe('courierCancelActions', () => {
  const order = { status: 'on_the_way', type: 'delivery', channel: 'telegram' };

  it('offers the cancel after the hand-over only with the courier app and orders.cancel', () => {
    expect(courierCancelActions(order, ['orders.cancel'], true).map((one) => [one.id, one.to, one.needsReason])).toEqual([['cancel', 'canceled', true]]);
    expect(courierCancelActions(order, ['orders.cancel'], false)).toEqual([]);
    expect(courierCancelActions(order, ['orders.assign_courier'], true)).toEqual([]);
    expect(courierCancelActions({ ...order, status: 'delivered' }, ['orders.cancel'], true)).toEqual([]);
    // Before the hand-over the screens offer their own cancel already
    expect(courierCancelActions({ ...order, status: 'ready' }, ['orders.cancel'], true)).toEqual([]);
    expect(courierCancelActions({ ...order, channel: 'pos_delivery' }, ['orders.cancel'], true)).toEqual([]);
  });
});

describe('the next food of an order', () => {
  const lost = row('failed', { held: false, times: back });

  it('is offered once the first is off the courier, to that courier too', () => {
    expect(getDeliveryDecisions(lost, ALL, null, { cashKept: true })).toEqual(['reassign', 'cancel']);
    expect(getDeliveryDecisions(lost, ALL, null, { sendAgain: true })).toEqual(['reassign', 'cancel']);
    expect(courierNotOffered(lost)).toBeNull();
    // Not while the courier has it on paper, and not where no cash is kept
    expect(getDeliveryDecisions({ ...lost, held: true }, ALL, null, { sendAgain: true })).toEqual(['returned', 'cancel']);
    expect(getDeliveryDecisions(lost, ALL)).toEqual(['cancel']);
    for (const other of [{ ...lost, held: true }, row('failed', { held: true }), row('accepted')]) expect(courierNotOffered(other)).toBe(other.courier!.id);
  });
});

describe('food left out by a delivered order', () => {
  it('is asked back first, and is nothing once it is back', () => {
    const [left, over] = [row('delivered', { uuid: 'left', held: true }), row('delivered', { uuid: 'over' })];
    expect(getDeliveryDecisions(left, ['orders.assign_courier', 'courier_cash.manage'], null, { cashKept: true })).toEqual(['returned', 'lost']);
    expect(mainDecision(left, ['returned', 'lost'])).toBe('returned');
    expect(getDeliveryDecisions(over, ['orders.assign_courier'])).toEqual([]);
    expect(mergeDeliveries([left], [row('released'), left]).map((one) => one.uuid)[0]).toBe('left');
  });
});

describe('deliveryWarnings', () => {
  it('names what needs a second look, and nothing on an ordinary delivery', () => {
    expect(deliveryWarnings(row('picked_up'))).toEqual([]);
    expect(deliveryWarnings(row('picked_up', { code_attempts_left: 0 }))).toEqual(['codeLocked']);
    expect(deliveryWarnings(row('failed', { held: true }))).toEqual(['heldFood']);
    expect(deliveryWarnings(row('canceled', { held: true, times: { ...SAMPLE!.times, returned_at: '2027-01-15T09:40:00Z' } }))).toEqual(['heldSaysBack']);
    expect(deliveryWarnings(row('failed', { times: back }))).toEqual(['foodBack']);
    expect(deliveryWarnings(row('failed', { times: back, food_lost_at: '2027-01-15T10:00:00Z' }))).toEqual(['foodLost']);
    // Another courier is still out with food of an order that was delivered (K2)
    expect(deliveryWarnings(row('delivered', { held: true }))).toEqual(['heldFood']);
    expect(deliveryWarnings(row('delivered'))).toEqual([]);
    expect(deliveryWarnings(row('accepted', { flags: { ...SAMPLE!.flags, unpaid_online: true } }))).toEqual(['unpaidOnline']);
  });
});
