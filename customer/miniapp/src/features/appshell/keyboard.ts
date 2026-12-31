import type { KeyboardState } from '../../platform';

export interface KeyboardInput {
  /** What the shell says (NativeBridge.keyboard). */
  native: KeyboardState;
  /** A text field has the focus. */
  typing: boolean;
  /** The page's height without a keyboard: the largest one seen at this width. */
  base: number;
  /** The page's height now, and the height of the part of it that is visible. */
  inner: number;
  visual: number;
  /** How far the visible part was moved down over the page (iOS moves it to show the field). */
  offset?: number;
  /** The visible height as the host tells it (createKeyboardWatch), where it does. */
  reported?: number;
}

const CLOSED: KeyboardState = { open: false, height: 0 };
// The lowest on-screen keyboard is far taller; a browser bar or a suggestion strip is not
const MIN_KEYBOARD_PX = 120;

/**
 * Open or closed, and how much of the page the keyboard COVERS (0 where the shell made the page smaller for it: the
 * bottom of the page is then right above the keyboard already).
 */
export function keyboardState({ native, typing, base, inner, visual: visible, offset = 0, reported }: KeyboardInput): KeyboardState {
  // The page's own measure and the host's say the same thing: the smaller one, never both
  const visual = Math.min(visible, reported ?? visible);
  if (native.open) return { open: true, height: Math.max(0, Math.round(native.height - Math.max(0, base - inner))) };
  if (typing && base - Math.min(inner, visual) >= MIN_KEYBOARD_PX) return { open: true, height: Math.max(0, Math.round(inner - visual - offset)) };
  return CLOSED;
}

/** What the host says of the part of the page that is on the screen. */
export interface HostViewport {
  /** Its height now, and when nothing moved last. */
  height: number;
  stable: number;
  /** false: the panel is open only by half. The page then may go on below the screen. */
  expanded: boolean;
}

// Less than this is not a panel anybody can use, but a number that is wrong
const MIN_SEEN_PX = 120;
const sane = (height: number, inner: number) => height >= MIN_SEEN_PX && height <= inner;

/**
 * How much of the page's end is below the screen while the panel is open by half. While it is being dragged it stays as it
 * was, and a keyboard is not counted here: `typing`, it can only become less.
 */
export function belowScreen(before: number, { viewport, inner, typing }: { viewport: HostViewport | undefined; inner: number; typing: boolean }): number {
  if (!viewport) return 0;
  if (viewport.height !== viewport.stable) return before;
  const below = viewport.expanded || !sane(viewport.stable, inner) ? 0 : Math.round(inner - viewport.stable);
  return typing ? Math.min(before, below) : below;
}

/** With the keyboard open less than this is left on a phone on its side: a field and a button over it are too much there. */
const LOW_PX = 220;

const TEXT_INPUT = /^(?:text|search|tel|url|email|password|number|)$/;

function isTyping(element: Element | null): element is HTMLElement {
  if (element instanceof HTMLTextAreaElement) return true;
  if (element instanceof HTMLInputElement) return TEXT_INPUT.test(element.type);
  return element instanceof HTMLElement && element.isContentEditable;
}

export interface KeyboardWatch {
  get(): KeyboardState;
  subscribe(listener: () => void): () => void;
}

/**
 * Follows the keyboard for the whole app: one set of listeners however many components ask. `onNative` subscribes to
 * the shell's own keyboard events where it has them; the page's size and the focus tell the rest, with `host`, what the
 * host says is seen of the page.
 *
 * On <html>: --rz-keyboard, how much of the page's end is not seen (the keyboard over it, and what a half-open panel leaves
 * below the screen); data-keyboard, it is open; data-low, and little is left above it (index.css).
 */
export function createKeyboardWatch(native: () => KeyboardState, onNative: (listener: () => void) => () => void, host: () => HostViewport | undefined = () => undefined): KeyboardWatch {
  let state = CLOSED;
  let below = 0;
  let low = false;
  let base = 0;
  let width = 0;
  const listeners = new Set<() => void>();

  const read = () => {
    const inner = window.innerHeight;
    if (window.innerWidth !== width) {
      width = window.innerWidth;
      base = inner;
    }
    base = Math.max(base, inner);
    const typing = isTyping(document.activeElement);
    const viewport = host();
    const hidden = belowScreen(below, { viewport, inner, typing });
    // Counted from the page's top as the page's own measures are: what is below the screen is no keyboard
    const reported = !viewport ? undefined : viewport.expanded ? viewport.height || undefined : sane(viewport.stable, inner) ? viewport.stable + hidden : undefined;
    const next = keyboardState({ native: native(), typing, base, inner, visual: window.visualViewport?.height ?? inner, offset: window.visualViewport?.offsetTop, reported });
    const little = next.open && inner - next.height - hidden < LOW_PX;
    if (next.open === state.open && next.height === state.height && hidden === below && little === low) return;
    // What stands at the bottom comes over the page or leaves it: the field may be under it now
    const laidOut = next.open && (!state.open || little !== low);
    state = next;
    below = hidden;
    low = little;
    const root = document.documentElement;
    root.style.setProperty('--rz-keyboard', `${state.height + below}px`);
    root.toggleAttribute('data-keyboard', state.open);
    root.toggleAttribute('data-low', low);
    listeners.forEach((listener) => listener());
    // The field being typed in stays in sight: above the keyboard and the main button (scroll-padding, index.css)
    if (laidOut) {
      requestAnimationFrame(() => {
        const field = document.activeElement;
        if (isTyping(field)) field.scrollIntoView({ block: 'nearest', behavior: 'instant' });
      });
    }
  };

  let stop: (() => void) | null = null;
  const start = () => {
    const viewport = window.visualViewport;
    window.addEventListener('resize', read, { passive: true });
    viewport?.addEventListener('resize', read, { passive: true });
    viewport?.addEventListener('scroll', read, { passive: true });
    document.addEventListener('focusin', read);
    document.addEventListener('focusout', read);
    const offNative = onNative(read);
    read();
    return () => {
      window.removeEventListener('resize', read);
      viewport?.removeEventListener('resize', read);
      viewport?.removeEventListener('scroll', read);
      document.removeEventListener('focusin', read);
      document.removeEventListener('focusout', read);
      offNative();
      state = CLOSED;
      below = 0;
      low = false;
      const root = document.documentElement;
      root.style.removeProperty('--rz-keyboard');
      root.removeAttribute('data-keyboard');
      root.removeAttribute('data-low');
    };
  };

  return {
    get: () => state,
    subscribe(listener) {
      listeners.add(listener);
      stop ??= start();
      return () => {
        listeners.delete(listener);
        if (listeners.size > 0) return;
        stop?.();
        stop = null;
      };
    },
  };
}
