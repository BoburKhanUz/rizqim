import { useMemo } from 'react';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import type { StaffApi } from '../api/client';
import {
  courierAppDoor,
  decideDelivery,
  endCourierShift,
  fetchCourierAppOn,
  fetchCourierIssues,
  fetchDeliveries,
  fetchDispatchSettings,
  fetchLiveCouriers,
  isCourierAppOff,
  resolveCourierIssue,
  saveDispatchSettings,
  type CourierIssue,
  type CourierIssueDecision,
  type DeliveriesQuery,
  type Delivery,
  type DeliveryDecision,
  type DeliveryState,
  type DispatchSettings,
  type DispatchSettingsChange,
  type LiveCourier,
} from '../api/dispatch';
import { cashLimitRefusal, isCashBusy } from '../api/courierCash';
import { newIdempotencyKey } from '../api/idempotency';
import { fetchMyPermissions } from '../api/team';
import { conflictState, deliveryChanges, foodToReturn, isStaleDecision, isUnansweredDecision, mergeDeliveries, OPEN_DELIVERY_STATES, type DeliveryChange, type DeliveryRow } from '../orders/dispatch';
import { boardKeys } from './board';
import { learnCashKept, learnFromCourierApp, setCashKept } from './cashKept';
import { useStaffApi } from './context';
import { staffKeys } from './keys';
import { APP_STALE_MS, isForbidden, useStoreApp, type StoreApp } from './storeApp';

// Phase 7 (K1): the store's couriers for the panel and the Mini App. Everything read lives under ['dispatch'], so one
// real-time event or one decision re-reads what is on screen.

export const dispatchKeys = {
  all: ['dispatch'] as const,
  couriers: ['dispatch', 'couriers'] as const,
  deliveries: ['dispatch', 'deliveries'] as const,
  list: (state: DeliveryState | null, branchId: number | null) => ['dispatch', 'deliveries', 'list', state, branchId] as const,
  // Every open delivery, whatever the branch (hooks/courierCash.ts)
  open: ['dispatch', 'deliveries', 'open'] as const,
  held: (branchId: number | null) => ['dispatch', 'deliveries', 'held', branchId] as const,
  ofOrder: (orderUuid: string) => ['dispatch', 'deliveries', 'order', orderUuid] as const,
  issues: (resolved: boolean) => ['dispatch', 'issues', resolved] as const,
  settings: ['dispatch', 'settings'] as const,
  // Not under ['dispatch']: a change of a delivery says nothing about the store using the app
  app: ['courier-app'] as const,
};

// --- Whether the store uses the courier app -------------------------------------------------------------------------

export type CourierApp = StoreApp;

// For somebody whose permissions the screen has not loaded: the server says that a store does not use the app before it looks
// at permissions, so one question is enough there. Only when it refuses the person are their permissions read, for the part
// they may use; without one the app is off to them.
async function fetchCourierAppFor(api: StaffApi, queryClient: QueryClient): Promise<boolean> {
  try {
    return await fetchCourierAppOn(api, 'couriers', (kept) => setCashKept(queryClient, kept));
  } catch (error) {
    if (!isForbidden(error)) throw error;
    const { permissions } = await queryClient.fetchQuery({ queryKey: staffKeys.permissions, queryFn: () => fetchMyPermissions(api), staleTime: APP_STALE_MS });
    const door = courierAppDoor(permissions);
    if (door === 'couriers') throw error;
    return door !== null && (await fetchCourierAppOn(api, door, (kept) => setCashKept(queryClient, kept)));
  }
}

// A person none of whose permissions opens the courier app is never asked for, and to them it is off. `permissions` null: not
// known on this screen.
export function useCourierApp(permissions: readonly string[] | null, options: { enabled?: boolean } = {}): CourierApp {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const door = permissions && courierAppDoor(permissions);
  return useStoreApp({
    queryKey: dispatchKeys.app,
    ask: async () => {
      const on = await (door ? fetchCourierAppOn(api, door, (kept) => setCashKept(queryClient, kept)) : fetchCourierAppFor(api, queryClient));
      learnFromCourierApp(queryClient, on);
      return on;
    },
    closed: permissions !== null && door === null,
    enabled: options.enabled,
  });
}

// A /dispatch read; when it says the app was switched off meanwhile, everybody who asked useCourierApp learns it
export function useDispatchRead() {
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

export interface ReadOptions {
  enabled?: boolean;
  refetchInterval?: number | false;
  // false: a failure is shown at once, not tried again first
  retry?: false;
}

// `onlyTracked`: asked again only while the store follows its couriers (K3), for a screen that shows nothing but their contact
export function useLiveCouriers({ onlyTracked = false, refetchInterval, ...options }: ReadOptions & { onlyTracked?: boolean } = {}) {
  const read = useDispatchRead();
  const queryClient = useQueryClient();
  const tracked = (live: readonly LiveCourier[] | undefined) => live === undefined || live.some((one) => one.last_seen_s !== null || one.mock_location === true);
  return useQuery({
    ...options,
    refetchInterval: onlyTracked ? (query) => (tracked(query.state.data) ? (refetchInterval ?? false) : false) : refetchInterval,
    queryKey: dispatchKeys.couriers,
    queryFn: async () => {
      const live = await read(fetchLiveCouriers);
      learnCashKept(queryClient, live);
      return live;
    },
  });
}

const MAX_PAGES = 5;

// Every page of a list, up to MAX_PAGES (250 deliveries); `truncated`: there are more
async function readPages(api: StaffApi, query: DeliveriesQuery, stop: (deliveries: Delivery[]) => boolean = () => false): Promise<{ deliveries: Delivery[]; truncated: boolean }> {
  const all: Delivery[] = [];
  let cursor: string | null = null;
  for (let page = 0; page < MAX_PAGES; page++) {
    const answer: Awaited<ReturnType<typeof fetchDeliveries>> = await fetchDeliveries(api, { ...query, ...(cursor ? { cursor } : {}) });
    all.push(...answer.deliveries);
    cursor = answer.nextCursor;
    if (cursor === null || stop(all)) return { deliveries: all, truncated: false };
  }
  return { deliveries: all, truncated: true };
}

export const readOpenDeliveries = async (api: StaffApi): Promise<Delivery[]> => (await readPages(api, {})).deliveries;

// The deliveries of a branch (null: all) in one state (null: every open one), held food first
export function useDeliveryBoard(filter: { state: DeliveryState | null; branchId: number | null }, options: ReadOptions = {}) {
  const read = useDispatchRead();
  const { state, branchId } = filter;
  const branch = branchId === null ? {} : { branch_id: branchId };
  const list = useInfiniteQuery({
    ...options,
    queryKey: dispatchKeys.list(state, branchId),
    queryFn: ({ pageParam }) => read((api) => fetchDeliveries(api, { ...branch, ...(state ? { state } : {}), ...(pageParam ? { cursor: pageParam } : {}) })),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  });
  const held = useQuery({ ...options, queryKey: dispatchKeys.held(branchId), queryFn: () => read((api) => readPages(api, { ...branch, held: true })) });
  const rows = useMemo<DeliveryRow[] | undefined>(
    () => (list.data && held.data ? mergeDeliveries(held.data.deliveries, list.data.pages.flatMap((page) => page.deliveries), state) : undefined),
    [list.data, held.data, state],
  );
  return {
    rows,
    // More food is out than was read: some of it is missing at the top
    heldTruncated: held.data?.truncated === true,
    error: rows === undefined ? (list.error ?? held.error) : null,
    // What is on screen may be old: the last read did not succeed
    stale: rows !== undefined && (list.isError || held.isError),
    fetching: list.isFetching || held.isFetching,
    hasMore: list.hasNextPage,
    loadingMore: list.isFetchingNextPage,
    loadMore: () => void list.fetchNextPage(),
    refetch: () => void Promise.all([list.refetch(), held.refetch()]),
  };
}

// The delivery of one order; null when it has none that is open or whose food is out. The list is asked for that order; a
// server that does not know the filter yet answers all of them, and then it is looked for among them. `orderOver`: nothing
// more can come of the order, so once nothing is left of its delivery it is not asked about again.
export function useOrderDelivery(orderUuid: string, { orderOver = false, refetchInterval, ...options }: ReadOptions & { orderOver?: boolean } = {}) {
  const read = useDispatchRead();
  return useQuery({
    ...options,
    refetchInterval: (query) => (orderOver && query.state.data === null ? false : (refetchInterval ?? false)),
    queryKey: dispatchKeys.ofOrder(orderUuid),
    queryFn: () =>
      read(async (api): Promise<DeliveryRow | null> => {
        const its = (delivery: Delivery) => delivery.order_uuid === orderUuid;
        const found = (deliveries: Delivery[]) => deliveries.some(its);
        const [held, listed] = await Promise.all([readPages(api, { held: true, order_uuid: orderUuid }, found), readPages(api, { order_uuid: orderUuid }, found)]);
        const [row] = mergeDeliveries(held.deliveries.filter(its), listed.deliveries.filter(its));
        if (!row && (held.truncated || listed.truncated)) throw new Error('The delivery is not among the ones that could be read');
        return row && (OPEN_DELIVERY_STATES.includes(row.state) || foodToReturn(row)) ? row : null;
      }),
  });
}

export function useCourierIssues(resolved: boolean, options: ReadOptions = {}) {
  const read = useDispatchRead();
  return useInfiniteQuery({
    ...options,
    queryKey: dispatchKeys.issues(resolved),
    queryFn: ({ pageParam }) => read((api) => fetchCourierIssues(api, resolved, pageParam)),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.nextCursor ?? undefined,
  });
}

export function useDispatchSettings(options: ReadOptions = {}) {
  const read = useDispatchRead();
  return useQuery({ ...options, queryKey: dispatchKeys.settings, queryFn: () => read(fetchDispatchSettings) });
}

// --- Writes ---------------------------------------------------------------------------------------------------------

// One Idempotency-Key per intended action: kept while nobody knows whether the server carried it out, so pressing again
// (also in a dialog opened anew) repeats the same request instead of making a second one. The server answers a repeated key
// with its first success and does nothing, so the intent names what it is relative to: the version of a delivery, the list
// of couriers that was on the screen. Not for ever either.
export const KEY_KEPT_MS = 5 * 60_000;
const pendingKeys = new WeakMap<QueryClient, Map<string, { key: string; at: number }>>();

export async function withActionKey<T>(queryClient: QueryClient, intent: unknown, send: (key: string) => Promise<T>): Promise<T> {
  const keys = pendingKeys.get(queryClient) ?? new Map<string, { key: string; at: number }>();
  pendingKeys.set(queryClient, keys);
  const name = JSON.stringify(intent);
  const kept = keys.get(name);
  const { key } = kept && Date.now() - kept.at < KEY_KEPT_MS ? kept : { key: newIdempotencyKey() };
  keys.set(name, { key, at: Date.now() });
  try {
    const answer = await send(key);
    keys.delete(name);
    return answer;
  } catch (error) {
    // `busy` (K2: the courier's account is held by another action): nothing was done, and the same key goes again
    if (!isUnansweredDecision(error) && !isCashBusy(error)) keys.delete(name);
    throw error;
  }
}

// Without a connection a decision fails at once, with the words to press again: held back until the connection returns (the
// default) it would be made on a screen nobody is looking at any more
export const AT_ONCE = { networkMode: 'always' } as const;

// The delivery was not as the screen showed it: nothing was done, the lists are read again and `changes` says what is
// different now. `cause` is the server's own refusal.
export class DeliveryChangedError extends Error {
  readonly changes: DeliveryChange[];

  constructor(cause: unknown, changes: DeliveryChange[]) {
    super(cause instanceof Error ? cause.message : 'The delivery changed', { cause });
    this.name = 'DeliveryChangedError';
    this.changes = changes;
  }
}

const refresh = (queryClient: QueryClient) =>
  Promise.all([dispatchKeys.all, boardKeys.all, staffKeys.orders, ['courier-cash']].map((queryKey) => queryClient.invalidateQueries({ queryKey })));

// The newest copy of a delivery any screen holds
function cachedDelivery(queryClient: QueryClient, uuid: string): Delivery | undefined {
  const found: Delivery[] = [];
  const look = (value: unknown): void => {
    if (Array.isArray(value)) value.forEach(look);
    else if (typeof value === 'object' && value !== null) {
      if ('uuid' in value && 'version' in value) {
        if (value.uuid === uuid) found.push(value as Delivery);
      } else if ('pages' in value) look(value.pages);
      else if ('deliveries' in value) look(value.deliveries);
    }
  };
  // Only what is on screen was read again after the refusal
  for (const query of queryClient.getQueryCache().findAll({ queryKey: dispatchKeys.deliveries, type: 'active' })) look(query.state.data);
  return found.sort((a, b) => b.version - a.version)[0];
}

export interface DeliveryDecisionRequest {
  delivery: Delivery;
  decision: DeliveryDecision;
}

export function useDeliveryDecision() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...AT_ONCE,
    mutationFn: async ({ delivery, decision }: DeliveryDecisionRequest) => {
      try {
        const answer = await withActionKey(queryClient, ['delivery', delivery.uuid, delivery.version, decision], (key) => decideDelivery(api, delivery, decision, key));
        await refresh(queryClient);
        return answer;
      } catch (error) {
        if (isCourierAppOff(error)) queryClient.setQueryData(dispatchKeys.app, false);
        if (cashLimitRefusal(error)) setCashKept(queryClient, true);
        if (!isUnansweredDecision(error)) await refresh(queryClient);
        if (!isStaleDecision(error)) throw error;
        throw new DeliveryChangedError(error, deliveryChanges(delivery, cachedDelivery(queryClient, delivery.uuid), conflictState(error)));
      }
    },
  });
}

export function useEndCourierShift() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...AT_ONCE,
    // Relative to the couriers as last read: whoever is on shift in a newer list has started another one since
    mutationFn: (courierId: number) =>
      withActionKey(queryClient, ['shift-end', courierId, queryClient.getQueryState(dispatchKeys.couriers)?.dataUpdatedAt ?? 0], (key) => endCourierShift(api, courierId, key)),
    onSettled: () => refresh(queryClient),
  });
}

export function useResolveCourierIssue() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...AT_ONCE,
    mutationFn: ({ issue, decision, note }: { issue: Pick<CourierIssue, 'uuid'>; decision: CourierIssueDecision; note?: string }) =>
      withActionKey(queryClient, ['issue', issue.uuid, decision, note ?? ''], (key) => resolveCourierIssue(api, issue.uuid, decision, note, key)),
    onSettled: () => refresh(queryClient),
  });
}

export function useSaveDispatchSettings() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    ...AT_ONCE,
    // Every press has its own key: setting the same values twice does no harm, while a repeated key would say "saved" about
    // settings somebody has changed since
    mutationFn: (change: DispatchSettingsChange) => saveDispatchSettings(api, change, newIdempotencyKey()),
    onSuccess: (settings: DispatchSettings) => queryClient.setQueryData(dispatchKeys.settings, settings),
    // Nobody knows whether it was saved: the screen reads it
    onError: (error) => {
      if (isUnansweredDecision(error)) void queryClient.invalidateQueries({ queryKey: dispatchKeys.settings });
    },
  });
}
