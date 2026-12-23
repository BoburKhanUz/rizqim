import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  createStockWriteoff,
  fetchStockNoRecipe,
  fetchStockWaste,
  fetchStockWriteoffs,
  setStockThresholds,
  voidStockWriteoff,
  type StockPeriodQuery,
  type StockThresholdItem,
  type StockWriteoffInput,
  type StockWriteoffSaved,
  type StockWriteoffVoided,
} from '../api/stockControl';
import { isUnknownOutcome } from '../api/stockReceipts';
import { useStaffApi } from './context';
import { stockKeys } from './stock';

// A3 "Nazorat": the keys sit under ['owner', 'stock'], so a write-off refreshes balances, history and the reports.

export function useStockWriteoffs(query: StockPeriodQuery | null) {
  const api = useStaffApi();
  return useInfiniteQuery({
    queryKey: [...stockKeys.all, 'writeoffs', query],
    queryFn: ({ pageParam }) => fetchStockWriteoffs(api, query as StockPeriodQuery, pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.next_cursor ?? undefined,
    enabled: query !== null,
    retry: false,
  });
}

export function useStockWaste(query: StockPeriodQuery | null) {
  const api = useStaffApi();
  return useQuery({ queryKey: [...stockKeys.all, 'waste', query], queryFn: () => fetchStockWaste(api, query as StockPeriodQuery), enabled: query !== null, retry: false });
}

export function useStockNoRecipe(query: StockPeriodQuery | null) {
  const api = useStaffApi();
  return useQuery({ queryKey: [...stockKeys.all, 'no-recipe', query], queryFn: () => fetchStockNoRecipe(api, query as StockPeriodQuery), enabled: query !== null, retry: false });
}

function useControlMutation<V, R>(run: (variables: V) => Promise<R>, onSuccess?: (result: R) => void) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: run,
    onSuccess: async (result) => {
      await queryClient.invalidateQueries({ queryKey: stockKeys.all });
      onSuccess?.(result);
    },
    // It may have been written after all: read the lists again. Not awaited, the form stays usable meanwhile
    onError: (error) => {
      if (isUnknownOutcome(error)) void queryClient.invalidateQueries({ queryKey: stockKeys.all });
    },
  });
}

export function useSetStockThresholds(branchId: number, onSuccess?: () => void) {
  const api = useStaffApi();
  return useControlMutation((items: StockThresholdItem[]) => setStockThresholds(api, branchId, items), onSuccess);
}

export function useCreateStockWriteoff(onSuccess?: (saved: StockWriteoffSaved) => void) {
  const api = useStaffApi();
  return useControlMutation((input: StockWriteoffInput) => createStockWriteoff(api, input), onSuccess);
}

export function useVoidStockWriteoff(onSuccess?: (voided: StockWriteoffVoided) => void) {
  const api = useStaffApi();
  return useControlMutation(({ uuid, reason }: { uuid: string; reason: string }) => voidStockWriteoff(api, uuid, reason), onSuccess);
}
