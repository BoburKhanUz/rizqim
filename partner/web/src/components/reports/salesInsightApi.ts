'use client';

import { useMutation, useQuery } from '@tanstack/react-query';
import { ReportDownloadError, unwrap, useStaffApi, type OkData, type StaffApi } from '@rizqim/staff';

// The restaurant sales insight of the owner (docs/ANALYTICS_PLAN.md 4.4, 4.8): weekdays and the hour heatmap, the compare
// to an earlier period, the branches side by side, the cancellations and the service quality. Every figure is the
// server's; nothing here counts. Money arrives as a decimal string.

export type CompareMode = 'previous_period' | 'previous_year';
export type CompareChoice = 'none' | CompareMode;
export type SalesInsight = OkData<'report.sales'>;
export type WeekdayRow = NonNullable<SalesInsight['weekdays']>[number];
export type Heatmap = NonNullable<SalesInsight['heatmap']>;
export type BranchesReport = OkData<'report.branches'>;
export type BranchRow = BranchesReport['branches'][number];
export type CancellationsReport = OkData<'report.cancellations'>;
export type QualityReport = OkData<'report.quality'>;

// `{absolute, percent}` of one summary key; `percent` is null when the earlier period was 0
export interface DeltaValue {
  absolute: number | string;
  percent: number | null;
}

// `previous` is the same shape as the report; the spec leaves it open, so the part the screen reads is typed here
export interface PreviousSales {
  period?: { from: string; to: string };
  summary?: { orders_count: number; delivered_count: number; canceled_count: number; revenue: string; average_check: string };
}

export interface InsightQuery {
  from: string;
  to: string;
  branch_id?: number;
}

export type AnalysisReport = 'weekdays' | 'heatmap' | 'branches' | 'cancellations' | 'quality';
export type AnalysisFormat = 'csv' | 'xlsx';

export interface AnalysisExportQuery extends InsightQuery {
  report: AnalysisReport | 'hourly';
  format: AnalysisFormat;
  compare?: CompareMode;
}

export const insightKeys = {
  sales: (query: InsightQuery, compare: CompareChoice) => ['owner', 'reports', 'insight', 'sales', query, compare] as const,
  branches: (query: InsightQuery, compare: CompareChoice) => ['owner', 'reports', 'insight', 'branches', query, compare] as const,
  cancellations: (query: InsightQuery) => ['owner', 'reports', 'insight', 'cancellations', query] as const,
  quality: (query: InsightQuery) => ['owner', 'reports', 'insight', 'quality', query] as const,
};

const compareParam = (compare: CompareChoice) => (compare === 'none' ? {} : { compare });

export function useSalesInsight(query: InsightQuery | null, compare: CompareChoice) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    queryKey: insightKeys.sales(query ?? { from: '', to: '' }, compare),
    queryFn: async () =>
      unwrap(await api.client.GET('/v1/owner/reports/sales', { params: { query: { ...(query as InsightQuery), group_by: 'day', include: 'weekdays,heatmap', ...compareParam(compare) } } })).data,
  });
}

export function useBranchesReport(query: InsightQuery | null, compare: CompareChoice) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    queryKey: insightKeys.branches(query ?? { from: '', to: '' }, compare),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/branches', { params: { query: { ...(query as InsightQuery), ...compareParam(compare) } } })).data,
  });
}

export function useCancellationsReport(query: InsightQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    queryKey: insightKeys.cancellations(query ?? { from: '', to: '' }),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/cancellations', { params: { query: query as InsightQuery } })).data,
  });
}

export function useQualityReport(query: InsightQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    queryKey: insightKeys.quality(query ?? { from: '', to: '' }),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/quality', { params: { query: query as InsightQuery } })).data,
  });
}

// The query of an export call: the hourly file has its own endpoint and takes no `report` and no `compare`
export function exportParams(query: AnalysisExportQuery): { path: '/v1/owner/reports/export' | '/v1/owner/reports/hourly/export'; params: Record<string, string | number> } {
  const { report, format, compare, from, to, branch_id: branchId } = query;
  const base: Record<string, string | number> = { from, to, format, ...(branchId ? { branch_id: branchId } : {}) };
  if (report === 'hourly') return { path: '/v1/owner/reports/hourly/export', params: base };
  return { path: '/v1/owner/reports/export', params: { ...base, report, ...(report === 'branches' && compare ? { compare } : {}) } };
}

export interface AnalysisFile {
  blob: Blob;
  filename: string;
}

export function filenameFrom(header: string | null): string | undefined {
  if (!header) return undefined;
  const encoded = /filename\*\s*=\s*UTF-8''([^;]+)/i.exec(header)?.[1];
  if (encoded) {
    try {
      return decodeURIComponent(encoded.trim());
    } catch {
      // fall through to the plain name
    }
  }
  return /filename\s*=\s*"?([^";]+)"?/i.exec(header)?.[1]?.trim() || undefined;
}

export const analysisFilename = (query: AnalysisExportQuery): string => `rizqim-${query.report}-${query.from}_${query.to}.${query.format}`;

// GET /owner/reports/export (or /hourly/export): the file as a Blob, fetched with the session's token. A refusal is a ReportDownloadError.
export async function downloadAnalysis(api: StaffApi, query: AnalysisExportQuery): Promise<AnalysisFile> {
  const { path, params } = exportParams(query);
  // The generated client types the query per path; the two paths share the keys used here
  const result = await api.client.GET(path as '/v1/owner/reports/export', { params: { query: params as never }, parseAs: 'blob' });
  if (!result.response.ok) {
    const retryAfter = Number(result.response.headers.get('Retry-After'));
    throw new ReportDownloadError(result.response.status, result.error, Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter : undefined);
  }
  return { blob: result.data as unknown as Blob, filename: filenameFrom(result.response.headers.get('Content-Disposition')) ?? analysisFilename(query) };
}

export function useDownloadAnalysis(options: { onSuccess?: (file: AnalysisFile) => void; onError?: (error: unknown) => void; onSettled?: () => void } = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (query: AnalysisExportQuery) => downloadAnalysis(api, query) });
}
