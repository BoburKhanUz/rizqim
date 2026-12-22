import type { StaffApi } from './client';
import { unwrap } from './errors';

// A1 (tannarx kartasi): the margin table, "nima bo'lsa" and the profit report of the partner web (docs/A1_DESIGN.md, 3.3).
// Every figure is the server's; nothing here counts, sums or groups. Money arrives as a decimal string, percentages as
// one-decimal strings; null means "not computed" and is never shown as 0.
// TODO(A1): switch to generated schema (the types below are typed by hand until the spec has these endpoints).

export type CostingStatus = 'ok' | 'no_recipe' | 'price_missing';

// One variant on sale of GET /owner/costing/menu (MenuCostTable)
export interface CostingMenuRow {
  product_id: number;
  product_name: string;
  category_id: number | null;
  category_name: string | null;
  variant_id: number;
  variant_name: string | null;
  price: string;
  status: CostingStatus;
  // All null unless status is "ok"
  unit_cost: string | null;
  food_cost_percent: string | null;
  margin: string | null;
  margin_percent: string | null;
  loss_making: boolean;
  // Ingredient ids without a price (names in `missing_ingredients`)
  missing: number[];
  // Where the recipe is written (null: nowhere yet)
  recipe_target: 'variant' | 'product' | null;
  recipe_target_id: number | null;
  // The dish's variants sell at different prices but share one recipe
  shared_recipe_warning: boolean;
}

export interface CostingMenuModifier {
  modifier_id: number;
  name: string;
  group_name: string | null;
  price_delta: string;
  status: CostingStatus;
  unit_cost: string | null;
  margin: string | null;
}

// Counted over the whole store, whatever is filtered on screen
export interface CostingMenuSummary {
  dishes: number;
  with_recipe: number;
  no_recipe: number;
  price_missing: number;
  loss_making: number;
  avg_food_cost_percent: string | null;
}

export interface CostingMenu {
  rows: CostingMenuRow[];
  modifiers: CostingMenuModifier[];
  summary: CostingMenuSummary;
  missing_ingredients: { id: number; name: string }[];
}

// One masalliq as the what-if picker needs it (GET /owner/costing/ingredients)
export interface CostingPriceRow {
  id: number;
  name: string;
  base_unit: 'kg' | 'l' | 'piece' | null;
  kind: 'raw' | 'prepared';
  price: string | null;
}

export interface WhatIfOverride {
  ingredient_id: number;
  // So'm per base unit, as typed (a decimal string)
  price: string;
}

export interface WhatIfRow {
  variant_id: number;
  unit_cost_if: string | null;
  food_cost_percent_if: string | null;
  margin_if: string | null;
  // unit_cost_if - unit_cost_now
  delta: string | null;
}

export interface WhatIfModifier {
  modifier_id: number;
  unit_cost_if: string | null;
  delta: string | null;
}

export interface WhatIfResult {
  rows: WhatIfRow[];
  modifiers: WhatIfModifier[];
  // How many dishes change
  summary: { affected: number };
}

export type ProfitGroupBy = 'dish' | 'category' | 'day';
// recorded: the cost written when the line was sold; current: quantity x today's cost (an estimate)
export type ProfitBasis = 'recorded' | 'current';

export interface ProfitQuery {
  // Business days, both included, at most 93
  from: string;
  to: string;
  branch_id?: number;
  group_by: ProfitGroupBy;
  basis: ProfitBasis;
}

export interface ProfitFigures {
  revenue: string;
  // The part of the revenue whose lines have a cost: cost, profit and percents are of this part only
  costed_revenue: string;
  uncosted_revenue: string;
  cost: string;
  profit: string;
  food_cost_percent: string | null;
  coverage_percent: string | null;
}

export interface ProfitRow extends ProfitFigures {
  key: string;
  date: string | null;
  name: string;
  variant_name: string | null;
  // Only when grouped by dish
  quantity: string | null;
}

export interface ProfitTotals extends ProfitFigures {
  uncosted: { no_recipe: string; price_missing: string; pending: string };
  discount: string;
  profit_after_discount: string;
}

export interface ProfitReport {
  rows: ProfitRow[];
  totals: ProfitTotals;
  // false: the store has no recipe at all
  has_recipes: boolean;
  // The server's notes on what the figures leave out (Uzbek)
  limits: string[];
}

// The typed client only knows the paths of the generated spec
interface UntypedClient {
  GET(path: string, init?: { params?: { query?: object } }): Promise<{ data?: unknown; error?: unknown; response: Response }>;
  POST(path: string, init: { body: object }): Promise<{ data?: unknown; error?: unknown; response: Response }>;
}

const untyped = (api: StaffApi) => api.client as unknown as UntypedClient;

const dataOf = <T>(result: { data?: unknown; error?: unknown; response: Response }): T => (unwrap(result) as { data: T }).data;

export async function fetchCostingMenu(api: StaffApi): Promise<CostingMenu> {
  return dataOf(await untyped(api).GET('/v1/owner/costing/menu'));
}

export async function fetchCostingPriceList(api: StaffApi): Promise<CostingPriceRow[]> {
  const data = dataOf<{ ingredients: CostingPriceRow[] }>(await untyped(api).GET('/v1/owner/costing/ingredients', { params: { query: { kind: 'raw' } } }));
  return data.ingredients;
}

// Nothing is saved: the server recomputes the table with these prices
export async function fetchCostingWhatIf(api: StaffApi, prices: WhatIfOverride[]): Promise<WhatIfResult> {
  return dataOf(await untyped(api).POST('/v1/owner/costing/menu/what-if', { body: { prices } }));
}

export async function fetchProfitReport(api: StaffApi, query: ProfitQuery): Promise<ProfitReport> {
  return dataOf(await untyped(api).GET('/v1/owner/reports/profit', { params: { query } }));
}
