import { unwrap, type StaffApi } from '@rizqim/staff';
import type { CostingMenuData } from '../types/owner';

// A1 "Tannarx kartasi", read only. The request goes through the staff API (the same token and 401 handling), but the
// path and the types are typed by hand until the spec has the costing endpoints.
// TODO(A1): switch to generated schema
interface UntypedClient {
  GET(path: string, init: { params: { query: object } }): Promise<{ data?: unknown; error?: unknown; response: Response }>;
}

// The server does the choosing and the ordering: `rows` are the loss-making dishes, the biggest loss first, while
// `summary` always counts the whole store.
export async function fetchCostingLosses(api: StaffApi): Promise<CostingMenuData> {
  const client = api.client as unknown as UntypedClient;
  const result = await client.GET('/v1/owner/costing/menu', { params: { query: { status: 'loss', sort: 'margin', direction: 'asc' } } });
  return (unwrap(result) as { data: CostingMenuData }).data;
}
