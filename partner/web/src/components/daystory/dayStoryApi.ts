'use client';

import { useQuery } from '@tanstack/react-query';
import { unwrap, useStaffApi, type OkData } from '@rizqim/staff';

// GET /v1/owner/reports/day-story: a finished business day (yesterday when no date is asked) against the same weekday
// before it, and the reasons of the difference in money. Every figure and every reason is the server's.
export type DayStory = OkData<'report.dayStory'>;
export type StoryReason = DayStory['reasons'][number];

export interface DayStoryQuery {
  date?: string;
  branch_id?: number;
}

export function useDayStory(query: DayStoryQuery) {
  const api = useStaffApi();
  return useQuery({
    queryKey: ['owner', 'reports', 'day-story', query],
    // A panel left open over the night has a new yesterday, and an open shift gets closed
    refetchInterval: 10 * 60_000,
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/day-story', { params: { query } })).data,
  });
}
