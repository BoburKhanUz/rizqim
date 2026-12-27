import api from '../../services/api';
import type { ApiResponse } from '../../types';
import { matchPlaces, namesInAddress } from './placeNames';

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

/**
 * The point a request is about: the pin rounded to 0.001 degree (about 100 m), the form the server stores. The exact
 * pin is not sent to /area-demand at all.
 */
export function areaPoint(lat: number, lng: number): { lat: number; lng: number } {
  return { lat: Number(lat.toFixed(3)), lng: Number(lng.toFixed(3)) };
}

export async function fetchAreaDemand(lat: number, lng: number): Promise<AreaDemandState> {
  const { data } = await api.get<ApiResponse<unknown>>('/area-demand', { params: areaPoint(lat, lng) });
  return parseState(data?.data);
}

/** Idempotent: asking twice is one request. */
export async function requestAreaDemand(lat: number, lng: number, names: PlaceNames): Promise<AreaDemandState> {
  const { data } = await api.post<ApiResponse<unknown>>('/area-demand', { ...areaPoint(lat, lng), region: names.region, district: names.district });
  return parseState(data?.data);
}

export async function cancelAreaDemand(lat: number, lng: number): Promise<AreaDemandState> {
  const { data } = await api.delete<ApiResponse<unknown>>('/area-demand', { params: areaPoint(lat, lng) });
  return parseState(data?.data);
}

interface ListedPlace {
  id: number;
  name: string;
  name_ru?: string | null;
}

function parseListed<T extends ListedPlace>(rows: unknown, extra: (row: Record<string, unknown>) => Omit<T, keyof ListedPlace> | null): T[] {
  if (!Array.isArray(rows)) return [];
  return rows.flatMap((raw) => {
    if (typeof raw !== 'object' || raw === null) return [];
    const row = raw as Record<string, unknown>;
    const rest = extra(row);
    return typeof row.id === 'number' && typeof row.name === 'string' && row.name !== '' && rest !== null ? [{ id: row.id, name: row.name, name_ru: typeof row.name_ru === 'string' ? row.name_ru : null, ...rest } as T] : [];
  });
}

/**
 * The region and district a request is sent with. Never text of the address: the names the address was tagged with
 * (entries of GET /locations the customer or the map chose), else the entries of GET /locations (every region and
 * district, switched on or not) that the address text states, by the list's own names. Nothing recognised, or the
 * list could not be read: no names (the request matters more than its label).
 */
export async function placeNamesOf(address: { address: string; region_name?: string; district_name?: string }): Promise<PlaceNames> {
  if (address.region_name || address.district_name) {
    return { region: address.region_name || null, district: address.district_name || null };
  }
  const stated = namesInAddress(address.address);
  if (stated.region === null && stated.district === null) return { region: null, district: null };

  try {
    const { data } = await api.get<ApiResponse<unknown>>('/locations');
    const lists = (typeof data?.data === 'object' && data.data !== null ? data.data : {}) as Record<string, unknown>;
    const regions = parseListed<ListedPlace>(lists.regions, () => ({}));
    const districts = parseListed<ListedPlace & { region_id: number }>(lists.districts, (row) => (typeof row.region_id === 'number' ? { region_id: row.region_id } : null));
    const { regionId, districtId } = matchPlaces(stated, regions, districts);
    return {
      region: regions.find((entry) => entry.id === regionId)?.name ?? null,
      district: districts.find((entry) => entry.id === districtId)?.name ?? null,
    };
  } catch {
    return { region: null, district: null };
  }
}

/** "4,3 km" under ten kilometres, "12 km" from there on. */
export function formatDistanceKm(km: number): string {
  return `${km < 10 ? (Math.round(km * 10) / 10).toString().replace('.', ',') : Math.round(km).toString()} km`;
}
