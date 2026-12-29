import { describe, expect, it } from 'vitest';
import type { CashEntry, CourierCashAccount } from '../api/courierCash';
import type { CourierIssue, Delivery } from '../api/dispatch';
import { courierFixture } from '../test/courierFixtures';
import { wholeSomText } from '../i18n/courierCash';
import { allowedIssueDecisions, cashAccountActions, cashMark, cashMost, cashStanding, cashToHandOver, cashWaiting, dueBeyondDebt, isCashIssue, isWholeEnough, mayBeCharged, mayBeNonCash, nonCashEntries } from './courierCash';
import { getDeliveryDecisions } from './dispatch';

const accounts = courierFixture('dispatch.cash').response.data as unknown as CourierCashAccount[];
const [SARDOR, JASUR, FORMER] = accounts as [CourierCashAccount, CourierCashAccount, CourierCashAccount];
const [SAMPLE] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];
const waiting: Delivery = { ...SAMPLE!, uuid: SARDOR.due_orders[0]!.delivery_uuid, state: 'accepted' };
// The numbers are the fixtures': DUE is what the waiting order takes
const DUE = SARDOR.due_orders[0]!.due;
const CASH_TO_COLLECT = waiting.payment.cash_to_collect;
const CASH = 'courier_cash.manage';
const plain = (text: string) => text.replace(/\s/g, ' ');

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

describe('cashToHandOver', () => {
  const account = ({ balance = 0, limit = 0, most = 0, due = [] as number[] }): CourierCashAccount => ({
    ...SARDOR,
    balance: balance.toFixed(2),
    limit: limit.toFixed(2),
    max_receivable: most.toFixed(2),
    due_orders: due.map((sum) => ({ order_code: 'A', delivery_uuid: 'd', due: sum.toFixed(2) })),
  });

  // The till's cases (pos_data courier_cash_test.dart): the two must say the same sum
  it.each([
    ['food in hand or within the limit is nobody’s debt', { limit: 500000, most: 300000 }, '0.00'],
    ['the store owes the courier', { balance: -20000, most: 80000 }, '0.00'],
    ['a debt', { balance: 60000, most: 160000 }, '60000.00'],
    ['nobody owes: the sum of the orders to be paid for', { most: 90000, due: [50000, 40000] }, '90000.00'],
    ['a debt is in the `due` of every order and is counted once', { balance: 50000, most: 125000, due: [125000] }, '125000.00'],
    ['food over the limit is in the `due` of every order too', { limit: 300000, most: 420000, due: [110000, 110000] }, '120000.00'],
    ['what was paid ahead is counted once, not once per order', { balance: -20000, most: 80000, due: [30000, 30000] }, '80000.00'],
    ['the limit is there once, not once per order', { limit: 50000, most: 200000, due: [50000, 50000] }, '150000.00'],
    ['a debt that covers what the orders ask', { balance: 150000, limit: 100000, most: 200000, due: [100000] }, '150000.00'],
  ])('%s', (_, given, expected) => {
    expect(cashToHandOver(account(given))).toBe(expected);
  });

  it('names what an order asks for beyond the debt', () => {
    expect(dueBeyondDebt(account({ balance: 50000 }), '125000.00')).toBe('75000.00');
    expect(dueBeyondDebt(account({ balance: 150000 }), '100000.00')).toBe('0.00');
    expect(dueBeyondDebt(account({ balance: -20000 }), '30000.00')).toBe('30000.00');
  });
});

describe('whole so\'m', () => {
  it('changes hands in whole so\'m; only a decision may close an old rest, and only to the end', () => {
    for (const kind of ['receive', 'payout', 'shortage', 'charge'] as const) expect(isWholeEnough(kind, '50000.00', '7.50')).toBe(true);
    for (const kind of ['receive', 'payout'] as const) expect(isWholeEnough(kind, '50000.50', '50000.50')).toBe(false);
    expect(isWholeEnough('shortage', '0.50', '0.50')).toBe(true);
    expect(isWholeEnough('shortage', '0.25', '0.50')).toBe(false);
    expect(isWholeEnough('shortage', '0.50', '-0.50')).toBe(false);
    expect(isWholeEnough('charge', '0.50', '-0.50')).toBe(true);
    expect(isWholeEnough('charge', '0.50', '0.50')).toBe(false);
    expect(isWholeEnough('charge', '0.50')).toBe(false);
  });

  it('offers no tiyin where none can be typed', () => {
    const account = { ...SARDOR, balance: '50000.50', max_receivable: '80000.50', max_payout: '0.50' };
    expect([cashMost('receive', account), cashMost('payout', account), cashMost('shortage', account), cashMost('charge', account)]).toEqual(['80000.00', '0.00', '50000.50', undefined]);
    // Nothing whole to take or to give
    expect(cashAccountActions({ ...account, max_receivable: '0.50' }, [CASH], 7)).toEqual(['shortage', 'charge']);
  });

  it('says it in plain words, with the only sum that may have tiyin', () => {
    expect(wholeSomText('receive', '50000.50', 'uz')).toBe("Summani tiyinsiz, butun so'mda yozing (masalan 15000).");
    expect(plain(wholeSomText('shortage', '50000.50', 'uz'))).toContain("50 000,50 so'm");
    expect(plain(wholeSomText('charge', '-0.50', 'ru'))).toContain('0,50 сум');
    expect(wholeSomText('charge', '0.50', 'en')).not.toContain('0.50');
    expect(wholeSomText('charge', undefined, 'en')).toMatch(/^Enter whole so'm/);
  });
});

describe('nonCashEntries', () => {
  const entries = courierFixture('dispatch.cash_entries').response.data.entries as CashEntry[];
  const collected = entries.find((entry) => entry.type === 'collected')!;
  const of = (type: string, over: Partial<CashEntry> = {}) => ({ ...collected, uuid: type, type, ...over }) as CashEntry;

  it('offers the cash of an order until it is taken off, as a transfer or by a correction', () => {
    expect(nonCashEntries([collected, of('fee_kept')]).map((entry) => entry.uuid)).toEqual([collected.uuid]);
    const amount = `-${collected.amount}`;
    for (const type of ['non_cash', 'adjustment']) {
      expect(nonCashEntries([of(type, { amount }), collected])).toEqual([]);
      expect(nonCashEntries([of(type, { amount, order_uuid: null }), of(type, { amount, order_uuid: 'another' }), collected])).toHaveLength(1);
    }
    // Lost food that was found and delivered, and a dish the customer kept: the cash of the order is still theirs
    expect(nonCashEntries([collected, of('adjustment', { amount }), of('goods_lost')])).toEqual([collected]);
    expect(nonCashEntries([of('adjustment', { amount: '7000.00' }), collected])).toEqual([collected]);
  });

  // Oldest first, as they are written; the server's lines of an order whose cash was moved between couriers by decisions
  it('offers cash that was put back, as the server takes it', () => {
    const [less, more] = [{ amount: `-${collected.amount}` }, { amount: collected.amount }];
    const [off, on, transfer, lost] = [of('adjustment', less), of('adjustment', more), of('non_cash', less), of('goods_lost', more)];
    const offered = (...lines: CashEntry[]) => nonCashEntries(lines.reverse()).length === 1;
    expect(offered(collected, off, on)).toBe(true);
    expect(offered(collected, off, on, off)).toBe(false);
    // The transfer went with the cash: both are taken back, then the cash alone comes again
    expect(offered(collected, transfer, off, on)).toBe(false);
    expect(offered(collected, transfer, off, on, on)).toBe(true);
    expect(offered(collected, transfer, off, on, on, off)).toBe(false);
    // Found food that was another one after all: its debt is put back beside the cash, which is not the cash coming back
    expect(offered(lost, off, collected, on)).toBe(true);
    expect(offered(lost, off, collected, on, transfer)).toBe(false);
    expect(offered(lost, off, collected, transfer, on)).toBe(false);
    expect(offered(lost, off, collected, on, off)).toBe(false);
    expect(offered(lost, off, collected, off, on, on)).toBe(true);
    // Delivered by somebody who keeps the store's cash: handed over by itself, with the order
    expect(offered(collected, of('handover', less))).toBe(false);
    expect(offered(collected, of('handover', { ...less, order_uuid: null }))).toBe(true);
  });

  it('needs the order the server wants', () => {
    expect(nonCashEntries([of('collected', { order_uuid: null }), of('collected', { order_code: null })])).toEqual([]);
  });
});

describe('what somebody may do', () => {
  it('with an account: only with the permission, never with their own', () => {
    expect(accounts.map((account) => cashAccountActions(account, [CASH], 7))).toEqual([['receive', 'charge'], ['payout', 'charge'], ['receive', 'shortage', 'charge']]);
    expect(cashAccountActions(FORMER, ['orders.cancel', 'staff.manage'], 7)).toEqual([]);
    expect(cashAccountActions(JASUR, [CASH], JASUR.courier.id)).toEqual([]);
    // An unanswered movement can be settled although nothing is left to take
    expect(cashAccountActions(JASUR, [CASH], 7, ['receive', 'charge'])).toEqual(['receive', 'payout', 'charge']);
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
