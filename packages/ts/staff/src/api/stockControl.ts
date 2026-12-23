import type { Schema } from '@rizqim/api-client';
import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import { withIdempotency } from './idempotency';
import type { StockBaseUnit } from './stock';
import type { JsonRequest, OkData } from './types';

// A3 "Nazorat" (/owner/stock/*): low-stock thresholds, write-offs, the waste report and the dishes sold without a recipe.
// Quantities and money are decimal strings computed by the server; nothing is calculated here. The so'm fields are sent
// only to someone who may see costs (`sees_money`); they are absent for everyone else.
//
// The shapes are the spec's; only its plain strings are narrowed to the values the server sends.

type Narrow<T, N> = Omit<T, keyof N> & N;

// min_quantity null clears the threshold
export type StockThresholdItem = Required<JsonRequest<'stockControl.thresholds'>['items'][number]> & { unit: Schema<'RecipeUnit'> };

const THRESHOLDS_PER_CALL = 200;

// The server takes at most 200 items at once; setting a threshold again is harmless, so a longer list goes in parts
export async function setStockThresholds(api: StaffApi, branchId: number, items: StockThresholdItem[]): Promise<void> {
  for (let start = 0; start < items.length; start += THRESHOLDS_PER_CALL) {
    unwrap(await api.client.PUT('/v1/owner/stock/thresholds', { body: { branch_id: branchId, items: items.slice(start, start + THRESHOLDS_PER_CALL) } }));
  }
}

// What a person may give as the reason of a manual write-off (voided_cooked is written only by the server)
export type StockWriteoffReason = JsonRequest<'stockWriteoff.store'>['reason'];
export const STOCK_WRITEOFF_REASONS: readonly StockWriteoffReason[] = ['spoiled', 'expired', 'dropped', 'staff_meal', 'other'];
export type StockWasteReasonKey = StockWriteoffReason | 'voided_cooked';

type WriteoffsData = OkData<'stockWriteoff.index'>;
type ListedWriteoff = WriteoffsData['writeoffs'][number];

export type StockWriteoffLine = Narrow<ListedWriteoff['lines'][number], { base_unit: StockBaseUnit | null }>;

// total_amount_partial: some line had no price, so total_amount is the priced part only (sent with the so'm fields)
export type StockWriteoff = Narrow<ListedWriteoff, { reason: StockWriteoffReason; lines: StockWriteoffLine[]; total_amount_partial?: boolean }>;

export type StockWriteoffsPage = Narrow<WriteoffsData, { writeoffs: StockWriteoff[] }>;

// replayed: the key was already used, nothing was written. already: it had been voided before
export type StockWriteoffSaved = Narrow<OkData<'stockWriteoff.store', 201>, { writeoff: StockWriteoff }>;
export type StockWriteoffVoided = Narrow<OkData<'stockWriteoff.void'>, { writeoff: StockWriteoff }>;

export type StockWriteoffInput = Narrow<
  JsonRequest<'stockWriteoff.store'>,
  {
    branch_id: number;
    // One per write-off the person makes, the same on every retry of it; sent as the Idempotency-Key header
    idempotency_key: string;
  }
>;

// A line of a 422 `large_writeoff` (an error body, not in the spec). index: the line's place in what was sent
export interface StockLargeWriteoffLine {
  index: number;
  name: string;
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
  return unwrap(await api.client.GET('/v1/owner/stock/writeoffs', { params: { query: { ...query, ...(cursor ? { cursor } : {}) } } })).data as StockWriteoffsPage;
}

export async function createStockWriteoff(api: StaffApi, input: StockWriteoffInput): Promise<StockWriteoffSaved> {
  const { idempotency_key, ...body } = input;
  return unwrap(await api.client.POST('/v1/owner/stock/writeoffs', { body, ...withIdempotency(idempotency_key) })).data as StockWriteoffSaved;
}

export async function voidStockWriteoff(api: StaffApi, uuid: string, reason: string): Promise<StockWriteoffVoided> {
  return unwrap(await api.client.POST('/v1/owner/stock/writeoffs/{uuid}/void', { params: { path: { uuid } }, body: { reason } })).data as StockWriteoffVoided;
}

// The waste report: two sections that are never added together. Totals are the server's
type WasteData = OkData<'stockControl.waste'>;

export type StockWasteIngredientRow = Narrow<WasteData['ingredients'][number], { reason: StockWasteReasonKey; base_unit: StockBaseUnit | null }>;

// A cooked dish written off a qozon (`unsold` is a leftover, not a loss); product_variant_id null: no variant
// amount_partial: some of the qozon write-offs the row adds up could not be costed, so amount is a part only
export type StockWasteDishRow = Narrow<WasteData['dishes'][number], { reason: StockWriteoffReason | 'unsold'; unit: 'portion' | 'kg' | 'l'; amount_partial?: boolean }>;

// *_amount_partial: that total lacks rows without a price (sent with the so'm fields)
export type StockWaste = Narrow<
  WasteData,
  { ingredients: StockWasteIngredientRow[]; dishes: StockWasteDishRow[]; dishes_amount_partial?: boolean; unsold_amount_partial?: boolean }
>;

export async function fetchStockWaste(api: StaffApi, query: StockPeriodQuery): Promise<StockWaste> {
  return unwrap(await api.client.GET('/v1/owner/stock/waste', { params: { query } })).data as StockWaste;
}

// store_has_recipes false: the store has no recipe at all, so nothing is listed yet
export type StockNoRecipe = OkData<'stockControl.noRecipe'>;
export type StockNoRecipeRow = StockNoRecipe['dishes'][number];
export type StockNoRecipeBatchRow = StockNoRecipe['batches'][number];

export async function fetchStockNoRecipe(api: StaffApi, query: StockPeriodQuery): Promise<StockNoRecipe> {
  return unwrap(await api.client.GET('/v1/owner/stock/no-recipe', { params: { query } })).data;
}
