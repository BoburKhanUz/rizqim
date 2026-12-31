import { formatDate, formatDateTime, formatMoney, formatNumber, NBSP, type Language } from '@rizqim/ui';
import { inZone, todayIn } from '@/lib/storeTime';
import type { Translate } from '@/i18n';
import type { StockImport } from './api';
import { baseOf, chosenOption, difference, isYellow, movedPrice, priceOf, saysMore, type EachAsk, type Row, type Tally } from './check';
import { decimalText, isMore, over, same, short } from './decimal';

// The sentences of the list, made from what a line is.

type Words = { t: Translate; language: Language };

export const amountOf = (value: string, unit: 'kg' | 'l' | 'piece' | 'bunch', { t, language }: Words): string => `${decimalText(value, language)}${NBSP}${t(`sph_u_${unit}`)}`;

export const quantityText = (row: Row, words: Words): string => (isMore(row.quantity) ? amountOf(row.quantity, row.unit.unit, words) : '');

const ONE = { sack: 'sph_one_sack', box: 'sph_one_box', pack: 'sph_one_pack', bottle: 'sph_one_bottle', bunch: 'sph_one_bunch', piece: 'sph_one_piece', kg: 'sph_one_kg', l: 'sph_one_l' } as const;

export const eachQuestion = (ask: EachAsk, t: Translate): string => t(`sph_ask_${ask.in}`, { pack: t(ONE[ask.one]) });

// Under the name: how the paper has it where that says something new, otherwise what one of it costs
export function secondLine(row: Row, { t, language }: Words): string {
  const { line } = row;
  if (saysMore(row)) return [line.printed, line.printed_pack].filter(Boolean).join(', ');
  const price = priceOf(row);
  return price === null || row.asksQuantity || row.asksEach ? '' : t('sph_at_price', { price: formatMoney(price, language) });
}

const moved = (row: Row, { t, language }: Words): string | null => {
  const prices = movedPrice(row);
  if (!prices) return null;
  const unit = row.jump && row.target.id !== null ? row.target.base : row.unit.unit;
  return t(`sph_moved_${unit}`, { now: formatNumber(prices.now, language), before: formatNumber(prices.before, language) });
};

// Why a line of the paper is left out until somebody says otherwise
export const outText = (out: NonNullable<Row['out']>, t: Translate): string => t(`sph_out_${out}`);

// Why a row is yellow, or what else is worth a look at it. `wide`: beside the photo there is room for the number before too
export function reasonsOf(row: Row, words: Words, wide = false): string[] {
  const { t, language } = words;
  const { line, marks } = row;
  const list: string[] = [];
  const price = moved(row, words);
  if (row.asksQuantity) list.push(t('sph_ask_quantity'));
  if (row.asksEach && !row.asksQuantity) list.push(eachQuestion(row.asksEach, t));
  if (marks.includes('corrected')) {
    const [now, before] = line.options;
    list.push(
      wide && now?.quantity && before?.quantity
        ? t('sph_mark_corrected_from', { before: decimalText(before.quantity, language), now: decimalText(now.quantity, language) })
        : t('sph_mark_corrected', { now: decimalText(now?.quantity ?? row.quantity ?? '', language) }),
    );
  }
  if (marks.includes('pack_from_price') && line.pack && row.each && !row.whole && baseOf(row.unit.unit) === baseOf(line.unit)) {
    const pack = t(ONE[line.pack.unit]);
    const each = amountOf(row.each, baseOf(row.unit.unit), words);
    // Another choice than the likely one is not what the price says
    list.push(line.options.length > 0 && chosenOption(row) !== 0 ? `${pack} = ${each}` : t('sph_mark_pack', { pack, each }));
  }
  if (marks.includes('pack_differs') && line.pack?.each) {
    const other = over(line.options[1]?.quantity ?? null, line.pack.count);
    const unit = baseOf(row.unit.unit);
    const about = { pack: t(ONE[line.pack.unit]), each: amountOf(line.pack.each, unit, words) };
    list.push(other === null ? t('sph_mark_pack_usual', about) : t('sph_mark_pack_differs', { ...about, other: amountOf(other, unit, words) }));
  }
  if (marks.includes('sum')) {
    const [paper, counted] = line.options;
    list.push(paper?.amount && counted?.amount && !same(paper.amount, counted.amount) ? t('sph_mark_sum', { counted: formatNumber(counted.amount, language), paper: formatNumber(paper.amount, language) }) : t('sph_mark_sum_plain'));
  }
  const jumped = marks.includes('price') || row.jump !== null;
  // Of a weight that the price speaks against the price itself says nothing more
  const told = marks.includes('pack_differs') && row.jump === null;
  if (jumped) list.push(price ? t('sph_mark_price', { moved: price }) : t('sph_mark_price_plain'));
  if (marks.includes('first_price')) list.push(t('sph_mark_first_price'));
  if (marks.includes('repeated')) list.push(t('sph_mark_repeated'));
  if (marks.includes('unsure')) list.push(t('sph_mark_unsure'));
  if (row.free) list.push(t('sph_free'));
  else if (row.out) list.push(outText(row.out, t));
  // A row is not yellow without a word
  if (list.length === 0 && isYellow(row)) list.push(t('sph_mark_unsure'));
  if (row.stock !== null && row.target.id !== null && baseOf(row.unit.unit) !== row.target.base) list.push(t('sph_in_stock', { quantity: amountOf(short(row.stock), row.target.base, words) }));
  if (row.target.id === null) list.push(t('sph_new_note'));
  else if (price && !jumped && !told && !row.asksQuantity) list.push(price);
  return list;
}

// What stands on the button of one of the two likely ones: the number they differ in
export function optionText(row: Row, index: number, words: Words): string {
  const { options, unit } = row.line;
  const option = options[index];
  if (!option) return '';
  const alike = options.every((one) => same(one.quantity, option.quantity));
  return option.quantity === null || (alike && option.amount !== null) ? formatMoney(option.amount, words.language) : amountOf(option.quantity, unit, words);
}

export function subtitle({ rows, open }: Tally, t: Translate): string {
  if (open > 0) return open === 1 ? t('sph_fill_one') : t('sph_fill', { n: open });
  return rows.some(isYellow) ? t('sph_look') : t('sph_clear');
}

export function mainWords({ rows, open }: Tally, t: Translate): string {
  return rows.length === 0 ? t('sph_nothing') : open > 0 ? t('sph_left', { n: open }) : t('sph_enter');
}

const MANY = 2;

// "Qog'ozda 3 434 000 so'm. Piyoz 2 kg kam kelgan."
export function paperLine(tally: Tally, paper: string | null, words: Words): string | null {
  const { t, language } = words;
  const found = difference(tally, paper);
  if (!found || tally.rows.length === 0) return null;
  if (same(found.by, '0')) return t('sph_paper_same');
  const printed = t('sph_paper_total', { sum: formatMoney(paper, language) });
  const why =
    found.because.length === 0 || found.because.length > MANY
      ? t('sph_diff_plain', { sum: formatMoney(found.by, language) })
      : found.because
          .map((one) => {
            const name = one.row.target.name;
            return one.why === 'less' || one.why === 'more' ? t(`sph_diff_${one.why}`, { name, quantity: amountOf(one.quantity, one.row.unit.unit, words) }) : t(`sph_diff_${one.why}`, { name });
          })
          .join(', ');
  return `${printed} ${why}.`;
}

// "Bugun, 09:30", else "29-dek, 09:12"
export function whenText(iso: string, timezone: string, { t, language }: Words): string {
  const at = inZone(iso, timezone);
  return at && at.day === todayIn(timezone) ? t('sph_today', { time: at.time }) : formatDateTime(iso, language);
}

export function sameAsText(same_as: NonNullable<StockImport['same_as']>, timezone: string, words: Words): string {
  const when = whenText(same_as.received_at, timezone, words);
  return words.t('sph_same_as', { when: [when, same_as.created_by].filter(Boolean).join(', ') });
}

// "№ 418, 30-dek, «Namuna Savdo»": the paper a receipt is from, as far as it is known
export function paperOf(receipt: { document_number?: string | null; document_date?: string | null; supplier?: string | null }, { t, language }: Words): string {
  const { document_number: number, document_date: date, supplier } = receipt;
  // Noon: the day stays the same in every time zone
  return [number && t('sph_paper_number', { number }), date && formatDate(`${date.slice(0, 10)}T12:00:00`, language), supplier].filter(Boolean).join(', ');
}
