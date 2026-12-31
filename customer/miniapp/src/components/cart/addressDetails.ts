import type { TranslationKey } from '../../store/languageStore';
import type { Address } from '../../store/useAddressStore';

// "45-xonadon, 3-qavat": the apartment and floor of a saved address, as the courier will read them
export function addressDetails(address: Address, t: (key: TranslationKey, replacements?: Record<string, string | number>) => string): string {
  const apartment = address.apartment?.trim();
  const floor = address.floor?.trim();
  if (apartment && floor) return t('cartAddressDetails', { apartment, floor });
  if (apartment) return t('cartAddressApartment', { apartment });
  return floor ? t('cartAddressFloor', { floor }) : '';
}
