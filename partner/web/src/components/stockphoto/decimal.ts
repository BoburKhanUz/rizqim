import { NBSP, type Language } from '@rizqim/ui';

// Quantities and sums as the server sends them: decimal strings. Counted in whole millionths (what the stock ledger keeps), so
// 6 × 0.8 is 4.8 and nothing is lost on the way.

const PLACES = 6;
const ONE = 10n ** BigInt(PLACES);

// null for nothing and for what is no number ("12." is one: it is being typed)
export function parse(text: string | null | undefined): bigint | null {
  const [, whole, rest = ''] = /^(\d+)(?:\.(\d*))?$/.exec(text ?? '') ?? [];
  return whole === undefined ? null : BigInt(whole) * ONE + BigInt(rest.slice(0, PLACES).padEnd(PLACES, '0'));
}

// "4.8", "50": no zeros at the end
export function show(value: bigint): string {
  const rest = (value % ONE).toString().padStart(PLACES, '0').replace(/0+$/, '');
  return `${value / ONE}${rest && `.${rest}`}`;
}

const half = (value: bigint, by: bigint) => (value + by / 2n) / by;

export function times(a: string | null, b: string | null): string | null {
  const [x, y] = [parse(a), parse(b)];
  return x === null || y === null ? null : show(half(x * y, ONE));
}

export function over(a: string | null, b: string | null): string | null {
  const [x, y] = [parse(a), parse(b)];
  return x === null || !y ? null : show(half(x * ONE, y));
}

export const isMore = (text: string | null | undefined): text is string => (parse(text) ?? 0n) > 0n;

export const same = (a: string | null, b: string | null): boolean => parse(a) === parse(b);

// "1 234,5": thinly grouped, the comma of the language (a dot in English)
export function decimalText(value: string, language: Language): string {
  const [whole = '', rest] = value.split('.');
  return `${whole.replace(/\B(?=(\d{3})+(?!\d))/g, NBSP)}${rest === undefined ? '' : (language === 'en' ? '.' : ',') + rest}`;
}

const WHOLE_DIGITS = 9;

// What was typed as a decimal string: a comma or a dot, spaces left out. A separator with three digits after it, where only two
// decimals are possible, groups thousands: "25.000" so'm is twenty-five thousand.
export function typed(raw: string, decimals: number): string | null {
  const parts = raw.replace(/[^\d.,]/g, '').split(/[.,]/);
  const grouped = decimals === 2 && (parts.length > 2 || (parts[1]?.length ?? 0) > 2);
  const whole = (grouped ? parts.join('') : (parts[0] ?? '')).slice(0, WHOLE_DIGITS).replace(/^0+(?=\d)/, '');
  if (grouped || parts.length === 1) return whole === '' ? null : whole;
  return `${whole || '0'}.${parts.slice(1).join('').slice(0, decimals)}`;
}
