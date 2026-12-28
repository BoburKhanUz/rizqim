import { useRef } from 'react';
import { useMutation, useQueryClient, type QueryClient } from '@tanstack/react-query';
import {
  boardKeys,
  conflictState,
  courierCashKeys,
  decideDelivery,
  deliveryChanges,
  DeliveryChangedError,
  dispatchKeys,
  fetchDeliveries,
  isCashBusy,
  isCourierAppOff,
  isStaleDecision,
  isUnansweredDecision,
  KEY_KEPT_MS,
  newIdempotencyKey,
  staffKeys,
  useStaffApi,
  type Delivery,
  type StaffApi,
} from '@rizqim/staff';

// What a person confirms about a courier's money besides a movement of it (@rizqim/staff hooks/courierCash.ts useCashMove): the
// limit, the pickup without money and lost food. Each is harmless twice: a limit is only set, the other two are held to the
// delivery's version and booked once per delivery.

// --- One confirmation, one booking ----------------------------------------------------------------------------------

// Whether nobody knows if the server booked it: no answer, or a request with the same key that is still being worked on
const isUnanswered = (error: unknown): boolean => isUnansweredDecision(error instanceof DeliveryChangedError ? error.cause : error);

const kept = new WeakMap<QueryClient, Map<string, { key: string; at: number }>>();
const keptIn = (queryClient: QueryClient) => {
  const keys = kept.get(queryClient) ?? new Map<string, { key: string; at: number }>();
  kept.set(queryClient, keys);
  return keys;
};

// A money action with one Idempotency-Key per confirmation. The key stays as long as the same thing is confirmed again after an
// answer that never came, or after `busy`: the server then books it once whatever happened to the first request. `relativeTo` is
// what the person saw when they opened the dialog (the limit, the delivery's version): the same confirmed on another is another one.
// A dialog opened again within a few minutes on the same goes on with the key too. A second press while the first is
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
      const key = own.current.get(name) ?? (before && Date.now() - before.at < KEY_KEPT_MS ? before.key : newIdempotencyKey());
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
        if (!isUnanswered(error) && !isCashBusy(error)) forget();
        throw error;
      }
    },
    onSettled: () => {
      running.current = false;
      for (const queryKey of [courierCashKeys.all, dispatchKeys.all, ...(orders ? [boardKeys.all, staffKeys.orders] : [])]) void queryClient.invalidateQueries({ queryKey });
    },
  });
  const confirm = (input: Input, onSuccess: (answer: Answer) => void) => {
    if (running.current) return;
    running.current = true;
    mutation.mutate(input, { onSuccess });
  };
  return { confirm, pending: mutation.isPending, error: mutation.error };
}

// How a delivery stands now, final or not
async function fetchDeliveryOf(api: StaffApi, orderUuid: string): Promise<Delivery | undefined> {
  const { deliveries } = await fetchDeliveries(api, { order_uuid: orderUuid });
  return deliveries.find((one) => one.order_uuid === orderUuid);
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
  useConfirmed('over-limit', [delivery.uuid, delivery.version], (api, _: null, key) => orSayWhatChanged(api, delivery, () => decideDelivery(api, delivery, { kind: 'pickup', overrideLimit: true }, key)), { orders: true });

export const useFoodLost = (delivery: Delivery) =>
  useConfirmed('lost', [delivery.uuid, delivery.version], (api, note: string, key) => orSayWhatChanged(api, delivery, () => decideDelivery(api, delivery, { kind: 'lost', note }, key)), { orders: true });
