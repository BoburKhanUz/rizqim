import { useQuery } from '@tanstack/react-query';
import { isStaffApiError, unwrap, useStaffApi } from '@rizqim/staff';

// New, returning and repeat rate of a period of days of the store's calendar (GET /owner/reports/customers). Only the
// summary is used: the list of regulars (`top`) is never read on this screen. A 403 (a caller bound to one branch, or a
// PIN session) is a final answer, not worth retrying.
export function useOwnerCustomers(period: { from: string; to: string } | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: period !== null,
    queryKey: ['owner', 'customers', period],
    retry: (count, err) => !(isStaffApiError(err) && err.status === 403) && count < 2,
    queryFn: async () => {
      const range = period as { from: string; to: string };
      const data = unwrap(await api.client.GET('/v1/owner/reports/customers', { params: { query: { from: range.from, to: range.to } } })).data;
      // Only what the block shows; `top` (names, phones) stays out of the cache
      return { collecting: data.collecting, computedAt: data.computed_at, summary: data.summary };
    },
  });
}
