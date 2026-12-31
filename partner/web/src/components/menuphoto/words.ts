import { formatNumber } from '@rizqim/ui';
import type { Language } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import type { ImportItem, ItemVariant } from './api';
import { isPrice, pricesBeside, readPrice, type Sorted, type VariantDraft } from './check';

// What the portion of a dish is called: its name on the paper, the kilogram, nothing for a dish that has only one
export const portionOf = (variant: Pick<VariantDraft, 'name' | 'unit'>, t: Translate): string => [variant.name?.trim(), variant.unit === 'kg' ? t('mph_kg') : ''].filter(Boolean).join(', ');

// "Narxi, so'm", "1 six narxi, so'm"
export const priceLabel = (variant: Pick<VariantDraft, 'name' | 'unit'>, t: Translate): string => {
  const portion = portionOf(variant, t);
  return portion ? t('mph_price_of', { name: portion }) : t('mph_price');
};

// Why a price is asked
export function whyAsked(item: ImportItem, variant: ItemVariant, items: readonly ImportItem[], t: Translate, language: Language): string {
  const read = readPrice(variant);
  if (read !== null) {
    const beside = pricesBeside(item, items);
    if (!beside) return t('mph_ask_zeros_plain', { price: formatNumber(read, language) });
    const range = beside.low === beside.high ? [beside.low] : [beside.low, beside.high];
    return t('mph_ask_zeros', { price: formatNumber(read, language), beside: range.map((price) => formatNumber(price, language)).join('–') });
  }
  if (variant.reason === 'corrected') return t(variant.options.some(isPrice) ? 'mph_ask_corrected' : 'mph_ask_corrected_none');
  return t('mph_ask_unreadable');
}

// The words of the main button: what is left, or what it does
export function mainWords({ openPrices, openGroups, toAdd, toReprice }: Sorted, t: Translate): string {
  if (openPrices > 0 && openGroups > 0) return t('mph_left_both', { n: openPrices, m: openGroups });
  if (openPrices > 0) return t('mph_left_prices', { n: openPrices });
  if (openGroups > 0) return t('mph_left_groups', { n: openGroups });
  if (toAdd > 0) return t('mph_add', { n: toAdd });
  return toReprice > 0 ? t('mph_add_prices', { n: toReprice }) : t('mph_nothing');
}
