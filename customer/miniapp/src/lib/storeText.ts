import { catalogTexts } from '../i18n/extra/catalog';

// What a store wrote (names, descriptions) has one language, the store's: the server keeps one text per dish. The order
// of what is shown is fixed:
//   1. the store's own text as it is, whatever language the app is in;
//   2. the app's words for it in the chosen language (Uzbek when a language has none, see defineTexts).

/** The store's text without the spaces around it, or null when it wrote nothing. */
export const ownText = (own: string | null | undefined): string | null => own?.trim() || null;

export type StoreTextFallback = 'dishNoDescription' | 'otherDishes' | 'category' | 'customer';

/** Read while rendering: the component follows the language itself (catalogTexts.use()). */
export const storeText = (own: string | null | undefined, fallback: StoreTextFallback): string => ownText(own) ?? catalogTexts.get(fallback);
