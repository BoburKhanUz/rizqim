import { describe, expect, it } from 'vitest';
import { sumDigits, wrongWords } from './words';

describe('the words of the app', () => {
  it('a sum has no more digits than the server takes', () => {
    expect(sumDigits('450 000 000')).toBe('45000000');
    expect(sumDigits('0')).toBe('0');
    expect(sumDigits('007')).toBe('7');
  });

  it('name what the server refused as the agent knows it, never by its key', () => {
    const body = { menu: [{ name: 'Osh' }, { name: 'Norin' }] };
    expect(wrongWords(['menu.0.price', 'menu.1.category_id'], body)).toBe('"Osh" taomining narxi, "Norin" taomining turi qabul qilinmadi. Tekshirib, to\'g\'rilang.');
    expect(wrongWords(['menu'], body)).toBe("Menyu qabul qilinmadi. Tekshirib, to'g'rilang.");
    expect(wrongWords(['work.staff.phone', 'work.delivery_fee', 'address'], {})).toBe("Xodimning telefoni, Yetkazish narxi, Manzil qabul qilinmadi. Tekshirib, to'g'rilang.");
    expect(wrongWords([], {})).toBe("Yozilganlar qabul qilinmadi. Tekshirib, to'g'rilang.");
  });
});
