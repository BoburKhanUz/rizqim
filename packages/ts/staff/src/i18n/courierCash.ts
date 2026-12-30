import { exactRest, type CashStanding, type CashMark } from '../orders/courierCash';
import type { CashMoveKind } from '../api/courierCash';
import { cashMoney } from '../format';
import { fillParams, isLanguage, localize, type Language, type Localized } from './localize';

// Wave K2: the words about a courier's cash that the panel and the Mini App say alike. Refusals, entry types, issue reasons and
// decisions are in i18n/dispatch.ts (dispatchErrorText, cashEntryLabel, issueReasonText, issueDecisionText). "Restoran" and
// "kuryer" are named each time: "qarz" alone does not say whose.

type Text = Required<Localized>;

const CASH_WORDS = {
  // The store's view of an account
  owes: { uz: "Restoranga qarzi {{amount}}", ru: 'Должен заведению {{amount}}', en: 'Owes the store {{amount}}' },
  owed: { uz: "Restoran unga {{amount}} berishi kerak", ru: 'Заведение должно ему {{amount}}', en: 'The store owes them {{amount}}' },
  prepaid: { uz: "Oldindan to'lagan: {{amount}}", ru: 'Внес заранее: {{amount}}', en: 'Paid in ahead: {{amount}}' },
  even: { uz: "Qarz yo'q", ru: 'Долга нет', en: 'Nothing owed' },
  // The courier's view of their own
  ownOwes: { uz: "Restoranga berishingiz kerak: {{amount}}", ru: 'Вы должны сдать: {{amount}}', en: 'You owe the store {{amount}}' },
  ownOwed: { uz: "Restoran sizga {{amount}} berishi kerak", ru: 'Заведение должно вам {{amount}}', en: 'The store owes you {{amount}}' },
  ownPrepaid: { uz: "Oldindan to'lagansiz: {{amount}}", ru: 'Вы внесли заранее: {{amount}}', en: 'You paid in ahead: {{amount}}' },
  ownEven: { uz: "Qarz yo'q", ru: 'Долга нет', en: 'Nothing owed' },
  held: { uz: "Qo'lidagi buyurtmalar puli {{amount}}", ru: 'Деньги за заказы на руках {{amount}}', en: 'Money for orders in hand: {{amount}}' },
  ownHeld: { uz: "Qo'lingizdagi buyurtmalar puli {{amount}}", ru: 'Деньги за заказы у вас на руках {{amount}}', en: 'Money for the orders in your hands: {{amount}}' },
  limit: { uz: "{{amount}} gacha pul to'lamasdan olib ketadi", ru: 'Забирает без оплаты до {{amount}}', en: 'Takes orders without paying up to {{amount}}' },
  limitZero: { uz: "Buyurtma pulini avval to'laydi, keyin olib ketadi", ru: 'Сначала платит за заказ, потом забирает', en: 'Pays for the order first, then takes it' },
  ownLimit: { uz: "{{amount}} gacha pul to'lamasdan olib ketasiz", ru: 'Забираете без оплаты до {{amount}}', en: 'You take orders without paying up to {{amount}}' },
  ownLimitZero: { uz: "Buyurtma pulini avval to'laysiz, keyin olib ketasiz", ru: 'Сначала платите за заказ, потом забираете', en: 'You pay for the order first, then take it' },

  // The debt and the orders to be paid for together (cashToHandOver)
  toHandOver: { uz: 'Hozir topshirishi kerak: {{amount}}', ru: 'Сейчас должен сдать: {{amount}}', en: 'Has to hand over now: {{amount}}' },

  // Beside an order whose food is still at the store
  markOwes: { uz: "Kuryer to'lashi kerak: {{amount}}", ru: 'Курьер должен внести: {{amount}}', en: 'The courier has to pay in {{amount}}' },
  markPaid: { uz: "Kuryer to'lagan ✔", ru: 'Курьер заплатил ✔', en: 'The courier has paid ✔' },
  markPaidSome: { uz: "To'lagan puli hamma buyurtmasiga yetmaydi", ru: 'Внесенных денег не хватит на все его заказы', en: 'What they paid does not cover all their orders' },
  markWithinLimit: { uz: "To'lamasdan olsa bo'ladi, pulni keyin beradi", ru: 'Может взять без оплаты, деньги сдаст потом', en: 'May take it now and pay in later' },
  ownDue: { uz: "Avval {{amount}} to'lang", ru: 'Сначала внесите {{amount}}', en: 'Pay in {{amount}} first' },
  ownDueText: { uz: "Pulni restoranga bering, keyin ovqatni oling.", ru: 'Отдайте деньги в заведении, потом забирайте еду.', en: 'Give the money to the store, then take the food.' },

  // What a movement is, for buttons and titles
  receive: { uz: 'Pul olish', ru: 'Принять деньги', en: 'Take money' },
  payout: { uz: 'Pul berish', ru: 'Выдать деньги', en: 'Pay money' },
  shortage: { uz: 'Qarzdan kechish', ru: 'Простить долг', en: 'Write off debt' },
  charge: { uz: 'Qarz yozish', ru: 'Записать долг', en: 'Add debt' },
  non_cash: { uz: "Naqd emas, o'tkazma ekan", ru: 'Оплата была переводом', en: 'It was paid by transfer' },
  // Asked before it is written
  receiveAsk: { uz: "{{name}}dan {{amount}} oldingizmi?", ru: 'Вы приняли от курьера {{name}} {{amount}}?', en: 'Did you take {{amount}} from {{name}}?' },
  payoutAsk: { uz: '{{name}}ga {{amount}} berdingizmi?', ru: 'Вы выдали курьеру {{name}} {{amount}}?', en: 'Did you give {{amount}} to {{name}}?' },
  shortageAsk: { uz: '{{name}}ning {{amount}} qarzidan kechilsinmi?', ru: 'Простить {{amount}} долга курьера {{name}}?', en: 'Write off {{amount}} of what {{name}} owes?' },
  chargeAsk: { uz: '{{name}} hisobiga {{amount}} qarz yozilsinmi?', ru: 'Записать курьеру {{name}} долг {{amount}}?', en: 'Charge {{amount}} to {{name}}?' },
  non_cashAsk: { uz: "Mijoz {{amount}} ni restoranga o'tkazganmi?", ru: 'Клиент перевел {{amount}} заведению?', en: 'Did the customer transfer {{amount}} to the store?' },
  // What somebody should know first
  receiveText: {
    uz: "Pulni sanab, oling. Bu buyurtmalarni kassada sotuv deb urmang: pul ikki marta hisoblanib qoladi.",
    ru: 'Пересчитайте и примите деньги. Не пробивайте эти заказы на кассе как продажу: деньги посчитаются дважды.',
    en: 'Count the money and take it. Do not ring these orders up at the till as a sale: the money would be counted twice.',
  },
  receiveTill: {
    uz: "Bu yozuv kassaga tushmaydi. Pul kassaga solinsa, uni kassir kassaning o'zida qabul qilsin.",
    ru: 'В кассу эта запись не попадет. Если деньги кладут в кассу, пусть кассир примет их на самой кассе.',
    en: 'This does not go to the till. If the money goes into the till, let the cashier take it there.',
  },
  payoutText: { uz: 'Pulni kuryerga bering, keyin belgilang. Bu yozuv kassadan pul chiqarmaydi.', ru: 'Отдайте деньги курьеру, потом отметьте. Из кассы эта запись деньги не списывает.', en: 'Give the courier the money, then mark it. This takes nothing out of the till.' },
  shortageText: { uz: "Kuryer qarzining shu qismini restoran o'z zimmasiga oladi. Sababi hisobda qoladi.", ru: 'Эту часть долга курьера заведение берет на себя. Причина останется в записях.', en: "The store takes this part of the courier's debt on itself. The reason stays in the records." },
  chargeText: {
    uz: "Kuryer restoranga shu pulni to'lashi kerak bo'ladi. Masalan, onlayn to'langan buyurtma ovqatini yo'qotgan bo'lsa. Sababini kuryer ham ko'radi.",
    ru: 'Курьер должен будет отдать эти деньги заведению. Например, если потерял еду из заказа, оплаченного онлайн. Причину увидит и курьер.',
    en: 'The courier will owe the store this amount, for example for lost food of an order paid online. The courier sees the reason too.',
  },
  non_cashText: {
    uz: "Kuryer bu buyurtma uchun naqd olmagan bo'lsa belgilang: buyurtma puli uning hisobidan chiqariladi. Avval pul restoranga tushganini tekshiring.",
    ru: 'Отметьте, если курьер не брал наличные за этот заказ: сумма заказа снимется с его счета. Сначала проверьте, что деньги пришли заведению.',
    en: "Mark this if the courier took no cash for this order: its amount leaves their account. Check first that the money has reached the store.",
  },
  wholeSom: { uz: "Summani tiyinsiz, butun so'mda yozing (masalan 15000).", ru: 'Укажите сумму в целых сумах, без тийинов (например, 15000).', en: "Enter whole so'm, without tiyin (for example 15000)." },
  wholeSomOrRest: {
    uz: "Summani tiyinsiz, butun so'mda yozing. Tiyin bilan faqat hisobni to'liq yopadigan summa bo'ladi: {{amount}}.",
    ru: 'Укажите сумму в целых сумах, без тийинов. С тийинами можно только сумму, которая полностью закрывает счет: {{amount}}.',
    en: "Enter whole so'm, without tiyin. Only the sum that closes the account to the end may have them: {{amount}}.",
  },
  // The same movement goes again after a lost answer
  unanswered: {
    uz: "Javob kelmadi: yozilgan-yozilmagani noma'lum. Yana bosing, ikki marta yozilmaydi.",
    ru: 'Ответа нет: неизвестно, записалось ли. Нажмите еще раз, дважды не запишется.',
    en: 'No answer came, so nobody knows if it was written. Press again: it is not written twice.',
  },

  // The food goes out without the money
  override: { uz: 'Pul olmasdan beraman', ru: 'Отдать без оплаты', en: 'Hand it over without payment' },
  overrideAsk: {
    uz: "Ovqat {{amount}} olinmasdan beriladi va kuryer bu pulni keyin berishi kerak bo'ladi. Kim ruxsat bergani jurnalda qoladi.",
    ru: 'Еда уйдет без внесенных {{amount}}, курьер должен будет сдать их потом. В журнале останется, кто разрешил.',
    en: 'The food leaves without the {{amount}}, and the courier has to hand it in later. The log keeps who allowed it.',
  },
} satisfies Record<string, Text>;

export type CashWord = keyof typeof CASH_WORDS;
// Every text, for the test that reads them all
export const COURIER_CASH_TEXTS: Record<string, Text> = CASH_WORDS;

const money = (amount: string, language: Language | string) => cashMoney(amount, isLanguage(language) ? language : 'uz');

export const cashText = (word: CashWord, language: Language | string, params?: Record<string, string | number>): string => fillParams(localize(CASH_WORDS[word], language), params);
// The same with an amount of the server's in it
export const cashAmountText = (word: CashWord, amount: string, language: Language | string, params?: Record<string, string>): string => cashText(word, language, { ...params, amount: money(amount, language) });

// Why a sum with tiyin is not taken (isWholeEnough)
export function wholeSomText(kind: CashMoveKind, balance: string | undefined, language: Language | string): string {
  const rest = exactRest(kind, balance);
  return rest === null ? cashText('wholeSom', language) : cashAmountText('wholeSomOrRest', rest, language);
}

const STANDING: Record<'store' | 'own', Record<CashStanding['kind'], CashWord>> = {
  store: { owes: 'owes', owed: 'owed', prepaid: 'prepaid', even: 'even' },
  own: { owes: 'ownOwes', owed: 'ownOwed', prepaid: 'ownPrepaid', even: 'ownEven' },
};

// "Restoranga qarzi 60 000 so'm"; `own`: the same said to the courier
export const cashStandingText = (standing: CashStanding, language: Language | string, view: 'store' | 'own' = 'store'): string =>
  standing.kind === 'even' ? cashText(STANDING[view].even, language) : cashAmountText(STANDING[view][standing.kind], standing.amount, language);

export function cashMarkText(mark: CashMark, language: Language | string): string {
  if (mark.kind === 'owes') return cashAmountText('markOwes', mark.due, language);
  return cashText(({ paid: 'markPaid', paid_some: 'markPaidSome', within_limit: 'markWithinLimit' } as const)[mark.kind], language);
}

export const cashLimitLabel = (limit: string, language: Language | string, view: 'store' | 'own' = 'store'): string =>
  Number(limit) > 0 ? cashAmountText(view === 'own' ? 'ownLimit' : 'limit', limit, language) : cashText(view === 'own' ? 'ownLimitZero' : 'limitZero', language);

export interface CashMoveWords {
  title: string;
  text: string[];
  // The question before it is written
  ask: (amount: string, name: string) => string;
}

export const cashMoveWords = (kind: CashMoveKind, language: Language | string): CashMoveWords => ({
  title: cashText(kind, language),
  text: [cashText(`${kind}Text`, language), ...(kind === 'receive' ? [cashText('receiveTill', language)] : [])],
  ask: (amount, name) => cashAmountText(`${kind}Ask`, amount, language, { name }),
});
