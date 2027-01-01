import { expect, it } from 'vitest';
import { createTranslator, LANGUAGES, type Language } from '@/i18n';
import { daystory } from '@/i18n/sections/daystory';
import { addDays } from '../reports/period';
import type { DayStory, StoryReason } from './dayStoryApi';
import { baseInWords, dayInWords } from './dayWords';
import { reason, story, uncompared } from './storyFixtures';
import { comparedText, coverageText, differenceText, figureTitle, reasonWords, refundedText, signedAmount, storyMoney } from './storyWords';

// The partner phone app says the same in Dart (partner/mobile/lib/src/features/today/day_story_words.dart). This file
// writes down what the panel says; partner/mobile/test/day_story_words_test.dart holds the app to it. After a change of
// the words: `npx vitest run phoneWords -u`, and the same change in the app.
const FILE = '../../../../mobile/test/fixtures/day_story_words.json';

// The app has no link to the full report
const keys = (Object.keys(daystory.uz) as Array<keyof typeof daystory.uz>).filter((key) => key !== 'ds_full');
const texts = Object.fromEntries(keys.map((key) => [key, Object.fromEntries(LANGUAGES.map((l) => [l, daystory[l][key]]))]));

const both = (over: Partial<StoryReason> & Pick<StoryReason, 'kind' | 'amount'>) => [over, { ...over, amount: over.amount.startsWith('-') ? over.amount.slice(1) : `-${over.amount}` }].map(reason);
const channels = (['hall', 'takeaway', 'aggregator', 'online'] as const).flatMap((channel) => [
  ...both({ kind: 'channel_orders', amount: '150000.00', channel, count: 1231, base_count: 25 }),
  ...both({ kind: 'average_bill', amount: '-64000.40', channel, count: 1031, price: '52000.00', base_price: '61000.00' }),
]);
const units = (['piece', 'kg', 'l'] as const).flatMap((unit) => [
  ...both({ kind: 'dish_quantity', amount: '-90000.00', name: 'Osh', quantity: '18', base_quantity: '40', unit }),
  ...both({ kind: 'dish_quantity', amount: '90000.00', name: 'Qazi', quantity: '1.525', base_quantity: '0', unit }),
  reason({ kind: 'dish_quantity', amount: '-90000.00', name: 'Somsa', quantity: '0', base_quantity: '1200', unit }),
  reason({ kind: 'sold_out', amount: '-585200.00', name: "Lag'mon", branch: 'Chilonzor', at: '14:10', base_quantity: '22', unit }),
  reason({ kind: 'taken_off', amount: '-90000.00', name: 'Manti', at: '09:05', base_quantity: '2.5', unit }),
  reason({ kind: 'not_on_sale', amount: '-90000.00', name: 'Norin', branch: 'Yunusobod', base_quantity: '7', unit }),
  ...both({ kind: 'sold_at_loss', amount: '-60000.00', name: 'Choy', quantity: '30', base_quantity: '10', unit, price: '3000.00' }),
  reason({ kind: 'sold_at_loss', amount: '-60000.00', name: 'Choy', channel: 'aggregator', branch: 'Chilonzor', quantity: '30', base_quantity: '0', unit, price: '3000.00' }),
  reason({ kind: 'sold_at_loss', amount: '60000.00', name: 'Choy', channel: 'hall', quantity: '0', base_quantity: '12', unit, price: '3000.00' }),
  ...both({ kind: 'menu_price', amount: '70000.00', name: 'Osh', quantity: '35', unit, price: '32000.00', base_price: '30000.00' }),
  ...both({ kind: 'ingredient_price', amount: '-238000.00', name: "Go'sht", quantity: '34.2', unit, price: '102000.00', base_price: '95000.00' }),
  // Roughly how much was used; prices that differ in tiyin only
  reason({ kind: 'ingredient_price', amount: '-900.00', name: "Yog'", quantity: '3.456', unit, price: '18000.40', base_price: '18000.1' }),
  reason({ kind: 'ingredient_price', amount: '-900.00', name: 'Zira', quantity: '0.0355', unit, price: '120000.00', base_price: '100000.00' }),
]);
const rest = [
  reason({ kind: 'branch_closed', amount: '-900000.00', name: 'Chilonzor' }),
  reason({ kind: 'branch_opened', amount: '900000.00', name: 'Yunusobod' }),
  ...both({ kind: 'additions', amount: '12000.00', price: '42000.00', base_price: '30000.00' }),
  reason({ kind: 'additions', amount: '-34000.00', price: '-4000.00', base_price: '30000.00' }),
  ...both({ kind: 'discount', amount: '-296800.00', price: '346800.00', base_price: '50000.00' }),
  reason({ kind: 'discount', amount: '50000.00', price: '0.00', base_price: '50000.00' }),
  reason({ kind: 'discount', amount: '-50000.00', price: '50000.00', base_price: '0' }),
  ...both({ kind: 'dish_cost', amount: '-30000.00' }),
  reason({ kind: 'channel_orders', amount: '40000.00', channel: 'online', count: 4, base_count: 0 }),
  reason({ kind: 'channel_orders', amount: '-40000.00', channel: 'online', count: 0, base_count: 4 }),
  // Nothing in whole so'm
  ...both({ kind: 'dish_quantity', amount: '0.40', name: 'Non', quantity: '2', base_quantity: '1', unit: 'piece' }),
];

const stories: Record<string, DayStory> = {
  'the approved drawing': story,
  'every channel, more than the week before': { ...story, direction: 'up', difference: '620000.00', reasons: channels },
  'every unit, compared with two weeks before': { ...story, base_date: '2026-12-16', coverage_percent: '86.5', compared_value: '3900000.00', reasons: units, other: '-25000.00' },
  'the other reasons of a profit': { ...story, reasons: rest, other: '0.40' },
  "the other reasons of the dishes' takings": { ...story, mode: 'revenue', value: '12345678.50', reasons: rest, other: '1234567.50' },
  'almost the same': { ...story, value: '-120000.00', direction: 'same', difference: '900.00', reasons: [], other: '900.00', refunded: '2500000.00' },
  'the shift of the base day is open': { ...story, ...uncompared, state: 'base_open', base_date: '2026-12-23', holiday: true, coverage_percent: '99.9' },
};

const words = (told: DayStory, language: Language) => {
  const t = createTranslator(language);
  return {
    card: figureTitle(told, t, true),
    title: figureTitle(told, t),
    sum: storyMoney(told.value!, language),
    coverage: coverageText(told, language, t),
    refunded: refundedText(told, language, t),
    difference: differenceText(told, language, t),
    compared: comparedText(told, language),
    reasons: told.reasons.map((one: StoryReason) => ({ ...reasonWords(one, told, language, t), amount: signedAmount(one.amount, language) })),
    other: told.other === null ? null : signedAmount(told.other, language),
  };
};

const dayWords = (day: string, base: string, language: Language) => ({ day: dayInWords(day, language), ...baseInWords(day, base, language) });
const inAll = <T>(say: (language: Language) => T) => Object.fromEntries(LANGUAGES.map((language) => [language, say(language)]));
// Every weekday a week and two weeks back, and every month
const days = [...Array.from({ length: 7 }, (_, i) => addDays('2026-12-28', i)), ...Array.from({ length: 12 }, (_, i) => `2027-${String(i + 1).padStart(2, '0')}-15`)];

it('the words the phone app has to say too', async () => {
  const told = {
    texts,
    days: days.flatMap((day) => [7, 14].map((back) => addDays(day, -back)).map((base) => ({ day, base, words: inAll((language) => dayWords(day, base, language)) }))),
    stories: Object.entries(stories).map(([name, one]) => ({ name, story: one, words: inAll((language) => words(one, language)) })),
  };
  await expect(`${JSON.stringify(told, null, 1)}\n`).toMatchFileSnapshot(FILE);
});
