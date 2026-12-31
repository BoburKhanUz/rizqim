// The Telegram Mini App chrome: theme sync, header/background colours, swipes, haptics, BackButton, MainButton and
// native popups. Every call is guarded by the Bot API version it needs (tg.isVersionAtLeast), so an old client
// never throws, and does nothing outside a real Telegram client (a browser, the e2e tests), where the in-app
// fallbacks take over (components/ui/DialogHost.tsx, components/ui/MainButtonHost.tsx).

// Through lib/telegram, not ./webapp: that module is the one the unit tests replace with a fake WebApp
import { tg } from '../../lib/telegram';
import { resolveCssColor, useThemeStore } from '../theme';
import type { HostViewport } from '../../features/appshell/keyboard';
import type { ColorScheme, NativeMainButtonParams, PopupButtonSpec } from '../types';

export type { ColorScheme, NativeMainButtonParams, PopupButtonSpec };
export { resolveCssColor, useThemeStore };

type WebApp = typeof tg;

// The WebApp object, when there is one with the given method (tests mock lib/telegram with a bare object).
const webApp = (): Partial<WebApp> | undefined => (tg ?? undefined) as Partial<WebApp> | undefined;

// True when a Telegram client hosts the page: launch data is there AND there is a client to talk to (the native
// webview proxy, the Windows host, or the web client's parent frame). A page that only has launch data (a browser
// with test parameters, the e2e tests) is not hosted: Telegram's buttons and popups would never answer there.
export function isTelegramHost(): boolean {
  const app = webApp();
  if (!app?.initData) return false;
  const w = window as Window & { TelegramWebviewProxy?: unknown; external?: unknown };
  if (w.TelegramWebviewProxy !== undefined) return true;
  if (w.external && typeof w.external === 'object' && 'notify' in w.external) return true;
  try {
    return window.parent != null && window.parent !== window;
  } catch {
    return true; // a cross-origin parent: an iframe inside web.telegram.org
  }
}

// The client runs Bot API `version` or newer (and hosts the page).
export function supports(version: string): boolean {
  const app = webApp();
  if (!isTelegramHost() || typeof app?.isVersionAtLeast !== 'function') return false;
  try {
    return app.isVersionAtLeast(version);
  } catch {
    return false;
  }
}

// Runs `call`, swallowing what an unsupported method throws (WebAppMethodUnsupported, WebAppPopupOpened ...).
function safely(call: () => void): boolean {
  try {
    call();
    return true;
  } catch {
    return false;
  }
}

/* ------------------------------------------------------------------ haptics */

// A light tick for a changed selection: a tab, a bottom-nav item, a segmented control, a stepper.
export function selectionChanged(): void {
  const haptics = webApp()?.HapticFeedback;
  if (!supports('6.1') || typeof haptics?.selectionChanged !== 'function') return;
  safely(() => haptics.selectionChanged());
}

// The outcome of an action: 'success' after it went through, 'error' when it failed, 'warning' before a risky one.
export function notificationOccurred(type: 'success' | 'error' | 'warning'): void {
  const haptics = webApp()?.HapticFeedback;
  if (!supports('6.1') || typeof haptics?.notificationOccurred !== 'function') return;
  safely(() => haptics.notificationOccurred(type));
}

/* -------------------------------------------------------------------- theme */

// The scheme Telegram asks for, or null when it gave no theme (not opened from Telegram).
function telegramScheme(): ColorScheme | null {
  const app = webApp();
  if (!app?.initData || !app.themeParams?.bg_color) return null;
  return app.colorScheme === 'dark' ? 'dark' : app.colorScheme === 'light' ? 'light' : null;
}

// <html data-theme>, then Telegram's header, background and bottom bar in the page colour.
function applyTheme(): void {
  const scheme = telegramScheme();
  const root = document.documentElement;
  if (scheme) root.dataset.theme = scheme;
  else delete root.dataset.theme;
  useThemeStore.setState((state) => ({ scheme, revision: state.revision + 1 }));

  const app = webApp();
  if (!app || !supports('6.1')) return;
  const page = resolveCssColor('var(--rz-page)');
  // Custom header colours need 6.9; before, only the theme keys are allowed (the page is the secondary bg)
  if (typeof app.setHeaderColor === 'function') {
    safely(() => app.setHeaderColor!(supports('6.9') && page ? page : 'secondary_bg_color'));
  }
  if (page && typeof app.setBackgroundColor === 'function') {
    safely(() => app.setBackgroundColor!(page));
  }
  if (page && supports('7.10') && typeof app.setBottomBarColor === 'function') {
    safely(() => app.setBottomBarColor!(page));
  }
}

/* --------------------------------------------------------------- safe areas */

// Bot API 8.0 (https://core.telegram.org/bots/webapps): `safeAreaInset` is the device's own safe area (status bar,
// notch, home indicator, landscape cut-outs), `contentSafeAreaInset` the band Telegram's own controls cover inside it
// (in full-screen: the "Close" and "⌄ ⋯" buttons at the top). Both are 0 in the normal (half / expanded) mode.
// telegram-web-app.js already mirrors them as --tg-safe-area-inset-* and --tg-content-safe-area-inset-*; they are
// published again here as --rz-tg-safe-* / --rz-tg-content-* so the layout does not depend on that script's version
// (index.css takes the larger of the two, so nothing is counted twice).
type Inset = Partial<Record<InsetSide, number>>;
type InsetSide = 'top' | 'bottom' | 'left' | 'right';
const SIDES: InsetSide[] = ['top', 'bottom', 'left', 'right'];
type FullscreenApp = { safeAreaInset?: Inset; contentSafeAreaInset?: Inset; isFullscreen?: boolean };
// The events that change the insets (orientation, entering / leaving full-screen)
const INSET_EVENTS = ['safeAreaChanged', 'contentSafeAreaChanged', 'fullscreenChanged'] as const;

const px = (value: unknown) => `${typeof value === 'number' && Number.isFinite(value) && value > 0 ? value : 0}px`;

// Publishes the insets and <html data-fullscreen>; outside Telegram or on a client before 8.0 it removes them
// (index.css then falls back to env(safe-area-inset-*)).
export function applySafeAreas(): void {
  const root = document.documentElement;
  const app = webApp() as (Partial<WebApp> & FullscreenApp) | undefined;
  const known = supports('8.0') && app !== undefined;
  for (const side of SIDES) {
    if (known) {
      root.style.setProperty(`--rz-tg-safe-${side}`, px(app.safeAreaInset?.[side]));
      root.style.setProperty(`--rz-tg-content-${side}`, px(app.contentSafeAreaInset?.[side]));
    } else {
      root.style.removeProperty(`--rz-tg-safe-${side}`);
      root.style.removeProperty(`--rz-tg-content-${side}`);
    }
  }
  if (known && app.isFullscreen) root.dataset.fullscreen = 'true';
  else delete root.dataset.fullscreen;
}

// Starts following Telegram's theme and safe areas (and sets up the chrome once). Returns the function that stops it.
// The app never asks for full-screen itself (requestFullscreen): the user, or the bot's Mini App setting in
// BotFather, decides; the layout follows whichever mode Telegram opens it in.
export function startTelegramChrome(): () => void {
  applyTheme();
  applySafeAreas();
  const app = webApp();
  if (supports('7.7') && typeof app?.disableVerticalSwipes === 'function') {
    // Scrolling a long list must not pull the whole Mini App down and close it
    safely(() => app.disableVerticalSwipes!());
  }
  if (typeof app?.onEvent !== 'function') return () => {};
  // The SDK's event list predates Bot API 8.0
  const on = app.onEvent as (event: string, handler: () => void) => void;
  const off = app.offEvent as ((event: string, handler: () => void) => void) | undefined;
  const onThemeChanged = () => applyTheme();
  const onInsetsChanged = () => applySafeAreas();
  safely(() => on.call(app, 'themeChanged', onThemeChanged));
  for (const event of INSET_EVENTS) safely(() => on.call(app, event, onInsetsChanged));
  return () => {
    if (typeof off !== 'function') return;
    safely(() => off.call(app, 'themeChanged', onThemeChanged));
    for (const event of INSET_EVENTS) safely(() => off.call(app, event, onInsetsChanged));
  };
}

/* ----------------------------------------------------------------- viewport */

// What is seen of the page, as Telegram tells it: less while a keyboard is open, and while the panel is open only by half.
// undefined: it says nothing, or nothing that can be a height
export function hostViewport(): HostViewport | undefined {
  const app = webApp();
  if (!isTelegramHost() || !app) return undefined;
  const { viewportHeight: height, viewportStableHeight: stable, isExpanded } = app;
  return Number.isFinite(height) && Number.isFinite(stable) ? { height: height!, stable: stable!, expanded: isExpanded !== false } : undefined;
}

export function onViewportChanged(listener: () => void): () => void {
  const app = webApp();
  if (typeof app?.onEvent !== 'function') return () => {};
  safely(() => app.onEvent!('viewportChanged', listener));
  return () => safely(() => app.offEvent?.('viewportChanged', listener));
}

/* -------------------------------------------------------------- back button */

// Shows Telegram's BackButton and calls `onBack` when it is pressed; returns the cleanup. False: not available
// (the page keeps its own back control).
export function showTelegramBackButton(onBack: () => void): (() => void) | false {
  const button = webApp()?.BackButton;
  if (!supports('6.1') || !button) return false;
  safely(() => {
    button.onClick(onBack);
    button.show();
  });
  return () => {
    safely(() => {
      button.offClick(onBack);
      button.hide();
    });
  };
}

export function hideTelegramBackButton(): void {
  const button = webApp()?.BackButton;
  if (!supports('6.1') || !button) return;
  safely(() => button.hide());
}

/* -------------------------------------------------------------- main button */

// Telegram's MainButton, or null when the client has none (then the in-page fallback is drawn).
export function nativeMainButton() {
  const button = webApp()?.MainButton;
  if (!isTelegramHost() || !button || typeof button.setParams !== 'function') return null;
  return {
    update({ text, enabled, progress, visible, color, textColor }: NativeMainButtonParams) {
      safely(() => {
        button.setParams({
          text,
          is_active: enabled && !progress,
          is_visible: visible,
          ...(color ? { color } : {}),
          ...(textColor ? { text_color: textColor } : {}),
        });
        if (progress) button.showProgress(false);
        else button.hideProgress();
      });
    },
    onClick(handler: () => void) {
      safely(() => button.onClick(handler));
      return () => safely(() => button.offClick(handler));
    },
    hide() {
      safely(() => {
        button.hideProgress();
        button.hide();
      });
    },
  };
}

/* ------------------------------------------------------------------ popups */

// Telegram's own limits: a longer popup is drawn in-app instead
const POPUP_TITLE_MAX = 64;
const POPUP_MESSAGE_MAX = 256;

// Shows a native popup; resolves with the id of the pressed button (null: dismissed). False: not available.
export function nativePopup(title: string | undefined, message: string, buttons: PopupButtonSpec[]): Promise<string | null> | false {
  const app = webApp();
  if (!supports('6.2') || typeof app?.showPopup !== 'function') return false;
  if ((title?.length ?? 0) > POPUP_TITLE_MAX || message.length > POPUP_MESSAGE_MAX || buttons.length < 1 || buttons.length > 3) return false;
  let answer: (id: string | null) => void = () => {};
  const pressed = new Promise<string | null>((resolve) => {
    answer = resolve;
  });
  const shown = safely(() =>
    app.showPopup!(
      {
        ...(title ? { title } : {}),
        message,
        buttons: buttons.map((button) =>
          button.type === 'cancel'
            ? { id: button.id, type: 'cancel' as const }
            : { id: button.id, type: button.type ?? 'default', text: button.text },
        ),
      },
      (id) => answer(id ? id : null),
    ),
  );
  // Throws when another popup is open, among others: then the caller draws its own
  return shown ? pressed : false;
}
