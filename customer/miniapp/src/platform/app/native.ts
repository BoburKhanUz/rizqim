// The native side of the installed app, as far as the web code calls it. One narrow object: in the app it is built from
// the Capacitor plugins (./native/capacitor.ts, the only place that imports `@capacitor/*`); in a plain browser it is the
// web defaults below. NOT part of the frozen contract (../types.ts): C1-N owns this shape.
//
// The Playwright `app` project runs the app build in a browser with a fake of this object (e2e/app/fakeNative.ts). It
// is only honoured in a build made with VITE_FAKE_NATIVE=true: a release build never reads it.
import type { HapticStyle, KeyboardState, PushAccess } from '../types';
import { capacitorBridge } from './native/capacitor';
import type { SessionBridge } from './session/SessionBridge';

export interface NativeBridge {
  haptic(style: HapticStyle): void;
  /** Outside the app: the system browser. */
  openExternal(url: string): void;
  /** The payment page: a browser tab over the app (Custom Tab) that comes back to it. */
  openPayment(url: string): void;
  /** The system share sheet. */
  share(url: string, text: string): void;
  /** Leaves the app so that it starts again. */
  restart(): void;
  /** The system back (Android button and gesture). Returns the unsubscribe. */
  onBack(listener: () => void): () => void;
  /** Puts the app in the background without closing it (App.minimizeApp): the back on the first screen. */
  toBackground(): void;
  /** The app came to the front. Returns the unsubscribe. */
  onActive(listener: () => void): () => void;
  /**
   * What opened the app last, if anything: a links.rizqim.uz link or a tapped notification, already turned into the
   * start parameter the Mini App knows (`/s/<uuid>` -> `s_<uuid>`; unknown paths are dropped, plan section 8), with an
   * id that is new for every opening.
   */
  startLink(): { param: string; id: string } | undefined;
  /** The same, for a link or notification that arrives while the app is running. Returns the unsubscribe. */
  onStartLink(listener: (opened: { param: string; id: string }) => void): () => void;
  /** The text copied after this moment (epoch ms) and when it was; null: none. Android may tell the person that it was read. */
  copiedText(after: number): Promise<{ text: string; at: number } | null>;
  keyboard(): KeyboardState;
  /** `keyboard()` has changed (it opened, closed or grew). Returns the unsubscribe. */
  onKeyboard(listener: () => void): () => void;
  /** 'android' or 'ios'; undefined in a plain browser. */
  hostName(): string | undefined;
  push: PushAccess;
  /** The session plugin (./session/SessionBridge.ts); absent in a plain browser. */
  session?: SessionBridge;
}

export const FAKE_NATIVE_KEY = '__rizqimNative';

const web: NativeBridge = {
  haptic: () => {},
  openExternal: (url) => {
    window.open(url, '_blank', 'noopener');
  },
  openPayment: (url) => {
    window.open(url, '_blank', 'noopener');
  },
  share: (url, text) => {
    if (typeof navigator !== 'undefined' && typeof navigator.share === 'function') void navigator.share({ url, text }).catch(() => {});
  },
  restart: () => window.location.reload(),
  onBack: () => () => {},
  toBackground: () => {},
  onActive: () => () => {},
  startLink: () => undefined,
  onStartLink: () => () => {},
  copiedText: () => Promise.resolve(null),
  keyboard: () => ({ open: false, height: 0 }),
  onKeyboard: () => () => {},
  hostName: () => undefined,
  push: {
    permission: () => Promise.resolve('unsupported'),
    request: () => Promise.resolve('unsupported'),
    token: () => Promise.resolve(null),
    onOpen: () => () => {},
  },
};

const fakeAllowed = import.meta.env.VITE_FAKE_NATIVE === 'true';

// The bridge of this page: looked up on every call, so a test can install its fake before or after the app loads
export function native(): NativeBridge {
  if (fakeAllowed && typeof window !== 'undefined') {
    const fake = (window as unknown as Record<string, Partial<NativeBridge> | undefined>)[FAKE_NATIVE_KEY];
    if (fake) return { ...web, ...fake, push: { ...web.push, ...fake.push } };
  }
  return capacitorBridge() ?? web;
}
