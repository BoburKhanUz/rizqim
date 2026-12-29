import { toLatLng } from '../features/address/coordinates';
import type { LatLng } from '../features/address/types';

// Round X2: which branch a pickup starts at for a store that does not deliver to the customer's address. The pickup list
// of the out-of-area screen names it (`pickup_branch_id`: the store's nearest branch that works now); the cart falls
// back to the branch nearest to the pin. The customer can still pick another branch.

const HINT_KEY = 'rizqim:pickup-branch-hint';

type Hints = Record<string, number>;

function readHints(): Hints {
  try {
    const parsed: unknown = JSON.parse(window.sessionStorage.getItem(HINT_KEY) ?? '{}');
    return typeof parsed === 'object' && parsed !== null && !Array.isArray(parsed) ? (parsed as Hints) : {};
  } catch {
    return {};
  }
}

/** Remembers, for this visit, the branch the pickup list named for the store. */
export function rememberPickupBranch(storeId: number | string, branchId: number): void {
  try {
    window.sessionStorage.setItem(HINT_KEY, JSON.stringify({ ...readHints(), [String(storeId)]: branchId }));
  } catch {
    // No storage (private mode, quota): the cart falls back to the nearest branch
  }
}

/** The branch the pickup list named for the store, or null. */
export function pickupBranchHint(storeId: number | string): number | null {
  const id = readHints()[String(storeId)];
  return typeof id === 'number' && Number.isInteger(id) && id > 0 ? id : null;
}

// Great-circle distance in km (the haversine formula, as the server measures a branch's radius)
export function distanceKm(a: LatLng, b: LatLng): number {
  const rad = (degrees: number) => (degrees * Math.PI) / 180;
  const dLat = rad(b.lat - a.lat);
  const dLng = rad(b.lng - a.lng);
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2;
  return 6371 * 2 * Math.asin(Math.min(1, Math.sqrt(h)));
}

interface BranchPoint {
  id: number;
  latitude: unknown;
  longitude: unknown;
  is_open?: boolean;
}

/** The branches a pickup may start at by itself: the open ones; all of them when none is (the time may be a later one). */
export function openBranches<T extends { is_open?: boolean }>(branches: readonly T[]): readonly T[] {
  const open = branches.filter((branch) => branch.is_open !== false);
  return open.length > 0 ? open : branches;
}

/** The branch nearest to the point among the open ones with coordinates; null without a point or such a branch. */
export function nearestBranchId(branches: readonly BranchPoint[], point: LatLng | null): number | null {
  if (!point) return null;
  let best: { id: number; km: number } | null = null;
  for (const branch of openBranches(branches)) {
    const at = toLatLng(branch.latitude, branch.longitude);
    if (!at) continue;
    const km = distanceKm(point, at);
    if (best === null || km < best.km) best = { id: branch.id, km };
  }
  return best?.id ?? null;
}
