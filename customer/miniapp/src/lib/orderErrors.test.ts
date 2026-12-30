import { AxiosError, type AxiosResponse } from 'axios';
import { describe, expect, it } from 'vitest';
import { checkoutErrorCode, checkoutErrorCodeOfQuote, describeOrderFailure, refusalMessage } from './orderErrors';

function failure(status: number, body: unknown): AxiosError {
  const response = { status, data: body, statusText: '', headers: {}, config: {} } as AxiosResponse;
  return new AxiosError('Request failed', 'ERR_BAD_REQUEST', undefined, undefined, response);
}

describe('describeOrderFailure', () => {
  it('says there is no connection, and that a retry cannot double the order', () => {
    const result = describeOrderFailure(new AxiosError('Network Error'));
    expect(result.message).toContain("Internet bilan aloqa yo'q");
    expect(result.message).toContain('ikki marta yaratilmaydi');
  });

  it('turns outside_zone into "bu manzilga yetkazib berilmaydi"', () => {
    const result = describeOrderFailure(failure(422, { success: false, message: 'x', data: { reason: 'outside_zone' } }));
    expect(result.message).toMatch(/^Bu manzilga yetkazib berilmaydi/);
    expect(result.refreshQuote).toBe(true);
  });

  it('also reads the old radius refusal (400) of a store without zones', () => {
    const result = describeOrderFailure(failure(400, { success: false, message: 'Uzr, siz kiritgan manzil ushbu restoranning yetkazib berish hududidan tashqarida joylashgan.', data: [] }));
    expect(result.message).toMatch(/^Bu manzilga yetkazib berilmaydi/);
  });

  it('turns below_minimum_order into the zone\'s minimum in so\'m', () => {
    const result = describeOrderFailure(failure(422, { success: false, message: 'x', data: { reason: 'below_minimum_order', min_order_amount: '30000.00', subtotal: '20000.00' } }));
    expect(result.message).toContain("30\u00a0000\u00a0so'm");
    expect(result.message).toContain('eng kam buyurtma summasi');
  });

  it('tells the hours of a branch that is closed at this hour (Phase 8, H2-F)', () => {
    expect(refusalMessage('branch_closed', null, '09:00–18:00')).toBe("Bu manzilga xizmat ko'rsatadigan filial hozir yopiq. Filial 09:00–18:00 ishlaydi.");
    expect(refusalMessage('branch_closed', null, null)).toContain('Keyinroq');
  });

  it('says that the whole restaurant is closed when none of its branches works, not that the address is', () => {
    const result = describeOrderFailure(failure(422, { data: { reason: 'branch_closed', store_closed: true } }));
    expect(result.message).toBe("Restoran hozir yopiq yoki ish vaqtidan tashqari. Keyinroq urinib ko'ring.");
    expect(refusalMessage('branch_closed', null, null, true)).toBe(result.message);
  });

  it('turns branch_closed and branch_outside_zone into friendly sentences', () => {
    expect(describeOrderFailure(failure(422, { data: { reason: 'branch_closed' } })).message).toContain('filial hozir yopiq');
    expect(describeOrderFailure(failure(422, { data: { reason: 'branch_outside_zone' } })).message).toMatch(/^Bu manzilga yetkazib berilmaydi/);
  });

  it('shows the server\'s own sold-out sentence instead of the raw 422, and asks for the menu again', () => {
    const result = describeOrderFailure(
      failure(422, {
        message: 'The given data was invalid.',
        errors: { items: ["Uzr, 'Burger (Katta)' bu filialda hozir sotilmaydi (tugadi). Savatdan olib tashlang."] },
      }),
    );
    expect(result.message).toBe("Uzr, 'Burger (Katta)' bu filialda hozir sotilmaydi (tugadi). Savatdan olib tashlang.");
    expect(result.refreshMenu).toBe(true);
  });

  // The sentences of CreateOrderAction, OrderLineBuilder and BatchService, and the older server's: the menu is asked for again
  it.each([
    "Uzr, 'Lavash' tugadi. Savatdan olib tashlang.",
    "Uzr, 'Lavash' bu filialda hozir sotilmaydi. Savatdan olib tashlang.",
    "Uzr, 'Pishloqli' bu filialda hozir sotilmaydi. Boshqasini tanlang.",
    "Uzr, 'Lavash' bu yerda sotilmaydi. Savatdan olib tashlang.",
    "Uzr, 'Lavash' yetmaydi (faqat 2 ta qoldi). Savatdagi sonini kamaytiring.",
    "Uzr, 'Lavash' yetmaydi. Savatdagi sonini kamaytiring.",
    "Uzr, 'Lavash' kam qoldi. Savatdagi sonini kamaytiring.",
    "Uzr, 'Lavash' hozir ushbu filialda mavjud emas (tugadi). Iltimos, savatni yangilang.",
  ])('asks for the menu again after: %s', (sentence) => {
    expect(describeOrderFailure(failure(422, { message: 'The given data was invalid.', errors: { items: [sentence] } }))).toEqual({ message: sentence, refreshMenu: true, refreshQuote: false });
  });

  it('shows the required-modifier sentence', () => {
    const result = describeOrderFailure(failure(422, { message: 'x', errors: { 'items.0.modifiers': ["'Burger (Katta)': 'Sous' tanlovi majburiy."] } }));
    expect(result.message).toContain('tanlovi majburiy');
  });

  it('never shows Laravel\'s English defaults', () => {
    expect(describeOrderFailure(failure(422, { message: 'The given data was invalid.' })).message).toMatch(/Buyurtma berishda xatolik/);
    expect(describeOrderFailure(failure(500, { message: 'Server Error' })).message).toMatch(/Hozir ishlamayapti/);
    expect(describeOrderFailure(failure(400, { message: 'Product variant not found or unavailable.' })).message).toMatch(/menyuda yo'q/);
  });

  it('explains a 409 and a 429', () => {
    expect(describeOrderFailure(failure(409, { message: 'x' })).message).toContain('yuborilmoqda');
    expect(describeOrderFailure(failure(429, { message: 'Too Many Attempts.' })).message).toContain("Juda ko'p urinish");
  });

  it('keeps an Uzbek server message it has no special case for', () => {
    expect(describeOrderFailure(failure(400, { message: "Eng kam buyurtma summasi: 30 000 so'm." })).message).toBe("Eng kam buyurtma summasi: 30 000 so'm.");
  });
});

// Wave P: the code of the checkout_error analytics event (docs/API.md "Analitika hodisalari"), never the text
describe('checkoutErrorCode', () => {
  it.each([
    ['no connection', new AxiosError('Network Error'), 'network'],
    ['a server error', failure(500, { message: 'Server Error' }), 'network'],
    ['too many requests', failure(429, { message: 'Too Many Attempts.' }), 'network'],
    ['outside the zone', failure(422, { data: { reason: 'outside_zone' } }), 'out_of_zone'],
    ['the old radius refusal', failure(400, { message: 'Uzr, siz kiritgan manzil ushbu restoranning yetkazib berish hududidan tashqarida joylashgan.', data: [] }), 'out_of_zone'],
    ['the branch is closed', failure(422, { data: { reason: 'branch_closed' } }), 'store_closed'],
    ['below the minimum', failure(422, { data: { reason: 'below_minimum_order', min_order_amount: '30000.00' } }), 'min_order'],
    ['sold out', failure(422, { message: 'The given data was invalid.', errors: { items: ["Uzr, 'Lavash' bu filialda hozir sotilmaydi (tugadi). Savatdan olib tashlang."] } }), 'item_unavailable'],
    ['a payment method refused', failure(422, { message: 'x', errors: { payment_method: ["To'lov usuli o'chirilgan."] } }), 'payment'],
    ['anything else', failure(422, { message: 'The given data was invalid.', errors: { notes: ['The notes field must be a string.'] } }), 'validation'],
  ])('%s', (_label, error, code) => {
    expect(checkoutErrorCode(error)).toBe(code);
  });
});

describe('checkoutErrorCodeOfQuote', () => {
  it('names a refused or failed quote, and nothing while it is still being asked (a wait, not an error)', () => {
    expect(checkoutErrorCodeOfQuote({ status: 'loading' })).toBeNull();
    expect(checkoutErrorCodeOfQuote({ status: 'refused', reason: 'outside_zone' })).toBe('out_of_zone');
    expect(checkoutErrorCodeOfQuote({ status: 'refused', reason: 'branch_closed' })).toBe('store_closed');
    expect(checkoutErrorCodeOfQuote({ status: 'refused', reason: 'something_new' })).toBe('out_of_zone');
    expect(checkoutErrorCodeOfQuote({ status: 'error' })).toBe('network');
  });
});
