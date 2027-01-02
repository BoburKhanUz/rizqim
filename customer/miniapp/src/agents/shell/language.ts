// Stands in for store/languageStore.ts in the agents' build (vite.config.ts): the app speaks Uzbek only
export type Language = 'uz' | 'ru' | 'en';

const WORDS: Record<string, string> = { close: 'Yopish', back: 'Orqaga', cancel: 'Bekor qilish', retry: 'Qayta urinish' };
const STATE = { language: 'uz' as Language, t: (key: string): string => WORDS[key] ?? '', setLanguage: () => {} };

export function useLanguageStore(): typeof STATE;
export function useLanguageStore<T>(pick: (state: typeof STATE) => T): T;
export function useLanguageStore<T>(pick?: (state: typeof STATE) => T): T | typeof STATE {
  return pick ? pick(STATE) : STATE;
}
useLanguageStore.getState = () => STATE;
useLanguageStore.subscribe = () => () => {};
