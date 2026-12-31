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
  /** The visible height as the host tells it (Telegram's viewportHeight), where it does. */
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
 * the shell's own keyboard events where it has them; the page's size and the focus tell the rest, with `reported`, the
 * visible height the host tells.
 */
export function createKeyboardWatch(native: () => KeyboardState, onNative: (listener: () => void) => () => void, reported: () => number | undefined = () => undefined): KeyboardWatch {
  let state = CLOSED;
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
    const next = keyboardState({ native: native(), typing: isTyping(document.activeElement), base, inner, visual: window.visualViewport?.height ?? inner, offset: window.visualViewport?.offsetTop, reported: reported() });
    if (next.open === state.open && next.height === state.height) return;
    const opened = next.open && !state.open;
    state = next;
    document.documentElement.style.setProperty('--rz-keyboard', `${state.height}px`);
    document.documentElement.toggleAttribute('data-keyboard', state.open);
    listeners.forEach((listener) => listener());
    // The field being typed in stays in sight: above the keyboard and the main button (scroll-padding, index.css)
    if (opened) {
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
      document.documentElement.style.removeProperty('--rz-keyboard');
      document.documentElement.removeAttribute('data-keyboard');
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
