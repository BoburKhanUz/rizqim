import { useState, useSyncExternalStore } from 'react';
import { useMutation, useInfiniteQuery, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import type { StaffApi } from '../api/client';
import {
  fetchCashEntries,
  fetchCourierCash,
  fetchOwnCash,
  fetchOwnDeliveries,
  fetchOwnEarnings,
  isCourierCashOff,
  setCourierCashLimit,
  type CashMove,
  type CashMoveKind,
} from '../api/courierCash';
import { newIdempotencyKey } from '../api/idempotency';
import { isCourierAppOff } from '../api/dispatch';
import { openCashMove, sendCashMove, subscribeCashMoves } from './cashAttempts';
import type { CashAccountAction } from '../orders/courierCash';
import { cashKeptKey, setCashKept, useCashKept } from './cashKept';
import { useStaffApi } from './context';
import { AT_ONCE, dispatchKeys, readOpenDeliveries, useDispatchRead, type ReadOptions } from './dispatch';

// Wave K2: the couriers' cash for the panel and the Mini App. Everything read lives under ['courier-cash'], so one movement
// or one event re-reads what is on screen. Whether anything is asked at all: `useCashKept` (cashKept.ts).

export const courierCashKeys = {
  all: ['courier-cash'] as const,
  kept: cashKeptKey,
  accounts: ['courier-cash', 'accounts'] as const,
  entries: (courierId: number) => ['courier-cash', 'entries', courierId] as const,
  // The signed-in courier's own
  own: ['courier-cash', 'own', 'cash'] as const,
  ownEarnings: (from: string, to: string) => ['courier-cash', 'own', 'earnings', from, to] as const,
  ownDeliveries: ['courier-cash', 'own', 'deliveries'] as const,
};

// Everything on screen that names a sum of a courier's: the deliveries say what is due before the pickup
export const rereadCashNumbers = (queryClient: QueryClient) => Promise.all([courierCashKeys.all, dispatchKeys.couriers, dispatchKeys.deliveries].map((queryKey) => queryClient.invalidateQueries({ queryKey })));

// `courier.cash_changed` comes on the courier's channel, the store's and the branches': only a server that keeps the cash sends it
export const isCourierCashEvent = (name: string): boolean => name === 'courier.cash_changed';
export async function rereadCourierCash(queryClient: QueryClient): Promise<void> {
  setCashKept(queryClient, true);
  await rereadCashNumbers(queryClient);
}

// A read of a cash route: its answer says whether the server keeps the cash, and that the store left the courier app
function useCashRead() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return async <T>(read: (api: StaffApi) => Promise<T>): Promise<T> => {
    try {
      const answer = await read(api);
      setCashKept(queryClient, true);
      return answer;
    } catch (error) {
      if (isCourierCashOff(error)) setCashKept(queryClient, false);
      if (isCourierAppOff(error)) queryClient.setQueryData(dispatchKeys.app, false);
      throw error;
    }
  };
}

// "It is not kept" is an answer, not a bad moment
const RETRY = { retry: (failures: number, error: unknown) => !isCourierCashOff(error) && failures < 1 } as const;

// --- The staff's side -----------------------------------------------------------------------------------------------

export function useCourierCashAccounts(options: ReadOptions = {}) {
  const read = useCashRead();
  return useQuery({ ...RETRY, ...options, queryKey: courierCashKeys.accounts, queryFn: () => read(fetchCourierCash) });
}

export function useCashEntries(courierId: number, options: ReadOptions = {}) {
  // A 404 here is an unknown courier, so it says nothing about the cash being kept
  const read = useDispatchRead();
  return useInfiniteQuery({
    ...options,
    queryKey: courierCashKeys.entries(courierId),
    queryFn: ({ pageParam }) => read((api) => fetchCashEntries(api, courierId, pageParam)),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  });
}

// Every open delivery of the branches the person sees, for the "has paid" marks (orders/courierCash.ts cashMark)
export function useOpenDeliveries(options: ReadOptions = {}) {
  const read = useDispatchRead();
  return useQuery({ ...options, queryKey: dispatchKeys.open, queryFn: () => read(readOpenDeliveries) });
}

// --- A movement of cash ---------------------------------------------------------------------------------------------

// One dialog's movement (cashAttempts.ts). `lost`: the movement of this kind nobody knows the outcome of, from this dialog, an
// earlier one, before a reload or from another tab. While it is there the dialog shows it and nothing else, and whatever is asked
// for, it is what goes, with its own key. The answer says which movement it was. A function finds the movement out first (an order
// by its number); that nothing was found is not a lost answer.
export function useCashMove(courierId: number, kind: CashMoveKind, orderUuid?: string) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const open = () => openCashMove(queryClient, api, courierId, kind, orderUuid);
  const [lost, setLost] = useState(open);
  const mutation = useMutation({
    ...AT_ONCE,
    mutationFn: async (asked: CashMove | (() => Promise<CashMove>)) => {
      const move = lost ? lost.move : typeof asked === 'function' ? await asked() : asked;
      return { ...(await sendCashMove(queryClient, api, courierId, move, lost ?? undefined)), move };
    },
    onError: (error) => {
      if (isCourierAppOff(error)) queryClient.setQueryData(dispatchKeys.app, false);
    },
    // Whatever was said, the accounts on screen are read again: after a lost answer they show whether it was written
    onSettled: () => {
      setLost(open());
      return rereadCashNumbers(queryClient);
    },
  });
  return { ...mutation, lost: lost?.move ?? null };
}

const KINDS_OF_AN_ACCOUNT: readonly CashAccountAction[] = ['receive', 'payout', 'shortage', 'charge'];

// The kinds with an unanswered movement: their button stays although the account has nothing left to take, or the movement would
// wait there to be offered in place of the next one
export function useOpenCashMoves(courierId: number): CashAccountAction[] {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const open = () => KINDS_OF_AN_ACCOUNT.filter((kind) => openCashMove(queryClient, api, courierId, kind) !== null).join();
  const kinds = useSyncExternalStore(subscribeCashMoves, open, () => '');
  return KINDS_OF_AN_ACCOUNT.filter((kind) => kinds.split(',').includes(kind));
}

export function useSetCourierCashLimit() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...AT_ONCE,
    // Every press has its own key: the same limit twice does no harm, a repeated key would say "saved" about an older one
    mutationFn: ({ courierId, limit }: { courierId: number; limit: string | null }) => setCourierCashLimit(api, courierId, limit, newIdempotencyKey()),
    onSettled: () => queryClient.invalidateQueries({ queryKey: courierCashKeys.accounts }),
  });
}

// --- The courier's own ----------------------------------------------------------------------------------------------

export function useOwnCash(options: ReadOptions = {}) {
  const read = useCashRead();
  return useInfiniteQuery({
    ...RETRY,
    ...options,
    queryKey: courierCashKeys.own,
    queryFn: ({ pageParam }) => read((api) => fetchOwnCash(api, pageParam)),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.next_cursor ?? undefined,
  });
}

// These two never say that the cash is not kept: a server may count the earnings and not the cash, or the other way round
export function useOwnEarnings(from: string, to: string, options: ReadOptions = {}) {
  const api = useStaffApi();
  return useQuery({ ...RETRY, ...options, queryKey: courierCashKeys.ownEarnings(from, to), queryFn: () => fetchOwnEarnings(api, from, to) });
}

export function useOwnDeliveries(options: ReadOptions = {}) {
  const api = useStaffApi();
  return useQuery({ ...RETRY, ...options, queryKey: courierCashKeys.ownDeliveries, queryFn: () => fetchOwnDeliveries(api) });
}

export { useCashKept };
export { CashMoveUnansweredError, sendCashMove } from './cashAttempts';
