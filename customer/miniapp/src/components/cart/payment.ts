import { Banknote, CreditCard, Smartphone, Wallet, type LucideIcon } from 'lucide-react';
import type { CartOrderType, CartPaymentMethod } from '../../lib/checkout';
import type { TranslationKey } from '../../store/languageStore';

export const PAYMENT_ICONS: Record<CartPaymentMethod, LucideIcon> = {
  naqd: Banknote,
  click: CreditCard,
  payme: Smartphone,
  paylov: CreditCard,
  keshbek: Wallet,
};

// When the money is paid, in the words under the method; the cashback says its balance instead
export function payWhenKey(method: Exclude<CartPaymentMethod, 'keshbek'>, orderType: CartOrderType | null): TranslationKey {
  if (method !== 'naqd') return 'cartPayOnline';
  return orderType === 'pickup' ? 'cartPayOnPickup' : 'cartPayOnDelivery';
}
