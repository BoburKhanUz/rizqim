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

// To the gram, for reading
export const short = (value: string): string => (isMore(value) ? show(half(parse(value) as bigint, 1000n) * 1000n) : value);

// As many digits before the comma as the server takes: of a quantity, and of so'm
const QUANTITY_DIGITS = 9;
const MONEY_DIGITS = 12;

// "25.000", "1.530.000": thousands set apart by a dot or a comma, in groups of three
const GROUPED = /^[1-9]\d{0,2}(?:([.,])\d{3})(?:\1\d{3})*$/;

// What was typed as a decimal string: a comma or a dot, spaces left out; digits beyond the last decimal are not taken. A separator
// with three digits after it, where only two decimals are possible, groups thousands: "25.000" so'm is twenty-five thousand. After
// more than three digits it does not: "120 000,505" is no hundred and twenty million.
export function typed(raw: string, decimals: number): string | null {
  const text = raw.replace(/[^\d.,]/g, '');
  const tail = Math.max(text.lastIndexOf('.'), text.lastIndexOf(','));
  const groups = decimals !== 2 ? '' : GROUPED.test(text) ? text : GROUPED.test(text.slice(0, tail)) ? text.slice(0, tail) : '';
  const [first = '', ...others] = text.split(/[.,]/);
  const whole = (groups === '' ? first : groups.replace(/\D/g, '')).slice(0, decimals === 2 ? MONEY_DIGITS : QUANTITY_DIGITS).replace(/^0+(?=\d)/, '');
  if (groups === text || others.length === 0) return whole === '' ? null : whole;
  return `${whole || '0'}.${(groups === '' ? others.join('') : text.slice(tail + 1)).slice(0, decimals)}`;
}
