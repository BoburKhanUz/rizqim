import type { AppHooks, KeyboardState, OfflineState, PullToRefresh } from '../types';

// The shared app hooks in Telegram: nothing to do, for good. Pulling down is Telegram's own swipe, the WebView resizes
// under the keyboard, the full-screen notice covers the app while offline, and Telegram's BackButton is the back.
const NO_PULL: PullToRefresh = { refreshing: false, indicator: null };
const KEYBOARD_CLOSED: KeyboardState = { open: false, height: 0 };
const ONLINE: OfflineState = { offline: false };

export const appHooks: AppHooks = {
  usePullToRefresh: () => NO_PULL,
  useKeyboard: () => KEYBOARD_CLOSED,
  useOffline: () => ONLINE,
  useBackLayer: () => {},
  useResumeRefresh: () => {},
};
