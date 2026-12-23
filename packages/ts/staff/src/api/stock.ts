import type { Schema } from '@rizqim/api-client';
import type { StaffApi } from './client';
import { unwrap } from './errors';
import type { OkData } from './types';

// A2 "Ombor" (/owner/stock/*): the balance of each ingredient in a branch and the movements behind it. Quantities and
// money are decimal strings computed by the server; nothing is calculated here. Reading needs stock.view or
// stock.manage; the so'm fields are sent only to someone who may see costs (they are absent for everyone else).

// The shapes are the spec's; only its plain strings are narrowed to the values the server sends.
type Narrow<T, N> = Omit<T, keyof N> & N;

export type StockBaseUnit = Schema<'MenuUnit'>;

export type StockMovementKindKey = Schema<'StockMovementKind'>;
export const STOCK_MOVEMENT_KINDS: readonly StockMovementKindKey[] = ['in', 'sale', 'batch_open', 'return', 'adjust', 'waste'];

// count and writeoff: A3 (nazorat)
export type StockSourceType = 'order_item' | 'menu_batch' | 'receipt' | 'count' | 'writeoff';

type BalancesData = OkData<'stock.balances'>;
type MovementsData = OkData<'stock.movements'>;

// quantity: in the base unit, may be negative. moved false: the branch's ledger never held it. avg_cost and value: only
// with a cost permission (null: no price yet).
export type StockBalance = Narrow<BalancesData['balances'][number], { base_unit: StockBaseUnit | null }>;

// sees_money false: this person is sent no so'm field
// low_count (the answer's meta): how many ingredients are at or below their threshold
export type StockBalances = Narrow<BalancesData, { balances: StockBalance[] }> & { low_count: number };

// quantity is signed. occurred_at: the sale, the batch's start, the receipt; posted_at: when it was written to the
// ledger (the order of the list and what `from` / `to` filter by). source_label: the server's words for the source
export type StockMovementRow = Narrow<
  MovementsData['movements'][number],
  { base_unit: StockBaseUnit | null; kind: StockMovementKindKey; source_type: StockSourceType }
>;

export type StockMovementsPage = Narrow<MovementsData, { movements: StockMovementRow[] }>;

export interface StockMovementsQuery {
  branch_id: number;
  ingredient_id?: number;
  kind?: StockMovementKindKey;
  from?: string;
  to?: string;
  cursor?: string;
  per_page?: number;
}

// The balances with what the server says about money (the balance page)
export async function fetchStockBalancePage(api: StaffApi, branchId: number): Promise<StockBalances> {
  const answer = unwrap(await api.client.GET('/v1/owner/stock/balances', { params: { query: { branch_id: branchId } } }));
  return { ...(answer.data as Omit<StockBalances, 'low_count'>), low_count: answer.meta.low_count };
}

// Only the rows (the pickers)
export async function fetchStockBalances(api: StaffApi, branchId: number): Promise<StockBalance[]> {
  return (await fetchStockBalancePage(api, branchId)).balances;
}

export async function fetchStockMovements(api: StaffApi, query: StockMovementsQuery): Promise<StockMovementsPage> {
  return unwrap(await api.client.GET('/v1/owner/stock/movements', { params: { query } })).data as StockMovementsPage;
}
