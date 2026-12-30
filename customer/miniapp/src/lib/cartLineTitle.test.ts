import { describe, expect, it } from 'vitest';
import { cartLineTitle, cartLineTitles } from './cartLineTitle';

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

  it('keeps a size that only looks like the end of the name', () => {
    for (const name of ['Latte karamel (L)', 'Fries (S)', 'Hot Wings (S)', 'Kofe XL (L)', 'Rol 16 dona (6 dona)', 'Suv 1,5 l (5 l)', 'Pepsi 1.5 (5)', 'Pitsa 1/2 (2)', 'Лаваш (ш)']) {
      expect(title(name, 3), name).toBe(name);
    }
    expect(title('Suv 1,5 l (1.5 L)', 3)).toBe('Suv 1,5 l');
    expect(title('Latte L (L)', 3)).toBe('Latte L');
  });
});

describe('cartLineTitles: two variants in one cart never have the same title', () => {
  const line = (id: string, name: string, variantId = id) => ({ id, name, variantId });

  it('gives both their whole name back when shortening made them the same', () => {
    const titles = cartLineTitles([line('a', 'Suv 1,5 l (1,5 l)'), line('b', 'Suv 1,5 l (Standart)'), line('c', 'Choy (Standart)')], () => undefined);
    expect([...titles.values()]).toEqual(['Suv 1,5 l (1,5 l)', 'Suv 1,5 l (Standart)', 'Choy']);
  });

  it('a short name is not one that another dish already has', () => {
    const titles = cartLineTitles([{ id: 'a', name: 'Manti' }, line('b', 'Manti (Standart)')], () => 1);
    expect([...titles.values()]).toEqual(['Manti', 'Manti (Standart)']);
  });

  it('lines of one variant, with other modifiers, stay short', () => {
    const titles = cartLineTitles([line('a', 'Burger (Standart)', 'v'), line('a+m', 'Burger (Standart)', 'v')], () => 1);
    expect([...titles.values()]).toEqual(['Burger', 'Burger']);
  });
});
