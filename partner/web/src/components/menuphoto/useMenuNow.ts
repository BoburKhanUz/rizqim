'use client';

import { useCallback } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { fetchOwnerProducts, staffKeys, useStaffApi } from '@rizqim/staff';

// The menu as it is this moment
export function useMenuNow() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useCallback(() => queryClient.fetchQuery({ queryKey: staffKeys.products, queryFn: () => fetchOwnerProducts(api), staleTime: 0 }), [api, queryClient]);
}
