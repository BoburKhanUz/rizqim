'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ReportDownloadError, unwrap, useStaffApi, type JsonRequest, type OkData, type StaffApi } from '@rizqim/staff';

// The day report, the hourly sales, the accountant's workbook and the daily Telegram report's settings of the owner
// (docs/H_DESIGN.md, 4-6). Every figure is the server's; nothing here counts. Money arrives as a decimal string.

export type DayReport = OkData<'report.day'>;

/** One line of the day beside the takings: how many, the sum, its cash part. */
export interface DayApart {
  count: number;
  amount: string;
  cash: string;
}

const DRAWER_KEYS = ['opening', 'sales', 'repayments', 'deposits', 'vouchers', 'banquets', 'tips', 'couriers_in', 'cash_in', 'refunds', 'deposit_refunds', 'banquet_refunds', 'tip_payouts', 'expenses', 'couriers_out', 'owner', 'collection', 'count_over', 'between_in', 'count_short', 'between_out', 'expected'] as const;
export type DayDrawer = Record<(typeof DRAWER_KEYS)[number], string>;

/** Wave L's lines of the day report (docs/API.md); null where the server is older and sends none. */
export function readDayExtras(report: DayReport): { drawer: DayDrawer | null; tills: number | null; repayments: DayApart | null; depositsTaken: DayApart | null; depositsRefunded: DayApart | null } {
  const loose = report as unknown as { cash: { drawer?: Partial<DayDrawer>; tills?: number }; repayments?: DayApart; deposits?: { taken: DayApart; refunded: DayApart } };
  const some = (line: DayApart | undefined) => (line && line.count > 0 ? line : null);
  const drawer = loose.cash.drawer;
  return {
    drawer: drawer ? (Object.fromEntries(DRAWER_KEYS.map((key) => [key, drawer[key] ?? '0.00'])) as DayDrawer) : null,
    // How many tills the drawer's lines add up; cash handed on between the shifts of one till is counted once
    tills: loose.cash.tills ?? null,
    repayments: some(loose.repayments),
    depositsTaken: some(loose.deposits?.taken),
    depositsRefunded: some(loose.deposits?.refunded),
  };
}

export type HourlyReport = OkData<'report.hourly'>;
export type HourRow = HourlyReport['hours'][number];
export type DailySettings = OkData<'dailyReportSettings.show'>;
export type DailyRecipients = 'owners' | 'store_chat';

export type DailySettingsInput = JsonRequest<'dailyReportSettings.update'>;

export interface DayQuery {
  date: string;
  branch_id?: number;
}

export interface RangeQuery {
  from: string;
  to: string;
  branch_id?: number;
}

export const dayKeys = {
  day: (query: DayQuery) => ['owner', 'reports', 'day', query] as const,
  hourly: (query: RangeQuery) => ['owner', 'reports', 'hourly', query] as const,
  settings: ['owner', 'reports', 'daily-settings'] as const,
};

export function useDayReport(query: DayQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    queryKey: dayKeys.day(query ?? { date: '' }),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/day', { params: { query: query as DayQuery } })).data,
  });
}

export function useHourlyReport(query: RangeQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    queryKey: dayKeys.hourly(query ?? { from: '', to: '' }),
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/hourly', { params: { query: query as RangeQuery } })).data,
  });
}

export function useDailySettings(enabled: boolean) {
  const api = useStaffApi();
  return useQuery({
    enabled,
    queryKey: dayKeys.settings,
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/reports/daily-settings')).data,
  });
}

export function useSaveDailySettings() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (body: DailySettingsInput) => unwrap(await api.client.PUT('/v1/owner/reports/daily-settings', { body })).data,
    onSuccess: (data) => queryClient.setQueryData(dayKeys.settings, data),
  });
}

// "Sinov yuborish" (no date: the last business day) and "Qayta yuborish" (a chosen business day)
export function useSendDailyTest() {
  const api = useStaffApi();
  return useMutation({
    mutationFn: async (date: string | null) => unwrap(await api.client.POST('/v1/owner/reports/daily-settings/test', { body: date ? { date } : {} })).data,
  });
}

export interface AccountingFile {
  blob: Blob;
  filename: string;
}

function filenameFrom(header: string | null): string | undefined {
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

export const accountingFilename = (query: RangeQuery): string => `rizqim_buxgalteriya_${query.from.replaceAll('-', '')}_${query.to.replaceAll('-', '')}.xlsx`;

// GET /owner/reports/accounting-export: the xlsx as a Blob, fetched with the session's token. A refusal is a ReportDownloadError.
export async function downloadAccounting(api: StaffApi, query: RangeQuery): Promise<AccountingFile> {
  const result = await api.client.GET('/v1/owner/reports/accounting-export', { params: { query }, parseAs: 'blob' });
  if (!result.response.ok) {
    const retryAfter = Number(result.response.headers.get('Retry-After'));
    throw new ReportDownloadError(result.response.status, result.error, Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter : undefined);
  }
  return { blob: result.data as unknown as Blob, filename: filenameFrom(result.response.headers.get('Content-Disposition')) ?? accountingFilename(query) };
}

export function useDownloadAccounting(options: { onSuccess?: (file: AccountingFile) => void; onError?: (error: unknown) => void } = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (query: RangeQuery) => downloadAccounting(api, query) });
}
