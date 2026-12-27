import { hasBackLayer } from './back';
import { isOffline } from './offline';

// Pull to refresh of the installed app: one gesture for the whole app, on the page's own scroll. Only the indicator
// moves (a transform, written once per frame); the page itself is not touched, nothing is measured while the finger
// moves and every listener is passive. In Telegram this module is not even loaded (platform/telegram/appHooks.ts).

/** How far the indicator can come down, and from where letting go refreshes (px). */
export const PULL_MAX = 88;
export const PULL_TRIGGER = 60;
/** Where it stays while the refresh runs. */
const PULL_HOLD = 56;

// Fingers tremble: which way a gesture goes is decided after this many px
const SLOP_PX = 8;

/** Whose gesture it is, by how far the finger has gone: ours only when it goes down more than sideways. */
export function pullAxis(dx: number, dy: number): 'undecided' | 'pull' | 'other' {
  if (Math.abs(dx) < SLOP_PX && Math.abs(dy) < SLOP_PX) return 'undecided';
  return dy > 0 && dy > Math.abs(dx) ? 'pull' : 'other';
}

/** How far the indicator is for a finger `dy` px below where it started: slower than the finger, with an end. */
export function pullOffset(dy: number): number {
  return dy <= 0 ? 0 : Math.min(PULL_MAX, dy * 0.45);
}

export interface Puller {
  refresh: () => Promise<unknown> | void;
  enabled: boolean;
  onRefreshing: (refreshing: boolean) => void;
}

// A refresh that answers at once still shows that something happened; one that never answers does not hang there
const MIN_SHOWN_MS = 500;
const MAX_SHOWN_MS = 15_000;

const wait = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));

// The pages that asked for the pull, in the order they did: the last one is asked
let pullers: Puller[] = [];
let indicator: HTMLElement | null = null;
let refreshing = false;
let removeListeners: (() => void) | null = null;

const currentPuller = (): Puller | null => {
  const puller = pullers.at(-1);
  return puller?.enabled ? puller : null;
};

// The look is index.css (.rz-pull), by data-pull; how far it is down is written here
function show(phase: 'idle' | 'pulling' | 'ready' | 'refreshing', offset: number): void {
  if (!indicator) return;
  if (indicator.dataset.pull !== phase) indicator.dataset.pull = phase;
  indicator.style.transform = `translate3d(0, ${Math.round(offset)}px, 0)`;
}

async function run(puller: Puller): Promise<void> {
  refreshing = true;
  puller.onRefreshing(true);
  show('refreshing', PULL_HOLD);
  try {
    await Promise.all([Promise.race([Promise.resolve(puller.refresh()), wait(MAX_SHOWN_MS)]), wait(MIN_SHOWN_MS)]);
  } catch {
    // The page shows its own error (the query's); the pull only asked
  } finally {
    refreshing = false;
    puller.onRefreshing(false);
    show('idle', 0);
  }
}

function listen(): () => void {
  let start: { x: number; y: number; id: number } | null = null;
  let pulling = false;
  let offset = 0;
  let frame = 0;

  const draw = () => {
    frame = 0;
    show(offset >= PULL_TRIGGER ? 'ready' : 'pulling', offset);
  };
  const end = () => {
    if (frame) cancelAnimationFrame(frame);
    frame = 0;
    start = null;
    pulling = false;
    offset = 0;
  };
  const cancel = () => {
    const wasPulling = pulling;
    end();
    if (wasPulling && !refreshing) show('idle', 0);
  };

  const onStart = (event: TouchEvent) => {
    cancel();
    if (event.touches.length !== 1 || refreshing || !currentPuller() || hasBackLayer() || isOffline() || window.scrollY > 0) return;
    const touch = event.touches[0];
    start = { x: touch.clientX, y: touch.clientY, id: touch.identifier };
  };
  const onMove = (event: TouchEvent) => {
    if (!start) return;
    const touch = event.touches[0];
    if (event.touches.length !== 1 || touch.identifier !== start.id) return cancel();
    if (!pulling) {
      const axis = pullAxis(touch.clientX - start.x, touch.clientY - start.y);
      if (axis === 'undecided') return;
      if (axis === 'other') return end();
      pulling = true;
    }
    offset = pullOffset(touch.clientY - start.y);
    if (!frame) frame = requestAnimationFrame(draw);
  };
  const onEnd = () => {
    const puller = pulling && offset >= PULL_TRIGGER ? currentPuller() : null;
    if (!puller) return cancel();
    end();
    void run(puller);
  };

  const passive = { passive: true } as const;
  document.addEventListener('touchstart', onStart, passive);
  document.addEventListener('touchmove', onMove, passive);
  document.addEventListener('touchend', onEnd, passive);
  document.addEventListener('touchcancel', cancel, passive);
  return () => {
    cancel();
    document.removeEventListener('touchstart', onStart);
    document.removeEventListener('touchmove', onMove);
    document.removeEventListener('touchend', onEnd);
    document.removeEventListener('touchcancel', cancel);
  };
}

/** The one indicator of the app (AppFrame.tsx). */
export function setPullIndicator(element: HTMLElement | null): void {
  indicator = element;
}

/** A page takes the pull; returns the function that gives it back. */
export function addPuller(puller: Puller): () => void {
  pullers = [...pullers, puller];
  removeListeners ??= listen();
  return () => {
    pullers = pullers.filter((other) => other !== puller);
    if (pullers.length > 0) return;
    removeListeners?.();
    removeListeners = null;
  };
}
