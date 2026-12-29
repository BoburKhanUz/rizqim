import type { StaffApi } from './client';
import { untyped } from './untyped';

// The branch's kitchen tickets nobody prints (docs/API.md, GET /pos/kitchen-tickets/silent): one has waited for 2 minutes
// and no till took it, or the till that took it says nothing. Empty again once they are printed or closed at a till.
export interface KitchenSilence {
  silent: boolean;
  branches: { id: number; name: string; since: string }[];
}

// Without a branch: the caller's own, or every branch of the store for someone who works in all of them
export const fetchKitchenSilence = (api: StaffApi, branchId?: number): Promise<KitchenSilence> =>
  untyped(api, 'GET', '/v1/pos/kitchen-tickets/silent', { params: { query: branchId === undefined ? {} : { branch_id: branchId } } });
