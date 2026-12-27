import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { fetchTillSyncErrors, type TillSyncErrorPage, type TillSyncErrorsQuery } from '../api/syncErrors';
import { useStaffApi } from './context';
import type { QueryExtras } from './orders';

export const tillSyncErrorKeys = {
  all: ['pos', 'sync-errors'] as const,
  page: (query: TillSyncErrorsQuery) => ['pos', 'sync-errors', query] as const,
};

// The tills' unsettled sync errors, a page at a time (no polling): the previous page stays on screen while the next loads.
export function useTillSyncErrors(query: TillSyncErrorsQuery = {}, options: QueryExtras<TillSyncErrorPage> = {}) {
  const api = useStaffApi();
  return useQuery({ placeholderData: keepPreviousData, ...options, queryKey: tillSyncErrorKeys.page(query), queryFn: () => fetchTillSyncErrors(api, query) });
}
