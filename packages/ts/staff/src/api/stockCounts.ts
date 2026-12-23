import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import { withIdempotency } from './idempotency';
import type { StockBaseUnit } from './stock';
import type { StockUnitKey } from './stockReceipts';

// A3 "Sanoq" (/owner/stock/counts): a count of the store room. draft -> submitted -> posted (or cancelled); only posting
// changes the stock. Counting needs stock.count or stock.adjust; reviewing, posting and the variance need stock.adjust.
// A count is blind: the draft answer carries the typed quantities and the pick list, never a balance. Quantities and
// money are decimal strings computed by the server. So'm fields are sent only with `sees_money`.

export type StockCountStatus = 'draft' | 'submitted' | 'posted' | 'cancelled';

// TODO(A3): replace with generated schema types
export interface StockPerson {
  id: number;
  name: string;
}

// TODO(A3): replace with generated schema types
export interface StockCount {
  uuid: string;
  branch_id: number;
  branch_name?: string | null;
  status: StockCountStatus;
  note: string | null;
  lines_count: number;
  // Lines with a difference; only for someone who may review
  differing_lines?: number | null;
  created_at: string;
  created_by?: StockPerson | null;
  submitted_at: string | null;
  submitted_by?: StockPerson | null;
  counted_at: string | null;
  posted_at: string | null;
  posted_by?: StockPerson | null;
  cancelled_at?: string | null;
  cancel_reason?: string | null;
}

// TODO(A3): replace with generated schema types
export interface StockCountIngredient {
  id: number;
  name: string;
  base_unit: StockBaseUnit;
}

// TODO(A3): replace with generated schema types. quantity: what was counted, in the ingredient's base unit
export interface StockCountLine {
  ingredient_id: number;
  name?: string;
  base_unit?: StockBaseUnit;
  quantity: string;
}

// TODO(A3): replace with generated schema types
export interface StockCountsPage {
  counts: StockCount[];
  next_cursor: string | null;
}

// TODO(A3): replace with generated schema types
export interface StockCountDetail {
  count: StockCount;
  lines: StockCountLine[];
  ingredients: StockCountIngredient[];
}

// TODO(A3): replace with generated schema types
export interface StockCountReviewLine {
  ingredient_id: number;
  name: string;
  base_unit: StockBaseUnit | null;
  counted: string;
  expected: string;
  difference: string;
}

// TODO(A3): replace with generated schema types. A receipt or a write-off entered with a time after `counted_at`
export interface StockCountAfterEntry {
  uuid: string;
  occurred_at: string;
  lines?: Array<{ ingredient_id: number; name: string; base_unit: StockBaseUnit | null; quantity: string }>;
}

// TODO(A3): replace with generated schema types
export interface StockCountReview {
  count: StockCount;
  lines: StockCountReviewLine[];
  after_count: { receipts: StockCountAfterEntry[]; writeoffs: StockCountAfterEntry[] };
}

// TODO(A3): replace with generated schema types. A first_count row has only expected, counted and difference.
// variance > 0: more left the shelf than recipes and write-offs explain.
export interface StockVarianceRow {
  ingredient_id: number;
  name: string;
  base_unit: StockBaseUnit | null;
  first_count: boolean;
  negative_before: boolean;
  no_receipts: boolean;
  late_postings: number;
  expected: string;
  counted: string;
  difference: string;
  opening: string | null;
  receipts: string | null;
  theoretical: string | null;
  waste: string | null;
  closing: string | null;
  actual_usage: string | null;
  variance: string | null;
  variance_percent: string | null;
  variance_amount?: string | null;
}

// TODO(A3): replace with generated schema types
export interface StockCountVariance {
  count: StockCount;
  sees_money: boolean;
  rows: StockVarianceRow[];
  totals?: { shortage_amount: string; surplus_amount: string };
}

// TODO(A3): replace with generated schema types
export interface StockCountLineInput {
  ingredient_id: number;
  // null removes the line
  quantity: string | null;
  unit: StockUnitKey;
}

export interface StockCountCreateInput {
  branch_id: number;
  note?: string | null;
  // One per count the person starts, the same on every retry of it; sent as the Idempotency-Key header
  idempotency_key: string;
}

export type StockCountAction = { action: 'submit' | 'post' } | { action: 'reopen' | 'cancel'; reason: string };

// TODO(A3): replace with generated schema types (the paths are not in the spec yet, so the client is used untyped)
type RawResult = { data?: { data: unknown }; error?: unknown; response: Response };
type RawCall = (path: string, init?: object) => Promise<RawResult>;
const raw = (api: StaffApi) => api.client as unknown as { GET: RawCall; POST: RawCall; PUT: RawCall };

const COUNTS = '/v1/owner/stock/counts';
const ONE = `${COUNTS}/{uuid}`;
const at = (uuid: string) => ({ params: { path: { uuid } } });

export async function fetchStockCounts(api: StaffApi, branchId: number, cursor?: string | null): Promise<StockCountsPage> {
  const query = { branch_id: branchId, ...(cursor ? { cursor } : {}) };
  return unwrap(await raw(api).GET(COUNTS, { params: { query } }))!.data as StockCountsPage;
}

export async function createStockCount(api: StaffApi, { idempotency_key, ...body }: StockCountCreateInput): Promise<{ count: StockCount; replayed?: boolean }> {
  return unwrap(await raw(api).POST(COUNTS, { body, ...withIdempotency(idempotency_key) }))!.data as { count: StockCount; replayed?: boolean };
}

export async function fetchStockCount(api: StaffApi, uuid: string): Promise<StockCountDetail> {
  return unwrap(await raw(api).GET(ONE, at(uuid)))!.data as StockCountDetail;
}

export async function saveStockCountLines(api: StaffApi, uuid: string, lines: StockCountLineInput[]): Promise<void> {
  unwrap(await raw(api).PUT(`${ONE}/lines`, { ...at(uuid), body: { lines } }));
}

export async function runStockCountAction(api: StaffApi, uuid: string, input: StockCountAction): Promise<void> {
  const { action, ...body } = input;
  unwrap(await raw(api).POST(`${ONE}/${action}`, { ...at(uuid), ...('reason' in body ? { body } : {}) }));
}

export async function fetchStockCountReview(api: StaffApi, uuid: string): Promise<StockCountReview> {
  return unwrap(await raw(api).GET(`${ONE}/review`, at(uuid)))!.data as StockCountReview;
}

export async function fetchStockCountVariance(api: StaffApi, uuid: string): Promise<StockCountVariance> {
  return unwrap(await raw(api).GET(`${ONE}/variance`, at(uuid)))!.data as StockCountVariance;
}

// The uuid of the branch's open count, from a 409 `count_open`; null for any other error
export function getOpenCountUuid(err: unknown): string | null {
  if (!isStaffApiError(err) || err.status !== 409 || err.reason !== 'count_open') return null;
  const data = (err.body as { data?: { uuid?: string; count_uuid?: string } }).data;
  return data?.uuid ?? data?.count_uuid ?? null;
}

export const isOwnCountError = (err: unknown): boolean => isStaffApiError(err) && err.status === 403 && err.reason === 'own_count';
