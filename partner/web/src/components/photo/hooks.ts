'use client';

import { useEffect, useRef, useState, useSyncExternalStore, type RefObject } from 'react';
import { useMutation, useMutationState, useQueries, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { getApiErrorStatus, unwrap, useStaffApi } from '@rizqim/staff';
import { photoKeys, type PhotoImport, type PhotoKind } from './kind';
import { makePreview } from './shrink';

const POLL_MS = 2500;

// Whether the store has a feature. Not known, or not to be found out: it has not, and its buttons stay away.
export function useFeature(name: string, enabled: boolean) {
  const api = useStaffApi();
  return useQuery({
    queryKey: ['features'],
    queryFn: async (): Promise<Record<string, unknown>> => ({ ...unwrap(await api.client.GET('/v1/features')).data.features }),
    select: (features) => features[name] === true,
    enabled,
    staleTime: 5 * 60_000,
  });
}

// The open import, asked again whenever a screen that shows it opens
export function useOpenImport<Import extends PhotoImport>(kind: PhotoKind<Import>, enabled: boolean) {
  const api = useStaffApi();
  return useQuery({ queryKey: photoKeys.open(kind), queryFn: () => kind.fetchOpen(api), enabled, staleTime: 0, refetchOnMount: 'always' });
}

const discardKey = (kind: Pick<PhotoKind, 'root'>, id: number) => [kind.root, 'discard', id];

// One import; while its photos are read it is asked again every few seconds, but only with the page in sight (the query's own rule)
export function useImport<Import extends PhotoImport>(kind: PhotoKind<Import>, id: number | null, start?: Import | null) {
  const api = useStaffApi();
  // Not while it is thrown away, nor afterwards: the person who does that is not told that it is gone
  const leaving = useMutationState({ filters: { mutationKey: discardKey(kind, id ?? 0) }, select: ({ state }) => state.status === 'pending' || state.data === true }).some(Boolean);
  return useQuery<Import | null>({
    queryKey: photoKeys.one(kind, id ?? 0),
    queryFn: () => kind.fetchOne(api, id as number),
    enabled: id !== null,
    initialData: start?.id === id ? start : undefined,
    refetchOnWindowFocus: !leaving,
    refetchInterval: (query) => (!leaving && query.state.data?.status === 'reading' ? POLL_MS : false),
  });
}

// Throwing an import away. `onGone`: it is gone, whatever the page shows by then (`again`: what the caller wanted next). When somebody
// applied it meanwhile, the import is asked again, and the step follows from it.
export function useDiscard<Import extends PhotoImport>(kind: PhotoKind<Import>, id: number, onGone: (again: boolean) => void) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation<boolean, Error, boolean>({
    mutationKey: discardKey(kind, id),
    // An answer that is on its way would be older than what is done here
    onMutate: () => queryClient.cancelQueries({ queryKey: photoKeys.one(kind, id), exact: true }),
    onSuccess: (gone, again) => {
      if (gone) onGone(again);
    },
    mutationFn: async () => {
      const gone = await kind.discard(api, id);
      if (!gone) await queryClient.fetchQuery({ queryKey: photoKeys.one(kind, id), queryFn: () => kind.fetchOne(api, id), staleTime: 0 });
      return gone;
    },
  });
}

// The import is over: applied (`done`: what it did) or thrown away
export function closeImport<Import extends PhotoImport>(kind: PhotoKind<Import>, queryClient: QueryClient, done?: unknown): void {
  queryClient.setQueryData(photoKeys.open(kind), null);
  if (done) queryClient.setQueryData(photoKeys.done(kind), done);
  kind.changed(queryClient);
}

// What the last import did, given once: the next visit to the page does not have it
export function useJustDone<Result>(root: string): Result | undefined {
  const queryClient = useQueryClient();
  const [done] = useState(() => queryClient.getQueryData<Result>(photoKeys.done({ root })));
  useEffect(() => queryClient.removeQueries({ queryKey: photoKeys.done({ root }), exact: true }), [queryClient, root]);
  return done;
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
export function usePhotoUrls<Import extends PhotoImport>(kind: PhotoKind<Import>, id: number, numbers: readonly number[]): { urls: Record<number, string>; error: Error | null; retry: () => void } {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const photos = useQueries({
    queries: numbers.map((n) => ({
      queryKey: photoKeys.photo(kind, id, n),
      queryFn: async () => {
        const now = await kind.fetchPhoto(api, id, n);
        // The same picture stays the same object: nothing is drawn anew
        const before = queryClient.getQueryData<Blob>(photoKeys.photo(kind, id, n));
        return before && (await sameBytes(before, now)) ? before : now;
      },
      staleTime: 0,
      retry,
    })),
    combine: together,
  });
  return { urls: useUrls(photos.data, numbers), error: photos.error, retry: () => void queryClient.refetchQueries({ queryKey: photoKeys.one(kind, id), predicate: (query) => query.state.status === 'error' }) };
}

// The same, small: this browser's own photos without asking the server at all
export function usePreviewUrls<Import extends PhotoImport>(kind: PhotoKind<Import>, id: number, numbers: readonly number[]): Record<number, string> {
  const api = useStaffApi();
  const previews = useQueries({
    queries: numbers.map((n) => ({ queryKey: photoKeys.preview(kind, id, n), queryFn: async () => makePreview(await kind.fetchPhoto(api, id, n)), staleTime: Infinity, retry })),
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

// From this width on (`lg`: 1024 px, more with a larger text in the browser) the photo stands beside the list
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
      // In a sheet no more than is needed: its fields say themselves how much room is under them
      if (covered > 0 && !open && field?.matches('input, select')) field.scrollIntoView({ block: field.closest('[role="dialog"]') ? 'nearest' : 'center' });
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

// A button that is busy cannot hold the focus: once it is not, the keyboard goes on from it, unless something else took the focus
export function useKeepFocus(button: RefObject<HTMLButtonElement | null>, busy: boolean): void {
  const pressed = useRef(false);
  useEffect(() => {
    if (!busy && pressed.current && (document.activeElement === null || document.activeElement === document.body)) button.current?.focus({ preventScroll: true });
    pressed.current = busy;
  }, [button, busy]);
}
