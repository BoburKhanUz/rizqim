import { useSyncExternalStore } from 'react';
import { queryClient } from '../../lib/queryClient';

// "Try again" in the installed app (platform.reload): the page is drawn anew and its requests are sent again, without
// loading the whole app from the start. In Telegram it stays a reload of the page, so the count never changes there.
const listeners = new Set<() => void>();
let count = 0;

/** How many times the page was asked to be drawn anew: the `key` of what is drawn (App.tsx). */
export const useReloads = (): number =>
  useSyncExternalStore(
    (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    () => count,
  );

const AGAIN_MS = 10_000;
let lastAt = -Infinity;

/**
 * `restart` starts the whole app anew. It is for a page this does not help (asked again within seconds), and for when
 * there is no page to draw anew.
 */
export function reloadPage(restart: () => void, now: number = Date.now()): void {
  const again = now - lastAt < AGAIN_MS;
  lastAt = now;
  if (again || listeners.size === 0) {
    restart();
    return;
  }
  count += 1;
  for (const listener of [...listeners]) listener();
  void queryClient.refetchQueries({ type: 'active' });
}
