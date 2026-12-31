import { formatNumber } from '@rizqim/ui';
import { isStaffApiError, type Language } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { describeError } from '../menu/serverError';
import type { ImportItem, ItemVariant } from './api';
import { isPrice, MAX_PRICE, type MenuDish, pricesBeside, readPrice, type Sorted, type VariantDraft } from './check';
import { nameKey } from './nameKey';

// What the portion of a dish is called: its name on the paper, the kilogram, nothing for a dish that has only one
// (a kilo that is called "1 kg" itself is said once)
export const portionOf = ({ name, unit }: Pick<VariantDraft, 'name' | 'unit'>, t: Translate): string =>
  [unit === 'kg' && ['kg', '1kg'].includes(nameKey(name ?? '')) ? '' : name?.trim(), unit === 'kg' ? t('mph_kg') : ''].filter(Boolean).join(', ');

// What becomes of a dish the menu has in another size only
export function separateWords(dish: MenuDish | undefined, t: Translate): string | undefined {
  if (!dish) return undefined;
  const variant = dish.variants?.[0];
  const name = variant?.name && variant.name !== 'Standart' ? variant.name : null;
  return t('mph_separate', { name: dish.name, size: portionOf({ name, unit: variant?.unit === 'kg' ? 'kg' : 'piece' }, t) || t('mph_portion_one') });
}

// "Narxi, so'm", "1 six narxi, so'm"
export const priceLabel = (variant: Pick<VariantDraft, 'name' | 'unit'>, t: Translate): string => {
  const portion = portionOf(variant, t);
  return portion ? t('mph_price_of', { name: portion }) : t('mph_price');
};

// Why a price is asked
export function whyAsked(item: ImportItem, variant: ItemVariant, items: readonly ImportItem[], t: Translate, language: Language): string {
  const read = readPrice(variant);
  // A year, or a kilo's price beside half a kilo
  if (read !== null && variant.reason === 'unreadable') return t('mph_ask_read', { price: formatNumber(read, language) });
  if (read !== null) {
    const beside = pricesBeside(item, variant.unit, items);
    if (!beside) return t('mph_ask_zeros_plain', { price: formatNumber(read, language) });
    const range = beside.low === beside.high ? [beside.low] : [beside.low, beside.high];
    return t('mph_ask_zeros', { price: formatNumber(read, language), beside: range.map((price) => formatNumber(price, language)).join('–') });
  }
  // One number, written short ("32.5"): it can be read, and the full price it stands for is offered
  if (variant.reason === 'zeros') return t('mph_ask_short');
  if (variant.reason === 'corrected') return t(variant.options.some(isPrice) ? 'mph_ask_corrected' : 'mph_ask_corrected_none');
  return t('mph_ask_unreadable');
}

// Why what is typed is no price
export const priceTrouble = (price: number | null, t: Translate, language: Language): string => (price !== null && price > MAX_PRICE ? t('mph_price_high', { price: formatNumber(MAX_PRICE, language) }) : t('mph_price_full'));

// What a failed request about the photos says. A limit (of the day, of one import) is said in the server's own words.
export function photoTrouble(error: unknown, t: Translate): string {
  if (isStaffApiError(error) && error.status === 429 && error.reason === 'menu_photo_limit') return error.message;
  const view = describeError(error, t);
  return [view.message, ...Object.values(view.fields)].join(' ');
}

// The words of the main button: what is left, or what it does
export function mainWords({ openPrices, openGroups, toAdd, toReprice }: Sorted, t: Translate): string {
  if (openPrices > 0 && openGroups > 0) return t('mph_left_both', { n: openPrices, m: openGroups });
  if (openPrices > 0) return t('mph_left_prices', { n: openPrices });
  if (openGroups > 0) return t('mph_left_groups', { n: openGroups });
  if (toAdd > 0) return t('mph_add', { n: toAdd });
  return toReprice > 0 ? t('mph_add_prices', { n: toReprice }) : t('mph_nothing');
}
