import { cashMoney } from '@rizqim/staff';
import { formatNumber, toAmount } from '@rizqim/ui';

// Amounts of the couriers' accounts, exact to the tiyin (@rizqim/staff format/cashMoney.ts)
export { cashMoney };

const inTiyin = (value: string | number): number => Math.round(toAmount(value) * 100);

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
