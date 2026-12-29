import type { StaffApi } from './client';
import { isStaffApiError } from './errors';
import { untyped } from './untyped';

// What the couriers earned, as the staff read it beside their cash (`courier_cash.manage`). Amounts are decimal strings; the
// server counts, nothing here computes money. `from` and `to` are the store's calendar days (YYYY-MM-DD), both included.

// `total` = `in_cash_account` (delivery fees the courier keeps, settled in their cash account) + `paid` + `unpaid`;
// `unpaid_all`: what is not paid of any day
// One press of "paid": `paid_at` names it when it is undone; `from` and `to` are the days it paid
export interface EarningsMark {
  paid_at: string;
  paid_by: string | null;
  amount: string;
  deliveries: number;
  from: string;
  to: string;
}
export interface CourierEarned {
  courier: { id: number; name: string; active: boolean };
  deliveries: number;
  total: string;
  in_cash_account: string;
  paid: string;
  unpaid: string;
  unpaid_all: string;
  // Of `deliveries`, those that brought no pay; and how many more were delivered while the courier app was off, where none is written.
  // A server from before them does not say
  without_pay?: number;
  app_off?: number;
  // The marks that paid any of the days, each whole, the newest first; a server from before them does not say
  payments?: EarningsMark[];
}
export interface StoreEarnings {
  from: string;
  to: string;
  // What a delivery pays now
  pay_mode?: 'none' | 'per_delivery' | 'delivery_fee';
  couriers: CourierEarned[];
}
export interface EarningsPayment {
  courierId: number;
  from: string;
  to: string;
  // What the person saw as unpaid and handed over: another sum by now is refused and nothing is marked
  amount: string;
}
export interface EarningsUndo {
  courierId: number;
  // The mark as it was read: another sum by now, or none, is refused
  paidAt: string;
  amount: string;
  reason: string;
}

export const fetchStoreEarnings = (api: StaffApi, from: string, to: string): Promise<StoreEarnings> => untyped(api, 'GET', '/v1/dispatch/earnings', { params: { query: { from, to } } });

// Says that the store has paid them; no till is asked. The server marks an earning once, whatever is sent.
export const markEarningsPaid = (api: StaffApi, { courierId, from, to, amount }: EarningsPayment, key: string): Promise<{ paid: string }> =>
  untyped(api, 'POST', '/v1/dispatch/earnings/{courier_id}/paid', { params: { path: { courier_id: courierId }, header: { 'Idempotency-Key': key } }, body: { from, to, amount } });

// The mark was a mistake: its earnings are owed again. No till is asked here either.
export const undoEarningsPaid = (api: StaffApi, { courierId, paidAt, amount, reason }: EarningsUndo, key: string): Promise<{ unpaid: string }> =>
  untyped(api, 'POST', '/v1/dispatch/earnings/{courier_id}/unpaid', { params: { path: { courier_id: courierId }, header: { 'Idempotency-Key': key } }, body: { paid_at: paidAt, amount, reason } });

// A server from before the route (404)
export const isStoreEarningsOff = (error: unknown): boolean => isStaffApiError(error) && (error.status === 404 || error.status === 501);
