import { formatMoney, formatNumber } from './format';
import { NBSP } from '@rizqim/ui';
import type { Language } from '../store/languageStore';

// The owner's insight figures as text. Nothing here counts: the server's numbers go through the shared formatters.

export interface Delta {
  absolute: number | string;
  percent: number | null;
}

// How many cancellation reasons are listed
export const REASONS_SHOWN = 3;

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

// The sign is read off the decimal string, so the amount is never turned into a float; a zero difference is unsigned
function signed(absolute: number | string, money: boolean, language: Language): string {
  const text = String(absolute).trim();
  const negative = text.startsWith('-');
  const body = text.replace(/^[-+]/, '');
  const isZero = money ? isZeroDecimal(body) : /^0*(\.0*)?$/.test(body);
  const shown = money ? formatDecimalMoney(body, language) : formatNumber(body, language);
  return isZero ? shown : `${negative ? '−' : '+'}${shown}`;
}

export const deltaText = (delta: Delta | undefined, money: boolean, language: Language): string => (delta ? `${signed(delta.absolute, money, language)} · ${formatDeltaPercent(delta.percent)}` : '—');

