import { costingKeys, stockKeys, unwrap, withIdempotency, type StaffApi } from '@rizqim/staff';
import type { PhotoKind } from '../photo/kind';
import { gone, multipart, orNull, photoForm, photosForm } from '../photo/requests';
import type { ApplyBody, ApplyResult, StockImport } from './api';

const ONE = '/v1/owner/stock/imports/{id}';
const PHOTO = `${ONE}/photos/{n}` as const;

export const STOCK_ROOT = 'stock-photo';
export const RECEIPTS = '/stock/receipts';

// The photos of one branch, which has one open import; `expense`: the money of the shift the goods were bought with.
// `home`: the page to go back to
export const stockPhoto = (branchId: number | null, expense: string | null = null, home: string = RECEIPTS): PhotoKind<StockImport> => ({
  words: 'sph',
  home,
  max: 4,
  limit: 'stock_photo_limit',
  root: STOCK_ROOT,
  scope: branchId,
  found: (photo) => photo.lines,
  fetchOpen: async (api) => unwrap(await api.client.GET('/v1/owner/stock/imports/open', { params: { query: branchId === null ? {} : { branch_id: branchId } } })).data,
  fetchOne: (api, id) => orNull(api.client.GET(ONE, { params: { path: { id } } }).then((answer) => unwrap(answer).data)),
  create: async (api, photos, key) =>
    unwrap(await api.client.POST('/v1/owner/stock/imports', { ...multipart(photosForm(photos, { ...(branchId !== null && { branch_id: String(branchId) }), ...(expense && { cash_movement_uuid: expense }) })), ...withIdempotency(key) })).data,
  fetchPhoto: async (api, id, n) => unwrap(await api.client.GET(PHOTO, { params: { path: { id, n } }, parseAs: 'blob' })),
  replacePhoto: async (api, id, n, photo) => void unwrap(await api.client.POST(PHOTO, { params: { path: { id, n } }, ...multipart(photoForm(photo, n)) })),
  removePhoto: async (api, id, n) => void unwrap(await api.client.DELETE(PHOTO, { params: { path: { id, n } } })),
  discard: (api, id) => gone(api.client.DELETE(ONE, { params: { path: { id } } }).then(unwrap)),
  changed: (queryClient) => {
    void queryClient.invalidateQueries({ queryKey: stockKeys.all });
    void queryClient.invalidateQueries({ queryKey: costingKeys.all });
  },
});

export async function applyImport(api: StaffApi, id: number, body: ApplyBody, key: string): Promise<ApplyResult> {
  // The API description leaves out what it is sent, and the number of the import
  const send = api.client.POST as unknown as (path: string, init: object) => ReturnType<typeof api.client.POST<`${typeof ONE}/apply`, never>>;
  return (unwrap(await send(`${ONE}/apply`, { params: { path: { id } }, body, ...withIdempotency(key) })) as { data: ApplyResult }).data;
}

// Where the photos of a branch, or of an expense of it, are taken
export const photoHref = (branchId: number, expense?: string): string => `${RECEIPTS}/photo?branch=${branchId}${expense ? `&expense=${encodeURIComponent(expense)}` : ''}`;
