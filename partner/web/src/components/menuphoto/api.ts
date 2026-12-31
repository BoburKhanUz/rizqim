import { getApiErrorStatus, isStaffApiError, newIdempotencyKey, unwrap, withIdempotency, type StaffApi } from '@rizqim/staff';

// Entering a menu from photos: the store's import and what is done with it. Called through the generated client's untyped
// door and read into the types below, so these screens do not wait for the spec to be regenerated.

export type PhotoStatus = 'reading' | 'done' | 'failed';
export type ImportStatus = 'reading' | 'ready' | 'failed' | 'applied' | 'discarded';
export type Unit = 'piece' | 'kg';

export interface ImportPhoto {
  n: number;
  status: PhotoStatus;
  // unreadable: no menu can be read on it; unavailable: the reading itself did not work, the photo may be fine
  reason: 'unreadable' | 'unavailable' | null;
  dishes: number;
  width: number;
  height: number;
}

// A part of the photo, 0..1 of its width and height
export interface Box {
  x: number;
  y: number;
  w: number;
  h: number;
}

export interface ItemVariant {
  name: string | null;
  unit: Unit;
  // Whole so'm; null: the person has to say it (`reason`), `options` is what was seen on the paper
  price: number | null;
  reason: 'unreadable' | 'corrected' | 'zeros' | null;
  options: number[];
}

export interface ImportItem {
  key: string;
  photo: number;
  box: Box | null;
  name: string;
  heading: string | null;
  category_id: number | null;
  variants: ItemVariant[];
  // The dish is on the menu already; the variant and the price only when one stands against one
  existing: { product_id: number; variant_id: number | null; price: number | null } | null;
}

export interface ApplyResult {
  created: number;
  repriced: number;
}

export interface MenuImport {
  id: number;
  status: ImportStatus;
  created_at: string;
  photos: ImportPhoto[];
  items: ImportItem[];
  result: ApplyResult | null;
}

export interface ApplyBody {
  items: Array<{ key: string; name: string; category_id: number; variants: Array<{ name: string | null; unit: Unit; price: number }> }>;
  prices: Array<{ variant_id: number; price: number; was: number }>;
}

interface Init {
  params?: { path?: Record<string, string | number> };
  body?: unknown;
  bodySerializer?: (body: unknown) => unknown;
  headers?: Record<string, string>;
  parseAs?: 'blob';
}
type Call = (path: string, init?: Init) => Promise<{ data?: unknown; error?: unknown; response: Response }>;

const door = (api: StaffApi) => api.client as unknown as Record<'GET' | 'POST' | 'DELETE', Call>;
const data = async <T>(answer: ReturnType<Call>): Promise<T> => (unwrap(await answer) as { data: T }).data;
const multipart = (form: FormData) => ({ body: form, bodySerializer: (body: unknown) => body });

const ONE = '/v1/owner/menu-imports/{id}';
const PHOTO = `${ONE}/photos/{n}`;

export async function fetchMenuPhotoOn(api: StaffApi): Promise<boolean> {
  const { features } = await data<{ features: Record<string, boolean> }>(door(api).GET('/v1/features'));
  return features.menu_photo === true;
}

export const fetchOpenImport = (api: StaffApi) => data<MenuImport | null>(door(api).GET('/v1/owner/menu-imports/open'));

// null: there is no such import (any more)
export async function fetchImport(api: StaffApi, id: number): Promise<MenuImport | null> {
  try {
    return await data<MenuImport>(door(api).GET(ONE, { params: { path: { id } } }));
  } catch (error) {
    if (getApiErrorStatus(error) === 404) return null;
    throw error;
  }
}

export function createImport(api: StaffApi, photos: readonly Blob[], key: string = newIdempotencyKey()): Promise<MenuImport> {
  const form = new FormData();
  photos.forEach((photo, index) => form.append('photos[]', photo, `${index + 1}.jpg`));
  return data(door(api).POST('/v1/owner/menu-imports', { ...multipart(form), ...withIdempotency(key) }));
}

export async function fetchPhoto(api: StaffApi, id: number, n: number): Promise<Blob> {
  return unwrap(await door(api).GET(PHOTO, { params: { path: { id, n } }, parseAs: 'blob' })) as Blob;
}

export async function replacePhoto(api: StaffApi, id: number, n: number, photo: Blob): Promise<void> {
  const form = new FormData();
  form.append('photo', photo, `${n}.jpg`);
  unwrap(await door(api).POST(PHOTO, { params: { path: { id, n } }, ...multipart(form) }));
}

export async function removePhoto(api: StaffApi, id: number, n: number): Promise<void> {
  unwrap(await door(api).DELETE(PHOTO, { params: { path: { id, n } } }));
}

export const applyImport = (api: StaffApi, id: number, body: ApplyBody, key: string) =>
  data<ApplyResult>(door(api).POST(`${ONE}/apply`, { params: { path: { id } }, body, ...withIdempotency(key) }));

export async function discardImport(api: StaffApi, id: number): Promise<void> {
  try {
    unwrap(await door(api).DELETE(ONE, { params: { path: { id } } }));
  } catch (error) {
    // Gone already, which is what was wanted
    const status = getApiErrorStatus(error);
    if (status !== 404 && !(status === 409 && isStaffApiError(error) && error.reason === 'menu_import_closed')) throw error;
  }
}
