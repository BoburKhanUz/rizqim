import { describe, expect, it } from 'vitest';
import type { Translate } from '@/i18n';
import type { ImportItem, ItemVariant } from './api';
import { separateDishes, type MenuDish } from './check';
import { portionOf, separateWords, whyAsked } from './words';

const t = ((key: string, params?: Record<string, unknown>) => [key, ...Object.values(params ?? {})].join(' ').replace(/\s/g, ' ')) as unknown as Translate;
const zeros = (options: number[]): ItemVariant => ({ name: null, unit: 'piece', price: null, reason: 'zeros', options });

const why = (variant: ItemVariant) => {
  const item = { key: '1-1', photo: 1, name: 'Osh', heading: '', category_id: null, box: null, existing: null, variants: [variant] } as unknown as ImportItem;
  return whyAsked(item, variant, [item], t, 'uz');
};

describe('why a price is asked', () => {
  // "32.5" on a photo that writes other prices in full: one number to say yes to, and it can be read well
  it.each([
    [[32_500], 'mph_ask_short'],
    [[25_000, 25], 'mph_ask_zeros_plain 25'],
    [[5_000, 50_000], 'mph_ask_zeros_plain 50 000'],
    // Three figures beside full prices: the number itself stands first
    [[800, 800_000], 'mph_ask_zeros_plain 800'],
  ])('%j', (options, words) => expect(why(zeros(options))).toBe(words));

  // A year, or a kilo's price beside half a kilo: a number was read, and it may be no price of this
  it('a number that may be no price is shown as it was read', () => {
    expect(why({ ...zeros([2_024]), reason: 'unreadable' })).toBe('mph_ask_read 2 024');
    expect(why({ ...zeros([]), reason: 'unreadable' })).toBe('mph_ask_unreadable');
  });
});

describe('a dish the menu has in another size', () => {
  const half = (variants: number, variantId: number | null) =>
    ({ key: '1-1', name: 'Osh', existing: { product_id: 7, variant_id: variantId, price: null }, variants: Array.from({ length: variants }, () => zeros([])) }) as unknown as ImportItem;
  const osh = (...sizes: Array<string | null>): MenuDish => ({ id: 7, name: 'Osh', variants: sizes.map((name, id) => ({ id, name, unit: 'piece' })) });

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
    expect(separateWords(osh('yarim'), t)).toBe('mph_separate Osh yarim');
    expect(separateWords({ id: 7, name: 'Osh', variants: [{ id: 1, name: 'Standart', unit: 'kg' }] }, t)).toBe('mph_separate Osh mph_kg');
    expect(separateWords(undefined, t)).toBeUndefined();
  });
});

it.each([
  [{ name: '1 kg', unit: 'kg' as const }, 'mph_kg'],
  [{ name: 'кг', unit: 'kg' as const }, 'mph_kg'],
  [{ name: "qo'y", unit: 'kg' as const }, "qo'y, mph_kg"],
  [{ name: '1 six', unit: 'piece' as const }, '1 six'],
])('a kilo is said once: %j', (variant, words) => expect(portionOf(variant, t)).toBe(words));
