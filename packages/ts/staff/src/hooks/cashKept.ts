import { skipToken, useQuery, type QueryClient } from '@tanstack/react-query';
import { saysCashKept, type LiveCourier } from '../api/dispatch';

// Wave K2: whether the server keeps the couriers' cash. No list of features says it. It does so for every store with the
// courier app on, so the answer to "does the store use the app" (useCourierApp) says it too; until something said "yes" no
// screen sends another request about cash:
//   - the courier app is off: no; it is on: yes, unless one of these said otherwise;
//   - GET /dispatch/couriers/live names `cash_balance` only then (and only to a holder of courier_cash.manage);
//   - a pickup refused with `cash_limit`, a `courier.cash_changed` event;
//   - an answer of a cash route itself (501, 403: no). Somebody with nothing but courier_cash.manage is let in by one
//     (api/dispatch.ts courierAppDoor).

export const cashKeptKey = ['courier-cash-kept'] as const;

export const setCashKept = (queryClient: QueryClient, kept: boolean): void => void queryClient.setQueryData(cashKeptKey, kept);

export function learnCashKept(queryClient: QueryClient, live: readonly LiveCourier[]): void {
  const kept = saysCashKept(live);
  if (kept !== undefined) setCashKept(queryClient, kept);
}

export function learnFromCourierApp(queryClient: QueryClient, on: boolean): void {
  if (!on) setCashKept(queryClient, false);
  else if (queryClient.getQueryData(cashKeptKey) === undefined) setCashKept(queryClient, true);
}

// undefined: nothing has said it yet
export function useCashKept(): boolean | undefined {
  return useQuery<boolean>({ queryKey: cashKeptKey, queryFn: skipToken, staleTime: Infinity, gcTime: Infinity }).data;
}
