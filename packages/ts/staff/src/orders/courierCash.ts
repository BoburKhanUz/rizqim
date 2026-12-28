import { toAmount } from '@rizqim/ui';
import type { CashEntry, CourierCashAccount, OwnCash } from '../api/courierCash';
import type { CourierIssue, CourierIssueDecision, Delivery } from '../api/dispatch';
import { paidWith } from './dispatch';

// Wave K2: a courier's cash as DATA the screens read. The server counts; this only says which of its numbers a screen shows
// and which buttons it offers.

export const CASH_PERMISSION = 'courier_cash.manage';

// How things stand between the store and a courier, in the order a screen says it
export type CashStanding =
  // The courier owes the store
  | { kind: 'owes'; amount: string }
  // The store can give this back now
  | { kind: 'owed'; amount: string }
  // The courier paid in for food that is not delivered yet: it settles itself
  | { kind: 'prepaid'; amount: string }
  | { kind: 'even' };

// `waiting` (cashWaiting): what the orders that still wait at the store will take. The server lets that money be given back
// (`max_payout`), but the courier paid it in for those orders: it is not owed to them.
export function cashStanding({ balance, max_payout }: Pick<OwnCash, 'balance' | 'max_payout'>, waiting = 0): CashStanding {
  const amount = toAmount(balance);
  if (amount > 0) return { kind: 'owes', amount: balance };
  const owed = Math.min(toAmount(max_payout), -amount - waiting);
  if (owed > 0) return { kind: 'owed', amount: owed.toFixed(2) };
  return amount < 0 ? { kind: 'prepaid', amount: balance.replace(/^-/, '') } : { kind: 'even' };
}

// The cash of a courier's accepted orders whose food is still at the store
export const cashWaiting = (deliveries: readonly Pick<Delivery, 'state' | 'payment'>[]): number =>
  deliveries.filter(({ state, payment }) => state === 'accepted' && !payment.paid && paidWith(payment.method) === 'cash').reduce((all, { payment }) => all + toAmount(payment.cash_to_collect), 0);

// Whether the courier has paid for the food they are about to take ("Kuryer to'lagan ✔ / to'lashi kerak"):
//   owes          `due` first, the food after it
//   paid          what they paid in covers every order that waits for them
//   paid_some     it covers this order, but not all of theirs
//   within_limit  nothing is due: they may take it on trust and hand the money over afterwards
export type CashMark = { kind: 'owes'; due: string } | { kind: 'paid' } | { kind: 'paid_some' } | { kind: 'within_limit' };

// null: the screen says nothing. There is no cash to collect, the courier has not accepted yet (they accept first, then pay),
// the food is with them already, or the server named nothing that says it (an owner who delivers has no limit). "Paid" lets
// food out of the store, so it is said only when the numbers say it: the delivery and the account were read separately, and
// what either of them says is due counts.
export function cashMark(account: CourierCashAccount | undefined, delivery: Pick<Delivery, 'uuid' | 'state' | 'courier' | 'flags' | 'payment'>): CashMark | null {
  const { payment, state, courier } = delivery;
  const waiting = state === 'accepted' || (delivery.flags.handover_pending && state !== 'delivered' && state !== 'canceled');
  if (!courier || !waiting || payment.paid || paidWith(payment.method) !== 'cash') return null;
  const listed = account?.due_orders.find((order) => order.delivery_uuid === delivery.uuid)?.due;
  const due = [listed, payment.due_at_pickup].find((amount) => toAmount(amount) > 0);
  if (due !== undefined) return { kind: 'owes', due };
  if (!account || account.courier.id !== courier.id) return null;
  const limit = toAmount(account.limit);
  const credit = -(toAmount(account.balance) + toAmount(account.held));
  if (credit > 0 && (limit === 0 || credit >= toAmount(payment.cash_to_collect))) return { kind: toAmount(account.max_receivable) > 0 ? 'paid_some' : 'paid' };
  return limit > 0 ? { kind: 'within_limit' } : null;
}

// What somebody may do with a courier's account now. Nobody takes their own money (422 `self_receive`).
// The entries of an account whose order may still be marked as paid by a transfer: cash was booked for it and is not taken off
// again among the entries read so far (the server knows better: 409 `already_reversed`)
export function nonCashEntries(entries: readonly CashEntry[]): (CashEntry & { order_uuid: string; order_code: string })[] {
  const reversed = new Set(entries.filter(({ type }) => type === 'non_cash').map((entry) => entry.order_uuid));
  return entries.filter((entry): entry is CashEntry & { order_uuid: string; order_code: string } => entry.type === 'collected' && !!entry.order_uuid && entry.order_code !== null && !reversed.has(entry.order_uuid));
}

export type CashAccountAction = 'receive' | 'payout' | 'shortage' | 'charge';

export function cashAccountActions(account: CourierCashAccount, permissions: readonly string[], viewerId: number | null): CashAccountAction[] {
  if (!permissions.includes(CASH_PERMISSION) || account.courier.id === viewerId) return [];
  const actions: CashAccountAction[] = [];
  if (toAmount(account.max_receivable) > 0) actions.push('receive');
  if (toAmount(account.max_payout) > 0) actions.push('payout');
  if (toAmount(account.balance) > 0) actions.push('shortage');
  actions.push('charge');
  return actions;
}

// A cash order that a courier delivered: the customer may turn out to have paid by a transfer (`non_cash`). Whether its cash
// was booked to the courier is known to the server only (422 `not_collected`).
export const mayBeNonCash = (order: { status: string; type: string; payment_method: string | null; courier: { id: number } | null }): boolean =>
  order.status === 'delivered' && order.type === 'delivery' && order.courier !== null && paidWith(order.payment_method) === 'cash';

// Lost food of an order that was paid online costs the courier nothing by itself; the store may charge them by hand (`charge`)
export const mayBeCharged = (order: { status: string; type: string; payment_method: string | null; courier: { id: number } | null }): boolean =>
  order.status === 'canceled' && order.type === 'delivery' && order.courier !== null && paidWith(order.payment_method) === 'online';

const CASH_DECISIONS: readonly CourierIssueDecision[] = ['cash_kept', 'cash_returned', 'cash_settled'];
const CASH_REASONS: readonly CourierIssue['reason'][] = ['over_limit', 'cash_unsettled', 'lost_then_delivered'];

// A decision that changes a courier's account needs CASH_PERMISSION besides orders.cancel once the server keeps cash
export const isCashDecision = (decision: CourierIssueDecision): boolean => CASH_DECISIONS.includes(decision);
export const isCashIssue = (issue: Pick<CourierIssue, 'reason' | 'decisions'>): boolean => CASH_REASONS.includes(issue.reason) || issue.decisions.some(isCashDecision);

// The decisions of an issue that this person may take. `cashKept` false: as in wave K1, all of them.
export const allowedIssueDecisions = (issue: Pick<CourierIssue, 'decisions'>, permissions: readonly string[], cashKept: boolean): CourierIssueDecision[] =>
  issue.decisions.filter((decision) => !cashKept || !isCashDecision(decision) || permissions.includes(CASH_PERMISSION));
