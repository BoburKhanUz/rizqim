import { formatMoney, formatNumber, NBSP, type Language } from '@rizqim/ui';
import type { Translate } from '@/i18n';

// Display helpers of the sales insight. Nothing here changes a number: the server's figures go through the shared
// formatters as they arrived (money from its decimal string, never through float arithmetic).

// +12% / −3% / 0%; "—" when the earlier period was 0 (the server's null), never "∞" or 0%
export function formatDeltaPercent(percent: number | null | undefined): string {
  if (percent === null || percent === undefined) return '—';
  if (percent > 0) return `+${percent}%`;
  if (percent < 0) return `−${Math.abs(percent)}%`;
  return '0%';
}

const CURRENCY: Record<Language, string> = { uz: "so'm", ru: 'сум', en: 'UZS' };

// A money decimal string as text, without turning it into a float: the integer part grouped, up to 2 decimals only when
// they are not zero ("150 000", "150 000,50"). A negative or odd value is not handled here (the sign is the caller's).
export function formatDecimalMoney(value: string | number, language: Language): string {
  const match = /^(\d+)(?:\.(\d*))?$/.exec(String(value).trim());
  if (!match) return formatMoney(value, language);
  const integer = (match[1] ?? '0').replace(/^0+(?=\d)/, '');
  const decimals = (match[2] ?? '').slice(0, 2).padEnd(2, '0');
  const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, language === 'en' ? ',' : NBSP);
  const fraction = decimals === '00' ? '' : `${language === 'en' ? '.' : ','}${decimals}`;
  return `${grouped}${fraction}${NBSP}${CURRENCY[language]}`;
}

// True when the decimal string is zero once cut to 2 decimals ("0", "-0.00", "0.004")
function isZeroDecimal(value: string | number): boolean {
  const match = /^[-+]?(\d*)(?:\.(\d*))?$/.exec(String(value).trim());
  return match !== null && !/[1-9]/.test(`${match[1] ?? ''}${(match[2] ?? '').slice(0, 2)}`);
}

const isNegative = (value: string | number) => String(value).trim().startsWith('-');

// The signed difference of a money figure: "+150 000 so'm", "−20 000,50 so'm" (the sign is read off the string; a
// difference that is zero shows unsigned)
export function formatMoneyDelta(absolute: string | number | null | undefined, language: Language): string {
  if (absolute === null || absolute === undefined) return '—';
  const text = String(absolute).trim();
  if (isZeroDecimal(text)) return formatDecimalMoney('0', language);
  const body = text.replace(/^[-+]/, '');
  return `${isNegative(text) ? '−' : '+'}${formatDecimalMoney(body, language)}`;
}

export function formatCountDelta(absolute: number | string | null | undefined, language: Language): string {
  if (absolute === null || absolute === undefined) return '—';
  const value = Number(absolute);
  if (value > 0) return `+${formatNumber(value, language)}`;
  if (value < 0) return `−${formatNumber(Math.abs(value), language)}`;
  return formatNumber(0, language);
}

// "12" -> "12 %"; "—" when the server has no rate (no orders)
export const formatRate = (rate: string | null | undefined): string => (rate === null || rate === undefined ? '—' : `${rate}%`);

// Seconds as "45 s" / "12 daq" / "1 soat 5 daq"; "—" for null
export function formatSeconds(seconds: number | null | undefined, t: Translate): string {
  if (seconds === null || seconds === undefined) return '—';
  if (seconds < 60) return t('si_sec', { n: seconds });
  const minutes = Math.round(seconds / 60);
  if (minutes < 60) return t('si_min', { n: minutes });
  return t('si_hourMin', { h: Math.floor(minutes / 60), m: minutes % 60 });
}

// Intensity of a heatmap cell, 0..1 (an empty cell is 0; any other cell is at least 0.15 so it is seen)
export function heatLevel(value: number, max: number): number {
  if (max <= 0 || value <= 0) return 0;
  return Math.max(0.15, Math.min(1, value / max));
}
