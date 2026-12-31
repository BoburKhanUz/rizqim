import { describe, expect, it, vi } from 'vitest';
import { encodeUnder, fitInto, MAX_BYTES, UnreadableFile } from './shrink';

const blob = (size: number) => ({ size }) as Blob;

describe('making a photo ready to be sent', () => {
  it('brings the long side to 2576 px and never makes a photo larger', () => {
    expect(fitInto(3024, 4032)).toEqual({ width: 1932, height: 2576 });
    expect(fitInto(4032, 3024)).toEqual({ width: 2576, height: 1932 });
    expect(fitInto(800, 600)).toEqual({ width: 800, height: 600 });
  });

  it('takes the best quality that fits, and a smaller picture when none does', async () => {
    const encode = vi.fn(async (side: number, quality: number) => blob(side * quality * 1000));
    await expect(encodeUnder(encode)).resolves.toEqual(blob(2576 * 0.68 * 1000));
    const heavy = vi.fn(async (side: number) => blob(side === 1600 ? MAX_BYTES : MAX_BYTES + 1));
    await expect(encodeUnder(heavy)).resolves.toEqual(blob(MAX_BYTES));
  });

  it('eight photos fit into one request of the server', () => {
    expect(8 * MAX_BYTES).toBeLessThan(16 * 1024 * 1024 - 100_000);
  });

  it('says so when the browser gives no picture', async () => {
    await expect(encodeUnder(async () => null)).rejects.toBeInstanceOf(UnreadableFile);
  });
});
