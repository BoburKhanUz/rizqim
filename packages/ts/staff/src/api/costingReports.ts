import type { operations } from '@rizqim/api-client';
import type { StaffApi } from './client';
import type { CostingIngredient } from './costing';
import { unwrap } from './errors';
import type { JsonRequest, OkData } from './types';

// A1 (tannarx kartasi): the margin table, "nima bo'lsa" and the profit report of the partner web (docs/A1_DESIGN.md, 3.3).
// Every figure is the server's; nothing here counts, sums or groups. Money arrives as a decimal string, percentages as
// one-decimal strings; null means "not computed" and is never shown as 0. The shapes are the spec's; only its plain
// strings are narrowed to the values the server sends.

type Narrow<T, N> = Omit<T, keyof N> & N;

export type CostingStatus = 'ok' | 'no_recipe' | 'price_missing';

type MenuAnswer = OkData<'costingMenu.index'>;

// One variant on sale of GET /owner/costing/menu (MenuCostTable)
export type CostingMenuRow = Narrow<MenuAnswer['rows'][number], { status: CostingStatus; recipe_target: 'variant' | 'product' | null }>;
export type CostingMenuModifier = Narrow<MenuAnswer['modifiers'][number], { status: CostingStatus }>;
// Counted over the whole store, whatever is filtered on screen
export type CostingMenuSummary = MenuAnswer['summary'];
export type CostingMenu = Narrow<MenuAnswer, { rows: CostingMenuRow[]; modifiers: CostingMenuModifier[] }>;

// One masalliq as the what-if picker needs it (GET /owner/costing/ingredients)
export type CostingPriceRow = Pick<CostingIngredient, 'id' | 'name' | 'base_unit' | 'kind' | 'price'>;

// price: so'm per base unit, as typed (a decimal string)
export type WhatIfOverride = JsonRequest<'costingMenu.whatIf'>['prices'][number];
export type WhatIfResult = OkData<'costingMenu.whatIf'>;
export type WhatIfRow = WhatIfResult['rows'][number];
export type WhatIfModifier = WhatIfResult['modifiers'][number];

export type ProfitGroupBy = 'dish' | 'category' | 'day';
// recorded: the cost written when the line was sold; current: quantity x today's cost (an estimate)
export type ProfitBasis = 'recorded' | 'current';

type ProfitParams = NonNullable<operations['report.profit']['parameters']['query']>;

// from / to: business days, both included, at most 93
export type ProfitQuery = Narrow<
  ProfitParams,
  { from: string; to: string; group_by: ProfitGroupBy; basis: ProfitBasis }
>;

export type ProfitReport = OkData<'report.profit'>;
export type ProfitTotals = ProfitReport['totals'];
export type ProfitRow = ProfitReport['rows'][number];

export async function fetchCostingMenu(api: StaffApi): Promise<CostingMenu> {
  return unwrap(await api.client.GET('/v1/owner/costing/menu')).data as CostingMenu;
}

export async function fetchCostingPriceList(api: StaffApi): Promise<CostingPriceRow[]> {
  const result = await api.client.GET('/v1/owner/costing/ingredients', { params: { query: { kind: 'raw' } } });
  return unwrap(result).data.ingredients as CostingPriceRow[];
}

// Nothing is saved: the server recomputes the table with these prices
export async function fetchCostingWhatIf(api: StaffApi, prices: WhatIfOverride[]): Promise<WhatIfResult> {
  return unwrap(await api.client.POST('/v1/owner/costing/menu/what-if', { body: { prices } })).data;
}

export async function fetchProfitReport(api: StaffApi, query: ProfitQuery): Promise<ProfitReport> {
  return unwrap(await api.client.GET('/v1/owner/reports/profit', { params: { query } })).data;
}
