import { isAxiosError } from 'axios';
import { isValidPoint } from '../components/map/geo';
import type { LatLng } from '../components/map/types';
import { toLatLng } from '../features/address/coordinates';
import api from './api';

// GET /orders/{uuid}/tracking (docs/PHASE7_PLAN.md, "Mijoz kuryerni qachon ko'radi"; packages/api-spec/fixtures/courier,
// order.tracking.*): who brings this order and where they are. What may be shown is the server's decision alone.

const STATES = ['unavailable', 'waiting', 'delivering', 'delivering_other', 'no_signal', 'arrived', 'finished'] as const;
export type TrackingState = (typeof STATES)[number];

export interface OrderTracking {
  state: TrackingState;
  courierName: string | null;
  position: LatLng | null;
  /** When the point was measured, by this phone's clock (epoch ms): the server only sends its age. */
  measuredAt: number | null;
  etaMinutes: number | null;
  nextPollMs: number;
  etag: string | null;
}

// A point older than this is nobody's place any more (gps.visible_s of the server)
export const VISIBLE_MS = 120_000;
const DEFAULT_POLL_S = 15;

const NOTHING: OrderTracking = { state: 'unavailable', courierName: null, position: null, measuredAt: null, etaMinutes: null, nextPollMs: DEFAULT_POLL_S * 1000, etag: null };

/** Nothing more will come: never asked again. */
export const isOver = (tracking: OrderTracking): boolean => tracking.state === 'finished' || tracking.state === 'unavailable';

type Loose = Record<string, unknown> | null | undefined;
const number = (value: unknown): number | null => (typeof value === 'number' && Number.isFinite(value) ? value : null);

// Anything that is not an answer of this route (an older server, a state this app does not know) is "nothing to follow"
function read(body: unknown, etag: string | null): OrderTracking {
  const data = (body as Loose)?.data as Loose;
  const state = STATES.find((one) => one === data?.state);
  if (!data || !state) return NOTHING;
  const name = (data.courier as Loose)?.first_name;
  const point = data.position as Loose;
  const lat = number(point?.lat);
  const lng = number(point?.lng);
  const age = number(point?.age_s);
  const placed = lat !== null && lng !== null && age !== null && isValidPoint(lat, lng);
  return {
    state,
    courierName: typeof name === 'string' && name.trim() !== '' ? name.trim() : null,
    position: placed ? { lat, lng } : null,
    measuredAt: placed ? Date.now() - Math.max(0, age) * 1000 : null,
    etaMinutes: number(data.eta_minutes),
    nextPollMs: Math.min(Math.max(number(data.next_poll_s) ?? DEFAULT_POLL_S, 5), 300) * 1000,
    etag,
  };
}

// The tag of the server leaves `age_s` out, so a 304 may stand for a point whose time was renewed (a courier who stands
// still). Before the point would disappear here, the answer is asked for in full.
function tagFor(previous: OrderTracking | undefined): string | null {
  if (!previous?.etag) return null;
  const growsOld = previous.measuredAt !== null && Date.now() - previous.measuredAt + 2 * previous.nextPollMs >= VISIBLE_MS;
  return growsOld ? null : previous.etag;
}

export async function fetchOrderTracking(uuid: string, previous: OrderTracking | undefined, signal?: AbortSignal): Promise<OrderTracking> {
  const etag = tagFor(previous);
  try {
    const response = await api.get<unknown>(`/orders/${uuid}/tracking`, {
      // Past the browser's cache: it would answer a 304 with the stored 200, and an old age_s would pass for a new one
      adapter: 'fetch',
      fetchOptions: { cache: 'no-store' },
      validateStatus: (status) => (status >= 200 && status < 300) || status === 304,
      ...(etag ? { headers: { 'If-None-Match': etag } } : {}),
      ...(signal ? { signal } : {}),
    });
    if (response.status === 304 && previous) return { ...previous };
    const tag = (response.headers as Loose)?.etag;
    return read(response.data, typeof tag === 'string' ? tag : null);
  } catch (error) {
    // No such order, not this customer's, not built on this server: nothing to follow. A busy or silent server is asked again
    const status = isAxiosError(error) ? error.response?.status : undefined;
    if (status !== undefined && (status === 501 || (status >= 400 && status < 500 && ![401, 408, 425, 429].includes(status)))) return NOTHING;
    throw error;
  }
}

// Where the food was picked up. The order names its branch only by id; the store's page has the places.
export async function fetchBranchPlace(storeId: number, branchId: number): Promise<LatLng | null> {
  const { data } = await api.get<unknown>('/catalog', { params: { store_id: storeId } });
  const branches = (((data as Loose)?.data as Loose)?.store as Loose)?.branches;
  const branch = Array.isArray(branches) ? (branches as Loose[]).find((one) => one?.id === branchId) : undefined;
  return branch ? toLatLng(branch.latitude, branch.longitude) : null;
}
