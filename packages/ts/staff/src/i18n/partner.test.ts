import { describe, expect, it } from 'vitest';
import { noPhoneText, PARTNER_TEXTS, seenAlertText } from './partner';

describe('the texts of the partner app', () => {
  it('are written in all three languages with the same placeholders', () => {
    const names = (text: string) => [...text.matchAll(/\{\{(\w+)\}\}/g)].map((match) => match[1]).sort();
    for (const [key, text] of Object.entries(PARTNER_TEXTS)) {
      expect(text.uz, `${key} uz is Latin`).toMatch(/^[^А-Яа-яЁё]+$/);
      expect(text.ru, `${key} ru is Cyrillic`).toMatch(/[А-Яа-яЁё]/);
      expect(text.en, `${key} en is Latin`).toMatch(/^[^А-Яа-яЁё]+$/);
      expect(names(text.ru), key).toEqual(names(text.uz));
      expect(names(text.en), key).toEqual(names(text.uz));
    }
  });

  it('say who saw the order, or that it is marked when no person is named', () => {
    expect(seenAlertText({ state: 'seen', by: 'Ali Valiyev' }, 'uz')).toBe("Ko'rdi: Ali Valiyev");
    expect(seenAlertText({ state: 'seen', by: null }, 'uz')).toBe("Bu buyurtma ko'rilgan.");
    expect(seenAlertText({ state: 'unanswered', by: null }, 'en')).toBe('No answer came. Press once more.');
  });

  it('name every branch without a phone', () => {
    expect(noPhoneText([{ name: 'Chilonzor' }], 'uz')).toContain('Filial: Chilonzor.');
    expect(noPhoneText([{ name: 'Chilonzor' }, { name: 'Sergeli' }], 'uz')).toContain('Filiallar: Chilonzor, Sergeli.');
  });
});
