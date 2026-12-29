import type { StaffApi } from './client';
import { untyped } from './untyped';

// GET /owner/employees/{id}/unpaid (the owner): what somebody is still owed for their work, asked before they are removed.
// `statements`: the unpaid lines of closed pay statements; `not_counted_from`: the first day of paid work on no closed
// statement yet.
export interface UnpaidWork {
  statements: string;
  not_counted_from: string | null;
  // Earned by delivering and not marked as paid (/dispatch/earnings)
  courier_earnings?: string;
}

export const fetchUnpaidWork = (api: StaffApi, employeeId: number): Promise<UnpaidWork> => untyped(api, 'GET', '/v1/owner/employees/{id}/unpaid', { params: { path: { id: employeeId } } });
