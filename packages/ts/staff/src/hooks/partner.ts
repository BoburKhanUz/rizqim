import { useCallback, useEffect, useMemo, useRef } from 'react';
import { skipToken, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { getApiErrorStatus } from '../api/errors';
import { ackOrderAlert, fetchOrderAlerts, fetchPartnerAppOn, fetchPartnerBranches, isPartnerAppOff, type OrderAlert, type PartnerBranch } from '../api/partner';
import { refetchOrders } from '../orders/cache';
import { isPosChannel } from '../orders/status';
import { boardKeys } from './board';
import { useStaffApi } from './context';
import { isForbidden, useStoreApp, type StoreApp } from './storeApp';

// Phase 8 (H1-W): "Ko'rdim" on the order cards of the panel and the Mini App, and the branches where no phone is ready.
//
// Nothing here has a timer. The board already reads its orders anew (its events, its polling, a person's own action), and
// `updatedAt`, the time of what it holds, is what these reads follow. A store without the partner app is asked one question
// (usePartnerApp), and only when there is something the answer would change.

export const partnerKeys = {
  // Each its own root: what the board invalidates (['staff-orders']) does not read these a second time
  app: ['partner-app'] as const,
  alerts: ['order-alerts'] as const,
  alertsOf: (branchId: number | null) => ['order-alerts', branchId] as const,
  // What was pressed on this device, by order, for every screen that shows the order
  pressed: ['order-alerts-pressed'] as const,
  branches: ['partner-branches'] as const,
};

// --- Whether the store uses the partner app -------------------------------------------------------------------------

// `permissions` null: not known on this screen, the server says it
export function usePartnerApp(permissions: readonly string[] | null, options: { enabled?: boolean } = {}): StoreApp {
  const api = useStaffApi();
  return useStoreApp({
    queryKey: partnerKeys.app,
    ask: () => fetchPartnerAppOn(api),
    closed: permissions !== null && !permissions.includes('orders.manage'),
    enabled: options.enabled,
  });
}

// `read` each time the board was read anew, but not the first time: the query reads by itself when it starts
function useFollowBoard(active: boolean, updatedAt: number, read: () => void): void {
  const followed = useRef<number | null>(null);
  useEffect(() => {
    const before = followed.current;
    followed.current = active ? updatedAt : null;
    if (active && before !== null && before !== updatedAt) read();
  }, [active, updatedAt, read]);
}

// Only the board says when to read again
const NOT_BY_ITSELF = { refetchOnWindowFocus: false, refetchOnReconnect: false } as const;

// --- "Ko'rdim" ------------------------------------------------------------------------------------------------------

export interface SeenOrder {
  uuid: string;
  status: string;
  payment_status: string | null;
  channel: string | null;
}

export interface SeenAlert {
  alert: OrderAlert;
  // waiting: nobody has said they saw it; unanswered: pressed, but no answer came, so nobody knows; seen: `by` was first
  // (null: no person named); changed: the order was cancelled or moved meanwhile, there is nothing to mark
  state: 'waiting' | 'sending' | 'unanswered' | 'seen' | 'changed';
  by: string | null;
}

export interface SeenAlerts {
  // What the card of this order says; null: nothing
  of: (order: SeenOrder) => SeenAlert | null;
  see: (alert: OrderAlert) => Promise<void>;
}

type Pressed = Readonly<Record<string, SeenAlert>>;
const NONE: Pressed = {};
const NO_ALERTS: readonly OrderAlert[] = [];

// An order somebody has to have seen was accepted by itself because it was paid online; from the next step on somebody has
const mayWait = (order: SeenOrder): boolean => order.status === 'accepted' && order.payment_status === 'paid' && !isPosChannel(order.channel);

export interface SeenBoard {
  orders: readonly SeenOrder[];
  // When the orders were read last (the query's dataUpdatedAt)
  updatedAt: number;
  // The branch on the screen; null: every branch of the person
  branchId?: number | null;
  permissions: readonly string[] | null;
}

export function useSeenAlerts({ orders, updatedAt, branchId = null, permissions }: SeenBoard): SeenAlerts {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const some = orders.some(mayWait);
  const on = usePartnerApp(permissions, { enabled: some }).on === true;
  const active = some && on;
  const alerts = useQuery({
    ...NOT_BY_ITSELF,
    queryKey: partnerKeys.alertsOf(branchId),
    queryFn: async () => {
      try {
        return await fetchOrderAlerts(api, branchId);
      } catch (error) {
        if (isForbidden(error)) queryClient.setQueryData(partnerKeys.app, false);
        throw error;
      }
    },
    enabled: active,
    staleTime: 0,
  });
  useFollowBoard(
    active,
    updatedAt,
    useCallback(() => void rereadAlerts(queryClient), [queryClient]),
  );

  const { data: pressed = NONE } = useQuery<Pressed>({ queryKey: partnerKeys.pressed, queryFn: skipToken, staleTime: Infinity });
  const listed = useMemo(() => new Map((alerts.data ?? NO_ALERTS).filter((alert) => alert.kind === 'seen').map((alert) => [alert.order_uuid, alert])), [alerts.data]);

  const of = useCallback(
    (order: SeenOrder): SeenAlert | null => {
      if (!on || !mayWait(order)) return null;
      const alert = listed.get(order.uuid);
      const mine = pressed[order.uuid];
      // The list may have been read before the press, or forget the alert once it is answered: what was pressed counts
      if (mine && (!alert || alert.id === mine.alert.id)) return mine;
      return alert ? { alert, state: 'waiting', by: null } : null;
    },
    [on, listed, pressed],
  );

  const see = useCallback(
    async (alert: OrderAlert) => {
      const now = queryClient.getQueryData<Pressed>(partnerKeys.pressed)?.[alert.order_uuid];
      // One request at a time, whichever screen the button is on. The server would answer a second one the same.
      if (now?.alert.id === alert.id && (now.state === 'sending' || now.state === 'seen')) return;
      const put = (state: SeenAlert['state'], by: string | null = null) =>
        queryClient.setQueryData<Pressed>(partnerKeys.pressed, (all = NONE) => ({ ...all, [alert.order_uuid]: { alert, state, by } }));
      const changed = () => {
        put('changed');
        void queryClient.invalidateQueries({ queryKey: boardKeys.all });
      };
      put('sending');
      try {
        const answer = await ackOrderAlert(api, alert.id);
        if (answer.acked_at === null) changed();
        else put('seen', answer.acked_by?.name ?? null);
      } catch (error) {
        const status = getApiErrorStatus(error);
        if (status === 404 || status === 409 || status === 422) changed();
        else put('unanswered');
        // The store stopped using the app, or the person lost the right: either way it is not theirs any more
        if (status === 403) queryClient.setQueryData(partnerKeys.app, false);
      }
    },
    [api, queryClient],
  );

  return useMemo(() => ({ of, see }), [of, see]);
}

// The channels of a store or a branch say that an alert opened or closed; which orders it is about is read
export const isAlertEvent = (name: string): boolean => name === 'alert.opened' || name === 'alert.closed';
export const rereadAlerts = (queryClient: QueryClient): Promise<void> => refetchOrders(queryClient, partnerKeys.alerts);

// --- The branches without a ready phone -------------------------------------------------------------------------------

const NO_BRANCHES: readonly PartnerBranch[] = [];
const READY_ASKED_MS = 5 * 60_000;
// While a phone is missing the board is followed closely, but an event burst is not a reason to ask each time
const MISSING_ASKED_MS = 10_000;

const silent = (branches: readonly PartnerBranch[]): readonly PartnerBranch[] => branches.filter((branch) => branch.status === 'active' && !branch.alert_ready);

// The open branches of the person's scope where a new order would ring on no phone. For those who can change that: the partner
// app is the owner's and the manager's, and a phone counts only with the right to accept orders.
export function useSilentBranches({ role, permissions, updatedAt }: { role: string | null; permissions: readonly string[]; updatedAt: number }): readonly PartnerBranch[] {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const theirs = (role === 'owner' || role === 'manager') && permissions.includes('orders.manage');
  const active = usePartnerApp(permissions, { enabled: theirs }).on === true && theirs;
  const { data } = useQuery({
    ...NOT_BY_ITSELF,
    queryKey: partnerKeys.branches,
    queryFn: async () => {
      try {
        return await fetchPartnerBranches(api);
      } catch (error) {
        if (isPartnerAppOff(error)) queryClient.setQueryData(partnerKeys.app, false);
        throw error;
      }
    },
    enabled: active,
    staleTime: MISSING_ASKED_MS,
  });
  useFollowBoard(
    active,
    updatedAt,
    useCallback(() => {
      const state = queryClient.getQueryState<PartnerBranch[]>(partnerKeys.branches);
      const asked = Math.max(state?.dataUpdatedAt ?? 0, state?.errorUpdatedAt ?? 0);
      const wait = state?.data && silent(state.data).length === 0 ? READY_ASKED_MS : MISSING_ASKED_MS;
      if (Date.now() - asked >= wait) void queryClient.invalidateQueries({ queryKey: partnerKeys.branches }, { cancelRefetch: false });
    }, [queryClient]),
  );
  return useMemo(() => (active && data ? silent(data) : NO_BRANCHES), [active, data]);
}
