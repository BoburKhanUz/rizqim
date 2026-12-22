import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import {
  addPosRound,
  fetchPosBootstrap,
  fetchPosCatalog,
  fetchPosFloor,
  fetchPosOrder,
  fetchPosOrderBills,
  fetchPosOrders,
  markPosItemServed,
  markPosOrderServed,
  openPosOrder,
  posProblemOf,
  removeUnsentPosItem,
  requestPosBill,
  sendPosItems,
  setPosGuests,
  type OpenPosOrderInput,
  type PosBootstrap,
  type PosCatalog,
  type PosChannel,
  type PosFloor,
  type PosOrder,
  type PosOrderBills,
  type PosOrderRow,
  type PosOrdersQuery,
  type PosRoundInput,
} from '../api/posOrders';
import { useStaffApi } from './context';
import type { MutationExtras, QueryExtras } from './orders';

// Wave U-2: the waiter's browser screens (api/posOrders.ts). The keys are prefixes: ['pos-hall'] reaches everything,
// ['pos-hall', 'floor'] every floor, ['pos-hall', 'orders'] every list, ['pos-hall', 'order', uuid] one order with
// its bills under ['pos-hall', 'order', uuid, 'bills'].
export const posOrderKeys = {
  all: ['pos-hall'] as const,
  bootstrap: (branchId?: number) => ['pos-hall', 'bootstrap', branchId ?? null] as const,
  catalog: (branchId?: number, channel: PosChannel = 'pos_hall') => ['pos-hall', 'catalog', branchId ?? null, channel] as const,
  allCatalogs: ['pos-hall', 'catalog'] as const,
  floor: (branchId?: number) => ['pos-hall', 'floor', branchId ?? null] as const,
  allFloors: ['pos-hall', 'floor'] as const,
  lists: ['pos-hall', 'orders'] as const,
  list: (query: PosOrdersQuery = {}) => ['pos-hall', 'orders', query.branchId ?? null, query.scope ?? 'open'] as const,
  order: (uuid: string) => ['pos-hall', 'order', uuid] as const,
  bills: (uuid: string) => ['pos-hall', 'order', uuid, 'bills'] as const,
};

// --- Reads ----------------------------------------------------------------------------------------------------------

// The branch, the signed-in person and the branch's modules. Changes rarely: read once per visit.
export function usePosBootstrap(branchId?: number, options: QueryExtras<PosBootstrap> = {}) {
  const api = useStaffApi();
  return useQuery({ staleTime: 5 * 60_000, ...options, queryKey: posOrderKeys.bootstrap(branchId), queryFn: () => fetchPosBootstrap(api, branchId) });
}

// The menu. The stop-list and the kazan remainder change during service: the screen reads it again on
// `menu.availability_changed` (refreshPosMenu) and when the add-items sheet opens.
export function usePosCatalog(query: { branchId?: number; channel?: PosChannel } = {}, options: QueryExtras<PosCatalog> = {}) {
  const api = useStaffApi();
  return useQuery({ staleTime: 30_000, ...options, queryKey: posOrderKeys.catalog(query.branchId, query.channel), queryFn: () => fetchPosCatalog(api, query) });
}

// The floor map with each place's orders. Real-time events refresh it (refreshPosHall); pass `refetchInterval` for the
// polling fallback.
export function usePosFloor(branchId?: number, options: QueryExtras<PosFloor> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: posOrderKeys.floor(branchId), queryFn: () => fetchPosFloor(api, branchId) });
}

export function usePosOrders(query: PosOrdersQuery = {}, options: QueryExtras<PosOrderRow[]> = {}) {
  const api = useStaffApi();
  return useQuery({ ...options, queryKey: posOrderKeys.list(query), queryFn: () => fetchPosOrders(api, query) });
}

// One order; null: nothing is read (no order chosen yet)
export function usePosOrder(uuid: string | null, options: QueryExtras<PosOrder> = {}) {
  const api = useStaffApi();
  return useQuery({
    ...options,
    enabled: uuid !== null && options.enabled !== false,
    queryKey: posOrderKeys.order(uuid ?? ''),
    queryFn: () => fetchPosOrder(api, uuid as string),
  });
}

// The bill view of an order (read only)
export function usePosOrderBills(uuid: string | null, options: QueryExtras<PosOrderBills> = {}) {
  const api = useStaffApi();
  return useQuery({
    ...options,
    enabled: uuid !== null && options.enabled !== false,
    queryKey: posOrderKeys.bills(uuid ?? ''),
    queryFn: () => fetchPosOrderBills(api, uuid as string),
  });
}

// --- Refreshing from real-time events and polling --------------------------------------------------------------------

// An order changed somewhere (order.items_changed, order.status_changed, order.bill_requested, bill.* ...): the floor,
// the lists and, when the event names it, that order with its bills are read again. Without a uuid: every order too.
export function refreshPosHall(queryClient: QueryClient, orderUuid?: string): void {
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.allFloors });
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.lists });
  void queryClient.invalidateQueries({ queryKey: orderUuid === undefined ? [...posOrderKeys.all, 'order'] : posOrderKeys.order(orderUuid) });
}

// The stop-list or a kazan changed (menu.availability_changed), or the bootstrap's menu_version moved
export function refreshPosMenu(queryClient: QueryClient): void {
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.allCatalogs });
}

// --- Changes --------------------------------------------------------------------------------------------------------

// The answer of a change is the whole order: it goes into the cache unless the cache already holds a newer version
// (a real-time refresh that overtook the answer), and what lists the order is read again.
function storeOrder(queryClient: QueryClient, order: PosOrder): void {
  queryClient.setQueryData<PosOrder>(posOrderKeys.order(order.uuid), (cached) => (cached && cached.version > order.version ? cached : order));
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.bills(order.uuid) });
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.allFloors });
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.lists });
}

// A refusal that means "what the screen shows is out of date" (a version conflict, a paid bill, an order that is gone
// or became another waiter's): everything about the order is read again, then the caller shows posProblemOf(err).message.
function reloadIfStale(queryClient: QueryClient, err: unknown, orderUuid: string | null): void {
  if (!posProblemOf(err).reload) return;
  if (orderUuid !== null) void queryClient.invalidateQueries({ queryKey: posOrderKeys.order(orderUuid) });
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.allFloors });
  void queryClient.invalidateQueries({ queryKey: posOrderKeys.lists });
}

function usePosMutation<TVariables>(
  mutationFn: (variables: TVariables) => Promise<PosOrder>,
  orderUuidOf: (variables: TVariables) => string | null,
  options: MutationExtras<PosOrder, TVariables>,
) {
  const queryClient = useQueryClient();
  return useMutation({
    // Never paused and sent later: without a connection a change fails at once ("Aloqa yo'q"), and the person repeats
    // it, which sends the same request again (api/posOrders.ts). Nothing is queued in the browser.
    networkMode: 'always',
    retry: false,
    ...options,
    mutationFn,
    onSuccess: (...args) => {
      storeOrder(queryClient, args[0]);
      return options.onSuccess?.(...args);
    },
    onError: (...args) => {
      reloadIfStale(queryClient, args[0], orderUuidOf(args[1]));
      return options.onError?.(...args);
    },
  });
}

// Open an order at a place; `data` is the new order (go to its screen with `data.uuid`)
export function useOpenPosOrder(options: MutationExtras<PosOrder, OpenPosOrderInput> = {}) {
  const api = useStaffApi();
  return usePosMutation((input: OpenPosOrderInput) => openPosOrder(api, input), () => null, options);
}

export type PosRoundChange = PosRoundInput & { uuid: string };

// Add lines: "Hozir yuborish" (default) or "Ushlab turish" (`hold: true`)
export function useAddPosRound(options: MutationExtras<PosOrder, PosRoundChange> = {}) {
  const api = useStaffApi();
  return usePosMutation(({ uuid, ...input }: PosRoundChange) => addPosRound(api, uuid, input), (change) => change.uuid, options);
}

export interface PosSendChange {
  uuid: string;
  version: number;
  // Held lines go only when named
  itemIds?: number[];
}

export function useSendPosItems(options: MutationExtras<PosOrder, PosSendChange> = {}) {
  const api = useStaffApi();
  return usePosMutation(({ uuid, ...input }: PosSendChange) => sendPosItems(api, uuid, input), (change) => change.uuid, options);
}

export interface PosItemChange {
  uuid: string;
  version: number;
  itemId: number;
}

// "Berildi" for one line
export function useMarkPosItemServed(options: MutationExtras<PosOrder, PosItemChange> = {}) {
  const api = useStaffApi();
  return usePosMutation(({ uuid, ...input }: PosItemChange) => markPosItemServed(api, uuid, input), (change) => change.uuid, options);
}

// "Hammasini berdim": the variable is the order as the screen holds it
export function useMarkPosOrderServed(options: MutationExtras<PosOrder, PosOrder> = {}) {
  const api = useStaffApi();
  return usePosMutation((order: PosOrder) => markPosOrderServed(api, order), (order) => order.uuid, options);
}

// Take off a line that has not gone to the kitchen
export function useRemoveUnsentPosItem(options: MutationExtras<PosOrder, PosItemChange> = {}) {
  const api = useStaffApi();
  return usePosMutation(({ uuid, ...input }: PosItemChange) => removeUnsentPosItem(api, uuid, input), (change) => change.uuid, options);
}

export interface PosGuestsChange {
  uuid: string;
  version: number;
  guestsCount: number;
}

export function useSetPosGuests(options: MutationExtras<PosOrder, PosGuestsChange> = {}) {
  const api = useStaffApi();
  return usePosMutation(({ uuid, ...input }: PosGuestsChange) => setPosGuests(api, uuid, input), (change) => change.uuid, options);
}

// "Schyot so'rash"
export function useRequestPosBill(options: MutationExtras<PosOrder, { uuid: string; version: number }> = {}) {
  const api = useStaffApi();
  return usePosMutation(({ uuid, version }: { uuid: string; version: number }) => requestPosBill(api, uuid, { version }), (change) => change.uuid, options);
}
