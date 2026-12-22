import { unwrap, type OkData, type StaffApi } from '@rizqim/staff';

// A1 "Tannarx kartasi", read only. The request goes through the staff API (the same token and 401 handling).
// Only what the owner's card shows. Money is a decimal string and the percent a one-decimal string, both computed by
// the server; null is "not computed", never 0.
type CostingMenuAnswer = OkData<'costingMenu.index'>;

export type CostingSummary = CostingMenuAnswer['summary']; // counts rows: one per variant on sale

export type CostingLossRow = Pick<CostingMenuAnswer['rows'][number], 'product_name' | 'variant_id' | 'variant_name' | 'price' | 'unit_cost' | 'margin'>;

export interface CostingMenuData {
  rows: CostingLossRow[];
  summary: CostingSummary;
}

// The server does the choosing and the ordering: `rows` are the loss-making dishes, the biggest loss first, while
// `summary` always counts the whole store.
export async function fetchCostingLosses(api: StaffApi): Promise<CostingMenuData> {
  const result = await api.client.GET('/v1/owner/costing/menu', { params: { query: { status: 'loss', sort: 'margin', direction: 'asc' } } });
  return unwrap(result).data;
}
