import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  createStockCount,
  fetchStockCount,
  fetchStockCountReview,
  fetchStockCounts,
  fetchStockCountVariance,
  runStockCountAction,
  saveStockCountLines,
  type StockCount,
  type StockCountAction,
  type StockCountCreateInput,
  type StockCountLineInput,
} from '../api/stockCounts';
import { useStaffApi } from './context';
import { stockKeys } from './stock';

// A3 "Sanoq": the keys sit under ['owner', 'stock'], so a posted count refreshes balances and history too.
export const stockCountKeys = {
  list: (branchId: number) => [...stockKeys.all, 'counts', 'list', branchId] as const,
  detail: (uuid: string) => [...stockKeys.all, 'counts', 'detail', uuid] as const,
  review: (uuid: string) => [...stockKeys.all, 'counts', 'review', uuid] as const,
  variance: (uuid: string) => [...stockKeys.all, 'counts', 'variance', uuid] as const,
};

export function useStockCounts(branchId: number) {
  const api = useStaffApi();
  return useInfiniteQuery({
    queryKey: stockCountKeys.list(branchId),
    queryFn: ({ pageParam }) => fetchStockCounts(api, branchId, pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.next_cursor ?? undefined,
    retry: false,
  });
}

export function useStockCount(uuid: string) {
  const api = useStaffApi();
  return useQuery({ queryKey: stockCountKeys.detail(uuid), queryFn: () => fetchStockCount(api, uuid), retry: false });
}

// enabled false: the person may not review, nothing is asked
export function useStockCountReview(uuid: string, enabled: boolean) {
  const api = useStaffApi();
  return useQuery({ queryKey: stockCountKeys.review(uuid), queryFn: () => fetchStockCountReview(api, uuid), enabled, retry: false, staleTime: 0 });
}

export function useStockCountVariance(uuid: string, enabled: boolean) {
  const api = useStaffApi();
  return useQuery({ queryKey: stockCountKeys.variance(uuid), queryFn: () => fetchStockCountVariance(api, uuid), enabled, retry: false });
}

export function useCreateStockCount(onSuccess?: (count: StockCount) => void) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (input: StockCountCreateInput) => createStockCount(api, input),
    onSuccess: async ({ count }) => {
      await queryClient.invalidateQueries({ queryKey: stockKeys.all });
      onSuccess?.(count);
    },
    // It may have been opened after all (or another one is open): read the list again
    onError: () => void queryClient.invalidateQueries({ queryKey: stockKeys.all }),
  });
}

// Autosave of draft lines: only the count is read again, the typed text stays on screen
export function useSaveStockCountLines(uuid: string) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (lines: StockCountLineInput[]) => saveStockCountLines(api, uuid, lines),
    onSettled: () => void queryClient.invalidateQueries({ queryKey: stockCountKeys.detail(uuid) }),
  });
}

// Submit, reopen, cancel, post. A refusal may mean the count changed meanwhile: read again either way
export function useStockCountAction(uuid: string, onSuccess?: () => void) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (input: StockCountAction) => runStockCountAction(api, uuid, input),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: stockKeys.all });
      onSuccess?.();
    },
    onError: () => void queryClient.invalidateQueries({ queryKey: stockKeys.all }),
  });
}
