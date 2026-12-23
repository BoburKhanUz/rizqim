import type { Schema } from '@rizqim/api-client';
import type { StaffApi } from './client';
import { isStaffApiError, unwrap } from './errors';
import { withIdempotency } from './idempotency';
import { fetchStockBalances, type StockBaseUnit } from './stock';
import type { JsonRequest, OkData } from './types';

// A2 "Ombor" stock-in (/owner/stock/receipts, /owner/stock/purchases). A receipt is what was bought and what was paid for
// each line; the server converts units, computes prices and keeps the ledger. Stock-in and void need stock.manage; the
// so'm fields are sent only to someone who may see costs (they are absent for everyone else). Nothing is edited: a wrong
// receipt is voided and typed again.

// The shapes are the spec's; only its plain strings are narrowed to the values the server sends.
type Narrow<T, N> = Omit<T, keyof N> & N;

export type StockUnitKey = Schema<'RecipeUnit'>;

type ShownReceipt = OkData<'stockReceipt.show'>;

// quantity: in the base unit. amount and unit_cost: only with a cost permission
export type StockReceiptLine = Narrow<ShownReceipt['lines'][number], { base_unit: StockBaseUnit | null }>;

// cash_movement_uuid: the bozorlik expense it was entered from
export type StockReceipt = Narrow<ShownReceipt, { lines: StockReceiptLine[] }>;

export type StockReceiptsPage = Narrow<OkData<'stockReceipt.index'>, { receipts: StockReceipt[] }>;

// replayed: the key was already used, this is the first receipt and nothing was written
export type StockReceiptSaved = Narrow<OkData<'stockReceipt.store', 201>, { receipt: StockReceipt }>;
// already: it had been voided before, nothing was written
export type StockReceiptVoided = Narrow<OkData<'stockReceipt.void'>, { receipt: StockReceipt }>;

// uuid: the shift's cash movement. received: something was already received for it. suggested_ingredient_id: the
// ingredient last received under such an expense. amount, received_amount, remaining_amount (the expense less its live
// receipts, may be below zero): only with a cost permission
export type StockPurchase = Narrow<
  OkData<'stockReceipt.purchases'>['purchases'][number],
  { category: 'bazaar' | 'meat' | 'bread' | 'other' }
>;

type StoreBody = JsonRequest<'stockReceipt.store'>;

export type StockReceiptInput = Narrow<
  StoreBody,
  {
    branch_id: number;
    // One per stock-in the person makes, the same on every retry of it; sent as the Idempotency-Key header
    idempotency_key: string;
    cash_movement_uuid?: string;
    // Set after the person confirms a 422 `price_jump`
    confirm?: boolean;
    lines: Array<Narrow<StoreBody['lines'][number], { amount?: string }>>;
  }
>;

// A line of a 422 `price_jump` (`data.lines`; the spec does not describe refusals). index: the line's place in what was
// sent; the prices (per base unit) only with a cost permission
export interface StockPriceJumpLine {
  index: number;
  ingredient_id: number;
  name: string;
  current_price?: string;
  new_price?: string;
}

// The named lines of a `price_jump` refusal; null for any other error
export function getPriceJumpLines(err: unknown): StockPriceJumpLine[] | null {
  if (!isStaffApiError(err) || err.status !== 422 || err.reason !== 'price_jump') return null;
  return (err.body as { data?: { lines?: StockPriceJumpLine[] } }).data?.lines ?? [];
}

// No answer, a timeout or a server error: the stock-in may or may not have been written. A 4xx is a definite refusal
export function isUnknownOutcome(err: unknown): boolean {
  return !isStaffApiError(err) || err.status === 408 || err.status < 400 || err.status >= 500;
}

// What the form's picker needs
export interface StockIngredient {
  id: number;
  name: string;
  base_unit: StockBaseUnit;
}

export async function fetchStockReceipts(api: StaffApi, branchId: number, cursor?: string | null): Promise<StockReceiptsPage> {
  const query = { branch_id: branchId, ...(cursor ? { cursor } : {}) };
  return unwrap(await api.client.GET('/v1/owner/stock/receipts', { params: { query } })).data as StockReceiptsPage;
}

export async function createStockReceipt(api: StaffApi, input: StockReceiptInput): Promise<StockReceiptSaved> {
  const { idempotency_key, ...body } = input;
  return unwrap(await api.client.POST('/v1/owner/stock/receipts', { body, ...withIdempotency(idempotency_key) })).data as StockReceiptSaved;
}

export async function voidStockReceipt(api: StaffApi, uuid: string, reason: string): Promise<StockReceiptVoided> {
  return unwrap(await api.client.POST('/v1/owner/stock/receipts/{uuid}/void', { params: { path: { uuid } }, body: { reason } })).data as StockReceiptVoided;
}

// sees_money false: this person is sent no so'm field
export type StockPurchases = Narrow<OkData<'stockReceipt.purchases'>, { purchases: StockPurchase[] }>;

export async function fetchStockPurchases(api: StaffApi, query: { branch_id: number; from: string; to: string }): Promise<StockPurchases> {
  return unwrap(await api.client.GET('/v1/owner/stock/purchases', { params: { query } })).data as StockPurchases;
}

// The picker of the form: the branch's balances list every active raw ingredient with a base unit, to any stock reader
// (the costing list is closed to a person without a cost permission)
export async function fetchStockIngredients(api: StaffApi, branchId: number): Promise<StockIngredient[]> {
  const balances = await fetchStockBalances(api, branchId);
  return balances.flatMap((row) => (row.base_unit && !row.archived ? [{ id: row.ingredient_id, name: row.name, base_unit: row.base_unit }] : []));
}
