import { useQuery } from '@tanstack/react-query';
import { fetchKitchenSilence, type KitchenSilence } from '../api/kitchenSilence';
import { useStaffApi } from './context';
import type { QueryExtras } from './orders';

const POLL_MS = 60_000;

export function useKitchenSilence(branchId?: number, options: QueryExtras<KitchenSilence> = {}) {
  const api = useStaffApi();
  return useQuery({ refetchInterval: POLL_MS, ...options, queryKey: ['kitchen-silence', branchId ?? null] as const, queryFn: () => fetchKitchenSilence(api, branchId) });
}
