import { formatMoney, formatNumber } from './format';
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

// The sign is read off the decimal string, so the amount is never turned into a float
function signed(absolute: number | string, money: boolean, language: Language): string {
  const text = String(absolute).trim();
  const negative = text.startsWith('-');
  const body = text.replace(/^[-+]/, '');
  const isZero = /^0*(\.0*)?$/.test(body);
  const shown = money ? formatMoney(body, language) : formatNumber(body, language);
  return isZero ? shown : `${negative ? '−' : '+'}${shown}`;
}

export const deltaText = (delta: Delta | undefined, money: boolean, language: Language): string => (delta ? `${signed(delta.absolute, money, language)} · ${formatDeltaPercent(delta.percent)}` : '—');

