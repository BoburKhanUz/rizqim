// The platform contract of the customer app. One source is built twice: for Telegram (the Mini App, `vite build`) and
// for the installed app (`vite build --mode app`). Everything that depends on the host is behind this contract; the
// build picks the implementation (src/platform/telegram or src/platform/app, alias `#platform-impl`), so the Telegram
// bundle holds no native-shell code and the app bundle no Telegram SDK and no staff screens.
//
// FROZEN in C1-W1. The later rows fill in src/platform/app/** only; a change here is the integrator's (C1-I).
//
// The contract is one interface, `Platform`, served from four places so that a module which only needs a tick of
// haptics does not load the session code (and the Telegram build keeps the chunks and the module graph it had):
//
//   PlatformDevice   `platform`                    src/platform/index.ts     call it from anywhere
//   PlatformAccount  identity, storage, session,   #platform-impl/{launchData,storage,useAuth,signIn}
//                    renew, accessToken,
//                    leave                         reached through lib/session, lib/userStorage, lib/launch,
//                                                  lib/launchStart, lib/leaveAccount, hooks/useTelegramAuth,
//                                                  services/api (names kept)
//   PlatformShell    `shell`                       src/platform/shell.ts     App.tsx only
//   AppHooks         usePullToRefresh, ...         src/platform/hooks.ts     screens (the app's implementation:
//                                                  src/platform/app/appHooks.ts, owned by C1-W3)
import type { ComponentType, ReactElement, ReactNode } from 'react';
import type { QueryKey } from '@tanstack/react-query';
import type { StateStorage } from 'zustand/middleware';
import type { User } from '../types';

export type PlatformKind = 'telegram' | 'app';

/** What differs in behaviour between the builds and is asked by screens (never `kind === ...` for these). */
export interface PlatformFeatures {
  /** Pull down to refresh. App only: in Telegram the pull is Telegram's own swipe. */
  pullToRefresh: boolean;
  /** A bottom sheet closes when swiped down. App only: below Bot API 7.7 a vertical swipe closes the Mini App. */
  sheetSwipeToClose: boolean;
  /** Without a connection: a thin strip over the cached page (app) instead of the full-screen notice (Telegram). */
  offlineStrip: boolean;
  /** The system back (Android button and gesture) is handled by the app: layers first, then history, then tabs. */
  systemBack: boolean;
  /** The account can be signed out by the user (app). In Telegram the account is the Telegram account. */
  signOut: boolean;
  /**
   * An account with no phone number is asked for one when the app opens (Telegram: App.tsx PhonePromptModal, with its
   * save-without-code path where the server does not require SMS). Never in the app: signing in proved the number.
   */
  phonePrompt: boolean;
}

export type HapticImpact = 'light' | 'medium' | 'heavy' | 'rigid' | 'soft';
export type HapticNotification = 'success' | 'error' | 'warning';
/** 'selection': a light tick for a changed selection (a tab, a stepper). */
export type HapticStyle = HapticImpact | HapticNotification | 'selection';

/** What opened the app: Telegram's start_param, or (app) a links.rizqim.uz link or a tapped notification. */
export interface StartLink {
  /** The raw parameter (`s_<uuid>` ...); undefined: none. */
  param: string | undefined;
  /**
   * What tells one launch from the next (Telegram: the signed initData; app: the id of this opening); '' when there is
   * none. The once-per-launch marks (lib/launchStart.ts, kept in sessionStorage) are keyed by it: the app's process
   * lives for days, so the same link opened again must carry a new value.
   */
  launch: string;
}

/** The host's own location access, shaped as Telegram's LocationManager (Bot API 8.0), as far as it is used. */
export interface HostLocation {
  isVersionAtLeast?: (version: string) => boolean;
  LocationManager?: {
    isInited: boolean;
    isLocationAvailable: boolean;
    init(callback?: (isInitialized: boolean) => unknown): unknown;
    getLocation(callback: (data: { latitude: number; longitude: number } | null) => unknown): unknown;
  };
}

export interface Lifecycle {
  /** The host's own "the app is in front again" signal, besides the page's visibility. Returns the unsubscribe. */
  onActivated(listener: () => void): () => void;
  /** The app left the screen (Telegram: the page became hidden; app: the shell's state change). Returns the unsubscribe. */
  onBackground(listener: () => void): () => void;
  /** The app is on the screen again, after having left it. Returns the unsubscribe. */
  onForeground(listener: () => void): () => void;
}

export interface NativeMainButtonParams {
  text: string;
  enabled: boolean;
  progress: boolean;
  visible: boolean;
  color: string | null;
  textColor: string | null;
}

export interface NativeMainButton {
  update(params: NativeMainButtonParams): void;
  /** Returns the function that removes the handler. */
  onClick(handler: () => void): () => unknown;
  hide(): void;
}

export interface PopupButtonSpec {
  id: string;
  text: string;
  type?: 'default' | 'destructive' | 'cancel';
}

export type ColorScheme = 'light' | 'dark';

export interface KeyboardState {
  open: boolean;
  /** Height in CSS px the keyboard covers; 0 when closed or unknown. */
  height: number;
}

export type PushPermission = 'granted' | 'denied' | 'prompt' | 'unsupported';

export interface PushAccess {
  permission(): Promise<PushPermission>;
  /** Asks the system. Only ever called from the two places the plan names (after the first order, the profile row). */
  request(): Promise<PushPermission>;
  /** The device token to register with the server; null: none (no permission, no Google services). */
  token(): Promise<string | null>;
  /** A notification was tapped: its data payload. Returns the unsubscribe. */
  onOpen(listener: (data: Record<string, string>) => void): () => void;
}

/** GET /app/config `release.state`. */
export type UpdateState = 'ok' | 'update_available' | 'outdated';

export interface PlatformDevice {
  readonly kind: PlatformKind;
  readonly features: PlatformFeatures;

  haptic(style?: HapticStyle): void;
  /** A link that leaves the app: a document, a map route, a receipt. Never navigates the app's own WebView. */
  openExternal(url: string): void;
  /** The payment page of an order (https only, lib/orderPayment.ts). */
  openPayment(url: string): void;
  /**
   * Offers `url` with `text` to send to someone (Telegram: its share screen; app: the system share sheet).
   * `hostOnly`: where the host has no share screen, do nothing instead of falling back to a new tab.
   */
  share(url: string, text: string, options?: { hostOnly?: boolean }): void;
  startLink(): StartLink;
  /**
   * A link or a tapped notification arrived while the app was already running (app only: in Telegram a launch is a
   * new page, so the listener is never called). Returns the unsubscribe.
   */
  onStartLink(listener: (link: StartLink) => void): () => void;
  /** null: the host has no location access of its own, the browser API is used (features/address/geolocation.ts). */
  location(): HostLocation | null;
  /** The language the host suggests ('uz', 'ru', 'en', or anything else); undefined: none. */
  language(): string | undefined;
  /** The host's name for analytics (`android`, `ios`, `tdesktop`, `web` ...); undefined: unknown. */
  hostName(): string | undefined;
  /** The version of the installed package, to be read out to support; null: none (Telegram: the web build is always current). */
  version(): Promise<string | null>;
  /** Leaves the app so that it starts again (Telegram: closes the Mini App; outside it: reloads the page). */
  close(): void;
  /**
   * "Try again" after a failure the screen cannot recover from (Telegram: reloads the page; app, C1-W3: sends the
   * requests again and resets the error boundary, without a page reload).
   */
  reload(): void;
  lifecycle(): Lifecycle;

  /** The host's back control calls `handler`; returns the cleanup. False: the host has none (the page keeps its own). */
  back(handler: () => void): (() => void) | false;
  /** null: the host has no main button, components/ui/MainButtonHost.tsx draws one. */
  mainButton(): NativeMainButton | null;
  /** False: the host shows no popups (or not this one), components/ui/DialogHost.tsx draws it. */
  popup(title: string | undefined, message: string, buttons: PopupButtonSpec[]): Promise<string | null> | false;
  /** The scheme the host asks for; null: none, the system setting decides (CSS). */
  theme(): ColorScheme | null;
  /** Starts following the host's theme, bars and safe areas. Returns the function that stops it. */
  chrome(): () => void;
  /** Publishes the host's safe areas to CSS (where the host knows better than env(safe-area-inset-*)). */
  insets(): void;
  keyboard(): KeyboardState;
  push(): PushAccess;
  /** Whether this build may still talk to the server (app: GET /app/config). The web build is always current. */
  update(): Promise<UpdateState>;
}

/** What useSession hands the app shell (today's useTelegramAuth). */
export interface PlatformSession {
  isAuthenticating: boolean;
  error: string | null;
  /** No sign-in of this page can succeed: the error screen offers leaving the app instead of a retry. */
  reopen: boolean;
  isAuthenticated: boolean;
  token: string | null;
  user: User | null;
}

export interface PlatformAccount {
  /**
   * Who has the app open: the namespace of the per-user stores, and whose session may be used. null: nobody is known.
   * Telegram: the Telegram id of this launch. App: the signed-in account; cleared on sign-out.
   */
  identity(): string | null;
  /**
   * The storage of the per-user stores. `base` is the device's localStorage under the user's own keys (or memory when
   * nobody is known). Telegram: `base` itself. App: the session and the open checkout attempt go to the native store.
   */
  storage(base: StateStorage): StateStorage;
  /**
   * A hook: runs the sign-in at launch and whenever a new one is asked for (lib/session.ts), and says how it stands.
   * (The plan's `signIn()`: in Telegram the hook signs in with the launch data; in the app the Gate's screens do.)
   */
  useSession(): PlatformSession;
  /** A request was refused with 401: a new token, or null when the session cannot be renewed. One at a time. */
  renew(): Promise<string | null>;
  /**
   * A request sent again with a renewed token was refused with 401 too: whether that ends the session. `body` is the answer's,
   * `sentWith` the token it was sent with. Telegram: always. App: only with the server's own `data.reason`.
   */
  endsSession(body: unknown, sentWith: string | null): boolean;
  /**
   * The token to send right now, for what authorises itself outside the API client (the socket's channel auth on
   * every reconnect). Telegram: the stored 30-day token. App: the current 15-minute token, renewed first when it is
   * about to run out. null: signed out.
   */
  accessToken(): Promise<string | null>;
  /** The person signs out by their own wish (lib/leaveAccount.ts). A session that no longer holds ends in lib/session.ts. */
  leave(): void;
}

export interface PlatformShell {
  /** Stands between the launch and the app: Telegram: the "only in Telegram" notice; app: the sign-in screens. */
  Gate: ComponentType<{ children: ReactNode }>;
  /** The <Route> elements besides the customer's own (Telegram: the staff screens; app: none). */
  routes(): ReactNode;
  /** /profile for an account that is not a customer (Telegram: the staff profile). null: there is no such account. */
  staffProfile(): ReactElement | null;
}

/* ----------------------------------------------------------------------------------------------------- app hooks */
// The hooks the screen rows share (C1-W3 implements them for the app; in Telegram they are the constants below, for
// good). A screen calls them unconditionally and renders what they return; it never asks which build it is in.

export interface PullToRefresh {
  /** True while the refresh runs. */
  refreshing: boolean;
  /** Place at the top of the page's content; null when there is nothing to draw (always, in Telegram). */
  indicator: ReactNode;
}

export interface PullToRefreshOptions {
  /** false: the pull does nothing for now (say, a sheet is open). Default true. */
  enabled?: boolean;
}

export interface OfflineState {
  /** No connection: writing controls are disabled. Always false in Telegram (the full-screen notice covers the app). */
  offline: boolean;
}

export interface AppHooks {
  /** Pulling the page down runs `refresh` (the page's own refetch). */
  usePullToRefresh(refresh: () => Promise<unknown> | void, options?: PullToRefreshOptions): PullToRefresh;
  /** The on-screen keyboard. In Telegram told by the visible height, on the customer's screens only (staff: always closed). */
  useKeyboard(): KeyboardState;
  useOffline(): OfflineState;
  /**
   * Back order, step 1: while `open`, the system back calls `close` instead of leaving the page (a sheet, a dialog, the
   * map picker). The layer opened last is closed first. Steps 2 and 3 (history, then the tabs) are the shell's.
   */
  useBackLayer(open: boolean, close: () => void): void;
  /**
   * When the app comes back to the front after `afterMs` or longer in the background (default 0: always), the queries
   * under `keys` are read again. Nothing in Telegram (it usually opens the page anew).
   */
  useResumeRefresh(keys: readonly QueryKey[], afterMs?: number): void;
}

export interface Platform extends PlatformDevice, PlatformAccount, PlatformShell, AppHooks {}
