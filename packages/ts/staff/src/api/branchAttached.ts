import type { StaffApi } from './client';
import { untyped } from './untyped';

// GET /owner/branches/{id}/attached: what hangs on a branch, asked before it is made inactive. `devices`: terminals not revoked;
// `open_orders`: of the marketplace and of the till
export interface BranchAttached {
  staff: number;
  devices: number;
  zones: number;
  open_orders: number;
}

export const fetchBranchAttached = (api: StaffApi, id: number): Promise<BranchAttached> => untyped(api, 'GET', '/v1/owner/branches/{id}/attached', { params: { path: { id } } });
