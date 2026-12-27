import { describe, expect, it } from 'vitest';
import { catalogTexts } from '../i18n/extra/catalog';
import { useLanguageStore, type Language } from '../store/languageStore';
import { ownText, storeText } from './storeText';

// What a store wrote has one language, the store's: the server keeps one name and one description per dish. The order
// is fixed: 1. the store's own text as it is, in whatever language; 2. the app's words in the chosen language.
describe('storeText', () => {
  const words = { uz: 'Mazali taom', ru: 'Вкусное блюдо', en: 'Tasty dish' };

  it.each(Object.entries(words) as Array<[Language, string]>)('in %s', (language, fallback) => {
    useLanguageStore.setState({ language });
    // 1. The store's text is never translated, replaced or marked, whatever the language
    for (const own of ['Mol go‘shtli lavash', 'Лаваш с говядиной', 'Beef lavash']) expect(storeText(own, 'dishNoDescription')).toBe(own);
    // 2. Nothing written: the app's words in the chosen language
    for (const empty of [null, undefined, '', '   ', '\n']) expect(storeText(empty, 'dishNoDescription')).toBe(fallback);
  });

  it('gives the text without the spaces around it', () => {
    expect(storeText('  Lavash ', 'dishNoDescription')).toBe('Lavash');
    expect(ownText('  Lavash ')).toBe('Lavash');
    expect(ownText('  ')).toBeNull();
  });

  it('a language without a text gets the Uzbek one', () => {
    const { table } = catalogTexts;
    expect(catalogTexts.get('all', undefined, 'de' as Language)).toBe(table.uz.all);
  });
});
