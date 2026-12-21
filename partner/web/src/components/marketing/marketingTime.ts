import { DEFAULT_TIMEZONE } from '../reports/period';

// Campaign times are the store's wall clock (its own time zone when the access names one, else Asia/Tashkent like the admin
// panel), never the browser's: the owner and the platform staff read the same time.

const PARTS: Intl.DateTimeFormatOptions = { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' };

function parts(ms: number, timeZone: string): Record<string, number> {
  let format: Intl.DateTimeFormat;
  try {
    format = new Intl.DateTimeFormat('en-US', { ...PARTS, timeZone });
  } catch {
    format = new Intl.DateTimeFormat('en-US', { ...PARTS, timeZone: DEFAULT_TIMEZONE });
  }
  const out: Record<string, number> = {};
  for (const part of format.formatToParts(new Date(ms))) if (part.type !== 'literal') out[part.type] = Number(part.value);
  return out;
}

const pad = (n: number) => String(n).padStart(2, '0');

// An ISO moment as the value of <input type="datetime-local"> in `timeZone` ("2026-12-31T18:00"); '' for nothing
export function toZonedInput(iso: string | null | undefined, timeZone: string): string {
  if (!iso) return '';
  const ms = new Date(iso).getTime();
  if (Number.isNaN(ms)) return '';
  const p = parts(ms, timeZone);
  return `${p.year}-${pad(p.month!)}-${pad(p.day!)}T${pad(p.hour!)}:${pad(p.minute!)}`;
}

// The value of a datetime-local input read in `timeZone` as ISO 8601 with that zone's offset; null when empty or not a moment
export function fromZonedInput(value: string, timeZone: string): string | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/.exec(value.trim());
  if (!match) return null;
  const [year, month, day, hour, minute] = match.slice(1).map(Number) as [number, number, number, number, number];
  const wall = Date.UTC(year, month - 1, day, hour, minute);
  if (Number.isNaN(wall)) return null;
  const offsetAt = (ms: number) => {
    const p = parts(ms, timeZone);
    return Date.UTC(p.year!, p.month! - 1, p.day!, p.hour!, p.minute!, p.second!) - Math.floor(ms / 1000) * 1000;
  };
  let ms = wall - offsetAt(wall);
  ms = wall - offsetAt(ms);
  const offset = offsetAt(ms);
  const sign = offset < 0 ? '-' : '+';
  const abs = Math.abs(offset) / 60_000;
  return `${value.trim()}:00${sign}${pad(Math.floor(abs / 60))}:${pad(abs % 60)}`;
}

// "31.12.2026 18:45" in `timeZone`; '—' for nothing
export function formatMoment(iso: string | null | undefined, timeZone: string): string {
  const text = toZonedInput(iso, timeZone);
  if (!text) return '—';
  const [date, time] = text.split('T') as [string, string];
  const [y, m, d] = date.split('-');
  return `${d}.${m}.${y} ${time}`;
}
