import type { QueryClient } from '@tanstack/react-query';
import type { StaffApi } from '@rizqim/staff';

// What the features that read photos have in common: an import is a few photos that are read one by one by the server, checked by
// a person and applied once. The menu (components/menuphoto) and the store room (components/stockphoto) are the two kinds.

// `reason`: unreadable: nothing can be read on it; unavailable: the reading itself did not work, the photo may be fine
export interface ImportPhoto {
  n: number;
  status: 'reading' | 'done' | 'failed';
  reason: 'unreadable' | 'unavailable' | null;
  width: number;
  height: number;
}

export interface PhotoImport {
  id: number;
  status: 'reading' | 'ready' | 'failed' | 'applied' | 'discarded';
  photos: ImportPhoto[];
}

// A part of the photo, 0..1 of its width and height
export interface Box {
  x: number;
  y: number;
  w: number;
  h: number;
}

// A line of the paper: the photo it is on and its place there, when it is known
export interface PhotoLine {
  photo: number;
  box: Box | null;
}

export interface PhotoKind<Import extends PhotoImport = PhotoImport> {
  // The texts of its own have these keys: `mph_back`, `sph_back`
  words: 'mph' | 'sph';
  // The page it belongs to
  home: string;
  // How many photos one import may have
  max: number;
  // The refusal of the day's limit, which is said in the server's own words
  limit: string;
  // The first part of its keys in the query cache, and whose open import it is (a store has one, or each branch)
  root: string;
  scope: number | null;
  // How many dishes or lines a photo gave
  found: (photo: Import['photos'][number]) => number;
  fetchOpen: (api: StaffApi) => Promise<Import | null>;
  // null: there is no such import (any more)
  fetchOne: (api: StaffApi, id: number) => Promise<Import | null>;
  create: (api: StaffApi, photos: readonly Blob[], key: string) => Promise<Import>;
  fetchPhoto: (api: StaffApi, id: number, n: number) => Promise<Blob>;
  replacePhoto: (api: StaffApi, id: number, n: number, photo: Blob) => Promise<void>;
  removePhoto: (api: StaffApi, id: number, n: number) => Promise<void>;
  // false: it was applied meanwhile, there is nothing left to throw away
  discard: (api: StaffApi, id: number) => Promise<boolean>;
  // What the last import did changed these pages
  changed: (queryClient: QueryClient) => void;
}

export const photoKeys = {
  open: ({ root, scope }: Pick<PhotoKind, 'root' | 'scope'>) => [root, 'open', scope] as const,
  one: ({ root }: Pick<PhotoKind, 'root'>, id: number) => [root, 'import', id] as const,
  photo: ({ root }: Pick<PhotoKind, 'root'>, id: number, n: number) => [root, 'import', id, 'photo', n] as const,
  // A small copy of it, for a list
  preview: ({ root }: Pick<PhotoKind, 'root'>, id: number, n: number) => [root, 'import', id, 'preview', n] as const,
  // What the last import did, for its page to say once
  done: ({ root }: Pick<PhotoKind, 'root'>) => [root, 'done'] as const,
};

export type Step = 'choose' | 'reading' | 'failed' | 'check' | 'closed';

export function stepOf(current: PhotoImport | null): Step {
  if (!current) return 'choose';
  if (current.status === 'reading') return 'reading';
  if (current.status === 'applied' || current.status === 'discarded') return 'closed';
  return current.status === 'failed' || current.photos.some((photo) => photo.status === 'failed') ? 'failed' : 'check';
}
