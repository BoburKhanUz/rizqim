'use client';

import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { useQueries, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { getApiErrorStatus, unwrap, useStaffApi } from '@rizqim/staff';
import { photoKeys, type PhotoImport, type PhotoKind } from './kind';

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

// One import; while its photos are read it is asked again every few seconds, but only with the page in sight (the query's own rule)
export function useImport<Import extends PhotoImport>(kind: PhotoKind<Import>, id: number | null, start?: Import | null) {
  const api = useStaffApi();
  return useQuery<Import | null>({
    queryKey: photoKeys.one(kind, id ?? 0),
    queryFn: () => kind.fetchOne(api, id as number),
    enabled: id !== null,
    initialData: start?.id === id ? start : undefined,
    refetchInterval: (query) => (query.state.data?.status === 'reading' ? POLL_MS : false),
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

// The photos of an import as addresses for <img>, by their number. Each is fetched and unpacked once, however many lines are cut from it.
export function usePhotoUrls<Import extends PhotoImport>(kind: PhotoKind<Import>, id: number, numbers: readonly number[]): { urls: Record<number, string>; failed: boolean; retry: () => void } {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const blobs = useQueries({
    queries: numbers.map((n) => ({
      queryKey: photoKeys.photo(kind, id, n),
      queryFn: () => kind.fetchPhoto(api, id, n),
      staleTime: Infinity,
      retry: (failures: number, error: Error) => failures < 2 && getApiErrorStatus(error) !== 404,
    })),
    combine: (results) => ({ data: results.map((result) => result.data), failed: results.some((result) => result.isError) }),
  });
  const made = useRef(new Map<Blob, string>());
  const [urls, setUrls] = useState<Record<number, string>>({});
  const list = numbers.join();
  useEffect(() => {
    const next: Record<number, string> = {};
    list.split(',').forEach((n, index) => {
      const blob = blobs.data[index];
      if (!blob) return;
      const url = made.current.get(blob) ?? URL.createObjectURL(blob);
      made.current.set(blob, url);
      next[Number(n)] = url;
    });
    setUrls(next);
  }, [blobs.data, list]);
  useEffect(() => {
    const all = made.current;
    return () => {
      all.forEach((url) => URL.revokeObjectURL(url));
      all.clear();
    };
  }, []);
  return { urls, failed: blobs.failed, retry: () => void queryClient.refetchQueries({ queryKey: photoKeys.one(kind, id), predicate: (query) => query.state.status === 'error' }) };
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

// How much of the page's end the phone's keyboard covers, on <html> as --rz-keyboard (0px without one). The sheets of
// @rizqim/ui stand on --rz-inset-bottom, which is the same while it is open.
export function useKeyboardRoom(): void {
  useEffect(() => {
    const view = window.visualViewport;
    if (!view) return;
    const root = document.documentElement.style;
    const measure = () => {
      const covered = view.scale > 1.01 ? 0 : Math.round(window.innerHeight - view.height - view.offsetTop);
      if (covered < MIN_KEYBOARD_PX) {
        root.removeProperty('--rz-keyboard');
        root.removeProperty('--rz-inset-bottom');
      } else {
        root.setProperty('--rz-keyboard', `${covered}px`);
        root.setProperty('--rz-inset-bottom', `${covered}px`);
      }
    };
    measure();
    view.addEventListener('resize', measure);
    view.addEventListener('scroll', measure);
    return () => {
      view.removeEventListener('resize', measure);
      view.removeEventListener('scroll', measure);
      root.removeProperty('--rz-keyboard');
      root.removeProperty('--rz-inset-bottom');
    };
  }, []);
}
