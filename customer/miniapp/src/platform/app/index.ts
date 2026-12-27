// The installed app's device services (PlatformDevice). C1-W1: every member has a harmless default (nothing, or what a
// plain browser can do, or the in-app fallback the Mini App already has outside Telegram). The later rows fill them in:
// the native calls in ./native.ts (C1-N), the shell behaviour (C1-W3).
import type { PlatformDevice } from '../types';
import { onPageHidden, onPageVisible } from '../visibility';
import { reloadPage } from '../../features/appshell/reload';
import { nativeMainButton, nativePopup, showTelegramBackButton, startTelegramChrome, applySafeAreas, useThemeStore } from './chrome';
import { loadAppConfig } from './gate/appConfig';
import { launchStart } from './launchData';
import { native } from './native';
import { sessionBridge } from './session/bridge';

const LANGUAGES = ['uz', 'ru', 'en'];

export const device: PlatformDevice = {
  kind: 'app',
  features: { pullToRefresh: true, sheetSwipeToClose: true, offlineStrip: true, systemBack: true, signOut: true, phonePrompt: false },

  haptic: (style = 'light') => native().haptic(style),
  openExternal: (url) => native().openExternal(url),
  openPayment: (url) => native().openPayment(url),
  share: (url, text) => native().share(url, text),
  // A link or a tapped notification that opened the app (C1-N); each opening is its own launch
  startLink: () => launchStart(),
  onStartLink: (listener) => native().onStartLink((opened) => listener({ param: opened.param, launch: `${opened.id}|${opened.param}` })),
  // The browser API, with the shell's permission (features/address/geolocation.ts falls back to it)
  location: () => null,
  // The system language, when it is one of the app's
  language: () => {
    const system = typeof navigator === 'undefined' ? '' : (navigator.language ?? '').slice(0, 2).toLowerCase();
    return LANGUAGES.includes(system) ? system : undefined;
  },
  hostName: () => native().hostName(),
  version: () => sessionBridge().device().then((device) => device.appVersion, () => null),
  close: () => native().restart(),
  // The page is drawn anew and its requests are sent again, without a page reload
  reload: () => reloadPage(() => native().restart()),
  // C1-N: the shell's own state change for background and foreground
  lifecycle: () => ({ onActivated: (listener) => native().onActive(listener), onBackground: onPageHidden, onForeground: onPageVisible }),

  back: (handler) => showTelegramBackButton(handler),
  mainButton: () => nativeMainButton(),
  popup: (title, message, buttons) => nativePopup(title, message, buttons),
  theme: () => useThemeStore.getState().scheme,
  chrome: () => startTelegramChrome(),
  insets: () => applySafeAreas(),
  keyboard: () => native().keyboard(),
  push: () => native().push,
  // GET /app/config (./gate/appConfig.ts)
  update: () => loadAppConfig().then((config) => config.release),
};
