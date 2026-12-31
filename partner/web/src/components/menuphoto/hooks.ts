'use client';

import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { useQueries, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { getApiErrorStatus, staffKeys, useStaffApi } from '@rizqim/staff';
import { fetchImport, fetchMenuPhotoOn, fetchOpenImport, fetchPhoto, type ApplyResult, type MenuImport } from './api';

const POLL_MS = 2500;

export const photoKeys = {
  feature: ['menu-photo', 'on'] as const,
  open: ['menu-photo', 'open'] as const,
  one: (id: number) => ['menu-photo', 'import', id] as const,
  photo: (id: number, n: number) => ['menu-photo', 'import', id, 'photo', n] as const,
  // What the last import put on the menu, for the Menu page to say once
  done: ['menu-photo', 'done'] as const,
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

// One import; while its photos are read it is asked again every few seconds, but only with the page in sight (the query's own rule)
export function useImport(id: number | null, start?: MenuImport | null) {
  const api = useStaffApi();
  return useQuery({
    queryKey: photoKeys.one(id ?? 0),
    queryFn: () => fetchImport(api, id as number),
    enabled: id !== null,
    initialData: start?.id === id ? start : undefined,
    refetchInterval: (query) => (query.state.data?.status === 'reading' ? POLL_MS : false),
  });
}

// The import is over: on the menu (`done`) or thrown away
export function closeImport(queryClient: QueryClient, done?: ApplyResult): void {
  queryClient.setQueryData(photoKeys.open, null);
  if (done) queryClient.setQueryData(photoKeys.done, done);
  void queryClient.invalidateQueries({ queryKey: staffKeys.products });
}

// The photos of an import as addresses for <img>, by their number. Each is fetched and unpacked once, however many lines are cut from it.
export function usePhotoUrls(id: number, numbers: readonly number[]): { urls: Record<number, string>; failed: boolean; retry: () => void } {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const blobs = useQueries({
    queries: numbers.map((n) => ({
      queryKey: photoKeys.photo(id, n),
      queryFn: () => fetchPhoto(api, id, n),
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
  return { urls, failed: blobs.failed, retry: () => void queryClient.refetchQueries({ queryKey: photoKeys.one(id), predicate: (query) => query.state.status === 'error' }) };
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
