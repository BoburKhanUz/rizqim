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
    uz: "Bu kunlarda hisoblangan haq yo'q. Haq «Sozlamalar»dagi «Kuryerning yetkazish haqi» yoqilgach yetkazilgan buyurtmalardan hisoblanadi.",
    ru: 'За эти дни ничего не начислено. Заработок считается за доставки после включения «Плата курьеру за доставку» в настройках.',
    en: 'Nothing was earned on these days. Earnings are counted for orders delivered after "The courier\'s pay for a delivery" is turned on in the settings.',
  },
  deliveries: { uz: '{{count}} ta yetkazish', ru: 'Доставок: {{count}}', en: 'Deliveries: {{count}}' },
  total: { uz: 'Jami: {{amount}}', ru: 'Всего: {{amount}}', en: 'Total: {{amount}}' },
  inCash: {
    uz: "Shundan {{amount}} yetkazish haqi: u kuryerning pul hisobida hisoblashilgan, qayta to'lanmaydi.",
    ru: 'Из них {{amount}} — плата за доставку: она уже учтена в денежном счёте курьера, выплачивать её снова не нужно.',
    en: '{{amount}} of it are delivery fees: settled in the courier’s cash account already, not to be paid again.',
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
    uz: "{{from}} – {{to}} kunlari uchun. Pulni avval bering: bu yerda faqat belgi qo'yiladi, kassadan pul yozilmaydi. Belgini qaytarib bo'lmaydi.",
    ru: 'За дни {{from}} – {{to}}. Сначала отдайте деньги: здесь ставится только отметка, из кассы ничего не списывается. Отметку нельзя отменить.',
    en: 'For {{from}} – {{to}}. Hand the money over first: this is only a mark, nothing is taken from the till. The mark cannot be undone.',
  },
  yes: { uz: "Ha, to'landi", ru: 'Да, выплачено', en: 'Yes, paid' },
  back: { uz: 'Orqaga', ru: 'Назад', en: 'Back' },
  close: { uz: 'Yopish', ru: 'Закрыть', en: 'Close' },
  done: { uz: "{{name}}: {{amount}} to'landi deb belgilandi.", ru: '{{name}}: {{amount}} отмечено выплаченным.', en: '{{name}}: {{amount}} marked as paid.' },
} satisfies Record<string, Localized>;

const REFUSED: Record<string, Localized> = {
  already_paid: { uz: "Bu kunlar haqi allaqachon to'langan deb belgilangan.", ru: 'За эти дни уже отмечено выплаченным.', en: 'These days are marked as paid already.' },
  earnings_changed: { uz: "To'lanmagan haq o'zgardi. Oynani yopib, yangi summani tekshiring.", ru: 'Невыплаченная сумма изменилась. Закройте окно и проверьте новую сумму.', en: 'The unpaid sum has changed. Close this and check the new one.' },
  self_pay: { uz: "O'z haqingizni o'zingiz to'langan deb belgilay olmaysiz.", ru: 'Свой заработок нельзя отметить выплаченным самому.', en: 'You cannot mark your own earnings as paid.' },
};

// Why the mark was refused; null: nothing of this page's own
export const earningsRefusal = (error: unknown): Localized | null => (isStaffApiError(error) && error.reason !== undefined && Object.hasOwn(REFUSED, error.reason) ? (REFUSED[error.reason] ?? null) : null);

// The server's own limits of a period
export const EARNINGS_MAX_DAYS = 90;
export function validEarningsDays(from: string, to: string): boolean {
  const days = (Date.parse(to) - Date.parse(from)) / 86_400_000;
  return days >= 0 && days <= EARNINGS_MAX_DAYS;
}
