import { useEffect, useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { LatLng } from '../components/map/types';
import { platform } from '../platform';
import { getBackoffInterval, getConsecutiveFailures } from '../lib/polling';
import { fetchOrderTracking, isOver, VISIBLE_MS, type OrderTracking, type TrackingState } from '../services/orderTracking';
import type { Order, OrderStatus } from '../types';
import { useForeground } from './useForeground';
import { ORDERS_KEY } from './useOrders';
import { useVisibleInterval } from './useVisibleInterval';

// An order a courier has. Before that nobody brings it, after it the order is over
const WITH_COURIER: readonly OrderStatus[] = ['courier_assigned', 'on_the_way', 'delivery'];
const CLOCK_MS = 5_000;

export interface TrackingView {
  /** `updating` and `stale`: what is known is too old to be said, while it is asked for and when nobody answers. */
  state: Exclude<TrackingState, 'unavailable'> | 'updating' | 'stale';
  courierName: string | null;
  position: LatLng | null;
  positionAgeS: number | null;
  /** The branch the food left from, beside a position only. */
  pickup: LatLng | null;
  etaMinutes: number | null;
}

// What may be said at `now`. Between two answers the page itself counts: a point disappears when it grows old, and so does
// everything else when the server has not confirmed it for two minutes (one that is busy is asked once a minute: one request
// it refused is not yet a lost connection).
function viewAt(now: number, tracking: OrderTracking, confirmedAt: number, asking: boolean): TrackingView | null {
  if (tracking.state === 'unavailable') return null;
  const words = (state: TrackingView['state'], courierName = tracking.courierName): TrackingView => ({ state, courierName, position: null, positionAgeS: null, pickup: null, etaMinutes: null });
  if (tracking.state === 'finished') return words('finished');
  if (now - confirmedAt > Math.max(VISIBLE_MS, 3 * tracking.nextPollMs)) return words(asking ? 'updating' : 'stale', null);
  const age = tracking.measuredAt === null ? null : Math.max(0, now - tracking.measuredAt);
  if (age !== null && age > tracking.visibleMs) return words(tracking.state === 'delivering' ? 'no_signal' : tracking.state);
  return { ...words(tracking.state), position: tracking.position, positionAgeS: age === null ? null : Math.floor(age / 1000), pickup: tracking.pickup, etaMinutes: tracking.etaMinutes };
}

/** What the customer may know of the courier of `order` now; null: nothing to show. */
export function useOrderTracking(order: Order): TrackingView | null {
  const queryClient = useQueryClient();
  const inFront = useForeground();
  const followed = order.type === 'delivery' && WITH_COURIER.includes(order.status);
  // By status: a step of the order drops what was known of the courier and asks anew
  const queryKey = ['order-tracking', order.uuid, order.status] as const;
  const { data, dataUpdatedAt, error, isFetching, refetch } = useQuery({
    queryKey,
    queryFn: ({ signal }) => fetchOrderTracking(order.uuid, queryClient.getQueryData<OrderTracking>(queryKey), signal),
    enabled: followed && inFront,
    staleTime: (query) => (query.state.data ? (isOver(query.state.data) ? Infinity : query.state.data.nextPollMs) : 0),
    refetchInterval: (query) => {
      const known = query.state.data;
      return known && isOver(known) ? false : getBackoffInterval(known?.nextPollMs ?? 15_000, getConsecutiveFailures(query));
    },
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: false, // coming back switches the query on again
    refetchOnReconnect: true,
    retry: false, // the next poll is the retry
  });

  const state = followed ? data?.state : undefined;
  const live = state !== undefined && state !== 'unavailable' && state !== 'finished';

  // The order changed under the same status (another courier, say): ask now, not at the next poll
  const seenChange = useRef(order.updated_at);
  useEffect(() => {
    if (seenChange.current === order.updated_at) return;
    seenChange.current = order.updated_at;
    if (live && inFront) void refetch();
  }, [order.updated_at, live, inFront, refetch]);

  // The server says it is over before the list of orders does: read the list again
  useEffect(() => {
    if (state === 'finished') void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
  }, [state, queryClient]);

  const [now, setNow] = useState(() => Date.now());
  useVisibleInterval(() => setNow(Date.now()), live ? CLOCK_MS : null);
  useEffect(() => platform.lifecycle().onForeground(() => setNow(Date.now())), []);

  if (!followed || !data) return null;
  return viewAt(Math.max(now, dataUpdatedAt), data, dataUpdatedAt, isFetching && !error);
}
