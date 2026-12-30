import { getApiErrorStatus, getApiErrorMessage, isStaffApiError } from '../api/errors';
import type { PausableBranch, PauseLength } from '../api/pause';
import type { PauseMove, PauseOutcome } from '../hooks/pause';
import { fillParams, localize, type Language, type Localized } from './localize';

// Phase 8 (H2-W): the words of a branch's pause. The server says its refusals in Uzbek only; here they are in the language of the
// screen, with what to do next.
export const PAUSE_TEXTS = {
  badge: { uz: 'Pauzada', ru: 'На паузе', en: 'Paused' },
  start: { uz: "Pauza qo'yish", ru: 'Поставить на паузу', en: 'Pause' },
  change: { uz: "Vaqtni o'zgartirish", ru: 'Изменить время', en: 'Change the time' },
  end: { uz: 'Hozir ochish', ru: 'Открыть сейчас', en: 'Open now' },
  // The same buttons for a screen reader, which does not see the card around them
  startOf: { uz: "{{name}}: pauza qo'yish", ru: '{{name}}: поставить на паузу', en: '{{name}}: pause' },
  changeOf: { uz: "{{name}}: vaqtni o'zgartirish", ru: '{{name}}: изменить время', en: '{{name}}: change the time' },
  endOf: { uz: '{{name}}: hozir ochish', ru: '{{name}}: открыть сейчас', en: '{{name}}: open now' },

  title: { uz: '{{name}}: pauza (band)', ru: '{{name}}: пауза', en: '{{name}}: pause' },
  about: {
    uz: "Mijozlar bu filialga yangi onlayn buyurtma bera olmaydi. Zal, kassa va qabul qilingan buyurtmalar davom etadi. Vaqti tugaganda filial o'zi ochiladi.",
    ru: 'Клиенты не смогут сделать новый онлайн-заказ в этот филиал. Зал, касса и уже принятые заказы продолжают работать. Когда время выйдет, филиал откроется сам.',
    en: 'Customers cannot place a new online order with this branch. The hall, the till and the orders already placed go on. When the time is over the branch opens by itself.',
  },
  howLong: { uz: 'Qancha vaqtga', ru: 'На сколько', en: 'For how long' },
  untilClose: { uz: 'Filial yopilguncha ({{time}})', ru: 'До закрытия филиала ({{time}})', en: 'Until the branch closes ({{time}})' },
  replaces: { uz: "Yangi vaqt hozirdan sanaladi va oldingisining o'rniga o'tadi.", ru: 'Новое время считается с этой минуты и заменяет прежнее.', en: 'The new time counts from now and replaces the old one.' },

  until: { uz: '{{time}} gacha pauza', ru: 'Пауза до {{time}}', en: 'Paused until {{time}}' },
  left: { uz: '{{left}} qoldi', ru: 'Осталось {{left}}', en: '{{left}} left' },
  opening: { uz: 'Pauza tugadi, hozir ochiladi', ru: 'Пауза закончилась, сейчас откроется', en: 'The pause is over, it opens now' },
  minutes: { uz: '{{n}} daqiqa', ru: '{{n}} мин', en: '{{n}} min' },
  hours: { uz: '{{n}} soat', ru: '{{n}} ч', en: '{{n}} h' },

  boardTitle: { uz: 'Yangi onlayn buyurtmalar kelmayapti: filial pauzada', ru: 'Новые онлайн-заказы не приходят: филиал на паузе', en: 'No new online orders are coming: the branch is paused' },
  boardTitleMany: { uz: 'Yangi onlayn buyurtmalar kelmayapti: filiallar pauzada', ru: 'Новые онлайн-заказы не приходят: филиалы на паузе', en: 'No new online orders are coming: branches are paused' },
  stale: { uz: "Filial holatini qayta o'qib bo'lmadi, u o'zgargan bo'lishi mumkin.", ru: 'Не удалось обновить состояние филиала, оно могло измениться.', en: 'The state of the branch could not be read again, it may have changed.' },

  // In the branch form, next to its status
  formHint: {
    uz: "Filial {{time}} gacha pauzada. Holatni o'zgartirsangiz, pauza tugaydi va siz tanlagan holat qoladi: «Vaqtincha yopiq» filialni muddatsiz yopadi.",
    ru: 'Филиал на паузе до {{time}}. Если изменить состояние, пауза закончится и останется то, что вы выбрали: «Временно закрыт» закрывает филиал без срока.',
    en: 'The branch is paused until {{time}}. If you change the status, the pause ends and your choice stays: "Temporarily closed" closes the branch with no end.',
  },

  paused: { uz: '{{name}}: {{time}} gacha pauza.', ru: '{{name}}: пауза до {{time}}.', en: '{{name}} is paused until {{time}}.' },
  opened: { uz: '{{name}} ochildi, buyurtma qabul qiladi.', ru: '{{name}} открыт и принимает заказы.', en: '{{name}} is open and takes orders.' },
  openedClosedNow: { uz: "{{name}}: pauza yo'q, lekin filial hozir yopiq (ish vaqti emas yoki filial o'chirilgan).", ru: '{{name}}: паузы нет, но филиал сейчас закрыт (не рабочее время или филиал выключен).', en: '{{name}} is not paused, but it is closed now (outside its hours or switched off).' },
  closedByHand: { uz: "{{name}}: pauza yo'q, filial qo'lda yopilgan. Uni «Filiallar» sahifasida oching.", ru: '{{name}}: паузы нет, филиал закрыт вручную. Открыть его можно на странице «Филиалы».', en: '{{name}} is not paused, it was closed by hand. Open it on the Branches page.' },

  noAnswer: { uz: "Javob kelmadi, holat qayta o'qildi. {{state}}", ru: 'Ответ не пришёл, состояние прочитано заново. {{state}}', en: 'No answer came, so the state was read again. {{state}}' },
  again: { uz: "Kerak bo'lsa, yana bosing.", ru: 'Если нужно, нажмите ещё раз.', en: 'Press again if you need to.' },
  unknown: { uz: "Javob kelmadi, {{name}} hozir pauzadami yoki yo'qmi, noma'lum. Internetni tekshirib, qayta urinib ko'ring.", ru: 'Ответ не пришёл, и неизвестно, на паузе ли сейчас {{name}}. Проверьте интернет и попробуйте ещё раз.', en: 'No answer came, and it is not known whether {{name}} is paused now. Check the internet and try again.' },

  branch_not_open: { uz: "Filial qo'lda yopilgan, pauza qo'yib bo'lmaydi. Avval uni «Tahrirlash»da oching.", ru: 'Филиал закрыт вручную, поставить на паузу нельзя. Сначала откройте его в «Редактировании».', en: 'The branch was closed by hand and cannot be paused. Open it in "Edit" first.' },
  no_closing_time: { uz: "Filial kechayu kunduz ishlaydi, yopilish vaqti yo'q. Daqiqani tanlang.", ru: 'Филиал работает круглосуточно, времени закрытия нет. Выберите минуты.', en: 'The branch works round the clock and has no closing time. Choose the minutes.' },
  outside_hours: { uz: 'Filial hozir ish vaqtida emas. Daqiqani tanlang.', ru: 'Сейчас у филиала не рабочее время. Выберите минуты.', en: 'The branch is outside its working hours now. Choose the minutes.' },
  not_found: { uz: "Bu filial topilmadi. U o'chirilgan yoki sizga biriktirilmagan.", ru: 'Филиал не найден. Он удалён или закреплён не за вами.', en: 'This branch was not found. It was deleted or is not yours.' },
  partner_app_off: { uz: "Restoraningizda pauza yoqilmagan.", ru: 'В вашем ресторане пауза не включена.', en: 'The pause is not switched on in your store.' },
  forbidden: { uz: "Pauza qo'yish va uni tugatishga ruxsatingiz yo'q.", ru: 'У вас нет права ставить на паузу и снимать с неё.', en: 'You may not start or end a pause.' },
  tooMany: { uz: "Juda ko'p urinish. Birozdan keyin qayta urinib ko'ring.", ru: 'Слишком много попыток. Попробуйте чуть позже.', en: 'Too many attempts. Try again a little later.' },
  refused: { uz: "Bajarilmadi. Qayta urinib ko'ring.", ru: 'Не получилось. Попробуйте ещё раз.', en: 'It did not work. Try again.' },
} satisfies Record<string, Required<Localized>>;

export type PauseWord = keyof typeof PAUSE_TEXTS;

export const pauseText = (key: PauseWord, language: Language | string, params?: Record<string, string | number>): string => fillParams(localize(PAUSE_TEXTS[key], language), params);

const REASONS: ReadonlySet<string> = new Set<PauseWord>(['branch_not_open', 'no_closing_time', 'outside_hours', 'not_found', 'partner_app_off']);

// 90 -> "1 soat 30 daqiqa"
export function pauseMinutes(minutes: number, language: Language | string): string {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  return [hours > 0 && pauseText('hours', language, { n: hours }), (rest > 0 || hours === 0) && pauseText('minutes', language, { n: rest })].filter(Boolean).join(' ');
}

// "13:30" on the wall of the branch, whatever the time zone of this device
export function branchTime(iso: string, { timezone }: PausableBranch['working_hours']): string {
  const format = (timeZone?: string) => new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(iso));
  try {
    return format(timezone);
  } catch {
    // A time zone this browser does not know
    return format();
  }
}

// null: there is no closing time to pause until
export function pauseLengthLabel(length: PauseLength, hours: PausableBranch['working_hours'], language: Language | string): string {
  if (length !== 'until_close') return pauseMinutes(length, language);
  return pauseText('untilClose', language, { time: (hours.close ?? '').slice(0, 5) });
}

// The part under the end of the pause: what is left of it by the server's clock (`now`), null while that is not known
export function pauseLeftText(until: string, now: number | null, language: Language | string): string | null {
  if (now === null) return null;
  const left = Date.parse(until) - now;
  return left <= 0 ? pauseText('opening', language) : pauseText('left', language, { left: pauseMinutes(Math.max(1, Math.round(left / 60_000)), language) });
}

type BranchNow = Pick<PausableBranch, 'status' | 'is_open_now' | 'pause'>;

function stateText(branch: BranchNow, { name, working_hours }: PausableBranch, language: Language | string): string {
  if (branch.pause) return pauseText('paused', language, { name, time: branchTime(branch.pause.until, working_hours) });
  if (branch.status !== 'active') return pauseText('closedByHand', language, { name });
  return pauseText(branch.is_open_now ? 'opened' : 'openedClosedNow', language, { name });
}

export function pauseRefusalText(error: unknown, language: Language | string): string {
  if (isStaffApiError(error) && error.reason !== undefined && REASONS.has(error.reason)) return pauseText(error.reason as PauseWord, language);
  const status = getApiErrorStatus(error);
  if (status === 403) return pauseText('forbidden', language);
  if (status === 404) return pauseText('not_found', language);
  if (status === 429) return pauseText('tooMany', language);
  return getApiErrorMessage(error) ?? pauseText('refused', language);
}

// What came of a press, in words. `ok`: the branch is now as it was asked to be, whoever made it so.
export function pauseOutcome(outcome: PauseOutcome, move: Pick<PauseMove, 'length'>, branch: PausableBranch, language: Language | string): { ok: boolean; text: string } {
  if (outcome.kind === 'refused') return { ok: false, text: pauseRefusalText(outcome.error, language) };
  const wanted = (now: BranchNow) => (move.length === null ? !now.pause && now.status === 'active' : !!now.pause);
  if (outcome.kind === 'done') return { ok: wanted(outcome.answer), text: stateText(outcome.answer, branch, language) };
  if (outcome.branch === undefined) return { ok: false, text: pauseText('unknown', language, { name: branch.name }) };
  if (outcome.branch === null) return { ok: false, text: pauseText('not_found', language) };
  // A pause that was there before says nothing about the new end that was asked for
  const ok = wanted(outcome.branch) && !(move.length !== null && branch.pause?.until === outcome.branch.pause?.until);
  const said = pauseText('noAnswer', language, { state: stateText(outcome.branch, outcome.branch, language) });
  const helps = outcome.branch.pause || outcome.branch.status === 'active';
  return { ok, text: ok || !helps ? said : `${said} ${pauseText('again', language)}` };
}
