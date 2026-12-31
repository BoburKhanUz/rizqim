import type { ApplyBody, Box, ImportItem, ImportPhoto, ItemVariant, MenuImport, Unit } from './api';
import { nameKey } from './nameKey';

// What the person makes of the dishes that were read: their corrections, what is still open, and what is sent in the end.
// No screen in here.

export const MIN_PRICE = 100;
export const MAX_PRICE = 100_000_000;
export const isPrice = (price: number | null | undefined): price is number => typeof price === 'number' && Number.isInteger(price) && price >= MIN_PRICE && price <= MAX_PRICE;

export interface VariantDraft {
  name: string | null;
  unit: Unit;
  price: number | null;
}

export interface ItemEdit {
  // The name as it was read. A photo that was read again gives its keys to other dishes: a correction of another name is not theirs
  of: string;
  skip?: boolean;
  // A dish on the menu already: true, it takes the price of the paper
  reprice?: boolean;
  name?: string;
  categoryId?: number;
  variants?: VariantDraft[];
  // Its doubtful prices were all said: it stands in its category from now on, also while a price in it is being typed again
  answered?: boolean;
  // What stands in the field of a doubtful price, by variant, until it is said ("Tayyor", Enter, the button at the bottom)
  typed?: Record<number, number | null>;
  // Prices that look as if a zero were missing and were confirmed, by variant
  sure?: Record<number, number>;
}

export interface Edits {
  items: Record<string, ItemEdit>;
  // The category chosen for all dishes of a heading that has none, by groupKey
  groups: Record<string, number>;
  // The price of a variant of the menu as the server gave it last, when it changed since the photo was read
  prices: Record<number, number>;
}

export const NO_EDITS: Edits = { items: {}, groups: {}, prices: {} };

export const editOf = (item: ImportItem, edits: Edits): ItemEdit | undefined => {
  const edit = edits.items[item.key];
  return edit?.of === item.name ? edit : undefined;
};

export const withEdit = (edits: Edits, item: ImportItem, change: Partial<ItemEdit>): Edits => ({
  ...edits,
  items: { ...edits.items, [item.key]: { ...editOf(item, edits), ...change, of: item.name } },
});

export const nameOf = (item: ImportItem, edit: ItemEdit | undefined): string => edit?.name ?? item.name;

export const variantsOf = (item: ImportItem, edit: ItemEdit | undefined): VariantDraft[] =>
  edit?.variants ?? item.variants.map(({ name, unit, price }) => ({ name, unit, price: isPrice(price) ? price : null }));

// The lowest and the highest price of the same unit under the same heading, the dish itself left out: what a price with a wrong
// zero is held against
export function pricesBeside(item: ImportItem, unit: Unit, items: readonly ImportItem[]): { low: number; high: number } | null {
  const prices = items
    .filter((other) => other.key !== item.key && groupKey(other) === groupKey(item))
    .flatMap((other) => other.variants.filter((variant) => variant.unit === unit).map((variant) => variant.price))
    .filter(isPrice);
  return prices.length === 0 ? null : { low: Math.min(...prices), high: Math.max(...prices) };
}

// So many times below or above the others is far from them
const FAR = 2.5;

// A price somebody typed that is far below the others of its heading: what it may have been meant to be, with the zeros it seems to
// miss (the server asks the same of what is read). A number below a thousand is often thousands. The likeliest stands first. Empty:
// the price looks right, was read so, or was confirmed.
export function likelyPrices(item: ImportItem, edit: ItemEdit | undefined, index: number, price: number | null, items: readonly ImportItem[]): number[] {
  const read = item.variants[index];
  if (!read || !isPrice(price) || price === read.price || edit?.sure?.[index] === price) return [];
  const beside = pricesBeside(item, read.unit, items);
  if (!beside || price >= beside.low / FAR) return [];
  const away = (likely: number) => Math.max(beside.low / likely, likely / beside.high, 1);
  return [10, 100, 1000]
    .map((zeros) => price * zeros)
    .filter((likely) => away(likely) <= FAR || (price < 1000 && likely === price * 1000))
    .sort((one, other) => away(one) - away(other));
}

const isSettled = (item: ImportItem, edit: ItemEdit | undefined, index: number, price: number | null, items: readonly ImportItem[]) => isPrice(price) && likelyPrices(item, edit, index, price, items).length === 0;

export const openPricesOf = (item: ImportItem, edit: ItemEdit | undefined, items: readonly ImportItem[]): number =>
  variantsOf(item, edit).filter((variant, index) => !isSettled(item, edit, index, variant.price, items)).length;

// The paper left a price of the dish open and nobody has said it yet
export const isAsked = (item: ImportItem, edit: ItemEdit | undefined): boolean => !edit?.answered && item.variants.some((variant) => !isPrice(variant.price));

// `index`'s price, and with it what is typed in full for the dish's other prices; said for every variant, the dish leaves the
// questions. `sure`: the person chose this very price, however low it is.
export function withPrice(edits: Edits, item: ImportItem, index: number, price: number | null, { items = [], sure = false }: { items?: readonly ImportItem[]; sure?: boolean } = {}): Edits {
  const old = editOf(item, edits);
  const edit = { ...old, of: item.name, ...(sure && price !== null && { sure: { ...old?.sure, [index]: price } }) };
  const typed = { ...edit.typed };
  delete typed[index];
  const variants = variantsOf(item, edit).map((variant, i) => {
    if (i === index) return { ...variant, price };
    const other = typed[i];
    if (other === undefined || !isSettled(item, edit, i, other, items)) return variant;
    delete typed[i];
    return { ...variant, price: other };
  });
  return withEdit(edits, item, { ...edit, variants, typed, answered: edit.answered || variants.every((variant, i) => isSettled(item, edit, i, variant.price, items)) });
}

// A doubtful price is being typed: one that was said before is not said any more
export function withTypedPrice(edits: Edits, item: ImportItem, index: number, price: number | null): Edits {
  const edit = editOf(item, edits);
  return withEdit(edits, item, { typed: { ...edit?.typed, [index]: price }, variants: variantsOf(item, edit).map((variant, i) => (i === index ? { ...variant, price: null } : variant)) });
}

// Every price that is typed in full but not said yet, said: the button at the bottom does not lose them
export function withTyped(edits: Edits, items: readonly ImportItem[]): Edits {
  let next = edits;
  for (const item of items) {
    for (const [index, price] of Object.entries(editOf(item, edits)?.typed ?? {})) {
      const edit = editOf(item, next);
      if (!edit?.skip && isSettled(item, edit, Number(index), price, items) && !isPrice(variantsOf(item, edit)[Number(index)]?.price)) next = withPrice(next, item, Number(index), price, { items });
    }
  }
  return next;
}

export const groupKey = (item: ImportItem): string => item.heading.trim();

export interface HeadingGroup {
  key: string;
  categoryId: number | null;
  items: ImportItem[];
}

export interface Sorted {
  asked: ImportItem[];
  groups: HeadingGroup[];
  sections: Array<{ categoryId: number; items: ImportItem[] }>;
  existing: ImportItem[];
  skipped: ImportItem[];
  openPrices: number;
  openGroups: number;
  toAdd: number;
  toReprice: number;
}

// Where every dish stands, in the order of the paper. `known`: the categories there are (one deleted since is no category).
export function sortOut(items: readonly ImportItem[], edits: Edits, known: ReadonlySet<number>): Sorted {
  const sorted: Sorted = { asked: [], groups: [], sections: [], existing: [], skipped: [], openPrices: 0, openGroups: 0, toAdd: 0, toReprice: 0 };
  const groups = new Map<string, HeadingGroup>();
  const sections = new Map<number, ImportItem[]>();
  for (const item of items) {
    const edit = editOf(item, edits);
    if (item.existing) {
      sorted.existing.push(item);
      if (repriceOf(item, edits)) sorted.toReprice++;
      continue;
    }
    if (edit?.skip) {
      sorted.skipped.push(item);
      continue;
    }
    sorted.toAdd++;
    sorted.openPrices += openPricesOf(item, edit, items);
    const asked = isAsked(item, edit);
    if (asked) sorted.asked.push(item);
    const own = [edit?.categoryId, item.category_id].find((id) => id != null && known.has(id));
    if (own != null) {
      if (!asked) sections.set(own, [...(sections.get(own) ?? []), item]);
      continue;
    }
    const key = groupKey(item);
    const chosen = edits.groups[key];
    const group = groups.get(key) ?? { key, categoryId: chosen !== undefined && known.has(chosen) ? chosen : null, items: [] };
    if (!asked) group.items.push(item);
    groups.set(key, group);
  }
  sorted.groups = [...groups.values()];
  sorted.sections = [...sections].map(([categoryId, own]) => ({ categoryId, items: own }));
  sorted.openGroups = sorted.groups.filter((group) => group.categoryId === null).length;
  return sorted;
}

export const categoryOf = (item: ImportItem, edits: Edits, known: ReadonlySet<number>): number | null =>
  [editOf(item, edits)?.categoryId, item.category_id, edits.groups[groupKey(item)]].find((id): id is number => id != null && known.has(id)) ?? null;

// --- A dish that is on the menu already --------------------------------------------------------------------------------

export type Existing = NonNullable<ImportItem['existing']>;

export interface MenuDish {
  id: number;
  name: string;
  variants?: ReadonlyArray<{ id: number; name?: string | null; unit?: string | null; price?: string | number | null }> | null;
}

// The menu has a dish of this name in one size, the paper in one other ("yarim" against "to'liq"; the server sets no price
// against the other then): it is added as a dish of its own. With more sizes on either side it may be the same dish: it is not.
const mayBeSeparate = (item: ImportItem): boolean => item.existing !== null && item.existing.variant_id === null && item.variants.length === 1;

// Those dishes, by key, with the dish the menu has
export function separateDishes(items: readonly ImportItem[], menu: readonly MenuDish[]): Map<string, MenuDish> {
  const separate = new Map<string, MenuDish>();
  for (const item of items) {
    if (!mayBeSeparate(item)) continue;
    const dish = menu.find((one) => one.id === item.existing?.product_id);
    if (dish?.variants?.length === 1) separate.set(item.key, dish);
  }
  return separate;
}

export const isRenamed = (item: ImportItem, edit: ItemEdit | undefined): boolean => edit?.name !== undefined && nameKey(edit.name) !== nameKey(item.name);

// The items as the list shows them: what the server found on the menu by the paper's name, without the dishes of their own and those
// that have another name by now, and with what was `found` by the name that was typed. An item that stays the same is the same object.
export function shownItems(items: readonly ImportItem[], menu: readonly MenuDish[], renamed: ReadonlySet<string>, found: ReadonlyMap<string, Existing>): ImportItem[] {
  return items.map((item) => {
    // A dish the menu list here does not have yet: looked at again before anything is sent
    const size = mayBeSeparate(item) ? (menu.find((one) => one.id === item.existing?.product_id)?.variants?.length ?? 1) : 0;
    const existing = found.get(item.key) ?? (size === 1 || renamed.has(item.key) ? null : item.existing);
    return existing === item.existing ? item : { ...item, existing };
  });
}

export function byName(menu: readonly MenuDish[]): Map<string, MenuDish[]> {
  const dishes = new Map<string, MenuDish[]>();
  for (const dish of menu) dishes.set(nameKey(dish.name), [...(dishes.get(nameKey(dish.name)) ?? []), dish]);
  return dishes;
}

const som = (price: string | number | null | undefined) => Math.trunc(Number(price ?? 0));
const sizeKey = (name: string | null | undefined) => (nameKey(name ?? '') === 'standart' ? '' : nameKey(name ?? ''));

// Whether two sizes may be one, as the server sees it: the same name, or the paper names none; a size against a nameless one while
// their prices are near
const sameSize = (paper: VariantDraft, menu: NonNullable<MenuDish['variants']>[number]): boolean => {
  const [own, other, price] = [sizeKey(paper.name), sizeKey(menu.name), som(menu.price)];
  if (paper.unit !== (menu.unit ?? 'piece')) return false;
  return own === other || own === '' || (other === '' && paper.price !== null && Math.max(paper.price, price) <= 1.3 * Math.min(paper.price, price));
};

// The dish on the menu that this one, under the name and in the size the person left it, would only repeat. `item` as the server
// gave it last.
export function onMenu(item: ImportItem, edit: ItemEdit | undefined, dishes: ReadonlyMap<string, readonly MenuDish[]>): Existing | null {
  const name = nameKey(nameOf(item, edit));
  const own = variantsOf(item, edit);
  let otherSize = false;
  for (const dish of (name && dishes.get(name)) || []) {
    const one = own.length === 1 && dish.variants?.length === 1 ? dish.variants[0] : undefined;
    if (!one) return { product_id: dish.id, variant_id: null, price: null };
    if (sameSize(own[0] as VariantDraft, one)) return { product_id: dish.id, variant_id: one.id, price: som(one.price) };
    otherSize = true;
  }
  return isRenamed(item, edit) || (otherSize && mayBeSeparate(item)) ? null : item.existing;
}

// Whether the menu has all that was asked for, with these very prices
export function isAllOnMenu(asked: ApplyBody, menu: readonly MenuDish[]): boolean {
  const dishes = byName(menu);
  return (
    asked.items.every((item) =>
      (dishes.get(nameKey(item.name)) ?? []).some(
        ({ variants }) => variants?.length === item.variants.length && item.variants.every((own) => variants.some((one) => som(one.price) === own.price && sizeKey(one.name) === sizeKey(own.name))),
      ),
    ) && asked.prices.every((price) => menu.some((dish) => dish.variants?.some((one) => one.id === price.variant_id && som(one.price) === price.price)))
  );
}

// The two prices it may have; null: they cannot be set against each other (several portions, or the paper's price is not clear)
export function twoPrices(item: ImportItem, edits: Edits): { variantId: number; menu: number; paper: number } | null {
  const { existing, variants } = item;
  const paper = variants[0]?.price;
  if (!existing || existing.variant_id === null || existing.price === null || variants.length !== 1 || !isPrice(paper)) return null;
  return { variantId: existing.variant_id, menu: edits.prices[existing.variant_id] ?? existing.price, paper };
}

export function repriceOf(item: ImportItem, edits: Edits): ApplyBody['prices'][number] | null {
  const prices = editOf(item, edits)?.reprice ? twoPrices(item, edits) : null;
  return prices && prices.menu !== prices.paper ? { variant_id: prices.variantId, price: prices.paper, was: prices.menu } : null;
}

// One variant has one price: choosing it here takes the choice back where the paper has the dish a second time
export function withReprice(edits: Edits, items: readonly ImportItem[], item: ImportItem, reprice: boolean): Edits {
  let next = withEdit(edits, item, { reprice });
  if (!reprice) return next;
  for (const other of items) {
    if (other !== item && other.existing && other.existing.variant_id === item.existing?.variant_id && editOf(other, next)?.reprice) next = withEdit(next, other, { reprice: false });
  }
  return next;
}

// --- What is sent, and what comes back about it --------------------------------------------------------------------------

export function applyBody(items: readonly ImportItem[], edits: Edits, known: ReadonlySet<number>): ApplyBody {
  const body: ApplyBody = { items: [], prices: [] };
  for (const item of items) {
    const edit = editOf(item, edits);
    const price = repriceOf(item, edits);
    if (price) body.prices.push(price);
    if (item.existing || edit?.skip) continue;
    body.items.push({
      key: item.key,
      name: nameOf(item, edit).trim(),
      category_id: categoryOf(item, edits, known) as number,
      variants: variantsOf(item, edit).map(({ name, unit, price: own }) => ({ name: name?.trim() || null, unit, price: own as number })),
    });
  }
  return body;
}

// The dish a message of the server belongs to ("items.3.variants.0.price") and its field ("variants.0.price")
export function placeErrors(fields: Record<string, string>, body: ApplyBody, items: readonly ImportItem[]): { byKey: Record<string, Record<string, string>>; rest: string[] } {
  const byKey: Record<string, Record<string, string>> = {};
  const rest = new Set<string>();
  for (const [path, message] of Object.entries(fields)) {
    const [, list, index, field] = /^(items|prices)\.(\d+)\.?(.*)$/.exec(path) ?? [];
    const row = Number(index);
    const key = list === 'items' ? body.items[row]?.key : list === 'prices' ? items.find((item) => item.existing?.variant_id === body.prices[row]?.variant_id)?.key : undefined;
    if (key === undefined) rest.add(message);
    else byKey[key] = { [field ?? '']: message, ...byKey[key] };
  }
  return { byKey, rest: [...rest] };
}

// --- The photos --------------------------------------------------------------------------------------------------------

export type Step = 'choose' | 'reading' | 'failed' | 'check' | 'closed';

export function stepOf(current: MenuImport | null): Step {
  if (!current) return 'choose';
  if (current.status === 'reading') return 'reading';
  if (current.status === 'applied' || current.status === 'discarded') return 'closed';
  return current.status === 'failed' || current.photos.some((photo) => photo.status === 'failed') ? 'failed' : 'check';
}

// The number that was read. The one the server thinks likely stands first, the one that was read second; but "800" is likely
// itself, and 800 000 stands behind it.
export function readPrice({ reason, options: [first, second] }: ItemVariant): number | null {
  if (reason === 'unreadable') return first ?? null;
  if (reason !== 'zeros' || first === undefined || second === undefined) return null;
  return second === first * 1000 ? first : second;
}

const clamp = (value: number, low: number, high: number) => Math.min(Math.max(value, low), Math.max(low, high));

// The parts of the photo that show a dish's line, 0..1 of its sides: the start of the name and the end of the price, or, of a
// short line, all of it in one. The box is only about right, so there is room around it.
export function cutLine(box: Box, photo: Pick<ImportPhoto, 'width' | 'height'>, whole = false): Box[] {
  const line = Math.max(box.h, 0.008);
  const h = Math.min(1, line * 2.2);
  const y = clamp(box.y + box.h / 2 - h / 2, 0, 1 - h);
  const edge = 0.015;
  const from = clamp(box.x - edge, 0, 1);
  const to = clamp(box.x + box.w + edge, from + 0.05, 1);
  // Seven line heights wide: the letters come out about as large as those of the screen
  const part = Math.max(0.15, (line * 7 * photo.height) / photo.width);
  if (whole || part * 2 >= to - from) return [{ x: from, y, w: Math.min(to, 1) - from, h }];
  return [
    { x: from, y, w: part, h },
    { x: to - part, y, w: part, h },
  ];
}

// The frame around the line on the whole photo
export function frameOf(box: Box): Box {
  const x = clamp(box.x - 0.012, 0, 1);
  const y = clamp(box.y - 0.008, 0, 1);
  return { x, y, w: Math.min(box.w + 0.024, 1 - x), h: Math.min(box.h + 0.016, 1 - y) };
}
