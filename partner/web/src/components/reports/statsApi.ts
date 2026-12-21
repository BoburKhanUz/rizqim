'use client';

import { useMutation, useQuery } from '@tanstack/react-query';
import { ReportDownloadError, unwrap, useStaffApi, type StaffApi } from '@rizqim/staff';
import { filenameFrom } from './salesInsightApi';

// The customer and funnel statistics of the owner (T4, docs/API.md "owner/reports/customers|cohorts|funnel|menu-conversion"
// and "owner/marketing/campaigns/{id}/report"). Every figure is the server's; nothing here counts. A null is "not counted /
// not available" and is shown as "—", never as 0. Money arrives as a decimal string.

export interface StatsQuery {
  from: string;
  to: string;
  branch_id?: number;
}

type Body<T> = T extends { data: infer D } ? D : never;
type Json<Op> = Op extends { responses: { 200: { content: { 'application/json': infer B } } } } ? Body<B> : never;
// The typed client's answers, by path
type Paths = import('@rizqim/api-client').paths;
export type CustomersReport = Json<Paths['/v1/owner/reports/customers']['get']>;
export type CohortsReport = Json<Paths['/v1/owner/reports/cohorts']['get']>;
export type FunnelReport = Json<Paths['/v1/owner/reports/funnel']['get']>;
export type MenuConversionReport = Json<Paths['/v1/owner/reports/menu-conversion']['get']>;
export type CampaignReport = Json<Paths['/v1/owner/marketing/campaigns/{id}/report']['get']>;

export const statsKeys = {
  customers: (query: StatsQuery) => ['owner', 'reports', 'stats', 'customers', query] as const,
  cohorts: (months: number) => ['owner', 'reports', 'stats', 'cohorts', months] as const,
  funnel: (query: StatsQuery) => ['owner', 'reports', 'stats', 'funnel', query] as const,
  menu: (query: StatsQuery) => ['owner', 'reports', 'stats', 'menu', query] as const,
  campaign: (id: number, query: StatsQuery) => ['owner', 'marketing', 'campaign-report', id, query] as const,
};

const EMPTY: StatsQuery = { from: '', to: '' };

// A refusal (403 store_wide_report / staff_session_not_allowed, 422) is an answer, not a flaky network: no retry
export function useCustomersReport(query: StatsQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    retry: false,
    queryKey: statsKeys.customers(query ?? EMPTY),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/customers', { params: { query: query as StatsQuery } })).data,
  });
}

export function useCohortsReport(months: number, enabled = true) {
  const api = useStaffApi();
  return useQuery({
    enabled,
    retry: false,
    queryKey: statsKeys.cohorts(months),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/cohorts', { params: { query: { months } } })).data,
  });
}

export function useFunnelReport(query: StatsQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    retry: false,
    queryKey: statsKeys.funnel(query ?? EMPTY),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/funnel', { params: { query: { from: query!.from, to: query!.to } } })).data,
  });
}

export function useMenuConversion(query: StatsQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    retry: false,
    queryKey: statsKeys.menu(query ?? EMPTY),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/menu-conversion', { params: { query: { from: query!.from, to: query!.to, limit: 50 } } })).data,
  });
}

export function useCampaignReport(id: number, query: StatsQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    retry: false,
    queryKey: statsKeys.campaign(id, query ?? EMPTY),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/marketing/campaigns/{id}/report', { params: { path: { id }, query: { from: query!.from, to: query!.to } } })).data,
  });
}

export type StatsReport = 'customers' | 'cohorts' | 'funnel' | 'menu_conversion';
export type StatsFormat = 'csv' | 'xlsx';

export interface StatsExportQuery {
  report: StatsReport;
  format: StatsFormat;
  from?: string;
  to?: string;
  branch_id?: number;
  months?: number;
}

// The query of an export call: cohorts take `months`, the rest a period (and customers a branch)
export function statsExportParams(query: StatsExportQuery): Record<string, string | number> {
  const { report, format, from, to, branch_id: branchId, months } = query;
  if (report === 'cohorts') return { report, format, ...(months ? { months } : {}) };
  return { report, format, ...(from ? { from } : {}), ...(to ? { to } : {}), ...(report === 'customers' && branchId ? { branch_id: branchId } : {}) };
}

export const statsFilename = (query: StatsExportQuery): string => `rizqim-${query.report}-${query.report === 'cohorts' ? `${query.months ?? 12}m` : `${query.from}_${query.to}`}.${query.format}`;

export async function downloadStats(api: StaffApi, query: StatsExportQuery): Promise<{ blob: Blob; filename: string }> {
  const result = await api.client.GET('/v1/owner/reports/export', { params: { query: statsExportParams(query) as never }, parseAs: 'blob' });
  if (!result.response.ok) {
    const retryAfter = Number(result.response.headers.get('Retry-After'));
    throw new ReportDownloadError(result.response.status, result.error, Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter : undefined);
  }
  return { blob: result.data as unknown as Blob, filename: filenameFrom(result.response.headers.get('Content-Disposition')) ?? statsFilename(query) };
}

export function useDownloadStats(options: { onSuccess?: (file: { blob: Blob; filename: string }) => void; onError?: (error: unknown) => void; onSettled?: () => void } = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (query: StatsExportQuery) => downloadStats(api, query) });
}
