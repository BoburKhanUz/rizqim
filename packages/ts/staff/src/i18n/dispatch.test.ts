import { describe, expect, it } from 'vitest';
import type { Delivery } from '../api/dispatch';
import { StaffApiError } from '../api/errors';
import { moneyOnCancel } from '../orders/dispatch';
import { courierFixture } from '../test/courierFixtures';
import { deliveryChangeTexts, deliveryDecisionLabel, deliveryDecisionWords, DISPATCH_TEXTS, dispatchErrorText } from './dispatch';

const [SAMPLE] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];
const failed: Delivery = { ...SAMPLE!, state: 'failed' };
const paid: Delivery = { ...failed, payment: { ...failed.payment, method: 'payme', paid: true, cash_to_collect: '0.00' } };
const words = (kind: Parameters<typeof deliveryDecisionWords>[0], delivery: Delivery, foodOut = true) =>
  deliveryDecisionWords(kind, delivery, 'uz', { format: (amount) => `${Number(amount)} so'm`, foodOut, money: moneyOnCancel(delivery) });

describe('the dispatch texts', () => {
  it('are written in all three languages with the same placeholders', () => {
    const names = (text: string) => [...text.matchAll(/\{\{(\w+)\}\}/g)].map((match) => match[1]).sort();
    for (const [key, text] of Object.entries(DISPATCH_TEXTS)) {
      expect(text.uz, `${key} uz is Latin`).toMatch(/^[^А-Яа-яЁё]+$/);
      expect(text.ru, `${key} ru is Cyrillic`).toMatch(/[А-Яа-яЁё]/);
      expect(text.en, `${key} en is Latin`).toMatch(/^[^А-Яа-яЁё]+$/);
      expect(names(text.ru), key).toEqual(names(text.uz));
      expect(names(text.en), key).toEqual(names(text.uz));
    }
  });

  it("say what happens to the customer's money before a failed delivery is decided", () => {
    expect(words('cancel', failed).money).toContain("qaytariladigan pul yo'q");
    expect(words('cancel', paid).money).toContain("Mijoz 85000 so'm to'lagan, bu pul unga qaytariladi");
    expect(words('cancel', { ...paid, payment: { ...paid.payment, paid: false } }).money).toContain("Onlayn to'lov (85000 so'm) kelmagan");
    expect(words('retry', failed).money).toBe("Kuryer mijozdan 85000 so'm naqd oladi.");
    expect(words('retry', paid).money).toBe("Mijoz 85000 so'm to'lab bo'lgan, kuryer pul olmaydi.");
    expect(words('release', failed).money).toBeNull();
  });

  it('name the way the money was paid, and never promise a refund that does not come', () => {
    const cash = { ...failed, payment: { ...failed.payment, paid: true } };
    const keshbek = { ...paid, payment: { ...paid.payment, method: 'keshbek' } };
    expect(words('cancel', cash).money).toBe("Mijoz 85000 so'm naqd pulni do'konda to'lagan: bu pulni unga o'zingiz qaytarib berasiz.");
    expect(words('cancel', keshbek).money).toBe("Mijoz 85000 so'm keshbek bilan to'lagan: u o'zi mijozning keshbek hisobiga qaytadi.");
    for (const kind of ['retry', 'confirm'] as const) {
      expect(words(kind, cash).money, kind).toBe("Mijoz 85000 so'm naqd pulni do'konda to'lab bo'lgan: kuryer pul olmaydi.");
      expect(words(kind, keshbek).money, kind).toBe("Mijoz 85000 so'm keshbek bilan to'lagan: kuryer pul olmaydi.");
    }
  });

  it("tell the order's own courier to enter the code", () => {
    const refusal = new StaffApiError(409, { success: false, message: "Kodni ilova yoki Mini App'da kiriting.", data: { reason: 'confirmation_required' } });
    expect(dispatchErrorText(refusal, 'uz')).toContain('4 xonali kod');
    expect(dispatchErrorText(refusal, 'ru')).toContain('код из 4 цифр');
    expect(dispatchErrorText(refusal, 'en')).toContain('4-digit code');
  });

  it('ask for the food only while a courier has it', () => {
    expect(words('cancel', failed).text.join(' ')).toContain("do'konga qaytarishi kerak");
    expect(words('cancel', failed, false).text.join(' ')).not.toContain("do'konga qaytarishi kerak");
  });

  it('name the code only in a store that uses it', () => {
    expect(deliveryDecisionLabel('confirm', { state: 'picked_up', confirmation: 'code' }, 'uz')).toBe('Kodsiz tasdiqlash');
    expect(deliveryDecisionLabel('confirm', { state: 'picked_up', confirmation: 'none' }, 'uz')).toBe('Topshirildi deb belgilash');
    expect(deliveryDecisionLabel('reassign', { state: 'released', confirmation: 'none' }, 'en')).toBe('Choose a courier');
  });

  it('put a change and a refusal into words', () => {
    expect(deliveryChangeTexts([{ kind: 'state', from: 'picked_up', to: 'failed' }, { kind: 'courier', from: 'Ali', to: null }], 'uz')).toEqual([
      "Holati: «Kuryer yo'lda» edi, endi «Yetkazib bo'lmadi».",
      'Kuryer: Ali edi, endi hech kim.',
    ]);
    const refusal = courierFixture('dispatch.reassign.422.courier_unavailable');
    expect(dispatchErrorText(new StaffApiError(refusal.status, refusal.response), 'ru')).toContain('Выберите другого');
    expect(dispatchErrorText(new TypeError('Failed to fetch'), 'uz')).toContain('ikki marta bajarilmaydi');
    const forbidden = courierFixture('dispatch.resolve_failure.403.forbidden');
    expect(dispatchErrorText(new StaffApiError(forbidden.status, forbidden.response), 'uz')).toBe("Bunga ruxsatingiz yo'q.");
  });
});
