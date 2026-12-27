import type { StaffApi } from './client';
import { unwrap } from './errors';
import type { OkData } from './types';

// "Sinxronlash xatolari" (GET /pos/sync/errors, orders.view; docs/API.md): the operations a till took offline that the
// server rejected or applied with a difference and nobody has settled yet. The panel only reads them; they are settled
// at the till. Newest first, 50 per page; a branch-bound manager gets their own branch whatever is asked.
export interface TillSyncErrorsQuery {
  branch_id?: number;
  page?: number;
}

export type TillSyncErrorPage = OkData<'posSync.errors'>;
export type TillSyncError = TillSyncErrorPage['errors'][number];
export type TillSyncPayment = TillSyncError['unallocated_payments'][number];

export async function fetchTillSyncErrors(api: StaffApi, query: TillSyncErrorsQuery = {}): Promise<TillSyncErrorPage> {
  const body = unwrap(await api.client.GET('/v1/pos/sync/errors', { params: { query } }));
  return body.data;
}
