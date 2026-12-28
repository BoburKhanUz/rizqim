import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import type { OkData } from './types';

// Phase 8 (H1-W): what the web takes from the partner app's routes (docs/PHASE8_PLAN.md 6.2 and 6.3, routes/api_partner.php):
// the paid orders somebody has to have seen, and the branches where no phone is ready to ring.
//
// Every route answers 403 `partner_app_off` when the store does not use the partner app, before it looks at permissions; a
// missing permission is a 403 without a reason.

// An alert that rings now. `accept`: the order waits for a decision; `seen`: it was paid online and accepted by itself, and a
// person has to have seen it. `branch_id` null: an order without a branch. `ring`: whether this person's open app sounds for it
// (the phones' matter, the web makes no sound).
export type OrderAlert = OkData<'orderAlert.index'>['alerts'][number];

// Who answered. `acked_by` null with `acked_at`: no person did (the system); both null: nobody, the order was cancelled.
export type OrderAlertAnswer = OkData<'orderAlert.ack'>;

// `alert_ready`: a new order there rings on a phone of the branch's own people where the test alarm was heard
export type PartnerBranch = OkData<'partnerApp.bootstrap'>['branches'][number];

// The alerts that ring now in the caller's branches (null: all of them)
export async function fetchOrderAlerts(api: StaffApi, branchId: number | null = null): Promise<OrderAlert[]> {
  const query = branchId === null ? {} : { branch_id: branchId };
  return unwrap(await api.client.GET('/v1/staff/alerts', { params: { query } })).data.alerts;
}

// "Ko'rdim". No Idempotency-Key: repeating it changes nothing and answers who was first.
export async function ackOrderAlert(api: StaffApi, id: number): Promise<OrderAlertAnswer> {
  return unwrap(await api.client.POST('/v1/staff/alerts/{id}/ack', { params: { path: { id: String(id) } } })).data;
}

// The branches of the person's own scope (an owner's or a manager's; anybody else is refused)
export async function fetchPartnerBranches(api: StaffApi): Promise<PartnerBranch[]> {
  return unwrap(await api.client.GET('/v1/staff/app/bootstrap')).data.branches;
}

export const isPartnerAppOff = (error: unknown): boolean => isStaffApiError(error) && error.status === 403 && error.reason === 'partner_app_off';

// No answer of the server names `partner_app` to its clients: the routes say it themselves. A person refused for another
// reason has no use for it either, and a server from before the partner app answers 404. Any other failure is thrown: it says
// nothing about the app.
export async function fetchPartnerAppOn(api: StaffApi): Promise<boolean> {
  try {
    await fetchOrderAlerts(api);
    return true;
  } catch (error) {
    if (isStaffApiError(error) && (error.status === 403 || error.status === 404)) return false;
    throw error;
  }
}
