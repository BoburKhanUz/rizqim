import { costingKeys, stockKeys, unwrap, withIdempotency, type StaffApi } from '@rizqim/staff';
import type { PhotoKind } from '../photo/kind';
import { gone, multipart, orNull, photoForm, photosForm } from '../photo/requests';
import type { ApplyAnswer, ApplyBody, StockImport } from './api';
import { tie } from './draft';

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
  create: async (api, photos, key) => {
    const opened = unwrap(await api.client.POST('/v1/owner/stock/imports', { ...multipart(photosForm(photos, { ...(branchId !== null && { branch_id: String(branchId) }), ...(expense && { cash_movement_uuid: expense }) })), ...withIdempotency(key) })).data;
    if (expense) tie(opened.id, expense);
    return opened;
  },
  fetchPhoto: async (api, id, n) => unwrap(await api.client.GET(PHOTO, { params: { path: { id, n } }, parseAs: 'blob' })),
  replacePhoto: async (api, id, n, photo) => void unwrap(await api.client.POST(PHOTO, { params: { path: { id, n } }, ...multipart(photoForm(photo, n)) })),
  removePhoto: async (api, id, n) => void unwrap(await api.client.DELETE(PHOTO, { params: { path: { id, n } } })),
  discard: (api, id) => gone(api.client.DELETE(ONE, { params: { path: { id } } }).then(unwrap)),
  changed: (queryClient) => {
    void queryClient.invalidateQueries({ queryKey: stockKeys.all });
    void queryClient.invalidateQueries({ queryKey: costingKeys.all });
  },
});

export const applyImport = async (api: StaffApi, id: number, body: ApplyBody, key: string): Promise<ApplyAnswer> =>
  unwrap(await api.client.POST(`${ONE}/apply`, { params: { path: { id } }, body, ...withIdempotency(key) })).data;

// Where the photos of a branch, or of an expense of it, are taken
export const photoHref = (branchId: number, expense?: string): string => `${RECEIPTS}/photo?branch=${branchId}${expense ? `&expense=${encodeURIComponent(expense)}` : ''}`;
