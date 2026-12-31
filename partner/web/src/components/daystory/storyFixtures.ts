import type { DayStory, StoryReason } from './dayStoryApi';

const reason = (over: Partial<StoryReason> & Pick<StoryReason, 'kind' | 'amount'>): StoryReason => ({
  name: null, branch: null, channel: null, at: null, quantity: null, base_quantity: null, unit: null, count: null, base_count: null, price: null, base_price: null, ...over,
});

export const REASONS = {
  soldOut: reason({ kind: 'sold_out', amount: '-585200.00', name: "Lag'mon", at: '14:10', base_quantity: '22', unit: 'piece' }),
  discount: reason({ kind: 'discount', amount: '-296800.00', price: '346800.00', base_price: '50000.00' }),
  meat: reason({ kind: 'ingredient_price', amount: '-238000.00', name: "Go'sht", quantity: '34.2', unit: 'kg', price: '102000.00', base_price: '95000.00' }),
  online: reason({ kind: 'channel_orders', amount: '150000.00', channel: 'online', count: 31, base_count: 25 }),
};

// The day of the approved drawing: Wednesday, 30 December 2026
export const story: DayStory = {
  date: '2026-12-30', state: 'compared', holiday: false, mode: 'profit', value: '4120000.00', coverage_percent: null, compared_value: null, refunded: null,
  base_date: '2026-12-23', base_value: '5090000.00', difference: '-970000.00', direction: 'down',
  reasons: [REASONS.soldOut, REASONS.discount, REASONS.meat, REASONS.online], other: '0.00',
};
// What a day without a comparison leaves out
export const uncompared = { base_date: null, base_value: null, difference: null, direction: 'none', reasons: [], other: null } satisfies Partial<DayStory>;
export { reason };
