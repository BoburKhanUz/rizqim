import { useSyncExternalStore } from 'react';
import { createKeyboardWatch } from '../../features/appshell/keyboard';
import { useMainButtonFallback } from '../../hooks/useMainButton';
import { useLook } from '../../lib/look';
import type { AppHooks, KeyboardState, OfflineState, PullToRefresh } from '../types';
import { isTelegramHost, onViewportChanged, viewportHeight } from './chrome';

// The shared app hooks in Telegram: nothing to do but the keyboard. Pulling down is Telegram's own swipe, the full-screen
// notice covers the app while offline, and Telegram's BackButton is the back.
const NO_PULL: PullToRefresh = { refreshing: false, indicator: null };
const KEYBOARD_CLOSED: KeyboardState = { open: false, height: 0 };
const ONLINE: OfflineState = { offline: false };

// Telegram says nothing about the keyboard: the visible height does, the page's own or Telegram's. A client may make the page
// smaller for the keyboard or lay the keyboard over it, and the page's main button stands on it both ways. On the customer's
// screens only, and where a member of the staff has a shop page open: the staff's keep their tabs while typing, as they
// always did
const keyboard = createKeyboardWatch(() => KEYBOARD_CLOSED, onViewportChanged, viewportHeight);
const notWatched = () => () => {};
const closed = () => KEYBOARD_CLOSED;

export const appHooks: AppHooks = {
  usePullToRefresh: () => NO_PULL,
  useKeyboard: () => {
    const ownButton = useMainButtonFallback((state) => state.owner !== null);
    const watched = useLook() === 'shop' || (ownButton && isTelegramHost());
    return useSyncExternalStore(watched ? keyboard.subscribe : notWatched, watched ? keyboard.get : closed);
  },
  useOffline: () => ONLINE,
  useBackLayer: () => {},
  useResumeRefresh: () => {},
};
