import { useSyncExternalStore } from 'react';
import { createKeyboardWatch } from '../../features/appshell/keyboard';
import { useLook } from '../../lib/look';
import type { AppHooks, KeyboardState, OfflineState, PullToRefresh } from '../types';

// The shared app hooks in Telegram: nothing to do but the keyboard. Pulling down is Telegram's own swipe, the full-screen
// notice covers the app while offline, and Telegram's BackButton is the back.
const NO_PULL: PullToRefresh = { refreshing: false, indicator: null };
const KEYBOARD_CLOSED: KeyboardState = { open: false, height: 0 };
const ONLINE: OfflineState = { offline: false };

// Telegram says nothing about the keyboard: the page's visible height does. On the customer's screens only: the staff's
// keep their tabs while typing, as they always did
const keyboard = createKeyboardWatch(() => KEYBOARD_CLOSED, () => () => {});
const notWatched = () => () => {};
const closed = () => KEYBOARD_CLOSED;

export const appHooks: AppHooks = {
  usePullToRefresh: () => NO_PULL,
  useKeyboard: () => {
    const watched = useLook() === 'shop';
    return useSyncExternalStore(watched ? keyboard.subscribe : notWatched, watched ? keyboard.get : closed);
  },
  useOffline: () => ONLINE,
  useBackLayer: () => {},
  useResumeRefresh: () => {},
};
