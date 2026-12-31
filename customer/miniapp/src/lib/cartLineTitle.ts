import type { CartItem } from '../store/cartStore';
import { isMeasuredUnit } from './quantity';

// The names menus give the size of a dish that has only one (partner web: combo_optionDefault)
const DEFAULT_SIZES = ['standart', 'стандарт', 'standard'];

// "0.5 L", "0,5л" and "0,5 l" are one size
const plain = (text: string) => text.toLowerCase().replace(/\s/g, '').replace(/,/g, '.');

// "Pitsa (Katta (30 sm))" -> ["Pitsa", "Katta (30 sm)"]; null without a last bracket that closes
function splitName(name: string): [string, string] | null {
  if (!name.endsWith(')')) return null;
  let depth = 0;
  for (let i = name.length - 1; i > 0; i--) {
    if (name[i] === ')') depth += 1;
    else if (name[i] === '(' && (depth -= 1) === 0) return [name.slice(0, i).trim(), name.slice(i + 1, -1).trim()];
  }
  return null;
}

// "Kola 0,5 l" ends with "0.5 L", as words of its own: "Latte karamel" does not end with "L", nor "Suv 1,5 l" with "5 l"
function endsWithSize(dish: string, size: string): boolean {
  const wanted = plain(size);
  if (wanted === '') return false;
  for (let i = dish.length - 1; i >= 0; i--) {
    const wordStarts = !/\s/.test(dish[i]) && (i === 0 || /\s/.test(dish[i - 1]));
    if (wordStarts && plain(dish.slice(i)) === wanted) return true;
  }
  return false;
}

// The name of a cart line as the cart shows it. A line is saved as "dish (size)" (lib/catalog.ts); the size is left out
// where it says nothing: it is in the dish's own name, it is the unit the price is in, or the dish has only this one.
// `sizes`: how many the menu has (undefined until it is loaded).
export function cartLineTitle(item: Pick<CartItem, 'name' | 'variantId' | 'unit'>, sizes?: number): string {
  const parts = item.variantId ? splitName(item.name) : null;
  if (!parts || !parts[0]) return item.name;
  const [dish, size] = parts;
  const said =
    endsWithSize(dish, size) ||
    (isMeasuredUnit(item.unit) && ['kg', 'кг', 'l', 'л'].includes(plain(size))) ||
    ((sizes ?? 1) <= 1 && DEFAULT_SIZES.includes(plain(size)));
  return said ? dish : item.name;
}

// The title in its two parts, for a screen that sets the size on a line of its own; `size` is absent where the title leaves it out.
export function cartLineParts(item: Pick<CartItem, 'name' | 'variantId'>, title: string): { dish: string; size?: string } {
  const parts = item.variantId && title === item.name ? splitName(item.name) : null;
  return parts && parts[0] ? { dish: parts[0], size: parts[1] } : { dish: title };
}

type Line = Pick<CartItem, 'id' | 'name' | 'variantId' | 'unit'>;

// The titles of a whole cart, by line. Two different variants never read the same: where the short names meet, each has
// its whole name back.
export function cartLineTitles<T extends Line>(items: readonly T[], sizesOf: (item: T) => number | undefined): Map<string, string> {
  const variantOf = (item: Line) => item.variantId ?? item.id;
  const short = new Map(items.map((item) => [item.id, cartLineTitle(item, sizesOf(item))]));
  const variants = new Map<string, Set<string>>();
  for (const item of items) {
    const title = short.get(item.id)!;
    variants.set(title, (variants.get(title) ?? new Set()).add(variantOf(item)));
  }
  return new Map(items.map((item) => [item.id, variants.get(short.get(item.id)!)!.size > 1 ? item.name : short.get(item.id)!]));
}
