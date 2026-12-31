import type { operations } from '@rizqim/api-client';
import { getApiErrorStatus, isStaffApiError, newIdempotencyKey, unwrap, withIdempotency, type StaffApi } from '@rizqim/staff';

// Entering a menu from photos: the store's import and what is done with it. The shapes are the generated client's.

type Answer<Name extends 'menuImport.show' | 'menuImport.apply'> = operations[Name]['responses'][200]['content']['application/json']['data'];

export type MenuImport = Answer<'menuImport.show'>;
// `reason`: unreadable: no menu can be read on it; unavailable: the reading itself did not work, the photo may be fine
export type ImportPhoto = MenuImport['photos'][number];
// `existing`: the dish is on the menu already; the variant and the price only when one stands against one
export type ImportItem = MenuImport['items'][number];
// A part of the photo, 0..1 of its width and height
export type Box = NonNullable<ImportItem['box']>;
// `price`: whole so'm; null: the person has to say it (`reason`), `options` is what was seen on the paper
export type ItemVariant = ImportItem['variants'][number];
export type Unit = ItemVariant['unit'];
// What an import put on the menu
export type ApplyResult = NonNullable<MenuImport['result']>;
export type ApplyBody = operations['menuImport.apply']['requestBody']['content']['application/json'];

// A form goes out as it is: the generated type of a file is a string
const multipart = (form: FormData) => ({ body: form as never, bodySerializer: (body: unknown) => body as FormData });

const ONE = '/v1/owner/menu-imports/{id}';
const PHOTO = `${ONE}/photos/{n}` as const;

export async function fetchMenuPhotoOn(api: StaffApi): Promise<boolean> {
  return unwrap(await api.client.GET('/v1/features')).data.features?.menu_photo === true;
}

export const fetchOpenImport = async (api: StaffApi): Promise<MenuImport | null> => unwrap(await api.client.GET('/v1/owner/menu-imports/open')).data;

// null: there is no such import (any more)
export async function fetchImport(api: StaffApi, id: number): Promise<MenuImport | null> {
  try {
    return unwrap(await api.client.GET(ONE, { params: { path: { id } } })).data;
  } catch (error) {
    if (getApiErrorStatus(error) === 404) return null;
    throw error;
  }
}

export async function createImport(api: StaffApi, photos: readonly Blob[], key: string = newIdempotencyKey()): Promise<MenuImport> {
  const form = new FormData();
  photos.forEach((photo, index) => form.append('photos[]', photo, `${index + 1}.jpg`));
  return unwrap(await api.client.POST('/v1/owner/menu-imports', { ...multipart(form), ...withIdempotency(key) })).data;
}

export async function fetchPhoto(api: StaffApi, id: number, n: number): Promise<Blob> {
  return unwrap(await api.client.GET(PHOTO, { params: { path: { id, n } }, parseAs: 'blob' }));
}

export async function replacePhoto(api: StaffApi, id: number, n: number, photo: Blob): Promise<void> {
  const form = new FormData();
  form.append('photo', photo, `${n}.jpg`);
  unwrap(await api.client.POST(PHOTO, { params: { path: { id, n } }, ...multipart(form) }));
}

export async function removePhoto(api: StaffApi, id: number, n: number): Promise<void> {
  unwrap(await api.client.DELETE(PHOTO, { params: { path: { id, n } } }));
}

// `already`: the import had been applied before this request came
export async function applyImport(api: StaffApi, id: number, body: ApplyBody, key: string): Promise<Answer<'menuImport.apply'>> {
  return unwrap(await api.client.POST(`${ONE}/apply`, { params: { path: { id } }, body, ...withIdempotency(key) })).data;
}

// Thrown away, or gone already: true. false: its dishes are on the menu, there is nothing left to throw away.
export async function discardImport(api: StaffApi, id: number): Promise<boolean> {
  try {
    unwrap(await api.client.DELETE(ONE, { params: { path: { id } } }));
  } catch (error) {
    if (isStaffApiError(error) && error.reason === 'menu_import_closed') return false;
    if (getApiErrorStatus(error) !== 404) throw error;
  }
  return true;
}
