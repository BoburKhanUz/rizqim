import { describe, expect, it } from 'vitest';
import { StaffApiError } from '@rizqim/staff';
import { createTranslator } from '@/i18n';
import { cutLine, frameOf } from './geometry';
import { stepOf, type PhotoImport } from './kind';
import { photoTrouble } from './words';

describe('the photo', () => {
  const page = { width: 900, height: 1200 };

  it('cuts the start of the name and the end of the price out of a long line, with room around it', () => {
    const [name, price] = cutLine({ x: 0.13, y: 0.5, w: 0.74, h: 0.03 }, page);
    expect(name?.x).toBeCloseTo(0.115);
    expect((price?.x ?? 0) + (price?.w ?? 0)).toBeCloseTo(0.885);
    expect(name?.y).toBeLessThan(0.5);
    expect((name?.y ?? 0) + (name?.h ?? 0)).toBeGreaterThan(0.53);
  });

  it('keeps a short line in one part and never leaves the photo', () => {
    expect(cutLine({ x: 0.1, y: 0.2, w: 0.2, h: 0.03 }, page)).toHaveLength(1);
    expect(cutLine({ x: 0.13, y: 0.5, w: 0.74, h: 0.03 }, page, true)).toHaveLength(1);
    for (const box of [{ x: 0, y: 0, w: 1, h: 0.01 }, { x: 0.9, y: 0.99, w: 0.4, h: 0.2 }, { x: 0.5, y: 0.5, w: 0, h: 0 }]) {
      for (const part of [...cutLine(box, page), frameOf(box)]) {
        expect(Math.min(part.x, part.y)).toBeGreaterThanOrEqual(0);
        expect(Math.max(part.x + part.w, part.y + part.h)).toBeLessThanOrEqual(1.000001);
      }
    }
  });

  it('the step follows from the import', () => {
    const at = (status: PhotoImport['status'], ...photos: Array<'reading' | 'done' | 'failed'>) =>
      stepOf({ id: 1, status, photos: photos.map((one, index) => ({ n: index + 1, status: one, reason: null, width: 1, height: 1 })) });
    expect([stepOf(null), at('reading', 'done', 'failed', 'reading'), at('ready', 'done', 'failed'), at('failed', 'failed'), at('ready', 'done'), at('applied', 'done'), at('discarded', 'done')]).toEqual(['choose', 'reading', 'failed', 'failed', 'check', 'closed', 'closed']);
  });
});


describe('why photos were not taken', () => {
  const t = createTranslator('uz');
  const refused = (errors: Record<string, string[]>, message: string) => new StaffApiError(422, { success: false, message, errors });

  it('says which photo it is about, once', () => {
    const twice = 'Bu rasm ikki marta tanlangan. Har sahifani bir marta yuboring.';
    expect(photoTrouble({ limit: 'stock_photo_limit' }, refused({ 'photos.1': [twice] }, twice), t)).toBe(`2-rasm: ${twice}`);
    expect(photoTrouble({ limit: 'stock_photo_limit' }, refused({ photo: [twice] }, twice), t)).toBe(twice);
  });
});
