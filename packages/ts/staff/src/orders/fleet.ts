import { localize, type Language, type Localized } from '../i18n/localize';

// Delivery stage 2: a store that chose "RIZQIM yetkazadi" (docs/FLEET_API.md). The server says whose turn it is to bring the
// order; an order without `fleet` is brought as ever.

export interface OrderFleet {
  state: string; // searching, found, yours; one this version does not know is not shown
  text: string; // the same in Uzbek, for a screen that has no words of its own
  name: string | null;
  phone: string | null;
}

const WORDS: Record<string, Required<Localized>> = {
  searching: { uz: 'RIZQIM kuryeri qidirilmoqda', ru: 'Ищем курьера RIZQIM', en: 'Looking for a RIZQIM courier' },
  found: { uz: 'RIZQIM kuryeri', ru: 'Курьер RIZQIM', en: 'RIZQIM courier' },
  yours: { uz: "Kuryer topilmadi, o'zingiz yetkazing", ru: 'Курьер не нашёлся, доставьте сами', en: 'No courier found, deliver it yourself' },
};

// The one line of an order's card or page, or null. `where`: what the screen does not show elsewhere of where to bring it (the address,
// the customer's phone), said once the store brings it itself.
export function fleetLine(fleet: OrderFleet | null | undefined, language: Language, where: ReadonlyArray<string | null | undefined> = []): string | null {
  const words = fleet && WORDS[fleet.state];
  if (!words) return null;
  const more = fleet.state === 'found' ? [fleet.name, fleet.phone] : fleet.state === 'yours' ? where : [];
  const told = more.filter(Boolean).join(', ');
  return localize(words, language) + (told ? `: ${told}` : '');
}

// Who delivers (the store's setting): "RIZQIM yetkazadi", offered only where the server lists it in `delivery_by_options`
export const RIZQIM_DELIVERS: Required<Localized> = { uz: 'RIZQIM yetkazadi', ru: 'Доставляет RIZQIM', en: 'RIZQIM delivers' };
export const RIZQIM_DELIVERS_HINT: Required<Localized> = {
  uz: "Oldindan to'langan buyurtmani RIZQIM kuryeri olib boradi; kuryer topilmasa yoki buyurtma naqd bo'lsa, o'zingiz yetkazasiz va yetkazish haqi sizda qoladi.",
  ru: 'Оплаченный заранее заказ везёт курьер RIZQIM; если курьер не нашёлся или заказ за наличные, доставляете вы, и плата за доставку остаётся вам.',
  en: 'A RIZQIM courier takes a prepaid order; if none is found or the order is paid in cash, you deliver it and keep the fee.',
};
