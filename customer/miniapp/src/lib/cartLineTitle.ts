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

// The name of a cart line as the cart shows it. A line is saved as "dish (size)" (lib/catalog.ts); the size is left out
// where it says nothing: it is in the dish's own name, it is the unit the price is in, or the dish has only this one.
// `sizes`: how many the menu has (undefined until it is loaded).
export function cartLineTitle(item: Pick<CartItem, 'name' | 'variantId' | 'unit'>, sizes?: number): string {
  const parts = item.variantId ? splitName(item.name) : null;
  if (!parts || !parts[0]) return item.name;
  const [dish, size] = parts;
  const said =
    plain(` ${dish}`).endsWith(plain(size)) ||
    (isMeasuredUnit(item.unit) && ['kg', 'кг', 'l', 'л'].includes(plain(size))) ||
    ((sizes ?? 1) <= 1 && DEFAULT_SIZES.includes(plain(size)));
  return said ? dish : item.name;
}
