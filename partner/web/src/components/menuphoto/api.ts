import type { operations } from '@rizqim/api-client';
import { staffKeys, unwrap, withIdempotency, type StaffApi } from '@rizqim/staff';
import type { PhotoKind } from '../photo/kind';
import { gone, multipart, orNull, photoForm, photosForm } from '../photo/requests';

// Entering a menu from photos: the store's import and what is done with it. The shapes are the generated client's.

type Answer<Name extends 'menuImport.show' | 'menuImport.apply'> = operations[Name]['responses'][200]['content']['application/json']['data'];

export type MenuImport = Answer<'menuImport.show'>;
// `existing`: the dish is on the menu already; the variant and the price only when one stands against one
export type ImportItem = MenuImport['items'][number];
// `price`: whole so'm; null: the person has to say it (`reason`), `options` is what was seen on the paper
export type ItemVariant = ImportItem['variants'][number];
export type Unit = ItemVariant['unit'];
// What an import put on the menu
export type ApplyResult = NonNullable<MenuImport['result']>;
export type ApplyBody = operations['menuImport.apply']['requestBody']['content']['application/json'];

const ONE = '/v1/owner/menu-imports/{id}';
const PHOTO = `${ONE}/photos/{n}` as const;

// A store has one open import, whatever the branch
export const MENU_PHOTO: PhotoKind<MenuImport> = {
  words: 'mph',
  home: '/menu',
  max: 8,
  limit: 'menu_photo_limit',
  root: 'menu-photo',
  scope: null,
  found: (photo) => photo.dishes,
  fetchOpen: async (api) => unwrap(await api.client.GET('/v1/owner/menu-imports/open')).data,
  fetchOne: (api, id) => orNull(api.client.GET(ONE, { params: { path: { id } } }).then((answer) => unwrap(answer).data)),
  create: async (api, photos, key) => unwrap(await api.client.POST('/v1/owner/menu-imports', { ...multipart(photosForm(photos)), ...withIdempotency(key) })).data,
  fetchPhoto: async (api, id, n) => unwrap(await api.client.GET(PHOTO, { params: { path: { id, n } }, parseAs: 'blob' })),
  replacePhoto: async (api, id, n, photo) => void unwrap(await api.client.POST(PHOTO, { params: { path: { id, n } }, ...multipart(photoForm(photo, n)) })),
  removePhoto: async (api, id, n) => void unwrap(await api.client.DELETE(PHOTO, { params: { path: { id, n } } })),
  discard: (api, id) => gone(api.client.DELETE(ONE, { params: { path: { id } } }).then(unwrap)),
  changed: (queryClient) => void queryClient.invalidateQueries({ queryKey: staffKeys.products }),
};

// `already`: the import had been applied before this request came
export async function applyImport(api: StaffApi, id: number, body: ApplyBody, key: string): Promise<Answer<'menuImport.apply'> & { already?: boolean }> {
  return unwrap(await api.client.POST(`${ONE}/apply`, { params: { path: { id } }, body, ...withIdempotency(key) })).data;
}
