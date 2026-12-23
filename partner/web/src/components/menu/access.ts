'use client';

import { useMyPermissions } from '@rizqim/staff';

// What the signed-in person may do on the menu screens. The backend checks every request anyway: this only hides the
// buttons it would refuse.
export function useMenuAccess() {
  const query = useMyPermissions();
  const permissions = query.data?.permissions ?? [];
  return {
    isPending: query.isPending,
    can: (permission: string) => permissions.includes(permission),
    role: query.data?.role ?? null,
    // stock.adjust counts only for the owner and a manager (the server asks for both)
    approves: permissions.includes('stock.adjust') && (query.data?.role === 'owner' || query.data?.role === 'manager'),
    // A branch-bound person (a manager) acts on their own branch only
    branchScoped: query.data?.branch_scoped ?? false,
    branchId: query.data?.branch_id ?? null,
  };
}
