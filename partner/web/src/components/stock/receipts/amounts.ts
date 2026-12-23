// The one piece of arithmetic on this page: how much of a bozorlik expense is not yet written down as stock. It only
// guides the typing; the server keeps every figure. Counted in whole tiyin, so no floating point is involved.

export function toTiyin(value: string | null | undefined): number {
  const match = /^(-?)(\d+)(?:\.(\d{0,2}))?/.exec(value ?? '');
  if (!match) return 0;
  const tiyin = Number(match[2]) * 100 + Number((match[3] ?? '').padEnd(2, '0'));
  return match[1] ? -tiyin : tiyin;
}

export function fromTiyin(tiyin: number): string {
  const abs = Math.abs(tiyin);
  return `${tiyin < 0 ? '-' : ''}${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`;
}

// What the server says is left of the expense, less what is typed now; below zero: more than the expense
export const remainingTiyin = (remaining: string, typed: ReadonlyArray<string | null>): number =>
  typed.reduce((left, value) => left - toTiyin(value), toTiyin(remaining));

// The key of one stock-in: a UUID (the server refuses anything else)
export function newReceiptKey(): string {
  const random = globalThis.crypto.randomUUID?.();
  if (random) return random;
  const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6]! & 0x0f) | 0x40;
  bytes[8] = (bytes[8]! & 0x3f) | 0x80;
  const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
