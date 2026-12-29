import { formatMoney, toAmount, type Language } from '@rizqim/ui';

// Amounts of the couriers' accounts. They are exact to the tiyin on the server, and what a person confirms must be the very sum
// that is booked, so tiyin are shown when there are any (elsewhere they are rounded away).
//   "-85000.00" → "-85 000 so'm", "1500.50" → "1 500,50 so'm"
export function cashMoney(value: string | number, language: Language): string {
  const tiyin = Math.round(toAmount(value) * 100);
  const rest = Math.abs(tiyin) % 100;
  if (rest === 0) return formatMoney(tiyin / 100, language);
  const whole = formatMoney(Math.trunc(Math.abs(tiyin) / 100), language);
  // After the last digit of the number, before the currency
  const exact = whole.replace(/\d(?=\D*$)/, (digit) => `${digit}${language === 'en' ? '.' : ','}${String(rest).padStart(2, '0')}`);
  return tiyin < 0 ? `-${exact}` : exact;
}
