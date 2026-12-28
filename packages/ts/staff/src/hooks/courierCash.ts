import { useMutation, useInfiniteQuery, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import type { StaffApi } from '../api/client';
import {
  fetchCashEntries,
  fetchCourierCash,
  fetchOwnCash,
  fetchOwnDeliveries,
  fetchOwnEarnings,
  isCashBusy,
  isCourierCashOff,
  moveCourierCash,
  setCourierCashLimit,
  type CashMove,
  type CashMoveAnswer,
  type CashMoveKind,
} from '../api/courierCash';
import { newIdempotencyKey } from '../api/idempotency';
import { isUnansweredDecision } from '../orders/dispatch';
import { cashKeptKey, setCashKept, useCashKept } from './cashKept';
import { useStaffApi } from './context';
import { AT_ONCE, dispatchKeys, KEY_KEPT_MS, readOpenDeliveries, useDispatchRead, type ReadOptions } from './dispatch';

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

// A read of a cash route: its answer says whether the server keeps the cash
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
  const api = useStaffApi();
  return useInfiniteQuery({
    ...options,
    queryKey: courierCashKeys.entries(courierId),
    queryFn: ({ pageParam }) => fetchCashEntries(api, courierId, pageParam),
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

// Money changes hands once, however often the button is pressed. Per courier and kind of movement one attempt is remembered
// (not per dialog: closing and opening one forgets nothing):
//   - pressed again while it runs: the same promise, no second request;
//   - no answer came (nobody knows whether it was written): the same movement goes again with the same key, and another amount
//     is not taken until the first is answered (`unanswered`: the dialog shows it and locks its fields);
//   - `busy`: nothing was written; the same movement keeps its key, another one is free to go;
//   - answered: forgotten, so the same amount a second time is a second movement.
interface Attempt {
  move: CashMove;
  key: string;
  at: number;
  open: boolean;
  running: Promise<CashMoveAnswer> | null;
}
const attempts = new WeakMap<QueryClient, Map<string, Attempt>>();

const slotOf = (courierId: number, kind: CashMoveKind, orderUuid?: string) => [courierId, kind, orderUuid ?? ''].join(':');
const isSame = (a: CashMove, b: CashMove) => JSON.stringify(Object.entries(a).sort()) === JSON.stringify(Object.entries(b).sort());

function attemptsOf(queryClient: QueryClient): Map<string, Attempt> {
  const known = attempts.get(queryClient) ?? new Map<string, Attempt>();
  attempts.set(queryClient, known);
  return known;
}

function lastAttempt(queryClient: QueryClient, slot: string): Attempt | undefined {
  const last = attemptsOf(queryClient).get(slot);
  return last && (last.running !== null || Date.now() - last.at < KEY_KEPT_MS) ? last : undefined;
}

// Another movement was asked for while nobody knows what became of `move`: it has to be answered first
export class CashMoveUnansweredError extends Error {
  readonly move: CashMove;

  constructor(move: CashMove) {
    super('An earlier movement of this cash has not been answered');
    this.name = 'CashMoveUnansweredError';
    this.move = move;
  }
}

export async function sendCashMove(queryClient: QueryClient, api: StaffApi, courierId: number, move: CashMove): Promise<CashMoveAnswer> {
  const known = attemptsOf(queryClient);
  const slot = slotOf(courierId, move.kind, 'orderUuid' in move ? move.orderUuid : undefined);
  const last = lastAttempt(queryClient, slot);
  const again = last !== undefined && isSame(last.move, move);
  if (last?.running && again) return last.running;
  if (last?.open && !again) throw new CashMoveUnansweredError(last.move);

  const attempt: Attempt = { move, key: again ? last.key : newIdempotencyKey(), at: Date.now(), open: true, running: null };
  known.set(slot, attempt);
  const send = async () => {
    try {
      const answer = await moveCourierCash(api, courierId, move, attempt.key);
      known.delete(slot);
      return answer;
    } catch (error) {
      if (isCashBusy(error)) attempt.open = false;
      else if (!isUnansweredDecision(error)) known.delete(slot);
      throw error;
    } finally {
      attempt.running = null;
      attempt.at = Date.now();
    }
  };
  attempt.running = send();
  return attempt.running;
}

export function useCashMove(courierId: number) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const mutation = useMutation({
    ...AT_ONCE,
    mutationFn: (move: CashMove) => sendCashMove(queryClient, api, courierId, move),
    // Whatever was said, the accounts on screen are read again: after a lost answer they show whether it was written
    onSettled: () => rereadCashNumbers(queryClient),
  });
  return {
    ...mutation,
    // The movement nobody knows the outcome of, for a dialog that opens: it is offered again as it was
    unanswered: (kind: CashMoveKind, orderUuid?: string): CashMove | null => {
      const last = lastAttempt(queryClient, slotOf(courierId, kind, orderUuid));
      return last?.open ? last.move : null;
    },
  };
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
