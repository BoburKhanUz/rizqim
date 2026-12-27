import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';

// Phase 8 (H1-W): what the web takes from the partner app's routes (docs/PHASE8_PLAN.md 6.2 and 6.3, routes/api_partner.php):
// the paid orders somebody has to have seen, and the branches where no phone is ready to ring.
//
// TYPED BY HAND: the generated client does not know these routes yet. The types below are held against the frozen answers of
// the contract (packages/api-spec/fixtures/partner, partner.test.ts). Once the client is regenerated, take them from
// OkData<...> and drop the path casts; nothing outside this file changes.
//
// Every route answers 403 `partner_app_off` when the store does not use the partner app, before it looks at permissions; a
// missing permission is a 403 without a reason.

const ALERTS_PATH = '/v1/staff/alerts' as '/v1/owner/subscription';
const ACK_PATH = '/v1/staff/alerts/{id}/ack' as '/v1/admin/marketing/promo-codes/{id}/activate';
const BOOTSTRAP_PATH = '/v1/staff/app/bootstrap' as '/v1/owner/subscription';

// An alert that rings now. `accept`: the order waits for a decision; `seen`: it was paid online and accepted by itself, and a
// person has to have seen it.
export interface OrderAlert {
  id: number;
  order_uuid: string;
  short_code: string | null;
  store_id: number;
  // null: an order without a branch
  branch_id: number | null;
  kind: 'accept' | 'seen';
  state: 'ringing' | 'acked' | 'void' | 'expired';
  started_at: string;
  phone_ring_at: string;
  ring_until: string;
  tier: number;
  type: string;
  paid: boolean;
  // Whether this person's open app sounds for it (the phones' matter, the web makes no sound); an older server: missing
  ring?: boolean;
  version: number;
}

// Who answered. `acked_by` null with `acked_at`: no person did (the system); both null: nobody, the order was cancelled.
export interface OrderAlertAnswer {
  id: number;
  order_uuid: string;
  state: OrderAlert['state'];
  acked_at: string | null;
  acked_by: { id: number; name: string } | null;
  ack_via: string | null;
  ack_reason: string | null;
  version: number;
}

// `alert_ready`: a new order there rings on a phone of the branch's own people where the test alarm was heard
export interface PartnerBranch {
  id: number;
  name: string;
  status: string;
  alert_ready: boolean;
}

// The alerts that ring now in the caller's branches (null: all of them)
export async function fetchOrderAlerts(api: StaffApi, branchId: number | null = null): Promise<OrderAlert[]> {
  const query = branchId === null ? {} : { branch_id: branchId };
  const data = unwrap(await api.client.GET(ALERTS_PATH, { params: { query: query as never } })).data as unknown as { alerts?: OrderAlert[] };
  return data.alerts ?? [];
}

// "Ko'rdim". No Idempotency-Key: repeating it changes nothing and answers who was first.
export async function ackOrderAlert(api: StaffApi, id: number): Promise<OrderAlertAnswer> {
  return unwrap(await api.client.POST(ACK_PATH, { params: { path: { id: String(id) } } as never })).data as unknown as OrderAlertAnswer;
}

// The branches of the person's own scope (an owner's or a manager's; anybody else is refused)
export async function fetchPartnerBranches(api: StaffApi): Promise<PartnerBranch[]> {
  const data = unwrap(await api.client.GET(BOOTSTRAP_PATH)).data as unknown as { branches?: PartnerBranch[] };
  return data.branches ?? [];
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
