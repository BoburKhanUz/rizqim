import { useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { fetchStockBalancePage, fetchStockMovements, type StockMovementsQuery } from '../api/stock';
import { useStaffApi } from './context';

// A2 "Ombor": every key sits under ['owner', 'stock'], so a stock-in or a void refreshes balances and history together.
export const stockKeys = {
  all: ['owner', 'stock'] as const,
  balances: (branchId: number | null) => ['owner', 'stock', 'balances', branchId] as const,
  movements: (query: Omit<StockMovementsQuery, 'cursor'> | null) => ['owner', 'stock', 'movements', query] as const,
};

// branchId null: not known yet, nothing is asked
export function useStockBalances(branchId: number | null, { enabled = true }: { enabled?: boolean } = {}) {
  const api = useStaffApi();
  return useQuery({
    queryKey: stockKeys.balances(branchId),
    queryFn: () => fetchStockBalancePage(api, branchId as number),
    enabled: enabled && branchId !== null,
    retry: false,
  });
}

// Newest first, a page at a time (the cursor lives in the infinite query)
export function useStockMovements(query: Omit<StockMovementsQuery, 'cursor'> | null, { enabled = true }: { enabled?: boolean } = {}) {
  const api = useStaffApi();
  return useInfiniteQuery({
    queryKey: stockKeys.movements(query),
    queryFn: ({ pageParam }) => fetchStockMovements(api, { ...(query as StockMovementsQuery), ...(pageParam ? { cursor: pageParam } : {}) }),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.next_cursor ?? undefined,
    enabled: enabled && query !== null,
    retry: false,
  });
}
