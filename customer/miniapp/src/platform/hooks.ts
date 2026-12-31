// The hooks the screens share between the two builds (see ./types.ts, AppHooks). Call them unconditionally:
//
//   const pull = usePullToRefresh(() => refetch());      // {pull.indicator} at the top of the page
//   const { open: keyboardOpen } = useKeyboard();
//   const { offline } = useOffline();                    // disable the writing controls
//   useBackLayer(isSheetOpen, closeSheet);               // the system back closes the sheet first
//   useResumeRefresh([ORDERS_KEY], 5 * 60_000);          // read again after 5 minutes in the background
//
// In Telegram all but the keyboard do nothing (pull to refresh and the system back are the app build's). The app's implementation is
// src/platform/app/appHooks.ts (C1-W3).
import { appHooks } from '#platform-impl/appHooks';
import type { AppHooks } from './types';

const hooks: AppHooks = appHooks;

export const usePullToRefresh: AppHooks['usePullToRefresh'] = (refresh, options) => hooks.usePullToRefresh(refresh, options);
export const useKeyboard: AppHooks['useKeyboard'] = () => hooks.useKeyboard();
export const useOffline: AppHooks['useOffline'] = () => hooks.useOffline();
export const useBackLayer: AppHooks['useBackLayer'] = (open, close) => hooks.useBackLayer(open, close);
export const useResumeRefresh: AppHooks['useResumeRefresh'] = (keys, afterMs) => hooks.useResumeRefresh(keys, afterMs);
