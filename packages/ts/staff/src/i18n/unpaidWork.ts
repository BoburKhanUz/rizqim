import { toAmount } from '@rizqim/ui';
import type { UnpaidWork } from '../api/unpaidWork';
import { cashMoney, formatDate, type Language } from '../format';

const TEXT = {
  statements: {
    uz: "Unga to'lanmagan ish haqi bor: {{amount}}.",
    ru: 'Не выплачена зарплата: {{amount}}.',
    en: 'Wages are still owed: {{amount}}.',
  },
  notCounted: {
    uz: "{{date}} dan boshlab ishlagan kunlari hali yopilgan hisob-kitobga kirmagan.",
    ru: 'Рабочие дни с {{date}} ещё не вошли в закрытый расчёт.',
    en: 'Work days since {{date}} are not on a closed pay statement yet.',
  },
  courier: {
    uz: "Yetkazgani uchun to'lanmagan haqi bor: {{amount}}. O'chirilgach ham «Kuryerlar puli» sahifasidagi «Kuryerlar haqi»da ko'rinadi.",
    ru: 'Не выплачено за доставки: {{amount}}. Это останется в «Заработок курьеров» на странице денег курьеров и после удаления.',
    en: 'Not paid for deliveries: {{amount}}. It stays under "Couriers\' earnings" on the couriers\' cash page after the removal.',
  },
  // Said after the wages
  after: {
    uz: "O'chirilgach ham hisob-kitobda qoladi: hamkor panelining «Ish haqi» bo'limida to'laysiz.",
    ru: 'Это останется в расчёте и после удаления: выплатите в разделе «Зарплата» панели партнёра.',
    en: 'After the removal it stays on the statement: pay it under "Staff pay" in the partner panel.',
  },
} satisfies Record<string, Record<Language, string>>;

// What the owner reads before removing somebody the store still owes; null: nothing is owed
export function unpaidWorkText(work: UnpaidWork, language: Language): string | null {
  const lines: string[] = [];
  if (toAmount(work.statements) > 0) lines.push(TEXT.statements[language].replace('{{amount}}', cashMoney(work.statements, language)));
  if (work.not_counted_from) lines.push(TEXT.notCounted[language].replace('{{date}}', formatDate(`${work.not_counted_from}T00:00:00`, language)));
  if (lines.length > 0) lines.push(TEXT.after[language]);
  if (toAmount(work.courier_earnings ?? '0') > 0) lines.push(TEXT.courier[language].replace('{{amount}}', cashMoney(work.courier_earnings ?? '0', language)));
  return lines.length > 0 ? lines.join(' ') : null;
}
