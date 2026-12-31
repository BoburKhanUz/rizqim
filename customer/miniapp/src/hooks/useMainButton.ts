import { useEffect, useId, useRef } from 'react';
import { create } from 'zustand';
import { nativeMainButton, resolveCssColor, useThemeStore } from '../lib/twa';
import { isEarly, noteAction, notePress, timeOfPress } from './pressTimes';

export interface MainButtonOptions {
  text: string;
  // A sum beside the words ("82 000 so'm"): at the other end of the in-page button, after a dot in Telegram's
  amount?: string;
  // May return a promise: further presses are ignored until it settles
  onClick: () => void | Promise<unknown>;
  enabled?: boolean; // false: shown, but cannot be pressed (e.g. the form is not complete)
  waiting?: boolean; // with enabled false: only until an answer comes, so it keeps the look of the action
  progress?: boolean; // a request is running: a spinner, and it cannot be pressed
  visible?: boolean; // false: hidden (e.g. nothing in the cart); the owner below it, if any, shows instead
  // It spends money or cannot be undone: a press within 700 ms after the last one the main button took, or after the
  // button began to do something else, is ignored. That finger may have been meant for what stood there before
  settle?: boolean;
  // What it is done to, where the same words come back for another one (the courier's next delivery): for `settle` that
  // is something else
  target?: string;
  // false: it works without the server, so it can be pressed without a connection too
  needsNetwork?: boolean;
  // The staff's screens: Telegram's own button, where there is one. The customer's is always the page's own: Telegram draws
  // its button under everything, the tabs too, with its own letters
  hostButton?: boolean;
}

// The event of the in-page button; Telegram's own gives none
type Press = (event?: { timeStamp: number }) => void;

interface Owner {
  id: string;
  text: string;
  target?: string;
  amount?: string;
  enabled: boolean;
  waiting: boolean;
  progress: boolean;
  visible: boolean;
  needsNetwork: boolean;
  hostButton: boolean;
  press: Press;
}

// The button of the page: the customer's screens, and the staff's where Telegram's MainButton is not there (a browser, the
// e2e tests). MainButtonHost (in the bottom dock) draws it.
interface FallbackState {
  owner: string | null;
  text: string;
  amount?: string;
  enabled: boolean;
  waiting: boolean;
  progress: boolean;
  visible: boolean;
  needsNetwork: boolean;
  onClick: Press;
}

const NO_FALLBACK: FallbackState = { owner: null, text: '', enabled: true, waiting: false, progress: false, visible: false, needsNetwork: true, onClick: () => {} };

export const useMainButtonFallback = create<FallbackState>(() => NO_FALLBACK);

/* There is one MainButton, and more than one screen part can want it: a page ("Buyurtma berish") and a sheet opened
 * over it ("Tasdiqlash"). The owners form a stack in the order they mounted: the most recent visible one is drawn,
 * and when it hides or unmounts the one below it is back, with its own text and action. */
let owners: Owner[] = [];
let nativeOff: (() => void) | null = null;

const activeOwner = (): Owner | null => {
  for (let i = owners.length - 1; i >= 0; i--) if (owners[i].visible) return owners[i];
  return null;
};

function render(): void {
  const active = activeOwner();
  // Waiting for an answer it looks like the action, and with a spinner it is still that action: a finger may be on its way to it
  noteAction(active && (active.enabled || active.waiting || active.progress) ? `${active.id}|${active.text}|${active.target ?? ''}` : null);
  const native = nativeMainButton();
  if (native && active?.hostButton) {
    // One handler for the button's whole life: it always presses whoever is on top at that moment
    if (!nativeOff) nativeOff = native.onClick(() => activeOwner()?.press());
    const off = !active.enabled && !active.waiting && !active.progress;
    native.update({
      text: active.amount ? `${active.text} · ${active.amount}` : active.text,
      enabled: active.enabled,
      progress: active.progress,
      visible: true,
      // Telegram draws a button that cannot be pressed like any other: it looks off only in other colours
      color: resolveCssColor(off ? 'var(--rz-surface)' : 'var(--rz-brand)'),
      textColor: resolveCssColor(off ? 'var(--rz-fg-muted)' : 'var(--rz-on-brand)'),
    });
    if (useMainButtonFallback.getState().owner !== null) useMainButtonFallback.setState(NO_FALLBACK);
    return;
  }
  nativeOff?.();
  nativeOff = null;
  native?.hide();
  useMainButtonFallback.setState(
    active
      ? { owner: active.id, text: active.text, amount: active.amount, enabled: active.enabled, waiting: active.waiting, progress: active.progress, visible: true, needsNetwork: active.needsNetwork, onClick: active.press }
      : NO_FALLBACK,
  );
}

// Tests only: forget every owner (a test that does not unmount leaves its owners behind)
export function resetMainButtonForTests(): void {
  owners = [];
  nativeOff?.();
  nativeOff = null;
  useMainButtonFallback.setState(NO_FALLBACK);
}

// A second press of the same action that arrives before the first one disabled the button (two quick taps, two
// events from Telegram) is dropped. A new action (the text changed) is pressed at once,
// and so is the same action once the first press's promise has settled (a retry). What cannot be undone asks for more: `settle`.
const REPEAT_GUARD_MS = 700;

// The one main action of a screen ("Buyurtma berish", "Saqlash"), at the bottom, always in reach.
// An in-page button in the bottom dock, above the tabs; with `hostButton`, inside Telegram, Telegram's MainButton (painted in
// the brand colour). A sheet that asks for it while its page has it takes it over, and the page gets it back when the sheet
// closes.
export function useMainButton({ text, amount, onClick, enabled = true, waiting = false, progress = false, visible = true, settle = false, target, needsNetwork = true, hostButton = false }: MainButtonOptions): void {
  const id = useId();
  const themeRevision = useThemeStore((state) => state.revision);

  const latest = useRef({ text, onClick, enabled, progress, settle });
  useEffect(() => {
    latest.current = { text, onClick, enabled, progress, settle };
  });

  // Mount: join the stack on top; unmount: leave it (whoever is below is drawn again)
  useEffect(() => {
    let lastPress = { text: '', at: -Infinity };
    let pending = false;
    const press: Press = (event) => {
      const { text: action, onClick: handler, enabled: canPress, progress: running, settle: mustSettle } = latest.current;
      const at = timeOfPress(event);
      if (mustSettle && isEarly(at)) return;
      if (!canPress || running || pending) return;
      if (action === lastPress.text && at - lastPress.at < REPEAT_GUARD_MS) return;
      lastPress = { text: action, at };
      notePress(at);
      const result = handler();
      if (result && typeof (result as Promise<unknown>).finally === 'function') {
        pending = true;
        void (result as Promise<unknown>).finally(() => {
          pending = false;
          lastPress = { text: '', at: -Infinity };
        });
      }
    };
    owners = [...owners, { id, text: '', enabled: false, waiting: false, progress: false, visible: false, needsNetwork: true, hostButton: false, press }];
    return () => {
      owners = owners.filter((owner) => owner.id !== id);
      render();
    };
  }, [id]);

  // themeRevision: the brand colour differs per theme, read it again when the theme changes
  useEffect(() => {
    owners = owners.map((owner) => (owner.id === id ? { ...owner, text, target, amount, enabled, waiting, progress, visible, needsNetwork, hostButton } : owner));
    render();
  }, [id, text, target, amount, enabled, waiting, progress, visible, needsNetwork, hostButton, themeRevision]);
}
