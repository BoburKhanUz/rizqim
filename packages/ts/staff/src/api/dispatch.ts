import type { operations } from '@rizqim/api-client';
import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import { fetchCourierCash } from './courierCash';
import { withIdempotency } from './idempotency';
import type { JsonRequest, OkData } from './types';

// Phase 7 (K1): what the store's staff do about the couriers (docs/PHASE7_PLAN.md 7.3, /dispatch/*). Every route answers
// 403 `courier_app_off` when the store does not use the courier app, before it looks at permissions; a missing
// permission is a 403 without a reason. Every write carries an Idempotency-Key, and a write about a delivery the version
// the screen showed: another one now is a 409 `version_conflict`, and nothing was changed.

type ListData = OkData<'dispatchDelivery.index'>;
// `food_lost_at`: the food was written off as lost. `times.returned_at` is there for a loss and for a return
export type Delivery = ListData['deliveries'][number] & { food_lost_at?: string | null };
export type DeliveryState = Delivery['state'];
// over_hours: only of an open shift past its most hours (that number); an older server never says it
export type LiveCourier = OkData<'dispatchCourier.live'>[number] & { over_hours?: number };
export type CourierIssue = OkData<'dispatchIssue.index'>['issues'][number];
export type CourierIssueDecision = JsonRequest<'dispatchIssue.resolve'>['decision'];
export type DispatchSettings = OkData<'dispatchSettings.show'>;
export type DispatchSettingsChange = JsonRequest<'dispatchSettings.update'>;

// `order_uuid`: the delivery of one order, finished or not
export type DeliveriesQuery = NonNullable<operations['dispatchDelivery.index']['parameters']['query']>;

export interface DeliveriesPage {
  deliveries: Delivery[];
  nextCursor: string | null;
}

export interface IssuesPage {
  issues: CourierIssue[];
  nextCursor: string | null;
}

export async function fetchLiveCouriers(api: StaffApi): Promise<LiveCourier[]> {
  return unwrap(await api.client.GET('/v1/dispatch/couriers/live')).data;
}

export async function fetchDeliveries(api: StaffApi, query: DeliveriesQuery = {}): Promise<DeliveriesPage> {
  // `held` is read as 1/0 by the server ("true" in a query string is not a boolean to it)
  const { held, ...rest } = query;
  const data = unwrap(await api.client.GET('/v1/dispatch/deliveries', { params: { query: { ...rest, ...(held ? { held: 1 as unknown as boolean } : {}) } } })).data;
  return { deliveries: data.deliveries, nextCursor: data.next_cursor };
}

export async function fetchCourierIssues(api: StaffApi, resolved = false, cursor: string | null = null): Promise<IssuesPage> {
  const query = { ...(resolved ? { resolved: 1 as unknown as boolean } : {}), ...(cursor ? { cursor } : {}) };
  const data = unwrap(await api.client.GET('/v1/dispatch/issues', { params: { query } })).data;
  return { issues: data.issues, nextCursor: data.next_cursor };
}

export async function fetchDispatchSettings(api: StaffApi): Promise<DispatchSettings> {
  return unwrap(await api.client.GET('/v1/dispatch/settings')).data;
}

// --- Writes ---------------------------------------------------------------------------------------------------------

const withKey = (key: string) => ({ 'Idempotency-Key': withIdempotency(key).headers['Idempotency-Key'] as string });

export async function endCourierShift(api: StaffApi, courierId: number, key: string): Promise<void> {
  unwrap(await api.client.POST('/v1/dispatch/couriers/{id}/shift/end', { params: { path: { id: String(courierId) }, header: withKey(key) } }));
}

// What the staff decide about one delivery
export type DeliveryDecision =
  | { kind: 'reassign'; courierId: number }
  // K2: `overrideLimit` hands the food over although the courier is above the cash limit; needs courier_cash.manage
  | { kind: 'pickup'; overrideLimit?: boolean }
  | { kind: 'release' }
  | { kind: 'confirm'; reason: string }
  | { kind: 'returned'; note?: string }
  // K2: the food is not coming back; needs courier_cash.manage, and the server refuses it without a note (422)
  | { kind: 'lost'; note?: string }
  | { kind: 'retry' }
  | { kind: 'cancel' };

export type DeliveryDecisionKind = DeliveryDecision['kind'];

export interface DeliveryAnswer {
  uuid: string;
  state: DeliveryState;
  version: number;
}

export async function decideDelivery(api: StaffApi, delivery: Pick<Delivery, 'uuid' | 'version'>, decision: DeliveryDecision, key: string): Promise<DeliveryAnswer> {
  const params = { path: { uuid: delivery.uuid }, header: withKey(key) };
  const { version } = delivery;
  switch (decision.kind) {
    case 'reassign':
      return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/reassign', { params, body: { courier_id: decision.courierId, version } })).data;
    case 'pickup':
      return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/pickup', { params, body: { ...(decision.overrideLimit ? { override_limit: true } : {}), version } })).data;
    case 'release':
      return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/release', { params, body: { version } })).data;
    case 'confirm':
      return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/override-confirm', { params, body: { reason: decision.reason, version } })).data;
    case 'returned':
    case 'lost':
      return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/returned', { params, body: { result: decision.kind === 'lost' ? 'lost' : 'received', ...(decision.note ? { note: decision.note } : {}), version } })).data;
    // The cancel reason is left to the server: it takes the one the courier gave at the door
    case 'retry':
    case 'cancel':
      return unwrap(await api.client.POST('/v1/dispatch/deliveries/{uuid}/resolve-failure', { params, body: { decision: decision.kind, version } })).data;
  }
}

export async function resolveCourierIssue(api: StaffApi, uuid: string, decision: CourierIssueDecision, note: string | undefined, key: string): Promise<CourierIssue> {
  const body = { decision, ...(note ? { note } : {}) };
  return unwrap(await api.client.POST('/v1/dispatch/issues/{uuid}/resolve', { params: { path: { uuid }, header: withKey(key) }, body })).data;
}

// Any subset of the settings; the server answers all of them
export async function saveDispatchSettings(api: StaffApi, change: DispatchSettingsChange, key: string): Promise<DispatchSettings> {
  return unwrap(await api.client.PUT('/v1/dispatch/settings', { params: { header: withKey(key) }, body: change })).data;
}

// --- Whether the store uses the courier app ---------------------------------------------------------------------------

export const isCourierAppOff = (error: unknown): boolean => isStaffApiError(error) && error.status === 403 && error.reason === 'courier_app_off';

export type CourierAppDoor = 'couriers' | 'issues' | 'settings' | 'cash';

// The /dispatch read a person may use to learn it, the lightest first; null: nothing of the courier app is theirs, so
// nothing is asked
export function courierAppDoor(permissions: readonly string[]): CourierAppDoor | null {
  if (permissions.includes('staff.manage')) return 'settings';
  if (permissions.includes('orders.cancel')) return 'issues';
  if (permissions.includes('orders.assign_courier')) return 'couriers';
  // Only the couriers' cash is theirs
  return permissions.includes('courier_cash.manage') ? 'cash' : null;
}

// Whether the server keeps the couriers' cash, as the couriers' list says it to a holder of courier_cash.manage; undefined: an
// empty list says nothing
export const saysCashKept = (live: readonly LiveCourier[]): boolean | undefined => (live[0] ? live[0].cash_balance !== undefined : undefined);

// No list of the store's features names `courier_app` to its clients: the courier routes say it themselves. A server
// from before the courier app answers 404. Any other failure is thrown: it says nothing about the app.
export async function fetchCourierAppOn(api: StaffApi, door: CourierAppDoor, onCashKept?: (kept: boolean) => void): Promise<boolean> {
  try {
    if (door === 'couriers') {
      const kept = saysCashKept(await fetchLiveCouriers(api));
      if (kept !== undefined) onCashKept?.(kept);
    } else if (door === 'cash') {
      await fetchCourierCash(api);
      onCashKept?.(true);
    }
    else if (door === 'issues') await fetchCourierIssues(api);
    else await fetchDispatchSettings(api);
    return true;
  } catch (error) {
    if (isCourierAppOff(error) || (isStaffApiError(error) && error.status === 404)) return false;
    // The app is on, and there is nothing in it for somebody who has only the cash
    if (door === 'cash' && isStaffApiError(error) && error.status === 501) {
      onCashKept?.(false);
      return false;
    }
    throw error;
  }
}
