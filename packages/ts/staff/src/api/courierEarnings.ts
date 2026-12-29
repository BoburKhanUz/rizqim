import type { StaffApi } from './client';
import { isStaffApiError } from './errors';
import { untyped } from './untyped';

// What the couriers earned, as the staff read it beside their cash (`courier_cash.manage`). Amounts are decimal strings; the
// server counts, nothing here computes money. `from` and `to` are the store's calendar days (YYYY-MM-DD), both included.

// `total` = `in_cash_account` (delivery fees the courier keeps, settled in their cash account) + `paid` + `unpaid`;
// `unpaid_all`: what is not paid of any day
export interface CourierEarned {
  courier: { id: number; name: string; active: boolean };
  deliveries: number;
  total: string;
  in_cash_account: string;
  paid: string;
  unpaid: string;
  unpaid_all: string;
}
export interface StoreEarnings {
  from: string;
  to: string;
  couriers: CourierEarned[];
}
export interface EarningsPayment {
  courierId: number;
  from: string;
  to: string;
  // What the person saw as unpaid and handed over: another sum by now is refused and nothing is marked
  amount: string;
}

export const fetchStoreEarnings = (api: StaffApi, from: string, to: string): Promise<StoreEarnings> => untyped(api, 'GET', '/v1/dispatch/earnings', { params: { query: { from, to } } });

// Says that the store has paid them; no till is asked. The server marks an earning once, whatever is sent.
export const markEarningsPaid = (api: StaffApi, { courierId, from, to, amount }: EarningsPayment, key: string): Promise<{ paid: string }> =>
  untyped(api, 'POST', '/v1/dispatch/earnings/{courier_id}/paid', { params: { path: { courier_id: courierId }, header: { 'Idempotency-Key': key } }, body: { from, to, amount } });

// A server from before the route (404)
export const isStoreEarningsOff = (error: unknown): boolean => isStaffApiError(error) && (error.status === 404 || error.status === 501);
