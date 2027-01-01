import { queryOptions, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  createStockReceipt,
  fetchStockIngredients,
  fetchStockPurchases,
  fetchStockReceipts,
  isUnknownOutcome,
  voidStockReceipt,
  type StockReceiptInput,
  type StockReceiptSaved,
  type StockReceiptVoided,
} from '../api/stockReceipts';
import type { StaffApi } from '../api/client';
import { costingKeys } from './costing';
import { useStaffApi } from './context';
import { stockKeys } from './stock';

// A2 "Ombor" stock-in: the keys sit under ['owner', 'stock'] with the balances and the history.

export function useStockReceipts(branchId: number) {
  const api = useStaffApi();
  return useInfiniteQuery({
    queryKey: [...stockKeys.all, 'receipts', branchId],
    queryFn: ({ pageParam }) => fetchStockReceipts(api, branchId, pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.next_cursor ?? undefined,
    retry: false,
  });
}

export function useStockPurchases(query: { branch_id: number; from: string; to: string } | null) {
  const api = useStaffApi();
  return useQuery({
    queryKey: [...stockKeys.all, 'purchases', query],
    queryFn: () => fetchStockPurchases(api, query as { branch_id: number; from: string; to: string }),
    enabled: query !== null,
    retry: false,
  });
}

export const stockIngredientsQuery = (api: StaffApi, branchId: number) =>
  queryOptions({ queryKey: [...stockKeys.all, 'picker', branchId], queryFn: () => fetchStockIngredients(api, branchId), retry: false });

export const useStockIngredients = (branchId: number) => useQuery(stockIngredientsQuery(useStaffApi(), branchId));

// A stock-in or a void moves balances, history, the expenses' received sums and (by the price journal) the cost figures
function useStockMutation<V, R>(run: (variables: V) => Promise<R>, onSuccess?: (result: R) => void) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: run,
    onSuccess: async (result) => {
      await Promise.all([queryClient.invalidateQueries({ queryKey: stockKeys.all }), queryClient.invalidateQueries({ queryKey: costingKeys.all })]);
      onSuccess?.(result);
    },
    // It may have been written after all: read the lists again. Not awaited, the form stays usable meanwhile
    onError: (error) => {
      if (isUnknownOutcome(error)) void queryClient.invalidateQueries({ queryKey: stockKeys.all });
    },
  });
}

export function useCreateStockReceipt(onSuccess?: (saved: StockReceiptSaved) => void) {
  const api = useStaffApi();
  return useStockMutation((input: StockReceiptInput) => createStockReceipt(api, input), onSuccess);
}

export function useVoidStockReceipt(onSuccess?: (voided: StockReceiptVoided) => void) {
  const api = useStaffApi();
  return useStockMutation(({ uuid, reason }: { uuid: string; reason: string }) => voidStockReceipt(api, uuid, reason), onSuccess);
}
