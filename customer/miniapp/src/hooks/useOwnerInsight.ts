import { useQuery } from '@tanstack/react-query';
import { unwrap, useStaffApi } from '@rizqim/staff';

// The weekdays and the change against the previous period (GET /owner/reports/sales) and the cancellation reasons
// (GET /owner/reports/cancellations) of a period of days of the store's calendar. Asked only when `enabled`.
export function useOwnerInsight(period: { from: string; to: string } | null, enabled: boolean) {
  const api = useStaffApi();
  const query = period ? { from: period.from, to: period.to } : null;
  const active = enabled && query !== null;
  const sales = useQuery({
    enabled: active,
    queryKey: ['owner', 'insight', 'sales', query],
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/sales', { params: { query: { ...(query as { from: string; to: string }), group_by: 'day', include: 'weekdays', compare: 'previous_period' } } })).data,
  });
  const cancellations = useQuery({
    enabled: active,
    queryKey: ['owner', 'insight', 'cancellations', query],
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/cancellations', { params: { query: query as { from: string; to: string } } })).data,
  });
  return { sales, cancellations };
}

