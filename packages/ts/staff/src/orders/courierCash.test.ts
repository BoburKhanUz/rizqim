import { describe, expect, it } from 'vitest';
import type { CourierCashAccount } from '../api/courierCash';
import type { CourierIssue, Delivery } from '../api/dispatch';
import { courierFixture } from '../test/courierFixtures';
import { allowedIssueDecisions, cashAccountActions, cashMark, cashStanding, cashWaiting, isCashIssue, mayBeCharged, mayBeNonCash } from './courierCash';
import { getDeliveryDecisions } from './dispatch';

const accounts = courierFixture('dispatch.cash').response.data as unknown as CourierCashAccount[];
const [SARDOR, JASUR, FORMER] = accounts as [CourierCashAccount, CourierCashAccount, CourierCashAccount];
const [SAMPLE] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];
const waiting: Delivery = { ...SAMPLE!, uuid: SARDOR.due_orders[0]!.delivery_uuid, state: 'accepted' };
// The numbers are the fixtures': DUE is what the waiting order takes
const DUE = SARDOR.due_orders[0]!.due;
const CASH_TO_COLLECT = waiting.payment.cash_to_collect;
const CASH = 'courier_cash.manage';

describe('cashStanding', () => {
  it('says who owes whom, and tells money to give back from money paid in for food on the way', () => {
    expect(accounts.map((account) => cashStanding(account))).toEqual([{ kind: 'even' }, { kind: 'owed', amount: JASUR.max_payout }, { kind: 'owes', amount: FORMER.balance }]);
    expect(cashStanding({ balance: '-85000.00', max_payout: '0.00' })).toEqual({ kind: 'prepaid', amount: '85000.00' });
    // Paid in for an order that waits at the store: the server would give it back, but it is not owed
    const paidIn = { balance: '-85000.00', max_payout: '85000.00' };
    expect(cashStanding(paidIn, 85000)).toEqual({ kind: 'prepaid', amount: '85000.00' });
    expect(cashStanding(paidIn, 60000)).toEqual({ kind: 'owed', amount: '25000.00' });
    expect(cashWaiting([waiting, { ...waiting, state: 'picked_up' }, { ...waiting, payment: { ...waiting.payment, method: 'payme' } }])).toBe(Number(CASH_TO_COLLECT));
  });
});

describe('cashMark', () => {
  const paid = { ...SARDOR, balance: `-${CASH_TO_COLLECT}`, held: '0.00', due_orders: [], max_receivable: '0.00', max_payout: CASH_TO_COLLECT };

  it('says what is due, and "paid" only when the money covers the food', () => {
    expect(cashMark(SARDOR, waiting)).toEqual({ kind: 'owes', due: DUE });
    expect(cashMark(paid, waiting)).toEqual({ kind: 'paid' });
    // One payment, two orders waiting: either could go, not both
    expect(cashMark({ ...paid, max_receivable: CASH_TO_COLLECT }, waiting)).toEqual({ kind: 'paid_some' });
    // The money is for the food already in their hands
    expect(cashMark({ ...paid, held: CASH_TO_COLLECT }, waiting)).toBeNull();
    expect(cashMark({ ...SARDOR, limit: '200000.00', due_orders: [] }, waiting)).toEqual({ kind: 'within_limit' });
    expect(cashMark({ ...paid, balance: '-5000.00', limit: '200000.00' }, waiting)).toEqual({ kind: 'within_limit' });
  });

  it('believes whichever of the two answers says that something is due', () => {
    const due = { ...waiting, payment: { ...waiting.payment, due_at_pickup: '1000.00' } };
    expect(cashMark(paid, due)).toEqual({ kind: 'owes', due: '1000.00' });
    expect(cashMark(undefined, due)).toEqual({ kind: 'owes', due: '1000.00' });
  });

  it('is silent where nothing says it', () => {
    expect(cashMark(paid, { ...waiting, state: 'offered' })).toBeNull();
    expect(cashMark(paid, { ...waiting, state: 'picked_up' })).toBeNull();
    expect(cashMark(paid, { ...waiting, payment: { ...waiting.payment, method: 'payme' } })).toBeNull();
    expect(cashMark(paid, { ...waiting, courier: { id: 42, name: 'Jasur' } })).toBeNull();
    expect(cashMark(undefined, waiting)).toBeNull();
    // An owner who delivers: no limit is kept for them
    expect(cashMark({ ...paid, balance: '0.00' }, waiting)).toBeNull();
    // On the way to a new courier: they pay in as well
    expect(cashMark(paid, { ...waiting, state: 'picked_up', flags: { ...waiting.flags, handover_pending: true } })).toEqual({ kind: 'paid' });
  });
});

describe('what somebody may do', () => {
  it('with an account: only with the permission, never with their own', () => {
    expect(accounts.map((account) => cashAccountActions(account, [CASH], 7))).toEqual([['receive', 'charge'], ['payout', 'charge'], ['receive', 'shortage', 'charge']]);
    expect(cashAccountActions(FORMER, ['orders.cancel', 'staff.manage'], 7)).toEqual([]);
    expect(cashAccountActions(JASUR, [CASH], JASUR.courier.id)).toEqual([]);
  });

  it('with food that is out: lost only where the cash is kept', () => {
    const failed = { ...SAMPLE!, state: 'failed' as const, held: true };
    const may = ['orders.assign_courier', CASH];
    expect(getDeliveryDecisions(failed, may)).toEqual(['retry', 'reassign', 'returned', 'confirm']);
    expect(getDeliveryDecisions(failed, may, null, { cashKept: true })).toEqual(['retry', 'reassign', 'returned', 'lost', 'confirm']);
    expect(getDeliveryDecisions({ ...failed, state: 'canceled' }, may, null, { cashKept: true })).toEqual(['returned', 'lost']);
    // Nobody holds the food any more: it cannot be lost by anybody
    expect(getDeliveryDecisions({ ...failed, held: false }, may, null, { cashKept: true })).toEqual(['retry', 'reassign', 'returned', 'confirm']);
    expect(getDeliveryDecisions(failed, [CASH], null, { cashKept: true })).toEqual([]);
    expect(getDeliveryDecisions(failed, ['orders.assign_courier'], null, { cashKept: true })).not.toContain('lost');
  });

  it('with an issue: a decision about cash needs the permission once the cash is kept', () => {
    const issues = courierFixture('dispatch.issues.cash').response.data.issues as CourierIssue[];
    expect(issues.map(isCashIssue)).toEqual([true, true, true]);
    expect(isCashIssue({ reason: 'too_old', decisions: ['mark_delivered', 'dismiss'] })).toBe(false);
    expect(issues.map((issue) => allowedIssueDecisions(issue, [CASH], true))).toEqual(issues.map((issue) => issue.decisions));
    expect(issues.map((issue) => allowedIssueDecisions(issue, [], true))).toEqual([['dismiss'], [], ['dismiss']]);
    expect(issues.map((issue) => allowedIssueDecisions(issue, [], false))).toEqual(issues.map((issue) => issue.decisions));
  });

  it('non-cash is asked only about a delivered cash order that had a courier', () => {
    const order = { status: 'delivered', type: 'delivery', payment_method: 'cash', courier: { id: 41 } };
    expect(mayBeNonCash(order)).toBe(true);
    expect([{ status: 'on_the_way' }, { type: 'pickup' }, { payment_method: 'payme' }, { courier: null }].map((over) => mayBeNonCash({ ...order, ...over }))).toEqual([false, false, false, false]);
  });

  it('a charge by hand is offered for a cancelled order that was paid online', () => {
    const order = { status: 'canceled', type: 'delivery', payment_method: 'payme', courier: { id: 41 } };
    expect(mayBeCharged(order)).toBe(true);
    expect([{ status: 'delivered' }, { payment_method: 'cash' }, { courier: null }].map((over) => mayBeCharged({ ...order, ...over }))).toEqual([false, false, false]);
  });
});
