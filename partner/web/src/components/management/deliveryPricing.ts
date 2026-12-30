import type { DeliveryPricing, DeliveryPricingBranch, DeliveryPricingInput, DistanceNumbers } from '@rizqim/staff';
import type { MessageKey } from '@/i18n';
import { moneyToType, typedMoney } from '../couriers/cash/money';
import { parseDecimal } from './fields';

// The numbers of a price by the kilometre as they are typed, and what may be sent of them. The server checks them again
// (DeliveryPricingController) and does all the arithmetic of the price itself.

export const NUMBER_FIELDS = ['base_fee', 'included_km', 'per_km_fee', 'max_fee', 'free_delivery_from'] as const;
export type NumberField = (typeof NUMBER_FIELDS)[number];
export type Typed = Record<NumberField, string>;
// What the person changed, by branch id. A branch that is here has numbers of its own from now on.
export type Edits = Record<number, Partial<Typed>>;

type Tariff = NonNullable<DeliveryPricingBranch['tariff']>;

// The base and the highest price are multiples of this many so'm
const FEE_STEP = 500;
const KM_MAX = 100;

export const typedOf = (tariff: Tariff | null): Typed => ({
  base_fee: tariff ? moneyToType(tariff.base_fee) : '',
  included_km: tariff ? String(Number(tariff.included_km)).replace('.', ',') : '',
  per_km_fee: tariff ? moneyToType(tariff.per_km_fee) : '',
  max_fee: tariff ? moneyToType(tariff.max_fee) : '',
  free_delivery_from: tariff?.free_delivery_from ? moneyToType(tariff.free_delivery_from) : '',
});

export interface Checked {
  // null: some of the four is missing or wrong
  numbers: DistanceNumbers | null;
  // null: never free
  free: number | null;
  problems: Partial<Record<NumberField, MessageKey>>;
}

export function check(typed: Typed): Checked {
  const problems: Checked['problems'] = {};
  const amount = (field: NumberField, step = 1): number | null => {
    const value = typedMoney(typed[field]);
    if (value === null) problems[field] = 'mgmt_numberInvalid';
    else if (!Number.isInteger(Number(value))) problems[field] = 'mgmt_wholeSom';
    else if (Number(value) % step !== 0) problems[field] = 'zones_km_step';
    return problems[field] ? null : Number(value);
  };
  const base_fee = amount('base_fee', FEE_STEP);
  const per_km_fee = amount('per_km_fee');
  const max_fee = amount('max_fee', FEE_STEP);
  if (base_fee !== null && max_fee !== null && max_fee < base_fee) problems.max_fee = 'zones_km_maxBelow';
  const km = parseDecimal(typed.included_km);
  const included_km = typeof km === 'number' && km >= 0 && km <= KM_MAX && Number(km.toFixed(1)) === km ? km : null;
  if (included_km === null) problems.included_km = 'zones_km_kmInvalid';
  const free = typed.free_delivery_from.trim() === '' ? null : amount('free_delivery_from');

  const whole = base_fee !== null && included_km !== null && per_km_fee !== null && max_fee !== null && !problems.max_fee;
  return { numbers: whole ? { base_fee, included_km, per_km_fee, max_fee } : null, free, problems };
}

export interface BranchForm {
  branch: DeliveryPricingBranch;
  // null: the branch goes by the numbers of `source`
  form: (Checked & { typed: Typed; changed: boolean }) | null;
  source: string | null;
  // The numbers it goes by are being changed for the other branch: it stays with the ones it has now
  keeps: boolean;
}

/**
 * The branches as the form shows them. One without numbers of its own goes by those of another branch, as the server says;
 * where no branch has any yet, the first one is asked for them, for all. A branch that does not work is left out, unless
 * its numbers are in use. Saving numbers for one branch changes no price of another (DistanceTariffs::keepOthers): those
 * that went by it come back from the save with the old numbers as their own.
 */
export function branchForms(branches: readonly DeliveryPricingBranch[], edits: Edits): BranchForm[] {
  const working = branches.filter((branch) => branch.works || branch.tariff?.own);
  const shown = working.length > 0 ? working : [...branches];
  const own = shown.filter((branch) => branch.tariff?.own || edits[branch.id] !== undefined).map((branch) => branch.id);
  if (own.length === 0 && shown.length > 0) own.push(shown[0]!.id);

  const formOf = (branch: DeliveryPricingBranch): NonNullable<BranchForm['form']> => {
    const typed = { ...typedOf(branch.tariff), ...edits[branch.id] };
    const checked = check(typed);
    const saved = branch.tariff?.own ? check(typedOf(branch.tariff)) : null;
    const changed = saved === null || Object.keys(checked.problems).length > 0 || JSON.stringify([checked.numbers, checked.free]) !== JSON.stringify([saved.numbers, saved.free]);
    return { ...checked, typed, changed };
  };

  return shown.map((branch) => {
    if (own.includes(branch.id)) return { branch, form: formOf(branch), source: null, keeps: false };
    const from = branch.tariff?.branch_id ?? Math.min(...own);
    const source = branches.find((one) => one.id === from);
    return { branch, form: null, source: source?.name ?? null, keeps: branch.tariff !== null && source !== undefined && own.includes(from) && formOf(source).changed };
  });
}

/** The way the page shows as chosen: the owner's own choice, else the rule in force. */
export const chosenMode = (pricing: DeliveryPricing) => pricing.chosen ?? pricing.mode;

/** The request of what is on the screen; null: something in it is missing or wrong. */
export function inputOf(pricing: DeliveryPricing, mode: DeliveryPricing['mode'], forms: readonly BranchForm[]): DeliveryPricingInput | null {
  const input: DeliveryPricingInput = {};
  if (mode !== chosenMode(pricing)) input.mode = mode;
  if (mode !== 'distance') return input;
  const rows = [];
  for (const { branch, form } of forms) {
    if (!form?.changed) continue;
    if (form.numbers === null || Object.keys(form.problems).length > 0) return null;
    rows.push({ branch_id: branch.id, ...form.numbers, free_delivery_from: form.free });
  }
  if (rows.length > 0) input.branches = rows;
  return input;
}
