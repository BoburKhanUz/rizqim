// The host's chrome in the installed app, under the names lib/twa has always exported (the callers do not change).
// There is no Telegram here: no native main button and no native popups (the in-app ones are drawn,
// components/ui/MainButtonHost.tsx and DialogHost.tsx), the theme is the system's (CSS prefers-color-scheme) and the
// safe areas are env(safe-area-inset-*) (index.css). C1-W3 / C1-N: the system bars' colours, the system back.
import { resolveCssColor, useThemeStore } from '../theme';
import type { ColorScheme, NativeMainButton, NativeMainButtonParams, PopupButtonSpec } from '../types';
import { native } from './native';

export type { ColorScheme, NativeMainButtonParams, PopupButtonSpec };
export { resolveCssColor, useThemeStore };

// Never a Telegram host, whatever the Bot API version asked about
export function isTelegramHost(): boolean {
  return false;
}

export const supports: (version: string) => boolean = () => false;

export function selectionChanged(): void {
  native().haptic('selection');
}

export function notificationOccurred(type: 'success' | 'error' | 'warning'): void {
  native().haptic(type);
}

// Nothing to publish: index.css reads env(safe-area-inset-*) when the host gives no values
export function applySafeAreas(): void {}

// The theme is the system's and nothing is followed yet; returns the function that stops it
export function startTelegramChrome(): () => void {
  return () => {};
}

// The host says nothing of the visible height here: the shell's own keyboard events do (native.ts)
export const viewportHeight: () => number | undefined = () => undefined;

export const onViewportChanged: (listener: () => void) => () => void = () => () => {};

// False: the page keeps its own back control. (The system back is C1-W3: src/platform/app/appHooks.ts.)
export const showTelegramBackButton: (onBack: () => void) => (() => void) | false = () => false;

export function hideTelegramBackButton(): void {}

// null: the in-page main button is drawn
export function nativeMainButton(): NativeMainButton | null {
  return null;
}

// False: the in-app dialog is drawn
export const nativePopup: (title: string | undefined, message: string, buttons: PopupButtonSpec[]) => Promise<string | null> | false = () => false;
