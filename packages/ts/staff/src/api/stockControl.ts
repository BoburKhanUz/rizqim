import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import { withIdempotency } from './idempotency';
import type { StockBalance, StockBaseUnit } from './stock';
import type { StockUnitKey } from './stockReceipts';

// A3 "Nazorat" (/owner/stock/*): low-stock thresholds, write-offs, the waste report and the dishes sold without a recipe.
// Quantities and money are decimal strings computed by the server; nothing is calculated here. The so'm fields are sent
// only to someone who may see costs (`sees_money`); they are absent for everyone else.
//
// TODO(A3): replace with generated schema types (the spec does not describe these endpoints yet, so the paths below are
// called through an untyped view of the client).

interface Result {
  data?: unknown;
  error?: unknown;
  response: Response;
}
type Call = (path: string, init?: object) => Promise<Result>;
const untyped = (api: StaffApi) => api.client as unknown as { GET: Call; POST: Call; PUT: Call };

const dataOf = <T>(result: Result): T => (unwrap(result) as { data: T }).data;

// TODO(A3): replace with generated schema types
// A balance row with its threshold. min_quantity: base unit, null: none set. low: quantity <= min_quantity.
// days_left: a hint from the last week's use, one decimal; null when nothing is left or nothing was used
export type ThresholdedBalance = StockBalance & { min_quantity?: string | null; low?: boolean; days_left?: string | null };

// min_quantity null clears the threshold
export interface StockThresholdItem {
  ingredient_id: number;
  min_quantity: string | null;
  unit: StockUnitKey;
}

const THRESHOLDS_PER_CALL = 200;

// The server takes at most 200 items at once; setting a threshold again is harmless, so a longer list goes in parts
export async function setStockThresholds(api: StaffApi, branchId: number, items: StockThresholdItem[]): Promise<void> {
  for (let start = 0; start < items.length; start += THRESHOLDS_PER_CALL) {
    dataOf(await untyped(api).PUT('/v1/owner/stock/thresholds', { body: { branch_id: branchId, items: items.slice(start, start + THRESHOLDS_PER_CALL) } }));
  }
}

// What a person may give as the reason of a manual write-off (voided_cooked is written only by the server)
export const STOCK_WRITEOFF_REASONS = ['spoiled', 'expired', 'dropped', 'staff_meal', 'other'] as const;
export type StockWriteoffReason = (typeof STOCK_WRITEOFF_REASONS)[number];
export type StockWasteReasonKey = StockWriteoffReason | 'voided_cooked';

// TODO(A3): replace with generated schema types
export interface StockWriteoffLine {
  ingredient_id: number;
  name: string | null;
  base_unit: StockBaseUnit | null;
  quantity: string;
  amount?: string | null;
}

export interface StockWriteoff {
  uuid: string;
  branch_id: number;
  reason: StockWriteoffReason;
  note: string | null;
  written_at: string;
  created_by_name: string | null;
  voided_at: string | null;
  void_reason: string | null;
  lines: StockWriteoffLine[];
  total_amount?: string | null;
}

export interface StockWriteoffsPage {
  sees_money: boolean;
  writeoffs: StockWriteoff[];
  next_cursor: string | null;
}

// replayed: the key was already used, nothing was written. already: it had been voided before
export interface StockWriteoffSaved {
  replayed?: boolean;
  writeoff: StockWriteoff;
}
export interface StockWriteoffVoided {
  already?: boolean;
  writeoff: StockWriteoff;
}

export interface StockWriteoffInput {
  branch_id: number;
  // One per write-off the person makes, the same on every retry of it; sent as the Idempotency-Key header
  idempotency_key: string;
  reason: StockWriteoffReason;
  note?: string | null;
  // Set after the person confirms a 422 `large_writeoff`
  confirm?: boolean;
  lines: Array<{ ingredient_id: number; quantity: string; unit: StockUnitKey }>;
}

// A line of a 422 `large_writeoff`, if the server names them. index: the line's place in what was sent
export interface StockLargeWriteoffLine {
  index: number;
  name?: string;
}

// The named lines of a `large_writeoff` refusal; null for any other error
export function getLargeWriteoffLines(err: unknown): StockLargeWriteoffLine[] | null {
  if (!isStaffApiError(err) || err.status !== 422 || err.reason !== 'large_writeoff') return null;
  return (err.body as { data?: { lines?: StockLargeWriteoffLine[] } }).data?.lines ?? [];
}

export interface StockPeriodQuery {
  branch_id: number;
  from?: string;
  to?: string;
}

export async function fetchStockWriteoffs(api: StaffApi, query: StockPeriodQuery, cursor?: string | null): Promise<StockWriteoffsPage> {
  return dataOf(await untyped(api).GET('/v1/owner/stock/writeoffs', { params: { query: { ...query, ...(cursor ? { cursor } : {}) } } }));
}

export async function createStockWriteoff(api: StaffApi, input: StockWriteoffInput): Promise<StockWriteoffSaved> {
  const { idempotency_key, ...body } = input;
  return dataOf(await untyped(api).POST('/v1/owner/stock/writeoffs', { body, ...withIdempotency(idempotency_key) }));
}

export async function voidStockWriteoff(api: StaffApi, uuid: string, reason: string): Promise<StockWriteoffVoided> {
  return dataOf(await untyped(api).POST('/v1/owner/stock/writeoffs/{uuid}/void', { params: { path: { uuid } }, body: { reason } }));
}

// TODO(A3): replace with generated schema types
// The waste report: two sections that are never added together. Totals are the server's
export interface StockWasteIngredientRow {
  reason: StockWasteReasonKey;
  ingredient_id: number;
  name: string | null;
  base_unit: StockBaseUnit | null;
  quantity: string;
  amount?: string | null;
}

export interface StockWasteDishRow {
  product_variant_id: number;
  product_name: string;
  variant_name: string | null;
  // The qozon write-off's reason (`unsold` is a leftover, not a loss)
  reason: StockWriteoffReason | 'unsold';
  quantity: string;
  unit: 'portion' | 'kg';
  amount?: string | null;
}

export interface StockWaste {
  sees_money: boolean;
  ingredients: StockWasteIngredientRow[];
  ingredients_amount?: string | null;
  dishes: StockWasteDishRow[];
  // The losses only, and the leftovers on their own
  dishes_amount?: string | null;
  unsold_amount?: string | null;
}

export async function fetchStockWaste(api: StaffApi, query: StockPeriodQuery): Promise<StockWaste> {
  return dataOf(await untyped(api).GET('/v1/owner/stock/waste', { params: { query } }));
}

// TODO(A3): replace with generated schema types
export interface StockNoRecipeRow {
  product_variant_id: number;
  product_name: string;
  variant_name: string | null;
  quantity: string;
  last_sold_at: string | null;
  revenue?: string | null;
}

export interface StockNoRecipeBatchRow {
  product_variant_id: number;
  product_name: string;
  variant_name: string | null;
  batches: number;
}

export interface StockNoRecipe {
  sees_money: boolean;
  // false: the store has no recipe at all, so nothing is listed yet
  store_has_recipes: boolean;
  dishes: StockNoRecipeRow[];
  batches: StockNoRecipeBatchRow[];
}

export async function fetchStockNoRecipe(api: StaffApi, query: StockPeriodQuery): Promise<StockNoRecipe> {
  return dataOf(await untyped(api).GET('/v1/owner/stock/no-recipe', { params: { query } }));
}
