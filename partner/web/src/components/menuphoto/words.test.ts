import { describe, expect, it } from 'vitest';
import type { Translate } from '@/i18n';
import type { ImportItem, ItemVariant } from './api';
import { whyAsked } from './words';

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
