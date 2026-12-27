import type { AppHooks, KeyboardState, OfflineState, PullToRefresh } from '../types';

// The shared app hooks in the installed app. C1-W1: the harmless defaults (the same as in Telegram), so that the
// screen rows can call them already. C1-W3 owns this file and implements them here: pull to refresh, the keyboard's state,
// the offline strip's state, the back order (layers, then history, then the tabs) and the refresh on coming back.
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
