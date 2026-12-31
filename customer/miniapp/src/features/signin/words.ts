// Failures and months as the person reads them (texts: src/i18n/extra/signin.ts).
import type { Language } from '../../store/languageStore';
import type { SigninText } from '../../i18n/extra/signin';
import type { Failure, FailureCode } from './answers';

type Translate = (key: SigninText, replacements?: Record<string, string | number>) => string;

/** A code of the sign-in, from the bot and from an SMS alike. */
export const CODE_LENGTH = 6;

/** The code inside a text that was copied ("482 193", or the bot's whole message); null: there is none. */
export function codeInside(text: string): string | null {
  const found = /(?:^|\D)(\d{3}[\s-]?\d{3})(?!\d)/.exec(text);
  return found ? found[1].replace(/\D/g, '') : null;
}

/**
 * The code in a text that was copied but not pasted here: only the six digits themselves or the bot's message. Any other text
 * with a number in it (a bank's code, an order) is nobody's business here.
 */
export const codeInClip = (text: string): string | null => (/^\s*\d{6}\s*$/.test(text) || /rizqim/i.test(text) ? codeInside(text) : null);

/** What the field holds after `typed` came into it, `had` before: a whole new code takes the place of what was there. */
export function codeTyped(typed: string, had = ''): string {
  const digits = typed.replace(/\D/g, '');
  const added = had !== '' && digits.startsWith(had) ? digits.slice(had.length) : digits;
  return (added.length >= CODE_LENGTH ? added : digits).slice(0, CODE_LENGTH);
}

const TEXT: Record<Exclude<FailureCode, 'tooMany' | 'newAccountLimit'>, SigninText> = {
  offline: 'errorOffline',
  server: 'errorServer',
  phoneInvalid: 'errorPhoneInvalid',
  smsFailed: 'errorSmsFailed',
  codeWrong: 'errorCodeWrong',
  codeExpired: 'errorCodeExpired',
  approvalDenied: 'errorApprovalDenied',
  approvalExpired: 'errorApprovalExpired',
  claimExpired: 'errorClaimExpired',
  selectionInvalid: 'errorSelectionInvalid',
  deviceRequired: 'errorDeviceRequired',
  reviewAccount: 'errorReviewAccount',
  phoneElsewhere: 'errorPhoneElsewhere',
  usePhoneChange: 'errorUsePhoneChange',
  deletionPending: 'errorDeletionPending',
  deletionOff: 'errorDeletionOff',
  nameInvalid: 'errorNameInvalid',
  unavailable: 'errorUnavailable',
};

// The bot's code has other ways on than "get a new one": the screen has none to press
const BOT_TEXT: Partial<Record<FailureCode, SigninText>> = { codeWrong: 'errorBotCodeWrong', codeExpired: 'errorBotCodeExpired' };

/** `from`: whose code was being typed. */
export function failureText(t: Translate, failure: Failure, from: 'sms' | 'telegram' = 'sms'): string {
  const bot = from === 'telegram' && BOT_TEXT[failure.code];
  if (bot) return t(bot);
  if (failure.code === 'tooMany') {
    const seconds = failure.waitSeconds ?? 60;
    if (seconds < 60) return t('errorTooManySeconds', { count: Math.ceil(seconds) });
    return seconds > 3600 ? t('errorTooManyHours', { count: Math.ceil(seconds / 3600) }) : t('errorTooManyMinutes', { count: Math.ceil(seconds / 60) });
  }
  if (failure.code === 'newAccountLimit') return failure.days ? t('errorNewAccountLimitDays', { count: failure.days }) : t('errorNewAccountLimit');
  return t(TEXT[failure.code]);
}

// Written out: Chromium's Intl has no Uzbek months, and Russian needs the form that follows "в"
const MONTHS: Record<Language, readonly string[]> = {
  uz: ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'],
  ru: ['январе', 'феврале', 'марте', 'апреле', 'мае', 'июне', 'июле', 'августе', 'сентябре', 'октябре', 'ноябре', 'декабре'],
  en: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
};

/** "2026-03" as it stands in the sentences "opened in ...": uz "2026-yil mart", ru "марте 2026", en "March 2026". */
export function monthText(month: string, language: Language): string {
  const [year, number] = month.split('-');
  const name = MONTHS[language][Number(number) - 1];
  if (!name) return '';
  return language === 'uz' ? `${year}-yil ${name}` : `${name} ${year}`;
}

/** The 9 national digits as people write them: "90 123 45 67" (any part of them while typing). */
export function groupPhone(digits: string): string {
  return [digits.slice(0, 2), digits.slice(2, 5), digits.slice(5, 7), digits.slice(7, 9)].filter(Boolean).join(' ');
}

/** What was typed or pasted, as national digits: a pasted +998 is dropped. */
export function phoneDigits(typed: string): string {
  const digits = typed.replace(/\D/g, '');
  return (digits.length > 9 && digits.startsWith('998') ? digits.slice(3) : digits).slice(0, 9);
}

export const maskedPhone = (digits: string): string => `+998 ${groupPhone(digits)}`;
