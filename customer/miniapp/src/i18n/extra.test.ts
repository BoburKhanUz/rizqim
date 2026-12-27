import { renderHook, act } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import { useLanguageStore } from '../store/languageStore';
import { defineTexts, type Texts } from './defineTexts';

afterEach(() => {
  act(() => useLanguageStore.setState({ language: 'uz' }));
});

describe('defineTexts', () => {
  const texts = defineTexts({
    uz: { hello: 'Salom, {{name}}! {{name}}', bye: 'Xayr' },
    ru: { hello: 'Привет, {{name}}! {{name}}', bye: 'Пока' },
    en: { hello: 'Hello, {{name}}! {{name}}', bye: 'Bye' },
  });

  it('follows the language the user picked and fills every placeholder', () => {
    const { result } = renderHook(() => texts.use());
    expect(result.current('hello', { name: 'Ali' })).toBe('Salom, Ali! Ali');
    act(() => useLanguageStore.getState().setLanguage('ru'));
    expect(result.current('bye')).toBe('Пока');
    expect(texts.get('bye')).toBe('Пока');
    expect(texts.get('bye', undefined, 'en')).toBe('Bye');
  });
});

describe('every file in src/i18n/extra', () => {
  const files = import.meta.glob<Record<string, unknown>>('./extra/*.ts', { eager: true });
  const isTexts = (value: unknown): value is Texts<string> =>
    typeof value === 'object' && value !== null && 'table' in value && typeof (value as Texts<string>).use === 'function';

  it('is found', () => {
    expect(Object.keys(files)).toContain('./extra/platform.ts');
  });

  it.each(Object.entries(files))('%s has every text in Uzbek, Russian and English', (_path, exported) => {
    const tables = Object.values(exported).filter(isTexts);
    expect(tables.length).toBeGreaterThan(0);
    for (const { table } of tables) {
      const keys = Object.keys(table.uz).sort();
      expect(keys.length).toBeGreaterThan(0);
      for (const language of ['uz', 'ru', 'en'] as const) {
        expect(Object.keys(table[language]).sort(), language).toEqual(keys);
        for (const key of keys) expect(table[language][key].trim(), `${language}.${key}`).not.toBe('');
      }
    }
  });
});
