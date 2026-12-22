import { formatMoney, type Language } from '@rizqim/ui';

// Display only: the server's decimal strings are printed (and their sign read), never added or multiplied.

export const DASH = '—';

export const money = (value: string | null | undefined, language: Language): string => (value == null ? DASH : formatMoney(value, language));

export const percent = (value: string | null | undefined, language: Language): string => (value == null ? DASH : `${language === 'en' ? value : value.replace('.', ',')}%`);

export const isZero = (value: string): boolean => /^-?0*(\.0*)?$/.test(value);

export const isNegative = (value: string | null | undefined): boolean => value != null && value.startsWith('-') && !isZero(value);

// "+1 500 so'm" for a rise
export const signedMoney = (value: string | null | undefined, language: Language): string =>
  value == null ? DASH : `${value.startsWith('-') || isZero(value) ? '' : '+'}${formatMoney(value, language)}`;

// The colour thresholds of the food cost (design 3.1): up to 35 % fine, up to 45 % watch, above that too dear
export const foodCostTone = (value: string | null): 'success' | 'warning' | 'danger' | 'neutral' =>
  value === null ? 'neutral' : Number(value) <= 35 ? 'success' : Number(value) <= 45 ? 'warning' : 'danger';

// A price as typed ("110 000", "12,5") into the decimal string the server takes; null when it is not one
export function parsePrice(text: string): string | null {
  const clean = text.replace(/\s/g, '').replace(',', '.');
  return /^\d{1,10}(\.\d{1,4})?$/.test(clean) ? clean : null;
}
