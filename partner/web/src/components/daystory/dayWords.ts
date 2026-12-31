import type { Language } from '@rizqim/ui';
import { addDays } from '../reports/period';
import { localDate } from '../reports/format';

// Days written out in words: "30-dekabr, chorshanba" / "30 декабря, среда" / "Wednesday, December 30". Uzbek names are
// written here (browsers have none), Russian weekdays because a sentence needs their cases.

const UZ_MONTHS = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];
const UZ_DAYS = ['yakshanba', 'dushanba', 'seshanba', 'chorshanba', 'payshanba', 'juma', 'shanba'];

// [what it is, "с(о) …" (instrumental), "в(о) …" (accusative)], each also with "the last one"
const RU_DAYS: ReadonlyArray<{ name: string; withDay: string; withLast: string; onDay: string; onLast: string }> = [
  { name: 'воскресенье', withDay: 'с воскресеньем', withLast: 'с прошлым воскресеньем', onDay: 'в воскресенье', onLast: 'в прошлое воскресенье' },
  { name: 'понедельник', withDay: 'с понедельником', withLast: 'с прошлым понедельником', onDay: 'в понедельник', onLast: 'в прошлый понедельник' },
  { name: 'вторник', withDay: 'со вторником', withLast: 'с прошлым вторником', onDay: 'во вторник', onLast: 'в прошлый вторник' },
  { name: 'среда', withDay: 'со средой', withLast: 'с прошлой средой', onDay: 'в среду', onLast: 'в прошлую среду' },
  { name: 'четверг', withDay: 'с четвергом', withLast: 'с прошлым четвергом', onDay: 'в четверг', onLast: 'в прошлый четверг' },
  { name: 'пятница', withDay: 'с пятницей', withLast: 'с прошлой пятницей', onDay: 'в пятницу', onLast: 'в прошлую пятницу' },
  { name: 'суббота', withDay: 'с субботой', withLast: 'с прошлой субботой', onDay: 'в субботу', onLast: 'в прошлую субботу' },
];

const upperFirst = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

const dayAndMonth = (date: Date, language: Language): string =>
  language === 'uz' ? `${date.getDate()}-${UZ_MONTHS[date.getMonth()]}` : new Intl.DateTimeFormat(language === 'ru' ? 'ru-RU' : 'en-US', { day: 'numeric', month: 'long' }).format(date);

const englishDay = (date: Date) => new Intl.DateTimeFormat('en-US', { weekday: 'long' }).format(date);

export function dayInWords(day: string, language: Language): string {
  const date = localDate(day);
  if (language === 'en') return `${englishDay(date)}, ${dayAndMonth(date, language)}`;
  return `${dayAndMonth(date, language)}, ${language === 'uz' ? UZ_DAYS[date.getDay()] : RU_DAYS[date.getDay()]!.name}`;
}

export interface BaseWords {
  // "o'tgan chorshanbaga nisbatan" / "по сравнению с прошлой средой" / "compared with the Wednesday before"
  compared: string;
  // "O'tgan chorshanbadan (22 ta kam)" / "(на 22 шт. меньше, чем) в прошлую среду" / "(22 less than) the Wednesday before"
  than: string;
  // "O'tgan chorshanba (25 ta edi)" / "В прошлую среду (было 25)" / "The Wednesday before (there were 25)"
  when: string;
}

// The day compared with, as the sentences need it. A week back it is "the last Wednesday"; farther it has its date.
export function baseInWords(day: string, base: string, language: Language): BaseWords {
  const date = localDate(base);
  const lastWeek = addDays(day, -7) === base;
  if (language === 'uz') {
    const name = lastWeek ? `o'tgan ${UZ_DAYS[date.getDay()]}` : dayInWords(base, language);
    return { compared: `${name}ga nisbatan`, than: upperFirst(`${name}dan`), when: upperFirst(lastWeek ? name : `${name} kuni`) };
  }
  if (language === 'ru') {
    const words = RU_DAYS[date.getDay()]!;
    const compared = lastWeek ? words.withLast : `${words.withDay}, ${dayAndMonth(date, language)}`;
    const on = lastWeek ? words.onLast : `${words.onDay}, ${dayAndMonth(date, language)}`;
    return { compared: `по сравнению ${compared}`, than: on, when: upperFirst(lastWeek ? on : `${on},`) };
  }
  const name = lastWeek ? `the ${englishDay(date)} before` : dayInWords(base, language);
  return { compared: `compared with ${name}`, than: name, when: upperFirst(lastWeek ? name : `on ${name},`) };
}
