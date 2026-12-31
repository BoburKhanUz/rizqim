import { describe, expect, it } from 'vitest';
import type { Translate } from '@/i18n';
import type { ImportItem, ItemVariant } from './api';
import { separateDishes, type MenuDish } from './check';
import { separateWords, whyAsked } from './words';

const t = ((key: string) => key) as unknown as Translate;
const zeros = (options: number[]): ItemVariant => ({ name: null, unit: 'piece', price: null, reason: 'zeros', options });

describe('why a price is asked', () => {
  // "32.5" on a photo that writes other prices in full: one number to say yes to, and it can be read well
  it.each([
    [[32_500], 'mph_ask_short'],
    [[25_000, 25], 'mph_ask_zeros_plain'],
  ])('%j', (options, key) => {
    const item = { key: '1-1', photo: 1, name: 'Osh', heading: '', category_id: null, box: null, existing: null, variants: [zeros(options)] } as unknown as ImportItem;
    expect(whyAsked(item, zeros(options), [item], t, 'uz')).toBe(key);
  });
});

describe('a dish the menu has in another size', () => {
  const half = (variants: number, variantId: number | null) =>
    ({ key: '1-1', name: 'Osh', existing: { product_id: 7, variant_id: variantId, price: null }, variants: Array.from({ length: variants }, () => zeros([])) }) as unknown as ImportItem;
  const osh = (...sizes: Array<string | null>): MenuDish => ({ id: 7, name: 'Osh', variants: sizes.map((name) => ({ name, unit: 'piece' })) });

  it('is a dish of its own only when one size stands against one other', () => {
    expect(separateDishes([half(1, null)], [osh('yarim')]).get('1-1')).toEqual(osh('yarim'));
    // It may be one of the menu's, or the dish is gone: it is not added a second time
    for (const [item, menu] of [
      [half(1, null), [osh('yarim', "to'liq")]],
      [half(2, null), [osh('yarim')]],
      [half(1, 9), [osh('yarim')]],
      [half(1, null), []],
    ] as Array<[ImportItem, MenuDish[]]>)
      expect(separateDishes([item], menu).size).toBe(0);
  });

  it('says which size the menu has', () => {
    const words = ((key: string, params?: Record<string, unknown>) => (params ? `${key} ${Object.values(params).join(' ')}` : key)) as unknown as Translate;
    expect(separateWords(osh('yarim'), words)).toBe('mph_separate Osh yarim');
    expect(separateWords({ id: 7, name: 'Osh', variants: [{ name: 'Standart', unit: 'kg' }] }, words)).toBe('mph_separate Osh mph_kg');
    expect(separateWords(undefined, words)).toBeUndefined();
  });
});
