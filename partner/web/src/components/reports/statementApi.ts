'use client';

import { useMutation, useQuery } from '@tanstack/react-query';
import { ReportDownloadError, unwrap, useStaffApi, type OkData, type StaffApi } from '@rizqim/staff';
import type { Language } from '@rizqim/ui';
import { addDays, daysInRange, DEFAULT_TIMEZONE, isDay, startOfMonth, MAX_REPORT_DAYS, type DayRange } from './period';

// Davr akti (docs/API.md "Davr akti (T2)"): the two accounts of the store over a period. Every figure is the server's
// decimal string; nothing here adds, subtracts or rounds. Strings are only split into digits for display.

export type Statement = OkData<'statement.show'>;
export type StatementAccount = Statement['accounts']['wallet'];
export type StatementFormat = 'csv' | 'xlsx';

export const statementKeys = {
  show: (query: DayRange | null) => ['owner', 'finance', 'statement', query] as const,
};

export function useStatement(query: DayRange | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    queryKey: statementKeys.show(query),
    // A refused period (409/403/422) is an answer, not a flaky network: asking again returns the same refusal
    retry: false,
    queryFn: async () => unwrap(await api.client.GET('/v1/owner/finance/statement', { params: { query: query as DayRange } })).data,
  });
}

// --- Money as text ---------------------------------------------------------------------------------------------------

const DECIMAL = /^(-?)(\d+)(?:\.(\d+))?$/;
const CURRENCY: Record<Language, string> = { uz: "so'm", ru: 'сум', en: 'UZS' };
const NBSP = ' ';

// "1250000.50" → "1 250 000,50 so'm". The digits are the server's own, only grouped; a value that is not a decimal
// string is shown as it came. No Number() anywhere: tiyin never pass through a float.
export function formatDecimal(value: string, language: Language, withCurrency = true): string {
  const match = DECIMAL.exec(value);
  if (!match) return value;
  const [, sign = '', whole = '', fraction] = match;
  const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, language === 'en' ? ',' : NBSP);
  const text = `${sign}${grouped}${fraction !== undefined ? `${language === 'en' ? '.' : ','}${fraction}` : ''}`;
  return withCurrency ? `${text}${NBSP}${CURRENCY[language]}` : text;
}

// A zero amount as the server writes it ("0.00", "-0.00")
export const isZeroDecimal = (value: string): boolean => /^-?0+(\.0+)?$/.test(value);

// --- Moments -----------------------------------------------------------------------------------------------------------

// "2026-10-21T08:00:00+05:00" → "21.10.2026 08:00" on the clock of `timeZone` (the statement's own zone, never the
// browser's). An unknown zone falls back to the default one; a value that is not a moment is shown as it came.
export function formatInZone(value: string, timeZone: string): string {
  const moment = new Date(value);
  if (Number.isNaN(moment.getTime())) return value;
  const parts = (zone: string) =>
    new Intl.DateTimeFormat('en-GB', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(moment);
  let list: Intl.DateTimeFormatPart[];
  try {
    list = parts(timeZone);
  } catch {
    list = parts(DEFAULT_TIMEZONE);
  }
  const part = (type: Intl.DateTimeFormatPartTypes) => list.find((item) => item.type === type)?.value ?? '';
  return `${part('day')}.${part('month')}.${part('year')} ${part('hour')}:${part('minute')}`;
}

// --- Period ----------------------------------------------------------------------------------------------------------

export type StatementPreset = 'lastMonth' | 'thisMonth' | 'last3' | 'thisYear' | 'custom';
export const STATEMENT_PRESETS: readonly StatementPreset[] = ['lastMonth', 'thisMonth', 'last3', 'thisYear', 'custom'];

// The first day of the month `count` months before the month of `day`
function monthsBack(day: string, count: number): string {
  let start = startOfMonth(day);
  for (let i = 0; i < count; i += 1) start = startOfMonth(addDays(start, -1));
  return start;
}

// The days of a preset from the store's today: months are whole calendar months of the store's own calendar
export function resolveStatementPeriod(preset: StatementPreset, today: string, custom: Partial<DayRange>): DayRange | null {
  switch (preset) {
    case 'lastMonth':
      return { from: monthsBack(today, 1), to: addDays(startOfMonth(today), -1) };
    case 'thisMonth':
      return { from: startOfMonth(today), to: today };
    case 'last3':
      return { from: monthsBack(today, 3), to: addDays(startOfMonth(today), -1) };
    case 'thisYear':
      return { from: `${today.slice(0, 4)}-01-01`, to: today };
    case 'custom':
      return custom.from && custom.to ? { from: custom.from, to: custom.to } : null;
  }
}

export type StatementPeriodProblem = 'missing' | 'reversed' | 'too_long' | 'future';

export function statementPeriodProblem(range: DayRange | null, today: string | null): StatementPeriodProblem | null {
  if (!range || !isDay(range.from) || !isDay(range.to)) return 'missing';
  const days = daysInRange(range);
  if (days < 1) return 'reversed';
  if (days > MAX_REPORT_DAYS) return 'too_long';
  if (today && range.from > today) return 'future';
  return null;
}

// --- File ------------------------------------------------------------------------------------------------------------

export interface StatementFile {
  blob: Blob;
  filename: string;
}

// The most ledger rows a file holds (StoreStatementExport): the owner's 422 `too_many_rows` names no limit of its own
export const STATEMENT_EXPORT_LIMIT: Record<StatementFormat, number> = { csv: 200000, xlsx: 100000 };

export const statementFilename = (range: DayRange, format: StatementFormat): string => `rizqim_akt_${range.from}_${range.to}.${format}`;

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

// GET /owner/finance/statement/export: the file as a Blob, fetched with the session's token. A refusal is a ReportDownloadError.
export async function downloadStatement(api: StaffApi, range: DayRange, format: StatementFormat): Promise<StatementFile> {
  const result = await api.client.GET('/v1/owner/finance/statement/export', { params: { query: { ...range, format } }, parseAs: 'blob' });
  if (!result.response.ok) {
    const retryAfter = Number(result.response.headers.get('Retry-After'));
    throw new ReportDownloadError(result.response.status, result.error, Number.isFinite(retryAfter) && retryAfter > 0 ? retryAfter : undefined);
  }
  return { blob: result.data as unknown as Blob, filename: filenameFrom(result.response.headers.get('Content-Disposition')) ?? statementFilename(range, format) };
}

export interface StatementDownloadInput {
  range: DayRange;
  format: StatementFormat;
}

export function useDownloadStatement(options: { onSuccess?: (file: StatementFile) => void; onError?: (error: unknown, input: StatementDownloadInput) => void; onSettled?: () => void } = {}) {
  const api = useStaffApi();
  return useMutation({ ...options, mutationFn: (input: StatementDownloadInput) => downloadStatement(api, input.range, input.format) });
}
