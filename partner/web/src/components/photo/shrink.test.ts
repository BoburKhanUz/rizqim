import { afterEach, describe, expect, it, vi } from 'vitest';
import { encodeUnder, fitInto, MAX_BYTES, shrinkPhoto, UnreadableFile } from './shrink';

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

describe('a small photo', () => {
  afterEach(() => vi.unstubAllGlobals());

  // A file of this size in pixels; `heavy`: how wide a picture is too heavy to be sent
  const smallOf = async (width: number, height: number, heavy = Infinity) => {
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:photo', revokeObjectURL: () => undefined }));
    vi.stubGlobal(
      'Image',
      class {
        src = '';
        naturalWidth = width;
        naturalHeight = height;
        decode = async () => undefined;
      },
    );
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ fillRect: vi.fn(), drawImage: vi.fn() } as never);
    vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (this: HTMLCanvasElement, done) {
      done(blob(this.width >= heavy ? MAX_BYTES + 1 : 1000));
    });
    return (await shrinkPhoto(new Blob())).small;
  };

  it('is one whose short side is under 900 px', async () => {
    await expect(smallOf(3024, 4032)).resolves.toBe(false);
    await expect(smallOf(900, 1200)).resolves.toBe(false);
    await expect(smallOf(899, 1200)).resolves.toBe(true);
  });

  it('is judged as it is sent: a long receipt becomes a narrow picture', async () => {
    expect(fitInto(1080, 9000)).toEqual({ width: 309, height: 2576 });
    await expect(smallOf(1080, 9000)).resolves.toBe(true);
    // 1288 px wide at first, 800 px when nothing larger is light enough
    await expect(smallOf(2000, 4000)).resolves.toBe(false);
    await expect(smallOf(2000, 4000, 801)).resolves.toBe(true);
  });
});
