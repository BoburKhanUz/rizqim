import { useMyPermissions, useSeenAlerts, type SeenOrder } from '@rizqim/staff';

// Phase 8 (H1-W): "Ko'rdim" for the orders on a staff screen. The person's permissions decide what is asked when another
// screen has read them; otherwise the server says it in the one question a store is asked (usePartnerApp).
export function useSeenOrders(orders: readonly SeenOrder[], updatedAt: number, branchId: number | null = null) {
  const known = useMyPermissions({ enabled: false }).data?.permissions;
  return useSeenAlerts({ orders, updatedAt, branchId, permissions: known ?? null });
}
