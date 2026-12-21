import { ApiError } from '@/lib/api/client';
import type { StatementDiagnostic } from '@/lib/api/finance';
import type { MessageKey } from '@/i18n';

// Davr akti (T2): the pure parts of the store card's statement tab. No amount is ever computed here: a sum is shown as the
// decimal string the backend sent (only grouped in thousands for reading, never through a number).

const NBSP = '\u00A0';

// "1250000.50" -> "1 250 000,50 so'm": the backend's own digits, whole and fraction, only grouped and with a comma. Nothing
// is padded, cut or rounded (a value without a fraction is shown without one)
export function statementMoney(value: string | null | undefined): string {
  const text = String(value ?? '').trim();
  const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(text);
  if (!match) return text === '' ? '—' : text;
  const [, sign = '', whole = '', fraction = ''] = match;
  const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);
  return `${sign}${grouped}${fraction ? `,${fraction}` : ''}${NBSP}so'm`;
}

// --- Period ---------------------------------------------------------------------------------------------------------------

export const MAX_PERIOD_DAYS = 366;
// The zone the dates are of when the store names none
export const DEFAULT_TIMEZONE = 'Asia/Tashkent';

const isTimezone = (zone: string): boolean => {
  try {
    new Intl.DateTimeFormat('en-CA', { timeZone: zone });
    return true;
  } catch {
    return false;
  }
};

// The store's own zone when the store object carries one (the card's profile names none today), else Asia/Tashkent
export function storeTimezone(store: unknown): string {
  const zone = isRecord(store) ? store.timezone : undefined;
  return typeof zone === 'string' && zone !== '' && isTimezone(zone) ? zone : DEFAULT_TIMEZONE;
}

// Today in `timeZone` as Y-m-d (an unknown zone is read as Asia/Tashkent)
export function todayIn(timeZone: string = DEFAULT_TIMEZONE, now = new Date()): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: isTimezone(timeZone) ? timeZone : DEFAULT_TIMEZONE, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

// "2026-12-01T09:00:00+05:00" -> "01.12.2026 09:00" on the clock of `timeZone` (the period's own zone, never the
// browser's); a value that is not a moment is shown as it came
export function momentInZone(value: string | null | undefined, timeZone: string): string {
  if (!value) return '—';
  const moment = new Date(value);
  if (Number.isNaN(moment.getTime())) return value;
  const parts = new Intl.DateTimeFormat('en-GB', { timeZone: isTimezone(timeZone) ? timeZone : DEFAULT_TIMEZONE, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(moment);
  const part = (type: Intl.DateTimeFormatPartTypes) => parts.find((item) => item.type === type)?.value ?? '';
  return `${part('day')}.${part('month')}.${part('year')} ${part('hour')}:${part('minute')}`;
}

// The UTC midnight of a calendar day, or null when the text is not a real day: 2026-02-31 is none (Date would roll it
// into March), nor is 29 February of a year that is not a leap year
function utcDay(value: string): number | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  if (!match) return null;
  const [, year, month, date] = match.map(Number) as [number, number, number, number];
  const time = Date.UTC(year, month - 1, date);
  const check = new Date(time);
  return check.getUTCFullYear() === year && check.getUTCMonth() === month - 1 && check.getUTCDate() === date ? time : null;
}

export const MONTH_NAMES = ['Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'Iyun', 'Iyul', 'Avgust', 'Sentabr', 'Oktabr', 'Noyabr', 'Dekabr'] as const;

const pad = (value: number) => String(value).padStart(2, '0');

export interface PeriodPreset {
  id: string;
  from: string;
  to: string;
  // The month's number (1-12), for its name
  month: number;
  year: number;
}

// The current month up to today, then the five months before it in full
export function monthPresets(today = todayIn(), count = 6): PeriodPreset[] {
  const [year, month] = today.split('-').map(Number) as [number, number];
  const presets: PeriodPreset[] = [];
  for (let back = 0; back < count; back += 1) {
    const index = year * 12 + (month - 1) - back;
    const y = Math.floor(index / 12);
    const m = (index % 12) + 1;
    const last = new Date(Date.UTC(y, m, 0)).getUTCDate();
    presets.push({ id: `${y}-${pad(m)}`, from: `${y}-${pad(m)}-01`, to: back === 0 ? today : `${y}-${pad(m)}-${pad(last)}`, month: m, year: y });
  }
  return presets;
}

export type PeriodProblem = 'invalid' | 'order' | 'future' | 'long';

// Why a from/to pair is not asked for (the backend says the same with a 422); null when it can be
export function periodProblem(from: string, to: string, today = todayIn()): PeriodProblem | null {
  const start = utcDay(from);
  const end = utcDay(to);
  if (start === null || end === null) return 'invalid';
  if (end < start) return 'order';
  if (from > today) return 'future';
  if ((end - start) / 86_400_000 + 1 > MAX_PERIOD_DAYS) return 'long';
  return null;
}

// --- Diagnostics ----------------------------------------------------------------------------------------------------------

// Every `invariant` the backend names (StatementUnbalanced constants and the finance:statement-check kinds) in Uzbek;
// a code not listed is shown as it came
export const INVARIANT_LABEL: Record<string, MessageKey> = {
  balance: 'stores_statement_inv_balance',
  partition: 'stores_statement_inv_partition',
  chain: 'stores_statement_inv_chain',
  amount: 'stores_statement_inv_amount',
  netting_mirror: 'stores_statement_inv_netting_mirror',
  live_balance: 'stores_statement_inv_live_balance',
  pre_ledger_balance: 'stores_statement_inv_pre_ledger_balance',
  chronology: 'stores_statement_inv_chronology',
  net: 'stores_statement_inv_net',
  balance_without_rows: 'stores_statement_inv_balance_without_rows',
  null_created_at: 'stores_statement_inv_null_created_at',
  created_at_backwards: 'stores_statement_inv_created_at_backwards',
};

export const ACCOUNT_LABEL: Record<string, MessageKey> = { wallet: 'stores_statement_wallet', debt: 'stores_statement_debt' };

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

// The `diagnostics` of a refused statement (409 `statement_unbalanced`), read defensively: [] for any other error
export function diagnosticsOf(error: unknown): StatementDiagnostic[] | null {
  if (!(error instanceof ApiError) || error.status !== 409 || error.code !== 'statement_unbalanced') return null;
  const list = error.data.diagnostics;
  if (!Array.isArray(list)) return [];
  return list.filter(isRecord).map((item) => ({
    invariant: String(item.invariant ?? ''),
    account: typeof item.account === 'string' ? item.account : null,
    row_id: typeof item.row_id === 'number' ? item.row_id : null,
    detail: typeof item.detail === 'string' ? item.detail : '',
  }));
}
