import { costingKeys, stockKeys, unwrap, withIdempotency, type StaffApi } from '@rizqim/staff';
import type { PhotoKind } from '../photo/kind';
import { gone, multipart, orNull, photoForm, photosForm } from '../photo/requests';
import type { ApplyBody, ApplyResult, StockImport } from './api';

// The paths of the contract; the generated client does not know them yet
type Loose = Record<'GET' | 'POST' | 'DELETE', (path: string, init?: object) => Promise<never>>;
const at = (api: StaffApi) => api.client as unknown as Loose;
const answer = async <T>(request: Promise<never>): Promise<T> => (unwrap(await request) as { data: T }).data;

const ALL = '/v1/owner/stock/imports';
const ONE = `${ALL}/{id}`;
const PHOTO = `${ONE}/photos/{n}`;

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
  fetchOpen: (api) => answer(at(api).GET(`${ALL}/open`, { params: { query: branchId === null ? {} : { branch_id: branchId } } })),
  fetchOne: (api, id) => orNull(answer<StockImport>(at(api).GET(ONE, { params: { path: { id } } }))),
  create: (api, photos, key) => answer(at(api).POST(ALL, { ...multipart(photosForm(photos, { ...(branchId !== null && { branch_id: String(branchId) }), ...(expense && { cash_movement_uuid: expense }) })), ...withIdempotency(key) })),
  fetchPhoto: async (api, id, n) => unwrap(await at(api).GET(PHOTO, { params: { path: { id, n } }, parseAs: 'blob' })) as Blob,
  replacePhoto: async (api, id, n, photo) => void unwrap(await at(api).POST(PHOTO, { params: { path: { id, n } }, ...multipart(photoForm(photo, n)) })),
  removePhoto: async (api, id, n) => void unwrap(await at(api).DELETE(PHOTO, { params: { path: { id, n } } })),
  discard: (api, id) => gone(at(api).DELETE(ONE, { params: { path: { id } } }).then(unwrap), 'stock_import_closed'),
  changed: (queryClient) => {
    void queryClient.invalidateQueries({ queryKey: stockKeys.all });
    void queryClient.invalidateQueries({ queryKey: costingKeys.all });
  },
});

export const applyImport = (api: StaffApi, id: number, body: ApplyBody, key: string): Promise<ApplyResult> => answer(at(api).POST(`${ONE}/apply`, { params: { path: { id } }, body, ...withIdempotency(key) }));

// Where the photos of a branch, or of an expense of it, are taken
export const photoHref = (branchId: number, expense?: string): string => `${RECEIPTS}/photo?branch=${branchId}${expense ? `&expense=${encodeURIComponent(expense)}` : ''}`;
