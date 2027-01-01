import { isStaffApiError } from '../api/errors';
import type { Localized } from './localize';

// The words of "what the couriers earned", said by the panel and by the Mini App alike
export const EARNINGS_TEXT = {
  title: { uz: 'Kuryerlar haqi', ru: 'Заработок курьеров', en: "Couriers' earnings" },
  text: {
    uz: "Tanlangan kunlarda yetkazgani uchun hisoblangan haq: kuryer o'z ilovasida ham shu raqamni ko'radi. «To'landi» faqat belgi: pul kassadan yozilmaydi, uni alohida berasiz.",
    ru: 'Начислено за доставки в выбранные дни: курьер видит то же число у себя. «Выплачено» — только отметка: из кассы ничего не списывается, деньги вы отдаёте отдельно.',
    en: 'Earned by delivering on the chosen days: the courier sees the same number. "Paid" is only a mark: nothing is taken from the till, you hand the money over yourself.',
  },
  from: { uz: 'Boshlanishi', ru: 'С', en: 'From' },
  to: { uz: 'Oxiri', ru: 'По', en: 'To' },
  badDays: { uz: "Kunlarni to'g'ri tanlang: ko'pi bilan 90 kun.", ru: 'Выберите дни правильно: не больше 90 дней.', en: 'Choose the days again: 90 at most.' },
  loading: { uz: 'Yuklanmoqda…', ru: 'Загрузка…', en: 'Loading…' },
  loadError: { uz: 'Kuryerlar haqi yuklanmadi', ru: 'Заработок курьеров не загрузился', en: "The couriers' earnings did not load" },
  empty: {
    uz: "Restoranda kuryer yo'q va bu kunlarda hisoblangan haq yo'q.",
    ru: 'В заведении нет курьеров, и за эти дни ничего не начислено.',
    en: 'The store has no couriers, and nothing was earned on these days.',
  },
  noPayNow: {
    uz: "Hozir yetkazish uchun haq belgilanmagan, shuning uchun yangi yetkazishlarga haq yozilmaydi. Uni «Sozlamalar»dagi «Kuryerning yetkazish haqi»da yoqing: u keyingi olib ketishdan ishlaydi.",
    ru: 'Сейчас плата за доставку не задана, поэтому за новые доставки ничего не начисляется. Включите «Плату курьеру за доставку» в настройках: она действует со следующего забора.',
    en: 'No pay is set for a delivery now, so new deliveries earn nothing. Turn on "The courier\'s pay for a delivery" in the settings: it works from the next pickup.',
  },
  deliveries: { uz: '{{count}} ta yetkazish', ru: 'Доставок: {{count}}', en: 'Deliveries: {{count}}' },
  total: { uz: 'Jami: {{amount}}', ru: 'Всего: {{amount}}', en: 'Total: {{amount}}' },
  inCash: {
    uz: "Shundan {{amount}} yetkazish haqi: u kuryerning pul hisobida hisoblashilgan, qayta to'lanmaydi.",
    ru: 'Из них {{amount}} — плата за доставку: она уже учтена в денежном счёте курьера, выплачивать её снова не нужно.',
    en: '{{amount}} of it are delivery fees: settled in the courier’s cash account already, not to be paid again.',
  },
  withoutPay: {
    uz: "{{count}} ta yetkazishga haq yozilmagan: o'sha paytda haq belgilanmagan yoki kuryer ilovasi o'chiq bo'lgan, yetkazish bepul bo'lgan yoki uni biznes egasi yoki menejer yetkazgan.",
    ru: 'Без начисления: {{count}}. Тогда плата не была задана или приложение курьера было выключено, доставка была бесплатной или её вёз владелец или менеджер.',
    en: 'Without pay: {{count}}. No pay was set then or the courier app was off, the delivery was free, or an owner or a manager delivered it.',
  },
  appOff: {
    uz: "Yana {{count}} ta buyurtma kuryer ilovasi o'chiq paytda yetkazilgan. Ularga haq yozilmaydi: kuryer bilan o'zingiz hisoblashing.",
    ru: 'Ещё доставлено при выключенном приложении курьера: {{count}}. За них ничего не начисляется: рассчитайтесь с курьером сами.',
    en: 'Delivered while the courier app was off: {{count}} more. Nothing is written for them: settle those with the courier yourself.',
  },
  paid: { uz: "To'langan: {{amount}}", ru: 'Выплачено: {{amount}}', en: 'Paid: {{amount}}' },
  unpaid: { uz: "To'lanmagan: {{amount}}", ru: 'Не выплачено: {{amount}}', en: 'Not paid: {{amount}}' },
  settled: { uz: "Bu kunlar uchun to'lanmagan haq yo'q", ru: 'За эти дни всё выплачено', en: 'Nothing is left to pay for these days' },
  unpaidAll: { uz: "Barcha kunlar bo'yicha to'lanmagan: {{amount}}", ru: 'Не выплачено за все дни: {{amount}}', en: 'Not paid for all days: {{amount}}' },
  former: { uz: 'Hozir ishlamaydi', ru: 'Сейчас не работает', en: 'Not working now' },
  mark: { uz: "To'landi deb belgilash", ru: 'Отметить выплаченным', en: 'Mark as paid' },
  markOf: { uz: "{{name}}: to'landi deb belgilash", ru: '{{name}}: отметить выплаченным', en: '{{name}}: mark as paid' },
  ask: { uz: "{{name}}ga {{amount}} to'landimi?", ru: '{{name}}: выплачено {{amount}}?', en: 'Was {{amount}} paid to {{name}}?' },
  askText: {
    uz: "{{from}} – {{to}} kunlari uchun. Pulni avval bering: bu yerda faqat belgi qo'yiladi, kassadan pul yozilmaydi. Adashsangiz, belgini bekor qilish mumkin.",
    ru: 'За дни {{from}} – {{to}}. Сначала отдайте деньги: здесь ставится только отметка, из кассы ничего не списывается. Ошибочную отметку можно отменить.',
    en: 'For {{from}} – {{to}}. Hand the money over first: this is only a mark, nothing is taken from the till. A mistaken mark can be undone.',
  },
  yes: { uz: "Ha, to'landi", ru: 'Да, выплачено', en: 'Yes, paid' },
  back: { uz: 'Orqaga', ru: 'Назад', en: 'Back' },
  close: { uz: 'Yopish', ru: 'Закрыть', en: 'Close' },
  done: { uz: "{{name}}: {{amount}} to'landi deb belgilandi.", ru: '{{name}}: {{amount}} отмечено выплаченным.', en: '{{name}}: {{amount}} marked as paid.' },
  markLine: { uz: "To'landi belgisi: {{amount}}, {{time}}{{who}}", ru: 'Отметка «Выплачено»: {{amount}}, {{time}}{{who}}', en: 'Marked as paid: {{amount}}, {{time}}{{who}}' },
  undo: { uz: 'Belgini bekor qilish', ru: 'Отменить отметку', en: 'Undo the mark' },
  undoOf: { uz: '{{name}}, {{amount}}: belgini bekor qilish', ru: '{{name}}, {{amount}}: отменить отметку', en: '{{name}}, {{amount}}: undo the mark' },
  undoAsk: { uz: "{{name}}: {{amount}} to'landi belgisi bekor qilinsinmi?", ru: '{{name}}: отменить отметку о выплате {{amount}}?', en: '{{name}}: undo the mark of {{amount}} paid?' },
  undoText: {
    uz: "{{from}} – {{to}} kunlari haqi yana «to'lanmagan» bo'ladi. Pul o'zi qaytmaydi va kassa o'zgarmaydi. Pul kassadan chiqim qilib berilgan va qaytib olingan bo'lsa, uni hozir ochiq smenaga «Kirim» qiling: yopilgan smena hisoboti o'zgarmaydi.",
    ru: 'Заработок за {{from}} – {{to}} снова станет невыплаченным. Сами деньги не вернутся, касса не изменится. Если деньги выдали расходом из кассы и забрали обратно, внесите их «Приходом» в открытую сейчас смену: отчёт закрытой смены не меняется.',
    en: 'The pay for {{from}} – {{to}} will be unpaid again. The money does not come back by itself and the till does not change. If it was given out of the till and taken back, enter it as cash in, in the shift open now: the report of a closed shift does not change.',
  },
  undoReason: { uz: 'Sabab', ru: 'Причина', en: 'Reason' },
  undoReasonMissing: { uz: 'Sababni yozing', ru: 'Напишите причину', en: 'Write the reason' },
  undoYes: { uz: 'Ha, bekor qilish', ru: 'Да, отменить', en: 'Yes, undo' },
  undone: { uz: "{{name}}: belgi bekor qilindi, {{amount}} yana to'lanmagan.", ru: '{{name}}: отметка отменена, {{amount}} снова не выплачено.', en: '{{name}}: the mark is undone, {{amount}} is unpaid again.' },
} satisfies Record<string, Localized>;

export const EARNINGS_REASON_MAX = 255;

const REFUSED: Record<string, Localized> = {
  already_paid: { uz: "Bu kunlar haqi allaqachon to'langan deb belgilangan.", ru: 'За эти дни уже отмечено выплаченным.', en: 'These days are marked as paid already.' },
  earnings_changed: { uz: "To'lanmagan haq o'zgardi. Oynani yopib, yangi summani tekshiring.", ru: 'Невыплаченная сумма изменилась. Закройте окно и проверьте новую сумму.', en: 'The unpaid sum has changed. Close this and check the new one.' },
  self_pay: { uz: "O'z haqingizni o'zingiz to'langan deb belgilay olmaysiz.", ru: 'Свой заработок нельзя отметить выплаченным самому.', en: 'You cannot mark your own earnings as paid.' },
};

const UNDO_REFUSED: Record<string, Localized> = {
  not_paid: { uz: "Bu belgi allaqachon bekor qilingan.", ru: 'Эта отметка уже отменена.', en: 'This mark is undone already.' },
  earnings_changed: { uz: "Belgilangan summa boshqacha. Oynani yopib, ro'yxatni qayta tekshiring.", ru: 'Отмеченная сумма другая. Закройте окно и проверьте список.', en: 'The marked sum is another one. Close this and check the list.' },
  self_pay: { uz: "O'z haqingizning belgisini o'zingiz bekor qila olmaysiz.", ru: 'Отметку о своём заработке нельзя отменить самому.', en: 'You cannot undo the mark of your own earnings.' },
};

const said = (words: Record<string, Localized>, error: unknown): Localized | null => (isStaffApiError(error) && error.reason !== undefined && Object.hasOwn(words, error.reason) ? (words[error.reason] ?? null) : null);

// Why the mark, or its undoing, was refused; null: nothing of this page's own
export const earningsRefusal = (error: unknown): Localized | null => said(REFUSED, error);
export const earningsUndoRefusal = (error: unknown): Localized | null => said(UNDO_REFUSED, error);

// The server's own limits of a period
export const EARNINGS_MAX_DAYS = 90;
export function validEarningsDays(from: string, to: string): boolean {
  const days = (Date.parse(to) - Date.parse(from)) / 86_400_000;
  return days >= 0 && days <= EARNINGS_MAX_DAYS;
}
