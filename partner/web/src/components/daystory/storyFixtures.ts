import type { DayStory, StoryReason } from './dayStoryApi';

const reason = (over: Partial<StoryReason> & Pick<StoryReason, 'kind' | 'amount'>): StoryReason => ({
  name: null, channel: null, at: null, quantity: null, base_quantity: null, unit: null, count: null, base_count: null, price: null, base_price: null, ...over,
});

export const REASONS = {
  soldOut: reason({ kind: 'sold_out', amount: '-585200.00', name: "Lag'mon", at: '14:10', quantity: '18.000', base_quantity: '40.000', unit: 'piece' }),
  discount: reason({ kind: 'discount', amount: '-296800.00', count: 7, base_count: 1 }),
  meat: reason({ kind: 'ingredient_price', amount: '-238000.00', name: "Go'sht", quantity: '34.200', unit: 'kg', price: '102000.0000', base_price: '95000.0000' }),
  online: reason({ kind: 'channel_orders', amount: '150000.00', channel: 'online', count: 31, base_count: 25 }),
};

// The day of the approved drawing: Wednesday, 30 December 2026
export const story: DayStory = {
  date: '2026-12-30', finished: true, has_sales: true, mode: 'profit', value: '4120000.00', base_date: '2026-12-23', base_value: '5090000.00', difference: '-970000.00', direction: 'down',
  reasons: [REASONS.soldOut, REASONS.discount, REASONS.meat, REASONS.online], other: '0.00',
};
export { reason };
