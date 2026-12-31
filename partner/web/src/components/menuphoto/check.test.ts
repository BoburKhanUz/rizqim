import { afterEach, describe, expect, it } from 'vitest';
import type { ImportItem, ItemVariant, MenuImport } from './api';
import { applyBody, categoryOf, cutLine, editOf, byName, frameOf, isAllOnMenu, isPrice, likelyPrices, NO_EDITS, onMenu, openPricesOf, placeErrors, pricesBeside, repriceOf, sortOut, stepOf, withEdit, withPrice, withReprice, withTyped, withTypedPrice } from './check';
import { nameKey } from './nameKey';
import { forgetEdits, keepEdits, keptImportId, readEdits } from './draft';

const variant = (price: number | null, more: Partial<ItemVariant> = {}): ItemVariant => ({ name: null, unit: 'piece', price, reason: price === null ? 'unreadable' : null, options: [], ...more });
const dish = (key: string, more: Partial<ImportItem> = {}): ImportItem => ({ key, photo: 1, box: null, name: `Taom ${key}`, heading: 'TAOMLAR', category_id: 2, variants: [variant(20_000)], existing: null, ...more });
const known = new Set([2, 3]);

const plain = dish('1-1');
const unread = dish('1-2', { variants: [variant(null)] });
const two = dish('1-3', { variants: [variant(null, { name: 'Yarim' }), variant(null, { name: "To'liq" })] });
const garnish = dish('1-4', { heading: 'GARNIRLAR', category_id: null });
const onTheMenu = dish('1-5', { variants: [variant(35_000)], existing: { product_id: 7, variant_id: 9, price: 38_000 } });

describe('what is open and where a dish stands', () => {
  it('asks the prices the paper does not tell and the categories that are missing', () => {
    const sorted = sortOut([plain, unread, two, garnish, onTheMenu], NO_EDITS, known);
    expect(sorted.asked).toEqual([unread, two]);
    expect(sorted.openPrices).toBe(3);
    expect(sorted.openGroups).toBe(1);
    expect(sorted.groups).toEqual([{ key: 'GARNIRLAR', categoryId: null, items: [garnish] }]);
    expect(sorted.sections).toEqual([{ categoryId: 2, items: [plain] }]);
    expect(sorted.existing).toEqual([onTheMenu]);
    expect([sorted.toAdd, sorted.toReprice]).toEqual([4, 0]);
  });

  it('a dish leaves the questions when every price of it is said, and stays in its place when one is emptied later', () => {
    let edits = withPrice(NO_EDITS, two, 0, 24_000);
    expect(sortOut([two], edits, known)).toMatchObject({ asked: [two], openPrices: 1 });
    edits = withPrice(edits, two, 1, 38_000);
    expect(sortOut([two], edits, known)).toMatchObject({ asked: [], openPrices: 0, sections: [{ categoryId: 2, items: [two] }] });
    edits = withPrice(edits, two, 1, null);
    expect(sortOut([two], edits, known)).toMatchObject({ asked: [], openPrices: 1, sections: [{ categoryId: 2, items: [two] }] });
  });

  it('a dish that is left out takes its open price and its heading with it', () => {
    const edits = withEdit(withEdit(NO_EDITS, unread, { skip: true }), garnish, { skip: true });
    expect(sortOut([unread, garnish], edits, known)).toMatchObject({ openPrices: 0, openGroups: 0, toAdd: 0, skipped: [unread, garnish] });
  });

  it('one choice gives a whole heading its category; a dish may still have its own', () => {
    const other = dish('1-6', { heading: 'GARNIRLAR ', category_id: null });
    const edits = withEdit({ ...NO_EDITS, groups: { GARNIRLAR: 3 } }, other, { categoryId: 2 });
    expect(categoryOf(garnish, edits, known)).toBe(3);
    expect(categoryOf(other, edits, known)).toBe(2);
    expect(sortOut([garnish, other], edits, known).openGroups).toBe(0);
    // A category that is deleted meanwhile is asked again
    expect(sortOut([garnish], edits, new Set([2])).openGroups).toBe(1);
  });

  it('a correction does not go over to the dish another photo gave the same key', () => {
    const edits = withPrice(NO_EDITS, unread, 0, 28_000);
    expect(editOf(unread, edits)?.variants?.[0]?.price).toBe(28_000);
    expect(editOf({ ...unread, name: 'Boshqa taom' }, edits)).toBeUndefined();
  });

  it('takes what is typed in full, and only that, as said', () => {
    const typed = withEdit(withEdit(NO_EDITS, unread, { typed: { 0: 28_000 } }), two, { typed: { 0: 24 } });
    const said = withTyped(typed, [unread, two]);
    expect(sortOut([unread, two], said, known)).toMatchObject({ asked: [two], openPrices: 2 });
    expect(withTyped(said, [unread, two])).toBe(said);
  });

  it('what is typed in full for the other price of a dish is said with this one, what is half typed keeps the dish open', () => {
    const typed = (price: number | null) => withTypedPrice(withPrice(NO_EDITS, two, 0, 24_000), two, 0, price);
    expect(editOf(two, withPrice(typed(25_000), two, 1, 38_000))).toMatchObject({ answered: true, typed: {}, variants: [{ price: 25_000 }, { price: 38_000 }] });
    for (const half of [25, null]) {
      const edits = withPrice(typed(half), two, 1, 38_000);
      expect(editOf(two, edits)).toMatchObject({ answered: false, typed: { 0: half }, variants: [{ price: null }, { price: 38_000 }] });
      expect(sortOut([two], edits, known)).toMatchObject({ asked: [two], openPrices: 1 });
    }
  });

  it('a typed price far below the others that is among them with its zeros is asked about, until it is confirmed', () => {
    const items = [unread, dish('a', { variants: [variant(26_000)] }), dish('b', { photo: 2, variants: [variant(35_000)] }), dish('c', { variants: [variant(190_000, { unit: 'kg' })] })];
    const likely = (price: number) => likelyPrices(unread, undefined, 0, price, items);
    expect([2_800, 280, 100, 9_000, 1_000, 28_000, 300_000].map(likely)).toEqual([[28_000], [28_000, 280_000], [100_000], [], [], [], []]);
    // The cheapest dish of its heading, and the dearest, miss their zeros like any other
    expect([25, 250, 2_500, 4_000].map(likely)).toEqual([[], [25_000, 250_000], [25_000], [40_000]]);
    expect(likelyPrices({ ...unread, variants: [variant(2_800)] }, undefined, 0, 2_800, items)).toEqual([]);
    const asked = withPrice(NO_EDITS, unread, 0, 2_800, { items });
    expect(sortOut(items, asked, known)).toMatchObject({ asked: [unread], openPrices: 1 });
    expect(withTyped(withTypedPrice(NO_EDITS, unread, 0, 2_800), items)).toEqual(withTypedPrice(NO_EDITS, unread, 0, 2_800));
    const sure = withPrice(asked, unread, 0, 2_800, { items, sure: true });
    expect(openPricesOf(unread, editOf(unread, sure), items)).toBe(0);
    // Another low price is another question
    expect(openPricesOf(unread, editOf(unread, withPrice(sure, unread, 0, 2_700, { items })), items)).toBe(1);
  });

  it('a price is whole so\'m from a hundred to a hundred million', () => {
    expect([99, 100, 100_000_000, 100_000_001, 100.5, null].map(isPrice)).toEqual([false, true, true, false, false, false]);
  });
});

describe('what is sent', () => {
  it('sends the corrected dishes and only the prices that were chosen to change', () => {
    let edits = withPrice(NO_EDITS, unread, 0, 28_000);
    edits = withEdit(edits, plain, { name: ' Osh ', categoryId: 3 });
    const items = [plain, unread, onTheMenu, dish('1-9')];
    edits = withEdit(edits, items[3] as ImportItem, { skip: true });
    expect(applyBody(items, edits, known)).toEqual({
      items: [
        { key: '1-1', name: 'Osh', category_id: 3, variants: [{ name: null, unit: 'piece', price: 20_000 }] },
        { key: '1-2', name: 'Taom 1-2', category_id: 2, variants: [{ name: null, unit: 'piece', price: 28_000 }] },
      ],
      prices: [],
    });
    expect(applyBody([onTheMenu], withReprice(edits, items, onTheMenu, true), known)).toEqual({ items: [], prices: [{ variant_id: 9, price: 35_000, was: 38_000 }] });
  });

  it('a price that changed on the menu is what the paper is held against', () => {
    const edits = withReprice({ ...NO_EDITS, prices: { 9: 40_000 } }, [onTheMenu], onTheMenu, true);
    expect(repriceOf(onTheMenu, edits)).toEqual({ variant_id: 9, price: 35_000, was: 40_000 });
    expect(repriceOf(onTheMenu, { ...edits, prices: { 9: 35_000 } })).toBeNull();
  });

  it('one variant gets one price, also when the paper has the dish twice', () => {
    const again = { ...onTheMenu, key: '2-1', variants: [variant(36_000)] };
    const edits = withReprice(withReprice(NO_EDITS, [onTheMenu, again], onTheMenu, true), [onTheMenu, again], again, true);
    expect(applyBody([onTheMenu, again], edits, known).prices).toEqual([{ variant_id: 9, price: 36_000, was: 38_000 }]);
  });

  it('puts a message of the server at its dish', () => {
    const body = applyBody([plain, onTheMenu], withReprice(NO_EDITS, [onTheMenu], onTheMenu, true), known);
    expect(placeErrors({ 'items.0.variants.0.price': 'Narx', 'items.0.name': 'Nom', 'prices.0.price': 'Eski', items: 'Umumiy' }, body, [plain, onTheMenu])).toEqual({
      byKey: { '1-1': { 'variants.0.price': 'Narx', name: 'Nom' }, '1-5': { price: 'Eski' } },
      rest: ['Umumiy'],
    });
  });
});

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

  it('knows the prices beside a dish under the same heading', () => {
    expect(pricesBeside(unread, 'piece', [plain, unread, dish('1-8', { variants: [variant(5_000)] }), garnish])).toEqual({ low: 5_000, high: 20_000 });
    expect(pricesBeside(garnish, 'piece', [plain, garnish])).toBeNull();
  });

  it('the step follows from the import', () => {
    const at = (status: MenuImport['status'], ...photos: Array<'reading' | 'done' | 'failed'>) =>
      stepOf({ id: 1, status, created_at: '', items: [], result: null, photos: photos.map((one, index) => ({ n: index + 1, status: one, reason: null, dishes: 0, width: 1, height: 1 })) });
    expect([stepOf(null), at('reading', 'done', 'failed', 'reading'), at('ready', 'done', 'failed'), at('failed', 'failed'), at('ready', 'done'), at('applied', 'done'), at('discarded', 'done')]).toEqual(['choose', 'reading', 'failed', 'failed', 'check', 'closed', 'closed']);
  });
});

describe('the corrections in this browser', () => {
  afterEach(() => forgetEdits());

  it('are kept for one import and gone when it is over', () => {
    const edits = withPrice(NO_EDITS, unread, 0, 28_000);
    keepEdits(12, edits);
    expect(readEdits(12)).toEqual(edits);
    expect(readEdits(13)).toEqual(NO_EDITS);
    expect(keptImportId()).toBe(12);
    forgetEdits();
    expect(keptImportId()).toBeNull();
  });
});

// The same as tests/Unit/MenuPhoto of the server: what is one dish there is one here
describe('one name in two spellings', () => {
  it.each([
    ['Лағмон', "Lag'mon"],
    ['Manti (5 dona)', 'manti 5 dona'],
    ['Ёғли еда', "yog'li yeda"],
    ['Osh 1 / 2', 'osh 1/2'],
    ['Cola 1,5 l', 'cola 1.5l'],
  ])('%s = %s', (one, other) => expect(nameKey(one)).toBe(nameKey(other)));
  it.each([
    ['Osh 1/2', 'Osh 12'],
    ['Cola 1.5', 'Cola 15'],
    ['Osh', 'Osh palov'],
  ])('%s is not %s', (one, other) => expect(nameKey(one)).not.toBe(nameKey(other)));
  it('of a name without letters there is nothing', () => expect(nameKey(' — ')).toBe(''));
});

describe('what the menu has by now', () => {
  const menu = (name: string, ...variants: Array<[string | null, number]>) => ({ id: 7, name, variants: variants.map(([size, price], id) => ({ id, name: size, unit: 'piece', price: `${price}.00` })) });
  const half = dish('osh', { name: 'Osh', variants: [variant(24_000, { name: 'yarim' })] });

  it.each([
    ['the same size', [menu('ОШ', ['Yarim', 30_000])], 0],
    ['a nameless one at a near price', [menu('Osh', ['Standart', 26_000])], 0],
    ['a nameless one far from it', [menu('Osh', ['Standart', 38_000])], undefined],
    ['another size', [menu('Osh', ["to'liq", 24_000])], undefined],
    ['several sizes', [menu('Osh', ["to'liq", 38_000], ['katta', 50_000])], null],
    ['another size, and this one as a dish of its own', [menu('Osh', ["to'liq", 38_000]), menu('Osh', ['yarim', 24_000])], 0],
    ['another dish', [menu('Osh palov', ['yarim', 24_000])], undefined],
  ])('%s', (_, dishes, variantId) => expect(onMenu(half, undefined, byName(dishes))?.variant_id).toBe(variantId));

  it('has all that was asked for only with these prices', () => {
    const asked = applyBody([half, onTheMenu], withReprice(NO_EDITS, [onTheMenu], onTheMenu, true), known);
    const has = (osh: number, other: number) => isAllOnMenu(asked, [menu('Osh', ['yarim', osh]), { id: 8, name: 'x', variants: [{ id: 9, name: null, unit: 'piece', price: other }] }]);
    expect([has(24_000, 35_000), has(25_000, 35_000), has(24_000, 38_000)]).toEqual([true, false, false]);
  });
});
