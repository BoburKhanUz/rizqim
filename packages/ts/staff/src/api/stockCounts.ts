import type { Schema } from '@rizqim/api-client';
import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import { withIdempotency } from './idempotency';
import type { StockBaseUnit } from './stock';
import type { StockUnitKey } from './stockReceipts';
import type { JsonRequest, OkData } from './types';

// A3 "Sanoq" (/owner/stock/counts): a count of the store room. draft -> submitted -> posted (or cancelled); only posting
// changes the stock. Counting needs stock.count or stock.adjust; reviewing, posting and the variance need stock.adjust.
// A count is blind: the draft answer carries the typed quantities and the pick list, never a balance. Quantities and
// money are decimal strings computed by the server. So'm fields are sent only with `sees_money`.

// The shapes are the spec's; only its plain strings are narrowed to the values the server sends.
type Narrow<T, N> = Omit<T, keyof N> & N;

export type StockCountStatus = Schema<'StockCountStatus'>;

type ShownCount = OkData<'stockCount.show'>;

// differing_lines: lines with a difference, sent only to someone who may review. reopen_reason: why it was sent back
export type StockCount = Narrow<ShownCount['count'], { status: StockCountStatus }>;

export type StockPerson = NonNullable<StockCount['created_by']>;

export type StockCountIngredient = Narrow<ShownCount['ingredients'][number], { base_unit: StockBaseUnit }>;

// quantity: what was counted, in the ingredient's base unit
export type StockCountLine = Narrow<ShownCount['lines'][number], { base_unit: StockBaseUnit | null }>;

export type StockCountsPage = Narrow<OkData<'stockCount.index'>, { counts: StockCount[] }>;

export type StockCountDetail = Narrow<ShownCount, { count: StockCount; lines: StockCountLine[]; ingredients: StockCountIngredient[] }>;

type ReviewData = OkData<'stockCount.review'>;

// entered_by: who typed the line (optional until the spec has it)
export type StockCountReviewLine = Narrow<ReviewData['lines'][number], { base_unit: StockBaseUnit | null; entered_by?: StockPerson | null }>;

// A receipt or a write-off entered with a time after `counted_at`
export type StockCountAfterEntry = Narrow<ReviewData['after_count']['receipts'][number], { lines: StockCountLine[] }>;

export type StockCountReview = Narrow<
  ReviewData,
  { count: StockCount; lines: StockCountReviewLine[]; after_count: { receipts: StockCountAfterEntry[]; writeoffs: StockCountAfterEntry[] } }
>;

type VarianceData = OkData<'stockCount.variance'>;

// A first_count row has only expected, counted and difference. variance > 0: more left the shelf than recipes and
// write-offs explain.
export type StockVarianceRow = Narrow<VarianceData['rows'][number], { base_unit: StockBaseUnit | null }>;

// *_amount_partial: that total lacks a row whose line had no price when the count was approved
export type StockVarianceTotals = NonNullable<VarianceData['totals']> & { shortage_amount_partial?: boolean; surplus_amount_partial?: boolean };

export type StockCountVariance = Narrow<VarianceData, { count: StockCount; rows: StockVarianceRow[]; totals?: StockVarianceTotals }>;

// quantity null removes the line
export type StockCountLineInput = Narrow<Required<JsonRequest<'stockCount.lines'>['lines'][number]>, { unit: StockUnitKey }>;

export type StockCountCreateInput = Narrow<
  JsonRequest<'stockCount.store'>,
  {
    branch_id: number;
    // One per count the person starts, the same on every retry of it; sent as the Idempotency-Key header
    idempotency_key: string;
  }
>;

export type StockCountCreated = Narrow<OkData<'stockCount.store', 201>, { count: StockCount }>;

export type StockCountAction = { action: 'submit' | 'post' } | { action: 'reopen' | 'cancel'; reason: string };

const at = (uuid: string) => ({ params: { path: { uuid } } });

export async function fetchStockCounts(api: StaffApi, branchId: number, cursor?: string | null): Promise<StockCountsPage> {
  const query = { branch_id: branchId, ...(cursor ? { cursor } : {}) };
  return unwrap(await api.client.GET('/v1/owner/stock/counts', { params: { query } })).data as StockCountsPage;
}

export async function createStockCount(api: StaffApi, { idempotency_key, ...body }: StockCountCreateInput): Promise<StockCountCreated> {
  return unwrap(await api.client.POST('/v1/owner/stock/counts', { body, ...withIdempotency(idempotency_key) })).data as StockCountCreated;
}

export async function fetchStockCount(api: StaffApi, uuid: string): Promise<StockCountDetail> {
  return unwrap(await api.client.GET('/v1/owner/stock/counts/{uuid}', at(uuid))).data as StockCountDetail;
}

export async function saveStockCountLines(api: StaffApi, uuid: string, lines: StockCountLineInput[]): Promise<void> {
  unwrap(await api.client.PUT('/v1/owner/stock/counts/{uuid}/lines', { ...at(uuid), body: { lines } }));
}

export async function runStockCountAction(api: StaffApi, uuid: string, input: StockCountAction): Promise<void> {
  if ('reason' in input) {
    const path = input.action === 'reopen' ? '/v1/owner/stock/counts/{uuid}/reopen' : '/v1/owner/stock/counts/{uuid}/cancel';
    unwrap(await api.client.POST(path, { ...at(uuid), body: { reason: input.reason } }));
  } else {
    const path = input.action === 'submit' ? '/v1/owner/stock/counts/{uuid}/submit' : '/v1/owner/stock/counts/{uuid}/post';
    unwrap(await api.client.POST(path, at(uuid)));
  }
}

export async function fetchStockCountReview(api: StaffApi, uuid: string): Promise<StockCountReview> {
  return unwrap(await api.client.GET('/v1/owner/stock/counts/{uuid}/review', at(uuid))).data as StockCountReview;
}

export async function fetchStockCountVariance(api: StaffApi, uuid: string): Promise<StockCountVariance> {
  return unwrap(await api.client.GET('/v1/owner/stock/counts/{uuid}/variance', at(uuid))).data as StockCountVariance;
}

// The uuid of the branch's open count, from a 409 `count_open`; null for any other error
export function getOpenCountUuid(err: unknown): string | null {
  if (!isStaffApiError(err) || err.status !== 409 || err.reason !== 'count_open') return null;
  const data = (err.body as { data?: { uuid?: string; count_uuid?: string } }).data;
  return data?.uuid ?? data?.count_uuid ?? null;
}

export const isOwnCountError = (err: unknown): boolean => isStaffApiError(err) && err.status === 403 && err.reason === 'own_count';
