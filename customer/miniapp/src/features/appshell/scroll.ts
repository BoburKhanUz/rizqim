// Where each page was scrolled to, so that coming back to it shows the same place (both builds). The position is read
// once per navigation (ScrollKeeper.tsx), never in a scroll handler: a cheap phone has nothing to do while it scrolls.

export interface Place {
  pathname: string;
  /** The key of the history entry (react-router's location.key). */
  key: string;
  state: unknown;
}

export type NavigationAction = 'POP' | 'PUSH' | 'REPLACE';

/** location.state of a tab opened from the bottom bar (or by the system back): it opens where it was left. */
export const TAB_STATE = { tab: true } as const;

const isTab = (state: unknown): boolean => typeof state === 'object' && state !== null && (state as { tab?: unknown }).tab === true;

const MAX_PLACES = 50;

// The last place the app itself moved the page to, until the scroll event it makes has come
let placed: number | null = null;

export function markPlaced(y: number): void {
  placed = y;
}

/** Whether the scroll that brought the page to `y` was the app's own (a place given back), not the person's. Told once. */
export function takePlaced(y: number): boolean {
  const own = placed !== null && Math.abs(placed - y) < 2;
  if (own) placed = null;
  return own;
}

export interface ScrollMemory {
  save(place: Place, y: number): void;
  ofEntry(key: string): number | undefined;
  ofPath(pathname: string): number | undefined;
  size(): number;
  clear(): void;
}

export function createScrollMemory(max = MAX_PLACES): ScrollMemory {
  const entries = new Map<string, number>();
  const paths = new Map<string, number>();
  const put = (map: Map<string, number>, key: string, y: number) => {
    map.delete(key); // the freshest last
    map.set(key, y);
    if (map.size > max) map.delete(map.keys().next().value as string);
  };
  return {
    save(place, y) {
      put(entries, place.key, y);
      put(paths, place.pathname, y);
    },
    ofEntry: (key) => entries.get(key),
    ofPath: (pathname) => paths.get(pathname),
    size: () => entries.size,
    clear() {
      entries.clear();
      paths.clear();
    },
  };
}

/** Where the page opened by a navigation starts; null: leave it where it is (the same page, other parameters). */
export function scrollTarget(memory: ScrollMemory, from: Place, to: Place, action: NavigationAction): number | null {
  if (action === 'POP') return memory.ofEntry(to.key) ?? 0;
  if (from.pathname === to.pathname) return null;
  return isTab(to.state) ? (memory.ofPath(to.pathname) ?? 0) : 0;
}

export interface ScrollView {
  scrollTo(y: number): void;
  /** How far down the page can be scrolled now. */
  reach(): number;
  /** Calls back whenever the page became taller or shorter. Returns the unsubscribe. */
  onGrow(listener: () => void): () => void;
  /** Calls back when the person takes over (a finger, the wheel, a key). Returns the unsubscribe. */
  onUserInput(listener: () => void): () => void;
}

// A page whose data is still on its way gets this long to become tall enough
const GIVE_UP_MS = 5_000;

export interface ScrollRestorer {
  go(y: number): void;
  /** The place still waited for, or null. */
  pending(): number | null;
  stop(): void;
}

export function createScrollRestorer(view: ScrollView): ScrollRestorer {
  let waiting: { y: number; stop: () => void } | null = null;
  const stop = () => {
    waiting?.stop();
    waiting = null;
  };
  return {
    pending: () => waiting?.y ?? null,
    stop,
    go(y) {
      stop();
      if (y <= 0 || view.reach() >= y) {
        view.scrollTo(Math.max(0, y));
        return;
      }
      // Not the last page's position while this one is loading
      view.scrollTo(0);
      const offGrow = view.onGrow(() => {
        if (view.reach() < y) return;
        stop();
        view.scrollTo(y);
      });
      const offInput = view.onUserInput(stop);
      const timer = setTimeout(stop, GIVE_UP_MS);
      waiting = {
        y,
        stop: () => {
          offGrow();
          offInput();
          clearTimeout(timer);
        },
      };
    },
  };
}
