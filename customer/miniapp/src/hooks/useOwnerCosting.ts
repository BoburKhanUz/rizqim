import { useQuery } from '@tanstack/react-query';
import { useMyPermissions, useStaffApi } from '@rizqim/staff';
import { fetchCostingLosses } from '../services/costingApi';

// The margin card of the owner's analytics screen. Nothing about costs is asked unless the signed-in person holds
// costs.view or costs.manage (the server checks every request anyway).
export function useOwnerCosting() {
  const api = useStaffApi();
  const permissions: readonly string[] = useMyPermissions().data?.permissions ?? [];
  const allowed = permissions.includes('costs.view') || permissions.includes('costs.manage');
  const menu = useQuery({ enabled: allowed, queryKey: ['owner', 'costing', 'losses'], queryFn: () => fetchCostingLosses(api) });
  return { allowed, menu };
}
