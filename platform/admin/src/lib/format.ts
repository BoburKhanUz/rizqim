import { formatDateTime } from '@rizqim/ui';

// "27-okt, 14:05" for a timestamp the backend sent; `fallback` for nothing
export function when(value: string | null | undefined, fallback = '—'): string {
  return value ? formatDateTime(value, 'uz') : fallback;
}

export const MONTH_NAMES = ['Yanvar', 'Fevral', 'Mart', 'Aprel', 'May', 'Iyun', 'Iyul', 'Avgust', 'Sentabr', 'Oktabr', 'Noyabr', 'Dekabr'] as const;

// "Fevral" for "2027-02" or a day of it
export const monthName = (value: string): string => MONTH_NAMES[Number(value.slice(5, 7)) - 1] ?? value;

// "15-fevral" for "2027-02-15": the day itself, whatever the browser's time zone
export const dayMonth = (value: string): string => `${Number(value.slice(8, 10))}-${monthName(value).toLowerCase()}`;

// "1–15 fevral", "1-fevral" for one day, and "16-dekabr – 3-yanvar" over two months
export const daySpan = (from: string, to: string): string =>
  from === to ? dayMonth(from) : from.slice(0, 7) === to.slice(0, 7) ? `${Number(from.slice(8, 10))}–${Number(to.slice(8, 10))} ${monthName(to).toLowerCase()}` : `${dayMonth(from)} – ${dayMonth(to)}`;

// "4:59": a countdown in minutes and seconds
export function clock(totalSeconds: number): string {
  const seconds = Math.max(0, Math.round(totalSeconds));
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}
