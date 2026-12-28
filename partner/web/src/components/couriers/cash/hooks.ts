import { useRef } from 'react';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import {
  boardKeys,
  conflictState,
  deliveryChanges,
  DeliveryChangedError,
  dispatchKeys,
  isCourierAppOff,
  isStaffApiError,
  isStaleDecision,
  isUnansweredDecision,
  newIdempotencyKey,
  staffKeys,
  useStaffApi,
  type Delivery,
  type StaffApi,
} from '@rizqim/staff';
import { fetchCashAccounts, fetchCashEntries, fetchDeliveryOf, foodLost, pickupOverLimit } from './api';

// Under ['dispatch']: a real-time event or a decision about a delivery re-reads the money on screen too
export const cashKeys = {
  accounts: ['dispatch', 'cash', 'accounts'] as const,
  entries: (courierId: number) => ['dispatch', 'cash', 'entries', courierId] as const,
};

function useCashRead() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return async <T>(read: (api: StaffApi) => Promise<T>): Promise<T> => {
    try {
      return await read(api);
    } catch (error) {
      if (isCourierAppOff(error)) queryClient.setQueryData(dispatchKeys.app, false);
      throw error;
    }
  };
}

export function useCashAccounts(options: { refetchInterval?: number | false } = {}) {
  const read = useCashRead();
  return useQuery({ ...options, queryKey: cashKeys.accounts, queryFn: () => read(fetchCashAccounts) });
}

export function useCashEntries(courierId: number) {
  const read = useCashRead();
  return useInfiniteQuery({
    queryKey: cashKeys.entries(courierId),
    queryFn: ({ pageParam }) => read((api) => fetchCashEntries(api, courierId, pageParam)),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  });
}

// --- One confirmation, one booking ----------------------------------------------------------------------------------

// Whether nobody knows if the server booked it: no answer, or a request with the same key that is still being worked on
export const isUnanswered = (error: unknown): boolean => isUnansweredDecision(error instanceof DeliveryChangedError ? error.cause : error) && !(isStaffApiError(error) && error.reason === 'not_implemented');
// The server booked nothing and asks for the same request again, with the same key (`busy`)
const isBusy = (error: unknown): boolean => isStaffApiError(error) && error.reason === 'busy';

const KEPT_MS = 5 * 60_000;
const kept = new WeakMap<QueryClient, Map<string, { key: string; at: number }>>();
const keptIn = (queryClient: QueryClient) => {
  const keys = kept.get(queryClient) ?? new Map<string, { key: string; at: number }>();
  kept.set(queryClient, keys);
  return keys;
};

// A money action with one Idempotency-Key per confirmation. The key stays as long as the same thing is confirmed again after an
// answer that never came, or after `busy`: the server then books it once whatever happened to the first request. `relativeTo` is
// what the person saw when they opened the dialog (the balance): the same amount confirmed on another balance is another booking.
// A dialog opened again within a few minutes on the same balance goes on with the key too. A second press while the first is
// under way does nothing.
export function useConfirmed<Input, Answer>(kind: string, relativeTo: unknown, send: (api: StaffApi, input: Input, key: string) => Promise<Answer>, { orders = false }: { orders?: boolean } = {}) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const own = useRef(new Map<string, string>());
  const running = useRef(false);
  const mutation = useMutation({
    // Without a connection it fails at once: held back, it would be booked later on a screen nobody looks at
    networkMode: 'always',
    mutationFn: async (input: Input) => {
      const shared = keptIn(queryClient);
      const name = JSON.stringify([kind, relativeTo, input]);
      const before = shared.get(name);
      const key = own.current.get(name) ?? (before && Date.now() - before.at < KEPT_MS ? before.key : newIdempotencyKey());
      own.current.set(name, key);
      shared.set(name, { key, at: Date.now() });
      const forget = () => {
        own.current.delete(name);
        shared.delete(name);
      };
      try {
        const answer = await send(api, input, key);
        forget();
        return answer;
      } catch (error) {
        if (isCourierAppOff(error)) queryClient.setQueryData(dispatchKeys.app, false);
        if (!isUnanswered(error) && !isBusy(error)) forget();
        throw error;
      }
    },
    onSettled: () => {
      running.current = false;
      for (const queryKey of orders ? [dispatchKeys.all, boardKeys.all, staffKeys.orders] : [dispatchKeys.all]) void queryClient.invalidateQueries({ queryKey });
    },
  });
  const confirm = (input: Input, onSuccess: (answer: Answer) => void) => {
    if (running.current) return;
    running.current = true;
    mutation.mutate(input, { onSuccess });
  };
  return { confirm, pending: mutation.isPending, error: mutation.error };
}

// A decision made on an old screen does nothing: what is different now is read, as for the other decisions about a delivery
async function orSayWhatChanged<T>(api: StaffApi, delivery: Delivery, work: () => Promise<T>): Promise<T> {
  try {
    return await work();
  } catch (error) {
    if (!isStaleDecision(error)) throw error;
    const now = await fetchDeliveryOf(api, delivery.order_uuid).catch(() => undefined);
    throw new DeliveryChangedError(error, deliveryChanges(delivery, now, conflictState(error)));
  }
}

export const usePickupOverLimit = (delivery: Delivery) =>
  useConfirmed('over-limit', [delivery.uuid, delivery.version], (api, _: null, key) => orSayWhatChanged(api, delivery, () => pickupOverLimit(api, delivery, key)), { orders: true });

export const useFoodLost = (delivery: Delivery) =>
  useConfirmed('lost', [delivery.uuid, delivery.version], (api, note: string, key) => orSayWhatChanged(api, delivery, () => foodLost(api, delivery, note, key)), { orders: true });
