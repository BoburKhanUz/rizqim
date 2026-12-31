// The native side of the installed app, faked in the browser: the Playwright `app` project runs the app build
// (vite build --mode app, with VITE_FAKE_NATIVE=true) with this object in place of the Capacitor plugins. It has the
// shape the web code calls (src/platform/app/native.ts, NativeBridge): every call is recorded, and a test plays the
// device's part (the back button, the app coming to the front, the keyboard, a tapped notification).
import type { Page } from '@playwright/test'

// Where src/platform/app/native.ts looks for the fake (FAKE_NATIVE_KEY)
export const FAKE_NATIVE_KEY = '__rizqimNative'

export interface NativeCall {
  method: string
  args: unknown[]
}

export interface FakeNativeOptions {
  /** What opened the app (NativeBridge.startLink): the start parameter and the id of this opening. */
  startLink?: { param: string; id: string }
  /** What the system answers a notification permission request with. Default 'granted'. */
  pushPermission?: 'granted' | 'denied'
  pushToken?: string
}

export interface FakeNative {
  /** Every call the page made on the bridge, in order. */
  calls(): Promise<NativeCall[]>
  callsTo(method: string): Promise<NativeCall[]>
  /** The system back (Android button or gesture). Resolves with how many listeners heard it. */
  back(): Promise<number>
  /** The app came to the front. */
  activate(): Promise<number>
  /** The on-screen keyboard opened (height in CSS px) or closed (0). */
  keyboard(height: number): Promise<void>
  /** A notification was tapped. */
  openPush(data: Record<string, string>): Promise<number>
  /** A link (or notification) opened the app while it was running. */
  openLink(opened: { param: string; id: string }): Promise<number>
  /** A text was copied in another app (NativeBridge.copiedText). */
  copy(text: string): Promise<void>
}

// Installs the fake before any script of the page runs, on this and every later load of the page.
export async function installFakeNative(page: Page, options: FakeNativeOptions = {}): Promise<FakeNative> {
  await page.addInitScript(({ key, startLink, pushPermission, pushToken }) => {
    const calls: { method: string; args: unknown[] }[] = []
    const listeners: Record<string, Set<(payload?: unknown) => void>> = { back: new Set(), active: new Set(), push: new Set(), link: new Set(), keyboard: new Set() }
    const keyboard = { open: false, height: 0 }
    let permission: string = 'prompt'
    const record = (method: string, ...args: unknown[]) => {
      calls.push({ method, args })
    }
    const subscribe = (kind: string, method: string) => (listener: (payload?: unknown) => void) => {
      record(method)
      listeners[kind].add(listener)
      return () => listeners[kind].delete(listener)
    }
    const bridge = {
      haptic: (style: string) => record('haptic', style),
      openExternal: (url: string) => record('openExternal', url),
      openPayment: (url: string) => record('openPayment', url),
      share: (url: string, text: string) => record('share', url, text),
      restart: () => record('restart'),
      onBack: subscribe('back', 'onBack'),
      toBackground: () => record('toBackground'),
      onActive: subscribe('active', 'onActive'),
      startLink: () => startLink,
      onStartLink: subscribe('link', 'onStartLink'),
      // sessionStorage: the phone's clipboard outlives the app
      copiedText: (after: number) => {
        record('copiedText', after)
        const clip = JSON.parse(sessionStorage.getItem('e2e-clipboard') ?? 'null') as { text: string; at: number } | null
        return Promise.resolve(clip && clip.at > after ? clip : null)
      },
      keyboard: () => ({ ...keyboard }),
      onKeyboard: subscribe('keyboard', 'onKeyboard'),
      push: {
        permission: () => Promise.resolve(permission),
        request: () => {
          record('push.request')
          permission = pushPermission
          return Promise.resolve(permission)
        },
        token: () => Promise.resolve(permission === 'granted' ? pushToken : null),
        onOpen: subscribe('push', 'push.onOpen'),
      },
      // The test's side
      __calls: calls,
      __emit: (kind: string, payload?: unknown) => {
        const heard = [...listeners[kind]]
        for (const listener of heard) listener(payload)
        return heard.length
      },
      __keyboard: (height: number) => {
        keyboard.open = height > 0
        keyboard.height = height
        for (const listener of [...listeners.keyboard]) listener()
      },
    }
    Object.defineProperty(window, key, { configurable: true, value: bridge })
  }, { key: FAKE_NATIVE_KEY, startLink: options.startLink, pushPermission: options.pushPermission ?? 'granted', pushToken: options.pushToken ?? 'e2e-device-token' })

  type InPage = { __calls: NativeCall[]; __emit(kind: string, payload?: unknown): number; __keyboard(height: number): void }
  const emit = (kind: string, payload?: unknown) =>
    page.evaluate(({ key, kind, payload }) => (window as unknown as Record<string, InPage>)[key].__emit(kind, payload), { key: FAKE_NATIVE_KEY, kind, payload })
  const calls = () => page.evaluate((key) => (window as unknown as Record<string, InPage>)[key].__calls, FAKE_NATIVE_KEY)

  return {
    calls,
    callsTo: async (method) => (await calls()).filter((call) => call.method === method),
    back: () => emit('back'),
    activate: () => emit('active'),
    keyboard: (height) => page.evaluate(({ key, height }) => (window as unknown as Record<string, InPage>)[key].__keyboard(height), { key: FAKE_NATIVE_KEY, height }),
    openPush: (data) => emit('push', data),
    openLink: (opened) => emit('link', opened),
    copy: (text) => page.evaluate((text) => sessionStorage.setItem('e2e-clipboard', JSON.stringify({ text, at: Date.now() })), text),
  }
}
