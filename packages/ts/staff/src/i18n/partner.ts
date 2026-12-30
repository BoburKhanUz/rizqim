import type { PartnerBranch } from '../api/partner';
import type { SeenAlert } from '../hooks/partner';
import { fillParams, localize, type Language, type Localized } from './localize';

// Phase 8 (H1-W): the words of the partner app the panel and the Mini App say. "Ko'rdim", "Signalni sinash", "Eshitdim" and
// "Ishga qaytdim" are called what the app itself calls them (partner/mobile/lib/src/**/l10n.dart), so a person finds the
// button they are told to press.
export const PARTNER_TEXTS = {
  seenAsk: { uz: "Mijoz onlayn to'lagan. Buyurtmani ko'rdingizmi?", ru: 'Клиент оплатил онлайн. Вы видели заказ?', en: 'The customer paid online. Have you seen the order?' },
  seenButton: { uz: "Ko'rdim", ru: 'Просмотрено', en: 'Seen' },
  seenBy: { uz: "Ko'rdi: {{name}}", ru: 'Просмотрено: {{name}}', en: 'Seen by {{name}}' },
  seenByNobody: { uz: "Bu buyurtma ko'rilgan.", ru: 'Этот заказ уже просмотрен.', en: 'This order has been seen.' },
  seenUnanswered: { uz: "Javob kelmadi. Yana bir marta bosing.", ru: 'Ответ не пришёл. Нажмите ещё раз.', en: 'No answer came. Press once more.' },
  seenChanged: { uz: "Buyurtma o'zgardi, belgilash shart emas.", ru: 'Заказ изменился, отмечать не нужно.', en: 'The order changed, nothing to mark.' },

  noPhoneTitle: { uz: "Buyurtmani qabul qilishga tayyor telefon yo'q", ru: 'Нет телефона, готового принять заказ', en: 'No phone is ready to accept an order' },
  noPhoneBranch: {
    uz: 'Filial: {{branches}}. U yerga tushgan yangi buyurtma javobsiz qolishi mumkin.',
    ru: 'Филиал: {{branches}}. Новый заказ там может остаться без ответа.',
    en: 'Branch: {{branches}}. A new order there may go unanswered.',
  },
  noPhoneBranches: {
    uz: 'Filiallar: {{branches}}. U yerga tushgan yangi buyurtma javobsiz qolishi mumkin.',
    ru: 'Филиалы: {{branches}}. Новый заказ там может остаться без ответа.',
    en: 'Branches: {{branches}}. A new order there may go unanswered.',
  },
  noPhoneDo: {
    uz: "Nima qilish kerak: telefonda «Rizqim Hamkor» ilovasini ochib, shu restoranga kiring. «Signalni sinash»ni bosing, signal chalinganda «Eshitdim» deb javob bering. Ilovada «Ishga qaytdim» tugmasi ko'rinsa, uni ham bosing.",
    ru: 'Что сделать: откройте на телефоне приложение «Rizqim Hamkor» и войдите в этот ресторан. Нажмите «Проверить сигнал», а когда он прозвучит, ответьте «Слышу». Если в приложении видна кнопка «Я на работе», нажмите и её.',
    en: 'What to do: open the "Rizqim Hamkor" app on a phone and sign in to this store. Press "Test the alarm" and, when it rings, answer "I heard it". If the app shows "I am back at work", press that too.',
  },
} satisfies Record<string, Required<Localized>>;

export type PartnerWord = keyof typeof PARTNER_TEXTS;

export const partnerText = (key: PartnerWord, language: Language | string, params?: Record<string, string>): string => fillParams(localize(PARTNER_TEXTS[key], language), params);

// What an order card says about its alert
export function seenAlertText({ state, by }: Pick<SeenAlert, 'state' | 'by'>, language: Language | string): string {
  if (state === 'seen') return by === null ? partnerText('seenByNobody', language) : partnerText('seenBy', language, { name: by });
  return partnerText(({ waiting: 'seenAsk', sending: 'seenAsk', unanswered: 'seenUnanswered', changed: 'seenChanged' } as const)[state], language);
}

export const noPhoneText = (branches: readonly Pick<PartnerBranch, 'name'>[], language: Language | string): string =>
  partnerText(branches.length === 1 ? 'noPhoneBranch' : 'noPhoneBranches', language, { branches: branches.map((branch) => branch.name).join(', ') });
