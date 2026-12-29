import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import { withIdempotency } from './idempotency';
import type { OkData } from './types';

// Phase 7, wave K2 (docs/PHASE7_K2_PLAN.md 2.2): the couriers' cash. /dispatch/cash* is the staff's side and needs
// `courier_cash.manage` (the limit: `staff.manage`); /courier/* is what a courier reads about themselves. Amounts are decimal
// strings both ways ("85000.00"). The sign of a balance: above zero the courier owes the store, below zero the store owes the
// courier. While the server keeps no courier's cash every one of these routes answers 501 (`isCourierCashOff`).
//
// The server counts and decides (what is due, the most that can be taken or given back); nothing here computes money.

export type CourierCashAccount = OkData<'dispatchCash.index'>[number];
export type CashDueOrder = CourierCashAccount['due_orders'][number];
export type CashEntry = OkData<'dispatchCash.entries'>['entries'][number];
export type CashEntryType = CashEntry['type'];
export type OwnCash = OkData<'courierCash.cash'>;
export type OwnEarnings = OkData<'courierCash.earnings'>;
export type OwnDelivery = OkData<'courierDelivery.index'>['deliveries'][number];

export interface CashEntriesPage {
  entries: CashEntry[];
  nextCursor: string | null;
}

const withKey = (key: string) => ({ 'Idempotency-Key': withIdempotency(key).headers['Idempotency-Key'] as string });
const courier = (id: number) => ({ courier_id: String(id) });

// --- The staff's reads ----------------------------------------------------------------------------------------------

// Everybody with something open, former couriers too (`active: false`)
export async function fetchCourierCash(api: StaffApi): Promise<CourierCashAccount[]> {
  return unwrap(await api.client.GET('/v1/dispatch/cash')).data;
}

// What makes up a courier's balance, the newest first
export async function fetchCashEntries(api: StaffApi, courierId: number, cursor: string | null = null): Promise<CashEntriesPage> {
  const data = unwrap(await api.client.GET('/v1/dispatch/cash/{courier_id}/entries', { params: { path: courier(courierId), query: cursor ? { cursor } : {} } })).data;
  return { entries: data.entries, nextCursor: data.next_cursor };
}

// --- The staff's writes ---------------------------------------------------------------------------------------------

// One movement of a courier's cash. `amount`: a decimal string above zero (`parseCashInput`).
//   receive   the courier handed cash over, `amount` was counted
//   payout    the store gave cash back
//   non_cash  the customer of a delivered cash order paid by a transfer after all: its whole cash leaves the account
//   shortage  the store writes a part of the debt off
//   charge    the store puts an amount on the courier's account by hand, e.g. lost food of an order paid online; with an
//             order at most once (409 `already_charged`: its cash, a transfer or a charge is on the account already)
export type CashMove =
  | { kind: 'receive'; amount: string; note?: string }
  | { kind: 'payout'; amount: string; note?: string }
  | { kind: 'non_cash'; orderUuid: string; note: string }
  | { kind: 'shortage'; amount: string; reason: string }
  | { kind: 'charge'; amount: string; reason: string; orderUuid?: string };
export type CashMoveKind = CashMove['kind'];

// `held`: the food in the courier's hands that is not booked yet; only `receive` answers it
export interface CashMoveAnswer {
  balance: string;
  held: string | null;
}

// `key`: one per confirmation, the same when it is sent again (hooks/courierCash.ts useCashMove keeps it)
export async function moveCourierCash(api: StaffApi, courierId: number, move: CashMove, key: string): Promise<CashMoveAnswer> {
  const params = { path: courier(courierId), header: withKey(key) };
  switch (move.kind) {
    case 'receive': {
      const { balance, held } = unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/receive', { params, body: { counted_amount: move.amount, ...(move.note ? { note: move.note } : {}) } })).data;
      return { balance, held };
    }
    case 'payout':
      return { balance: unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/payout', { params, body: { amount: move.amount, ...(move.note ? { note: move.note } : {}) } })).data.balance, held: null };
    case 'non_cash':
      return { balance: unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/non-cash', { params, body: { order_uuid: move.orderUuid, note: move.note } })).data.balance, held: null };
    case 'shortage':
      return { balance: unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/shortage', { params, body: { amount: move.amount, reason: move.reason } })).data.balance, held: null };
    case 'charge': {
      const body = { amount: move.amount, reason: move.reason, ...(move.orderUuid ? { order_uuid: move.orderUuid } : {}) };
      return { balance: unwrap(await api.client.POST('/v1/dispatch/cash/{courier_id}/charge', { params, body })).data.balance, held: null };
    }
  }
}

// The courier's own limit; null: the store's again. Answers the limit that applies now.
export async function setCourierCashLimit(api: StaffApi, courierId: number, limit: string | null, key: string): Promise<string> {
  return unwrap(await api.client.PUT('/v1/dispatch/cash/{courier_id}/limit', { params: { path: courier(courierId), header: withKey(key) }, body: { cash_limit: limit } })).data.limit;
}

// --- The courier's own reads ----------------------------------------------------------------------------------------

export async function fetchOwnCash(api: StaffApi, cursor: string | null = null): Promise<OwnCash> {
  return unwrap(await api.client.GET('/v1/courier/cash', { params: { query: cursor ? { cursor } : {} } })).data;
}

// Days as YYYY-MM-DD in the store's time zone, both included
export async function fetchOwnEarnings(api: StaffApi, from: string, to: string): Promise<OwnEarnings> {
  return unwrap(await api.client.GET('/v1/courier/earnings', { params: { query: { from, to } } })).data;
}

// The courier's open deliveries; `payment.due_at_pickup` is what they pay in before they get the food
export async function fetchOwnDeliveries(api: StaffApi): Promise<OwnDelivery[]> {
  return unwrap(await api.client.GET('/v1/courier/deliveries')).data.deliveries;
}

// --- Refusals -------------------------------------------------------------------------------------------------------

// The server keeps no courier's cash for this person: the store has no courier app, the route is not built yet (501) or not
// there (an older server), or it is not theirs to read. Not a failure: the screens are then as without it. Only for the
// list and the courier's own reads: elsewhere a 404 is an unknown courier.
export const isCourierCashOff = (error: unknown): boolean => isStaffApiError(error) && (error.status === 403 || error.status === 404 || error.status === 501);

// The account is held by another action, nothing was written: the same request again, with the same key
export const isCashBusy = (error: unknown): boolean => isStaffApiError(error) && error.status === 409 && error.reason === 'busy';

// A refusal of the movement itself: the server looked at it and it is not written. After a lost answer nothing else settles it: a
// 401, 403, 501, a proxy's 404 or `busy` say nothing about the first request.
export const cashMoveSettled = (error: unknown): boolean => isStaffApiError(error) && (error.status === 422 || ((error.status === 404 || error.status === 409) && error.reason !== undefined && error.reason !== 'busy'));

export interface CashLimitRefusal {
  // What the courier pays in first
  due: string;
  // The order has no courier yet and nothing was done: assign it, take the money, then hand it over
  assignFirst: boolean;
  // null also with `assignFirst`: the order may have no delivery yet. Go by the order and `courierId`.
  deliveryUuid: string | null;
  courierId: number | null;
}

const dataOf = (error: unknown): Record<string, unknown> => {
  const data = isStaffApiError(error) ? (error.body as { data?: unknown } | null | undefined)?.data : null;
  return typeof data === 'object' && data !== null ? (data as Record<string, unknown>) : {};
};

// 409 `cash_limit` of a pickup, whichever route it came by (/dispatch/deliveries/{uuid}/pickup, the order's status); null: another refusal
export function cashLimitRefusal(error: unknown): CashLimitRefusal | null {
  if (!isStaffApiError(error) || error.reason !== 'cash_limit') return null;
  const { due, assign_first, delivery_uuid, courier_id } = dataOf(error);
  return {
    due: typeof due === 'string' ? due : '0.00',
    assignFirst: assign_first === true,
    deliveryUuid: typeof delivery_uuid === 'string' ? delivery_uuid : null,
    courierId: typeof courier_id === 'number' ? courier_id : null,
  };
}

// `data.max` of exceeds_due, exceeds_credit and exceeds_balance: the most that is possible now
export function cashMaximum(error: unknown): string | null {
  const { max } = dataOf(error);
  return typeof max === 'string' ? max : null;
}

// --- An amount somebody typed ---------------------------------------------------------------------------------------

const WHOLE_DIGITS = 10;

// "85 000", "85000,5" -> "85000.00", "85000.50", as the server takes it; null: not an amount above zero
export function parseCashInput(text: string): string | null {
  const match = /^(\d+)(?:[.,](\d{1,2}))?$/.exec(text.replace(/\s/g, ''));
  if (!match) return null;
  const whole = match[1]!.replace(/^0+(?=\d)/, '');
  const amount = `${whole}.${(match[2] ?? '').padEnd(2, '0')}`;
  return whole.length > WHOLE_DIGITS || Number(amount) === 0 || Number(amount) > 9_999_999_999 ? null : amount;
}
