// The Telegram build's device services (PlatformDevice): today's Mini App behaviour, call for call.
//
// `tg` comes through lib/telegram, not ./webapp: that module is the one the unit tests replace with a fake WebApp.
// Nothing here runs at import: lib/telegram may be a test's bare object.
import { hapticFeedback, tg } from '../../lib/telegram';
import type { HapticStyle, HostLocation, PlatformDevice, PushAccess } from '../types';
import { onPageHidden, onPageVisible } from '../visibility';
import {
  applySafeAreas,
  nativeMainButton,
  nativePopup,
  selectionChanged,
  showTelegramBackButton,
  startTelegramChrome,
  useThemeStore,
} from './chrome';

const NO_PUSH: PushAccess = {
  permission: () => Promise.resolve('unsupported'),
  request: () => Promise.resolve('unsupported'),
  token: () => Promise.resolve(null),
  onOpen: () => () => {},
};

export const device: PlatformDevice = {
  kind: 'telegram',
  features: { pullToRefresh: false, sheetSwipeToClose: false, offlineStrip: false, systemBack: false, signOut: false, phonePrompt: true },

  haptic(style: HapticStyle = 'light') {
    if (style === 'selection') selectionChanged();
    else hapticFeedback(style);
  },

  // Through Telegram (openLink) when it is there, else a new tab
  openExternal(url) {
    if (typeof tg.openLink === 'function') {
      tg.openLink(url);
      return;
    }
    window.open(url, '_blank', 'noopener');
  },

  openPayment(url) {
    if (typeof tg.openLink === 'function') {
      tg.openLink(url);
    } else {
      window.open(url, '_blank');
    }
  },

  // Telegram's own share screen (t.me/share/url)
  share(url, text, options) {
    const shareUrl = `https://t.me/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`;
    if (typeof window !== 'undefined' && window.Telegram?.WebApp) {
      window.Telegram.WebApp.openTelegramLink(shareUrl);
    } else if (!options?.hostOnly) {
      window.open(shareUrl, '_blank');
    }
  },

  startLink: () => ({ param: tg.initDataUnsafe?.start_param, launch: tg.initData }),

  // A launch by another link is a new page: nothing ever arrives in a running one
  onStartLink: () => () => {},

  // Telegram's location access only, never the whole WebApp object; the version check is still asked of that object
  location: () => {
    const host = tg as unknown as HostLocation;
    const isVersionAtLeast = host.isVersionAtLeast;
    return {
      isVersionAtLeast: typeof isVersionAtLeast === 'function' ? (version) => isVersionAtLeast.call(host, version) : undefined,
      LocationManager: host.LocationManager,
    };
  },

  language: () => tg.initDataUnsafe?.user?.language_code,

  hostName: () => tg?.platform,
  version: () => Promise.resolve(null),

  // Closes the Mini App (Telegram opens it again with new launch data); outside Telegram, where there is nothing to
  // close, a reload
  close() {
    if (typeof tg.close === 'function') tg.close();
    else window.location.reload();
  },

  reload: () => window.location.reload(),

  lifecycle: () => ({
    // Telegram's own "the Mini App is in front again" (Bot API 8.0)
    onActivated(listener) {
      const app = tg as unknown as { onEvent?: (event: string, cb: () => void) => void; offEvent?: (event: string, cb: () => void) => void } | undefined;
      if (typeof app?.onEvent !== 'function') return () => {};
      try {
        app.onEvent('activated', listener);
      } catch {
        return () => {};
      }
      return () => {
        try {
          app.offEvent?.('activated', listener);
        } catch {
          // an old client
        }
      };
    },
    onBackground: onPageHidden,
    onForeground: onPageVisible,
  }),

  back: (handler) => showTelegramBackButton(handler),
  mainButton: () => nativeMainButton(),
  popup: (title, message, buttons) => nativePopup(title, message, buttons),
  theme: () => useThemeStore.getState().scheme,
  chrome: () => startTelegramChrome(),
  insets: () => applySafeAreas(),
  // Telegram's WebView resizes under the keyboard: there is nothing to follow
  keyboard: () => ({ open: false, height: 0 }),
  push: () => NO_PUSH,
  // The web build is always the current one
  update: () => Promise.resolve('ok'),
};
