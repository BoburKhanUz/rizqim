import { describe, expect, it } from 'vitest';
import { createTranslator } from '@/i18n';
import { fiscalStatusWord } from './statusWord';

describe('fiscalStatusWord', () => {
  it.each([
    ['uz', ['Kutilmoqda', 'Chiqarildi', 'Xato', 'Xato', 'Chek chiqmasdan qaytarilgan', 'Sotuv chekini kutmoqda', 'Chek kerak emas', 'Holati aniqlanmagan']],
    ['ru', ['Ожидает', 'Выдан', 'Ошибка', 'Ошибка', 'Возвращено без чека', 'Ждёт чек продажи', 'Чек не нужен', 'Статус не определён']],
    ['en', ['Pending', 'Issued', 'Failed', 'Failed', 'Refunded without a receipt', 'Waiting for the sale receipt', 'No receipt needed', 'Status not known']],
  ] as const)('says every state in %s, and an unknown code in a neutral word', (language, words) => {
    const t = createTranslator(language);
    expect(['pending', 'issued', 'failed', 'error', 'withdrawn', 'waiting_sale', 'not_required', 'brand_new'].map((status) => fiscalStatusWord(t, status))).toEqual(words);
    expect(fiscalStatusWord(t, null)).toBe('—');
  });
});
