'use client';

import { useCallback, useEffect, useRef, useState, useSyncExternalStore, type RefObject } from 'react';
import { useIsMutating, useMutation, useQueries, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { fetchOwnerProducts, getApiErrorStatus, staffKeys, useStaffApi } from '@rizqim/staff';
import { discardImport, fetchImport, fetchMenuPhotoOn, fetchOpenImport, fetchPhoto, type ApplyResult, type MenuImport } from './api';
import { makePreview } from './shrink';

const POLL_MS = 2500;

export const photoKeys = {
  feature: ['menu-photo', 'on'] as const,
  open: ['menu-photo', 'open'] as const,
  one: (id: number) => ['menu-photo', 'import', id] as const,
  photo: (id: number, n: number) => ['menu-photo', 'import', id, 'photo', n] as const,
  // A small copy of it, for a list
  preview: (id: number, n: number) => ['menu-photo', 'import', id, 'preview', n] as const,
  // What the last import put on the menu, for the Menu page to say once
  done: ['menu-photo', 'done'] as const,
  discard: ['menu-photo', 'discard'] as const,
};

// Whether the store may enter its menu from photos. Not known, or not to be found out: it may not, and the buttons stay away.
export function useMenuPhotoOn(canManage: boolean) {
  const api = useStaffApi();
  return useQuery({ queryKey: photoKeys.feature, queryFn: () => fetchMenuPhotoOn(api), enabled: canManage, staleTime: 5 * 60_000 });
}

// The store's open import, asked again whenever a screen that shows it opens
export function useOpenImport(enabled: boolean) {
  const api = useStaffApi();
  return useQuery({ queryKey: photoKeys.open, queryFn: () => fetchOpenImport(api), enabled, staleTime: 0, refetchOnMount: 'always' });
}

// One import; while its photos are read it is asked again every few seconds, but only with the page in sight (the query's own rule).
// Not while it is being thrown away: the step the person is at stays until that is done
export function useImport(id: number | null, start?: MenuImport | null) {
  const api = useStaffApi();
  const discarding = useIsMutating({ mutationKey: photoKeys.discard }) > 0;
  return useQuery({
    queryKey: photoKeys.one(id ?? 0),
    queryFn: () => fetchImport(api, id as number),
    enabled: id !== null && !discarding,
    initialData: start?.id === id ? start : undefined,
    refetchInterval: (query) => (query.state.data?.status === 'reading' ? POLL_MS : false),
  });
}

// The menu as it is this moment
export function useMenuNow() {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useCallback(() => queryClient.fetchQuery({ queryKey: staffKeys.products, queryFn: () => fetchOwnerProducts(api), staleTime: 0 }), [api, queryClient]);
}

// Throwing an import away. `onGone`: it is gone, whatever the page shows by then (`again`: what the caller wanted next). When somebody
// put its dishes on the menu meanwhile, the import is asked again, and the step follows from it.
export function useDiscard(id: number, onGone: (again: boolean) => void) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation<boolean, Error, boolean>({
    mutationKey: photoKeys.discard,
    onMutate: () => queryClient.cancelQueries({ queryKey: photoKeys.one(id), exact: true }),
    onSuccess: (gone, again) => {
      if (gone) onGone(again);
    },
    mutationFn: async () => {
      const gone = await discardImport(api, id);
      if (!gone) await queryClient.fetchQuery({ queryKey: photoKeys.one(id), queryFn: () => fetchImport(api, id), staleTime: 0 });
      return gone;
    },
  });
}

// The import is over: on the menu (`done`) or thrown away
export function closeImport(queryClient: QueryClient, done?: ApplyResult): void {
  queryClient.setQueryData(photoKeys.open, null);
  if (done) queryClient.setQueryData(photoKeys.done, done);
  void queryClient.invalidateQueries({ queryKey: staffKeys.products });
}

async function sameBytes(one: Blob, other: Blob): Promise<boolean> {
  if (one.size !== other.size) return false;
  const [a, b] = (await Promise.all([one.arrayBuffer(), other.arrayBuffer()])).map((bytes) => new Uint8Array(bytes)) as [Uint8Array, Uint8Array];
  return a.every((byte, index) => byte === b[index]);
}

const retry = (failures: number, error: Error) => failures < 2 && getApiErrorStatus(error) !== 404;
// What there is of each photo; `error`: why one is missing
const together = (results: Array<{ data?: Blob; error: Error | null }>) => ({ data: results.map((result) => result.data), error: results.find((result) => result.error && !result.data)?.error ?? null });

// The photos of an import as addresses for <img>, by their number. Each is unpacked once, however many lines are cut from it. They are
// asked again with the import itself (a photo may have been taken again on another phone; the browser gets no more than "not
// changed" for the others).
export function usePhotoUrls(id: number, numbers: readonly number[]): { urls: Record<number, string>; error: Error | null; retry: () => void } {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const photos = useQueries({
    queries: numbers.map((n) => ({
      queryKey: photoKeys.photo(id, n),
      queryFn: async () => {
        const now = await fetchPhoto(api, id, n);
        // The same picture stays the same object: nothing is drawn anew
        const before = queryClient.getQueryData<Blob>(photoKeys.photo(id, n));
        return before && (await sameBytes(before, now)) ? before : now;
      },
      staleTime: 0,
      retry,
    })),
    combine: together,
  });
  return { urls: useUrls(photos.data, numbers), error: photos.error, retry: () => void queryClient.refetchQueries({ queryKey: photoKeys.one(id), predicate: (query) => query.state.status === 'error' }) };
}

// The same, small: this browser's own photos without asking the server at all
export function usePreviewUrls(id: number, numbers: readonly number[]): Record<number, string> {
  const api = useStaffApi();
  const previews = useQueries({
    queries: numbers.map((n) => ({ queryKey: photoKeys.preview(id, n), queryFn: async () => makePreview(await fetchPhoto(api, id, n)), staleTime: Infinity, retry })),
    combine: together,
  });
  return useUrls(previews.data, numbers);
}

function useUrls(blobs: ReadonlyArray<Blob | undefined>, numbers: readonly number[]): Record<number, string> {
  const made = useRef(new Map<Blob, string>());
  const [urls, setUrls] = useState<Record<number, string>>({});
  const list = numbers.join();
  useEffect(() => {
    const next: Record<number, string> = {};
    list.split(',').forEach((n, index) => {
      const blob = blobs[index];
      if (!blob) return;
      const url = made.current.get(blob) ?? URL.createObjectURL(blob);
      made.current.set(blob, url);
      next[Number(n)] = url;
    });
    for (const [blob, url] of made.current) {
      if (blobs.includes(blob)) continue;
      URL.revokeObjectURL(url);
      made.current.delete(blob);
    }
    setUrls(next);
  }, [blobs, list]);
  useEffect(() => {
    const all = made.current;
    return () => {
      all.forEach((url) => URL.revokeObjectURL(url));
      all.clear();
    };
  }, []);
  return urls;
}

// From this width on (`lg`: 1024 px, more with a larger text in the browser) the photo stands beside the dishes
const WIDE = '(min-width: 64rem)';
const media = () => (typeof window !== 'undefined' && typeof window.matchMedia === 'function' ? window.matchMedia(WIDE) : null);

export function useWide(): boolean {
  return useSyncExternalStore(
    (changed) => {
      const query = media();
      query?.addEventListener('change', changed);
      return () => query?.removeEventListener('change', changed);
    },
    () => media()?.matches ?? false,
    () => false,
  );
}

const MIN_KEYBOARD_PX = 120;

// How much of the page's end the phone's keyboard covers, on <html> as --rz-keyboard (0px without one) and data-keyboard. The sheets
// of @rizqim/ui stand on --rz-inset-bottom, which is the same while it is open. `dock`: the main buttons at the end of the page; what
// gets the focus is scrolled clear of them and of the keyboard. `docked`: they are there.
export function useKeyboardRoom(dock: RefObject<HTMLElement | null>, docked: boolean): void {
  useEffect(() => {
    const view = window.visualViewport;
    const root = document.documentElement;
    let open = false;
    const room = (covered: number) => {
      const height = dock.current?.offsetHeight ?? 0;
      root.style.scrollPaddingBottom = covered + height > 0 ? `${covered + height}px` : '';
    };
    const measure = () => {
      const seen = !view || view.scale > 1.01 ? 0 : Math.round(window.innerHeight - view.height - view.offsetTop);
      const covered = seen < MIN_KEYBOARD_PX ? 0 : seen;
      if (covered === 0) {
        root.style.removeProperty('--rz-keyboard');
        root.style.removeProperty('--rz-inset-bottom');
      } else {
        root.style.setProperty('--rz-keyboard', `${covered}px`);
        root.style.setProperty('--rz-inset-bottom', `${covered}px`);
      }
      root.toggleAttribute('data-keyboard', covered > 0);
      room(covered);
      const field = document.activeElement;
      if (covered > 0 && !open && field?.matches('input, select') && !field.closest('[role="dialog"]')) field.scrollIntoView({ block: 'center' });
      open = covered > 0;
    };
    measure();
    view?.addEventListener('resize', measure);
    view?.addEventListener('scroll', measure);
    const sizes = typeof ResizeObserver === 'function' ? new ResizeObserver(measure) : null;
    if (dock.current) sizes?.observe(dock.current);
    return () => {
      view?.removeEventListener('resize', measure);
      view?.removeEventListener('scroll', measure);
      sizes?.disconnect();
      root.style.removeProperty('--rz-keyboard');
      root.style.removeProperty('--rz-inset-bottom');
      root.style.removeProperty('scroll-padding-bottom');
      root.removeAttribute('data-keyboard');
    };
  }, [dock, docked]);
}
