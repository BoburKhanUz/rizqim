import { describe, expect, it } from 'vitest';
import type { Delivery } from '../api/dispatch';
import { StaffApiError } from '../api/errors';
import { moneyOnCancel } from '../orders/dispatch';
import { courierFixture } from '../test/courierFixtures';
import type { CashEntryType } from '../api/courierCash';
import type { CourierIssue, CourierIssueDecision } from '../api/dispatch';
import { formatMoney } from '../format';
import { cashMoveWords, cashStandingText, COURIER_CASH_TEXTS } from './courierCash';
import type { LiveCourier } from '../api/dispatch';
import { cashEntryLabel, cashLimitText, courierContact, deliveryChangeTexts, deliveryDecisionLabel, deliveryDecisionWords, DISPATCH_TEXTS, dispatchErrorText, issueDecisionText, issueReasonText } from './dispatch';

const [SAMPLE] = courierFixture('dispatch.deliveries').response.data.deliveries as Delivery[];
// Amounts of its own: the fixtures' may change
const failed: Delivery = { ...SAMPLE!, state: 'failed', payment: { ...SAMPLE!.payment, total: '85000.00', cash_to_collect: '85000.00' } };
const paid: Delivery = { ...failed, payment: { ...failed.payment, method: 'payme', paid: true, cash_to_collect: '0.00' } };
const words = (kind: Parameters<typeof deliveryDecisionWords>[0], delivery: Delivery, foodOut = true) =>
  deliveryDecisionWords(kind, delivery, 'uz', { format: (amount) => `${Number(amount)} so'm`, foodOut, money: moneyOnCancel(delivery) });

describe('the dispatch texts', () => {
  it('are written in all three languages with the same placeholders', () => {
    const names = (text: string) => [...text.matchAll(/\{\{(\w+)\}\}/g)].map((match) => match[1]).sort();
    for (const [key, text] of Object.entries({ ...DISPATCH_TEXTS, ...COURIER_CASH_TEXTS })) {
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
    expect(words('cancel', cash).money).toBe("Mijoz 85000 so'm naqd pulni restoranda to'lagan: bu pulni unga o'zingiz qaytarib berasiz.");
    expect(words('cancel', keshbek).money).toBe("Mijoz 85000 so'm keshbek bilan to'lagan: u o'zi mijozning keshbek hisobiga qaytadi.");
    for (const kind of ['retry', 'confirm'] as const) {
      expect(words(kind, cash).money, kind).toBe("Mijoz 85000 so'm naqd pulni restoranda to'lab bo'lgan: kuryer pul olmaydi.");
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
    expect(words('cancel', failed).text.join(' ')).toContain("restoranga qaytarishi kerak");
    expect(words('cancel', failed, false).text.join(' ')).not.toContain("restoranga qaytarishi kerak");
  });

  // The model (docs/PHASE7_K2_PLAN.md, the last section): food that came back goes out again itself; stock does not change by itself
  it('promise a new food only for one that was lost', () => {
    const back: Delivery = { ...failed, times: { ...failed.times, returned_at: '2027-01-15T10:00:00Z' } };
    expect(words('returned', failed).text.join(' ')).toContain("uni yana jo'natish yoki bekor qilish mumkin");
    expect(words('lost', failed).text.join(' ')).toContain('Buyurtma ochiq qoladi: keyin uni bekor qiling.');
    const again = words('reassign', back);
    expect(again.label).toBe("Yana jo'natish");
    expect(again.text).toEqual([
      "Ovqat restoranga qaytgan, o'shaning o'zi yana jo'natiladi. O'rniga yangisi pishirilgan bo'lsa, eskisini ombor sahifasida qo'lda hisobdan chiqaring.",
      "Kuryerni tanlang, avvalgisi ham bo'ladi.",
    ]);
    const lost = words('reassign', { ...back, food_lost_at: '2027-01-15T10:00:00Z' });
    expect(lost.label).toBe("Yana jo'natish");
    expect(lost.text).toEqual(["Ovqat yo'qolgan, u qayta tayyorlanadi: kuryer yangi ovqatni restorandan oladi.", "Kuryerni tanlang, avvalgisi ham bo'ladi."]);
    for (const language of ['uz', 'ru', 'en'] as const) expect(deliveryDecisionLabel('reassign', back, language)).not.toMatch(/boshqa|другую|another/i);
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
    expect(deliveryChangeTexts([{ kind: 'lost' }], 'uz')).toEqual(["Ovqat yo'qolgan deb belgilangan."]);
    const refusal = courierFixture('dispatch.reassign.422.courier_unavailable');
    expect(dispatchErrorText(new StaffApiError(refusal.status, refusal.response), 'ru')).toContain('Выберите другого');
    expect(dispatchErrorText(new TypeError('Failed to fetch'), 'uz')).toContain('ikki marta bajarilmaydi');
    const forbidden = courierFixture('dispatch.resolve_failure.403.forbidden');
    expect(dispatchErrorText(new StaffApiError(forbidden.status, forbidden.response), 'uz')).toBe("Bunga ruxsatingiz yo'q.");
  });

  // Wave K2
  const refused = (name: string, language = 'uz') => {
    const { status, response } = courierFixture(name);
    return dispatchErrorText(new StaffApiError(status, response), language).replace(/\u00a0/g, ' ');
  };

  it('show a reason, a decision and an entry type that only a newer server knows', () => {
    for (const unknown of ['brand_new', 'constructor', 'toString']) {
      expect(issueReasonText(unknown as CourierIssue['reason'], 'uz').title).toBe('Kuryer ishida kelishmovchilik');
      expect(issueDecisionText(unknown as CourierIssueDecision, 'ru').label).toBe('Другое решение');
      expect(cashEntryLabel(unknown as CashEntryType, 'uz')).toBe('Boshqa yozuv');
    }
    expect(cashEntryLabel('handover', 'uz')).toBe("Kuryer pul to'ladi");
  });

  it('ask which food it was where lost food was delivered', () => {
    const issues = courierFixture('dispatch.issues.cash').response.data.issues as CourierIssue[];
    const { decisions } = issues.find((issue) => issue.reason === 'lost_then_delivered')!;
    const words = decisions.map((decision) => issueDecisionText(decision, 'uz', 'lost_then_delivered').label);
    expect(words).toEqual(["Yo'qolgan ovqat topilgan", 'Boshqa ovqat olib borgan']);
    expect(issueDecisionText('cash_returned', 'uz', 'lost_then_delivered').label).toBe(words[1]);
    expect(issueDecisionText('cash_kept', 'uz', 'order_canceled')).toEqual(issueDecisionText('cash_kept', 'uz'));
  });

  it('say what a refusal about cash means, with the amount', () => {
    const amount = (name: string, field: 'due' | 'max', language: 'uz' | 'ru' | 'en' = 'uz') => formatMoney(String(courierFixture(name).response.data[field]), language).replace(/\u00a0/g, ' ');
    expect(refused('dispatch.pickup.409.cash_limit')).toBe(`Kuryer avval ${amount('dispatch.pickup.409.cash_limit', 'due')} to'lashi kerak. Pulni oling, keyin ovqatni bering.`);
    expect(refused('order.status.409.cash_limit')).toContain('hali unga biriktirilmagan');
    expect(refused('dispatch.cash_receive.422.exceeds_due')).toBe(`Kuryerdan buncha pul olinmaydi: eng ko'pi ${amount('dispatch.cash_receive.422.exceeds_due', 'max')}.`);
    for (const name of ['dispatch.cash_payout.422.exceeds_credit', 'dispatch.cash_shortage.422.exceeds_balance']) for (const language of ['ru', 'en'] as const) expect(refused(name, language), name).toContain(amount(name, 'max', language));
    expect(refused('dispatch.cash_receive.409.busy')).toContain('Hech narsa yozilmadi');
    for (const name of ['dispatch.cash_receive.422.nothing_to_hand_over', 'dispatch.cash_receive.422.self_receive', 'dispatch.cash_non_cash.422.not_collected', 'dispatch.cash_non_cash.409.already_reversed']) expect(refused(name, 'ru'), name).not.toBe(dispatchErrorText(new StaffApiError(422, {}), 'ru'));
    const plain = (status: number, reason: string) => dispatchErrorText(new StaffApiError(status, { message: '', data: { reason } }), 'uz');
    expect(plain(409, 'already_charged')).toContain('allaqachon yozilgan');
    expect(plain(501, 'not_implemented')).toContain('yuritilmaydi');
  });

  it('speak to the courier as to the one who pays', () => {
    const limit = { due: '85000.00', deliveryUuid: null, courierId: 41 };
    expect(cashLimitText({ ...limit, assignFirst: false }, 'uz', true).replace(/\u00a0/g, ' ')).toBe("Avval restoranga 85 000 so'm to'lang, keyin buyurtmani olib ketasiz.");
    expect(cashLimitText({ ...limit, assignFirst: true }, 'uz', true)).toContain('hali sizga biriktirilmagan');
    expect(cashStandingText({ kind: 'owed', amount: '15000.00' }, 'uz', 'own').replace(/\u00a0/g, ' ')).toBe("Restoran sizga 15 000 so'm berishi kerak");
    expect(cashMoveWords('receive', 'uz').ask('85000.00', 'Sardor Aliyev').replace(/\u00a0/g, ' ')).toBe("Sardor Aliyevdan 85 000 so'm oldingizmi?");
  });

  it('say whose loss lost food is', () => {
    expect(words('lost', failed).money).toContain("kuryer hisobiga qarz bo'lib yoziladi");
    expect(words('lost', paid).money).toContain('undan hech narsa undirilmaydi');
  });
});

// K3: GET /dispatch/couriers/live of a store that follows its couriers
describe('courierContact', () => {
  const tracked = courierFixture('dispatch.couriers_live.tracking').response.data as unknown as LiveCourier[];
  const of = (name: string) => courierContact(tracked.find((one) => one.courier.name.startsWith(name))!, 'uz');

  it('says who can be reached and when they were last heard, as the server judged it', () => {
    expect(of('Sardor')).toEqual({ online: true, label: 'Aloqada', seen: 'Oxirgi aloqa: hozirgina', mock: null });
    expect(of('Dilshod')).toEqual({ online: false, label: "Aloqa yo'q", seen: 'Oxirgi aloqa: 10 daqiqa oldin', mock: null });
    // Without an order a phone speaks up every five minutes: that is contact, whatever the number
    expect(of('Bekzod')).toEqual({ online: true, label: 'Aloqada', seen: 'Oxirgi aloqa: 4 daqiqa oldin', mock: null });
    expect(of('Aziz')?.mock).toBe('Soxta joylashuv yoqilgan');
    expect(courierContact({ ...tracked[1]!, last_seen_s: 7_300 }, 'ru')?.seen).toBe('Последняя связь: 2 ч назад');
  });

  it('has nothing to say of somebody off shift or never heard, nor in a store that does not follow its couriers', () => {
    expect(of('Jasur')).toBeNull();
    for (const one of courierFixture('dispatch.couriers_live').response.data as unknown as LiveCourier[]) expect(courierContact(one, 'uz')).toBeNull();
  });

  // The server calls a courier who may not work any more offline too, whether their store follows its couriers or not
  it('leaves a courier who was signed out to the words of before, and never says "out of contact" of a phone nobody has heard', () => {
    const untracked = courierFixture('dispatch.couriers_live').response.data as unknown as LiveCourier[];
    expect(courierContact({ ...untracked[0]!, on_shift: true, online: false, needs_reassign: true }, 'uz')).toBeNull();
    expect(courierContact({ ...tracked[0]!, online: false, needs_reassign: true }, 'uz')).toBeNull();
    expect(courierContact({ ...tracked[1]!, last_seen_s: null }, 'uz')).toBeNull();
  });
});
