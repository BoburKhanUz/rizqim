import type { StaffApi } from './client';
import { unwrap } from './errors';

// A2 "Ombor" (/owner/stock/*): the balance of each ingredient in a branch and the movements behind it. Quantities and
// money are decimal strings computed by the server; nothing is calculated here. Reading needs stock.view or
// stock.manage; the so'm fields are sent only to someone who may see costs (they are absent for everyone else).

// TODO(A2): switch to generated schema (every type and call below is hand-written)
export type StockBaseUnit = 'kg' | 'l' | 'piece';

export type StockMovementKindKey = 'in' | 'sale' | 'batch_open' | 'return' | 'adjust' | 'waste';
export const STOCK_MOVEMENT_KINDS: readonly StockMovementKindKey[] = ['in', 'sale', 'batch_open', 'return', 'adjust', 'waste'];

export interface StockBalance {
  ingredient_id: number;
  name: string;
  base_unit: StockBaseUnit | null;
  // In the base unit, may be negative
  quantity: string;
  negative: boolean;
  // false: the branch's ledger never held it (quantity 0)
  moved: boolean;
  archived: boolean;
  last_in_at: string | null;
  last_movement_at: string | null;
  // Only with a cost permission; null: no price yet
  avg_cost?: string | null;
  value?: string | null;
}

export type StockSourceType = 'order_item' | 'menu_batch' | 'receipt';

export interface StockMovementRow {
  id: number;
  ingredient_id: number;
  ingredient_name: string | null;
  base_unit: StockBaseUnit | null;
  kind: StockMovementKindKey;
  // Signed
  quantity: string;
  quantity_after: string;
  // The sale, the batch's start, the receipt
  occurred_at: string;
  // When it was written to the ledger: the order of the list and what `from` / `to` filter by
  posted_at: string;
  source_type: StockSourceType;
  source_id: number;
  source_uuid: string | null;
  // The server's words for the source ("#E101 · Osh", "Qozon: Osh", "Kirim")
  source_label: string | null;
  created_by_name: string | null;
  note: string | null;
  unit_cost?: string | null;
  amount?: string | null;
  avg_cost_after?: string | null;
}

export interface StockMovementsQuery {
  branch_id: number;
  ingredient_id?: number;
  kind?: StockMovementKindKey;
  from?: string;
  to?: string;
  cursor?: string;
  per_page?: number;
}

export interface StockBalances {
  // false: this person is sent no so'm field
  sees_money: boolean;
  balances: StockBalance[];
}

export interface StockMovementsPage {
  sees_money: boolean;
  movements: StockMovementRow[];
  next_cursor: string | null;
}

type Envelope<T> = { success: boolean; data: T };
type AnyGet = (path: string, init: { params: { query: object } }) => Promise<{ data?: unknown; error?: unknown; response: Response }>;

// The paths are not in the generated spec yet
async function get<T>(api: StaffApi, path: string, query: object): Promise<Envelope<T>> {
  const call = api.client.GET as unknown as AnyGet;
  return unwrap(await call(path, { params: { query } })) as Envelope<T>;
}

// The balances with what the server says about money (the balance page)
export async function fetchStockBalancePage(api: StaffApi, branchId: number): Promise<StockBalances> {
  return (await get<StockBalances>(api, '/v1/owner/stock/balances', { branch_id: branchId })).data;
}

// Only the rows (the pickers)
export async function fetchStockBalances(api: StaffApi, branchId: number): Promise<StockBalance[]> {
  return (await fetchStockBalancePage(api, branchId)).balances;
}

export async function fetchStockMovements(api: StaffApi, query: StockMovementsQuery): Promise<StockMovementsPage> {
  return (await get<StockMovementsPage>(api, '/v1/owner/stock/movements', query)).data;
}
