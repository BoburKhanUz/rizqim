import { formatMoney, formatNumber, NBSP, type Language } from '@rizqim/ui';
import { formatQuantityNumber, type MenuUnit } from '@rizqim/staff';
import type { MessageKey, Translate } from '@/i18n';
import { isNegative } from '../costing/menu/format';
import type { DayStory, StoryReason } from './dayStoryApi';
import { baseInWords, type BaseWords } from './dayWords';

// The sentences of the day story. The numbers are the server's facts, printed; nothing is guessed here.

const MINUS = '−';

// A sum with a true minus sign: a loss is "−120 000 so'm"
export const storyMoney = (amount: string, language: Language): string => formatMoney(amount, language).replace('-', MINUS);

// "−585 200" / "+150 000", as the reasons' column shows it; null for a sum that is no whole so'm
export function signedAmount(amount: string, language: Language): string | null {
  const text = formatNumber(amount, language);
  if (text === '0' || text === '-0') return null;
  return text.startsWith('-') ? text.replace('-', MINUS) : `+${text}`;
}

const unsigned = (amount: string) => amount.replace('-', '');

// "970 000 so'm kam", "Deyarli o'zgarmadi"; null when there was nothing to compare with
export function differenceText(story: DayStory, language: Language, t: Translate): string | null {
  if (story.direction === 'same') return t('ds_same');
  if (story.direction === 'none' || story.difference === null) return null;
  return t(story.direction === 'up' ? 'ds_more' : 'ds_less', { sum: formatMoney(unsigned(story.difference), language) });
}

export const comparedText = (story: DayStory, language: Language): string | null => (story.base_date === null ? null : baseInWords(story.date, story.base_date, language).compared);

// "22 ta", "1,5 kg" / "22 шт.", "1,5 кг" / "22", "1.5 kg". What was used of an ingredient is told roughly: "34 kg".
function amountOf(quantity: number, unit: MenuUnit | null, t: Translate, language: Language, rough = false): string {
  const digits = !rough ? 1000 : quantity >= 10 ? 1 : quantity >= 1 ? 10 : 1000;
  const rounded = Math.round(quantity * digits) / digits;
  const n = Number.isInteger(rounded) ? formatNumber(rounded, language) : formatQuantityNumber(rounded, language);
  return t(`ds_unit_${unit ?? 'piece'}`, { n }).replace(/ /g, NBSP);
}

// Both prices as whole so'm, or with their tiyin when whole so'm would show the same number twice
function prices(reason: StoryReason, language: Language): { from: string; to: string } {
  const [from, to] = [reason.base_price ?? '0', reason.price ?? '0'];
  if (formatNumber(from, language) !== formatNumber(to, language)) return { from: formatNumber(from, language), to: formatNumber(to, language) };
  return { from: formatQuantityNumber(Number(from), language), to: formatQuantityNumber(Number(to), language) };
}

// "18 ta sotilgan. O'tgan chorshanba 40 ta edi."
function soldText(reason: StoryReason, base: BaseWords, language: Language, t: Translate): string {
  const amount = (quantity: number) => amountOf(quantity, reason.unit, t, language);
  const [now, before] = [Number(reason.quantity ?? 0), Number(reason.base_quantity ?? 0)];
  return [now > 0 ? t('ds_sold', { n: amount(now) }) : t('ds_soldNone'), before > 0 ? t('ds_before', { when: base.when, n: amount(before) }) : t('ds_beforeNone', { when: base.when })].join(' ');
}

// "18 шт." ends its sentence itself
const oneStop = (text: string) => text.replace(/\.\./g, '.');

export function reasonWords(reason: StoryReason, story: DayStory, language: Language, t: Translate): { title: string; text: string } {
  const { title, text } = wordsOf(reason, story, language, t);
  return { title, text: oneStop(text) };
}

function wordsOf(reason: StoryReason, story: DayStory, language: Language, t: Translate): { title: string; text: string } {
  const base = baseInWords(story.date, story.base_date ?? story.date, language);
  const up = !isNegative(reason.amount);
  const name = reason.name ?? '';
  const title = (more: MessageKey, less: MessageKey) => t(up ? more : less, { name });

  switch (reason.kind) {
    case 'sold_out': {
      const fewer = Number(reason.base_quantity ?? 0) - Number(reason.quantity ?? 0);
      return { title: t('ds_soldOut', { name }), text: `${t('ds_soldOutAt', { at: reason.at ?? '' })} ${t('ds_fewer', { than: base.than, n: amountOf(fewer, reason.unit, t, language) })}` };
    }
    case 'not_on_sale':
      return { title: t('ds_notOnSale', { name }), text: `${t('ds_notOnSaleText')} ${t('ds_soldBefore', { when: base.when, n: amountOf(Number(reason.base_quantity ?? 0), reason.unit, t, language) })}` };
    case 'dish_quantity':
      return { title: title('ds_dishMore', 'ds_dishLess'), text: soldText(reason, base, language, t) };
    case 'channel_orders': {
      const channel = t(`ds_channel_${reason.channel ?? 'hall'}`);
      const [now, before] = [formatNumber(reason.count ?? 0, language), formatNumber(reason.base_count ?? 0, language)];
      return { title: t(up ? 'ds_channelMore' : 'ds_channelLess', { channel }), text: t('ds_orders', { n: now, when: base.when, before }) };
    }
    case 'discount':
      return {
        title: t(up ? 'ds_discountLess' : 'ds_discountMore'),
        text: [reason.count ? t('ds_discountNow', { n: formatNumber(reason.count, language) }) : t('ds_discountNone'), reason.base_count ? t('ds_discountBefore', { n: formatNumber(reason.base_count, language) }) : t('ds_discountBeforeNone')].join(' '),
      };
    case 'menu_price':
      return { title: title('ds_priceUp', 'ds_priceDown'), text: t(up ? 'ds_priceUpText' : 'ds_priceDownText', { ...prices(reason, language), n: amountOf(Number(reason.quantity ?? 0), reason.unit, t, language) }) };
    case 'ingredient_price':
      return {
        title: title('ds_cheaper', 'ds_dearer'),
        text: t(up ? 'ds_cheaperText' : 'ds_dearerText', { per: t(`ds_per_${reason.unit ?? 'piece'}`), ...prices(reason, language), n: amountOf(Number(reason.quantity ?? 0), reason.unit, t, language, true) }),
      };
    case 'dish_cost':
      return { title: t(up ? 'ds_costDown' : 'ds_costUp'), text: t(up ? 'ds_costDownText' : 'ds_costUpText') };
  }
}
