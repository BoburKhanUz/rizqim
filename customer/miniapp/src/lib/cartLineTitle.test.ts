import { describe, expect, it } from 'vitest';
import { cartLineTitle } from './cartLineTitle';

const title = (name: string, sizes?: number, more: { unit?: 'kg' | 'l'; variantId?: string } = {}) => cartLineTitle({ name, variantId: 'v', ...more }, sizes);

describe('cartLineTitle: the size of a dish is named once, and only where it says something', () => {
  it('leaves out a size that is in the name of the dish', () => {
    expect(title('Kola 0,5 l (0.5 L)', 3)).toBe('Kola 0,5 l');
  });

  it('leaves out the unit of a dish sold by weight', () => {
    expect(title('Qazi (kg)', 1, { unit: 'kg' })).toBe('Qazi');
    expect(title('Qazi (Yarim)', 1, { unit: 'kg' })).toBe('Qazi (Yarim)');
  });

  it('leaves out "Standart" unless the dish has other sizes', () => {
    expect(title('Manti (Standart)', 1)).toBe('Manti');
    expect(title('Manti (Standart)')).toBe('Manti'); // the menu is not loaded yet
    expect(title('Manti (Standart)', 2)).toBe('Manti (Standart)');
  });

  it('keeps every other size, brackets inside it included', () => {
    expect(title("To'y oshi (Yarim porsiya)", 1)).toBe("To'y oshi (Yarim porsiya)");
    expect(title('Pitsa (Katta (30 sm))', 1)).toBe('Pitsa (Katta (30 sm))');
    expect(title('Cola (0.5 l)', 1)).toBe('Cola (0.5 l)');
  });

  it('never cuts the name of a dish without sizes', () => {
    expect(title('Choy (standart)', undefined, { variantId: undefined })).toBe('Choy (standart)');
  });
});
