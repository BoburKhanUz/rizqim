import { describe, expect, it } from 'vitest';
import type { Batch, LastYield } from '../api/menu';
import { groupBatches, hasOtherPot, lastYieldOf } from './batches';

const pot = (over: Partial<Batch>): Batch => ({ id: 1, uuid: 'b', branch_id: 1, product_id: 7, product_name: 'Osh', product_variant_id: null, variant_name: null, unit: null, label: null, quantity_produced: 100, quantity_left: 10, is_open: true, started_at: null, sold_out_at: null, closed_at: null, ...over }) as Batch;
const gave = (over: Partial<LastYield>): LastYield => ({ product_id: 7, product_variant_id: null, quantity_produced: 100, actual: 90, started_at: '2026-12-29T05:00:00Z', ...over });

describe('groupBatches', () => {
  it('puts the open pots of one dish together with their sum, oldest first; a variant is its own dish', () => {
    const groups = groupBatches([pot({ id: 1 }), pot({ id: 2, product_id: 8 }), pot({ id: 3, quantity_left: 40.5 }), pot({ id: 4, product_variant_id: 70 })]);
    expect(groups.map((group) => [group.pots.map((item) => item.id), group.left, group.produced])).toEqual([
      [[1, 3], 50.5, 200],
      [[2], 10, 100],
      [[4], 10, 100],
    ]);
  });

  it('adds fractions without a tail', () => {
    expect(groupBatches([pot({ quantity_left: 0.1 }), pot({ id: 2, quantity_left: 0.2 })])[0]!.left).toBe(0.3);
  });

  it('never puts a closed pot with another', () => {
    expect(groupBatches([pot({ id: 1 }), pot({ id: 2, is_open: false }), pot({ id: 3, is_open: false })]).map((group) => group.pots.length)).toEqual([1, 1, 1]);
  });
});

describe('lastYieldOf', () => {
  it('finds the pot of the dish, or of the picked variant', () => {
    const list = [gave({}), gave({ product_variant_id: 71, actual: 33 }), gave({ product_id: 9, actual: 5 })];
    expect(lastYieldOf(list, 7, null)?.actual).toBe(90);
    expect(lastYieldOf(list, 7, 71)?.actual).toBe(33);
    expect(lastYieldOf(list, 7, 72)).toBeNull();
    expect(lastYieldOf([], 7, null)).toBeNull();
  });

  it('a dish with one variant is the same dish with or without it: the later pot', () => {
    const list = [gave({ started_at: '2026-12-28T05:00:00Z' }), gave({ product_variant_id: 71, actual: 104, started_at: '2026-12-29T05:00:00Z' })];
    expect(lastYieldOf(list, 7, null, 71)?.actual).toBe(104);
  });
});

describe('hasOtherPot', () => {
  const others = (...list: Batch[]) => hasOtherPot([pot({ id: 1 }), ...list], pot({ id: 1 }));
  it('sees another open pot of the same dish, not itself, a closed one or another dish', () => {
    expect(others()).toBe(false);
    expect(others(pot({ id: 2, is_open: false }), pot({ id: 3, product_id: 8 }))).toBe(false);
    expect(others(pot({ id: 2, quantity_left: 0 }))).toBe(true);
  });

  it('a pot without a variant gives every variant; a pot of one variant only that one', () => {
    const big = pot({ id: 1, product_variant_id: 70 });
    expect(hasOtherPot([big, pot({ id: 2 })], big)).toBe(true);
    expect(hasOtherPot([big, pot({ id: 2, product_variant_id: 71 })], big)).toBe(false);
    expect(others(pot({ id: 2, product_variant_id: 70 }))).toBe(false);
  });
});
