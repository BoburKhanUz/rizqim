import type { DeliveryPricingBranch } from '@rizqim/staff';
import { describe, expect, it } from 'vitest';
import { branchForms, check, inputOf, typedOf, type Typed } from './deliveryPricing';
import { makePricing, makePricingBranch, makeTariff } from './testSupport';

const typed = (over: Partial<Typed> = {}): Typed => ({ base_fee: '8 000', included_km: '2', per_km_fee: '1 500', max_fee: '30 000', free_delivery_from: '', ...over });

describe('check', () => {
  it('reads the numbers as people type them', () => {
    expect(check(typed({ included_km: '2,5', free_delivery_from: '150 000' }))).toEqual({ numbers: { base_fee: 8000, included_km: 2.5, per_km_fee: 1500, max_fee: 30000 }, free: 150000, problems: {} });
    expect(check(typed({ base_fee: '0', included_km: '0', free_delivery_from: '0' }))).toMatchObject({ numbers: { base_fee: 0, included_km: 0 }, free: 0, problems: {} });
  });

  it.each([
    [{ base_fee: '' }, { base_fee: 'mgmt_numberInvalid' }],
    [{ base_fee: '8 200' }, { base_fee: 'zones_km_step' }],
    [{ max_fee: '30 100' }, { max_fee: 'zones_km_step' }],
    [{ max_fee: '7 500' }, { max_fee: 'zones_km_maxBelow' }],
    [{ per_km_fee: '1500,50' }, { per_km_fee: 'mgmt_wholeSom' }],
    [{ per_km_fee: '-1' }, { per_km_fee: 'mgmt_numberInvalid' }],
    [{ included_km: '' }, { included_km: 'zones_km_kmInvalid' }],
    [{ included_km: '2,55' }, { included_km: 'zones_km_kmInvalid' }],
    [{ included_km: '101' }, { included_km: 'zones_km_kmInvalid' }],
  ])('%o is not a price', (over, problems) => {
    expect(check(typed(over))).toMatchObject({ numbers: null, problems });
  });

  it('a wrong free-delivery sum does not hide what the four numbers come to', () => {
    const { numbers, problems } = check(typed({ free_delivery_from: 'ha' }));
    expect(numbers).not.toBeNull();
    expect(problems).toEqual({ free_delivery_from: 'mgmt_numberInvalid' });
  });

  it('shows the saved numbers the way they are typed', () => {
    expect(typedOf(makeTariff({ included_km: '2.5', free_delivery_from: '150000.00' }))).toEqual({ base_fee: '8 000', included_km: '2,5', per_km_fee: '1 500', max_fee: '30 000', free_delivery_from: '150 000' });
    expect(typedOf(null).base_fee).toBe('');
  });
});

describe('branchForms', () => {
  const names = (branches: DeliveryPricingBranch[], edits = {}) => branchForms(branches, edits).map(({ branch, form, source }) => [branch.id, form ? 'own' : source]);
  const without = (id: number, over: Partial<DeliveryPricingBranch> = {}) => makePricingBranch({ id, name: `F${id}`, tariff: null, table: null, ...over });
  const going = (id: number, by: number) => makePricingBranch({ id, name: `F${id}`, tariff: makeTariff({ own: false, branch_id: by }) });

  it('asks the first branch for numbers where none has any', () => {
    expect(names([without(1), without(2)])).toEqual([[1, 'own'], [2, 'F1']]);
    expect(names([without(1, { works: false }), without(2), without(3)])).toEqual([[2, 'own'], [3, 'F2']]);
  });

  it('a branch without numbers goes by the one the server says, whatever is typed for the others', () => {
    const own2 = makePricingBranch({ id: 2, name: 'F2' });
    expect(names([going(1, 2), own2, going(3, 2)])).toEqual([[1, 'F2'], [2, 'own'], [3, 'F2']]);
    expect(names([going(1, 2), own2, going(3, 2)], { 1: {} })).toEqual([[1, 'own'], [2, 'own'], [3, 'F2']]);
  });

  it('knows which branches will keep their old price when another one is changed', () => {
    const keeps = (branches: DeliveryPricingBranch[], edits: Parameters<typeof branchForms>[1]) => branchForms(branches, edits).map((entry) => entry.keeps);
    const saved = [makePricingBranch({ id: 1, name: 'F1' }), going(2, 1)];
    expect(keeps(saved, {})).toEqual([false, false]);
    expect(keeps(saved, { 1: { base_fee: '8000' } })).toEqual([false, false]);
    expect(keeps(saved, { 1: { base_fee: '9 000' } })).toEqual([false, true]);
    // The first numbers of the store are for all of its branches
    expect(keeps([without(1), without(2)], { 1: { base_fee: '9 000' } })).toEqual([false, false]);
  });

  it('leaves out a branch that does not work, unless its numbers are in use', () => {
    expect(names([makePricingBranch({ id: 1, name: 'F1', works: false }), going(2, 1), { ...going(3, 1), works: false }])).toEqual([[1, 'own'], [2, 'F1']]);
  });
});

describe('inputOf', () => {
  const saved = makePricing({ mode: 'distance', chosen: 'distance' });
  const input = (pricing: typeof saved, mode: 'single' | 'zones' | 'distance', edits = {}) => inputOf(pricing, mode, branchForms(pricing.branches, edits));

  it('has nothing to save when nothing changed, also typed over with the same number', () => {
    expect(input(saved, 'distance')).toEqual({});
    expect(input(saved, 'distance', { 1: { base_fee: '8000' } })).toEqual({});
  });

  it('sends the changed branch whole, and the way only when it is another one', () => {
    const row = { branch_id: 1, base_fee: 9000, included_km: 2, per_km_fee: 1500, max_fee: 30000, free_delivery_from: null };
    expect(input(saved, 'distance', { 1: { base_fee: '9 000' } })).toEqual({ branches: [row] });
    expect(input({ ...saved, mode: 'single', chosen: 'single' }, 'distance', { 1: { base_fee: '9 000' } })).toEqual({ mode: 'distance', branches: [row] });
    // Numbers typed and then left for another way are not saved
    expect(input(saved, 'single', { 1: { base_fee: '9 000' } })).toEqual({ mode: 'single' });
  });

  it('is nothing to send while a number is missing or wrong', () => {
    expect(input(saved, 'distance', { 1: { base_fee: '' } })).toBeNull();
    expect(input(saved, 'distance', { 1: { free_delivery_from: 'x' } })).toBeNull();
  });
});
