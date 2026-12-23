import type { StaffApi } from './client';
import { unwrap } from './errors';
import { fetchStockBalances, type StockBaseUnit } from './stock';

// A2 "Ombor" stock-in (/owner/stock/receipts, /owner/stock/purchases). A receipt is what was bought and what was paid for
// each line; the server converts units, computes prices and keeps the ledger. Stock-in and void need stock.manage; the
// so'm fields are sent only to someone who may see costs (they are absent for everyone else). Nothing is edited: a wrong
// receipt is voided and typed again.

// TODO(A2): switch to generated schema (every type and call below is hand-written)
export type StockUnitKey = 'g' | 'kg' | 'ml' | 'l' | 'piece';

export interface StockReceiptLine {
  ingredient_id: number;
  name: string;
  // In the base unit
  quantity: string;
  base_unit: StockBaseUnit | null;
  amount?: string | null;
}

export interface StockReceipt {
  uuid: string;
  branch_id: number;
  received_at: string;
  created_by_name?: string | null;
  note: string | null;
  total_amount?: string | null;
  // The bozorlik expense it was entered from
  cash_movement_uuid?: string | null;
  voided_at: string | null;
  void_reason?: string | null;
  lines: StockReceiptLine[];
}

export interface StockPurchase {
  // The shift's cash movement
  uuid: string;
  category: 'bazaar' | 'meat' | 'bread' | 'other';
  note: string | null;
  created_at: string;
  user_name: string | null;
  // Something was already received for it
  received: boolean;
  // The category hint: the ingredient last received under such an expense
  suggested_ingredient_id: number | null;
  amount?: string;
  // Sum of its live receipts, and the expense less that (may be below zero)
  received_amount?: string;
  remaining_amount?: string;
}

export interface StockReceiptInput {
  branch_id: number;
  // One per stock-in the person makes, the same on every retry of it
  idempotency_key: string;
  note?: string | null;
  cash_movement_uuid?: string;
  lines: Array<{ ingredient_id: number; quantity: string; unit: StockUnitKey; amount?: string }>;
  // Set after the person confirms a 422 `price_jump`
  confirm?: boolean;
}

// What the form's picker needs
export interface StockIngredient {
  id: number;
  name: string;
  base_unit: StockBaseUnit;
}

export interface StockReceiptsPage {
  receipts: StockReceipt[];
  next_cursor: string | null;
}

type Envelope<T> = { success: boolean; data: T; meta?: { next_cursor?: string | null } };
type AnyCall = (path: string, init: object) => Promise<{ data?: unknown; error?: unknown; response: Response }>;

// The paths are not in the generated spec yet
async function call<T>(api: StaffApi, method: 'GET' | 'POST', path: string, init: object): Promise<Envelope<T>> {
  const run = api.client[method] as unknown as AnyCall;
  return unwrap(await run(path, init)) as Envelope<T>;
}

export async function fetchStockReceipts(api: StaffApi, branchId: number, cursor?: string | null): Promise<StockReceiptsPage> {
  const query = { branch_id: branchId, ...(cursor ? { cursor } : {}) };
  const body = await call<{ receipts: StockReceipt[] }>(api, 'GET', '/v1/owner/stock/receipts', { params: { query } });
  return { receipts: body.data.receipts, next_cursor: body.meta?.next_cursor ?? null };
}

export async function createStockReceipt(api: StaffApi, input: StockReceiptInput): Promise<void> {
  await call(api, 'POST', '/v1/owner/stock/receipts', { body: input });
}

export async function voidStockReceipt(api: StaffApi, uuid: string, reason: string): Promise<void> {
  await call(api, 'POST', '/v1/owner/stock/receipts/{uuid}/void', { params: { path: { uuid } }, body: { reason } });
}

export async function fetchStockPurchases(api: StaffApi, query: { branch_id: number; from: string; to: string }): Promise<StockPurchase[]> {
  return (await call<{ purchases: StockPurchase[] }>(api, 'GET', '/v1/owner/stock/purchases', { params: { query } })).data.purchases;
}

// The picker of the form: the branch's balances list every active raw ingredient with a base unit, to any stock reader
// (the costing list is closed to a person without a cost permission)
export async function fetchStockIngredients(api: StaffApi, branchId: number): Promise<StockIngredient[]> {
  const balances: Array<Awaited<ReturnType<typeof fetchStockBalances>>[number] & { archived?: boolean }> = await fetchStockBalances(api, branchId);
  return balances.flatMap((row) => (row.base_unit && !row.archived ? [{ id: row.ingredient_id, name: row.name, base_unit: row.base_unit }] : []));
}
