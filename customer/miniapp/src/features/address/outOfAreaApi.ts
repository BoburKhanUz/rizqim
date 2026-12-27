import api from '../../services/api';
import type { ApiResponse } from '../../types';

// Wave X7 (docs/API.md "Yetkazilmaydigan manzil"): what the Mini App asks for a pin no store delivers to.

// A store the customer can collect an order from: GET /stores?fulfilment=pickup
export interface PickupStore {
  id: number;
  uuid: string;
  name: string;
  // km from the pin to the store's nearest working branch
  distanceKm: number;
  // The store's nearest branch that works now (`pickup_branch_id`): where the cart starts the pickup; null when not sent
  pickupBranchId: number | null;
}

// The customer's "tell me when a store opens here" for the pin: GET/POST/DELETE /area-demand
export interface AreaDemandState {
  // false: requests are switched off, the button is not shown
  available: boolean;
  requested: boolean;
}

export interface PlaceNames {
  region: string | null;
  district: string | null;
}

// Never trust the wire: a row without a usable id, name and distance is dropped
function parsePickupStore(raw: unknown): PickupStore | null {
  if (typeof raw !== 'object' || raw === null) return null;
  const { id, uuid, name, min_distance: distance, pickup_branch_id: branchId } = raw as Record<string, unknown>;
  if (typeof id !== 'number' || typeof uuid !== 'string' || uuid === '' || typeof name !== 'string' || name === '') return null;
  if (typeof distance !== 'number' || !Number.isFinite(distance) || distance < 0) return null;
  return { id, uuid, name, distanceKm: distance, pickupBranchId: typeof branchId === 'number' && Number.isInteger(branchId) && branchId > 0 ? branchId : null };
}

function parseState(raw: unknown): AreaDemandState {
  const { available, requested } = (typeof raw === 'object' && raw !== null ? raw : {}) as Record<string, unknown>;
  return { available: available === true, requested: requested === true };
}

/** The nearest open stores that take pickup orders, nearest first (the server's radius and count). */
export async function fetchPickupStores(lat: number, lng: number): Promise<PickupStore[]> {
  const { data } = await api.get<ApiResponse<unknown>>('/stores', { params: { fulfilment: 'pickup', lat, lng } });
  const rows = Array.isArray(data?.data) ? data.data : [];
  return rows
    .map(parsePickupStore)
    .filter((store): store is PickupStore => store !== null)
    .sort((a, b) => a.distanceKm - b.distanceKm || a.id - b.id);
}

export async function fetchAreaDemand(lat: number, lng: number): Promise<AreaDemandState> {
  const { data } = await api.get<ApiResponse<unknown>>('/area-demand', { params: { lat, lng } });
  return parseState(data?.data);
}

/** Idempotent: asking twice is one request. The server keeps the pin rounded to about 100 m. */
export async function requestAreaDemand(lat: number, lng: number, names: PlaceNames): Promise<AreaDemandState> {
  const { data } = await api.post<ApiResponse<unknown>>('/area-demand', { lat, lng, region: names.region, district: names.district });
  return parseState(data?.data);
}

export async function cancelAreaDemand(lat: number, lng: number): Promise<AreaDemandState> {
  const { data } = await api.delete<ApiResponse<unknown>>('/area-demand', { params: { lat, lng } });
  return parseState(data?.data);
}

/** "4,3 km" under ten kilometres, "12 km" from there on. */
export function formatDistanceKm(km: number): string {
  return `${km < 10 ? (Math.round(km * 10) / 10).toString().replace('.', ',') : Math.round(km).toString()} km`;
}
