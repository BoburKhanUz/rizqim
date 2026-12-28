import { formatMoney, formatNumber, toAmount, type Language } from '@rizqim/ui';

// Amounts of the couriers' accounts. They are exact to the tiyin on the server, and what a person confirms must be the very sum
// that is booked, so tiyin are shown when there are any (the rest of the panel rounds them away).

const inTiyin = (value: string | number): number => Math.round(toAmount(value) * 100);

// "-85000.00" → "-85 000 so'm", "1500.50" → "1 500,50 so'm"
export function cashMoney(value: string | number, language: Language): string {
  const tiyin = inTiyin(value);
  const rest = Math.abs(tiyin) % 100;
  if (rest === 0) return formatMoney(tiyin / 100, language);
  const whole = formatMoney(Math.trunc(Math.abs(tiyin) / 100), language);
  // After the last digit of the number, before the currency
  const exact = whole.replace(/\d(?=\D*$)/, (digit) => `${digit}${language === 'en' ? '.' : ','}${String(rest).padStart(2, '0')}`);
  return tiyin < 0 ? `-${exact}` : exact;
}

export const signOf = (value: string | number): -1 | 0 | 1 => Math.sign(inTiyin(value)) as -1 | 0 | 1;
export const addMoney = (a: string, b: string, times: 1 | -1 = 1): number => (inTiyin(a) + times * inTiyin(b)) / 100;

// What a person typed, as the decimal string the server takes: "85 000" → "85000.00". null: not an amount. In English the
// panel shows "85,000", so a comma before three digits is a separator of thousands and not of tiyin.
export function typedMoney(raw: string): string | null {
  const plain = raw.replace(/\s/g, '');
  const cleaned = /^\d{1,3}(,\d{3})+(\.\d{1,2})?$/.test(plain) ? plain.replaceAll(',', '') : plain.replace(',', '.');
  const parts = /^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(cleaned);
  return parts ? `${Number(parts[1])}.${(parts[2] ?? '').padEnd(2, '0')}` : null;
}

// The server's amount as a person would type it: "85000.00" → "85 000"
export function moneyToType(value: string): string {
  const tiyin = Math.abs(inTiyin(value));
  const rest = tiyin % 100;
  return `${formatNumber(Math.trunc(tiyin / 100), 'uz').replace(/\s/g, ' ')}${rest === 0 ? '' : `,${String(rest).padStart(2, '0')}`}`;
}
