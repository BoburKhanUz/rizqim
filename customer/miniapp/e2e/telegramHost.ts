// A Telegram client around the page, unlike the bare launch of e2e/fixtures.ts: it takes what the page asks of it, has the
// colours of a real phone, and its own main button is a bar under the page that takes height from it, as in Telegram.
import type { Page } from '@playwright/test'

export const THEMES = {
  dark: {
    bg_color: '#2c2c2e', secondary_bg_color: '#1c1c1e', section_bg_color: '#2c2c2e', header_bg_color: '#1c1c1e', bottom_bar_bg_color: '#1c1c1e',
    text_color: '#ffffff', hint_color: '#98989e', subtitle_text_color: '#98989e', section_header_text_color: '#8d8e93', section_separator_color: '#545458',
    link_color: '#3e88f7', accent_text_color: '#3e88f7', button_color: '#3e88f7', button_text_color: '#ffffff', destructive_text_color: '#eb5545',
  },
  light: {
    bg_color: '#ffffff', secondary_bg_color: '#efeff4', section_bg_color: '#ffffff', header_bg_color: '#f8f8f8', bottom_bar_bg_color: '#f2f2f2',
    text_color: '#000000', hint_color: '#8e8e93', subtitle_text_color: '#8e8e93', section_header_text_color: '#6d6d72', section_separator_color: '#c8c7cc',
    link_color: '#007aff', accent_text_color: '#007aff', button_color: '#007aff', button_text_color: '#ffffff', destructive_text_color: '#ff3b30',
  },
} as const

/** The home indicator of an iPhone, which Telegram tells the page. */
export const HOME_INDICATOR = 34
/** The height of Telegram's bar with its main button. */
export const NATIVE_BUTTON = 58

interface NativeButton { is_visible: boolean; text?: string; is_active?: boolean; color?: string }

export interface TelegramHost {
  /** Telegram's own main button now, and the words of every one that was ever shown. */
  button: () => NativeButton
  shown: string[]
  /** The last bottom bar colour the page asked for. */
  bottomBar: () => string | undefined
  press: () => Promise<void>
  /**
   * The phone's keyboard, 0: closed. `resize`: the web view is made smaller, and Telegram says so. `overlay`: the page keeps
   * its size, only its visible part is smaller. `event`: the same, and only Telegram's viewportChanged tells it.
   */
  keyboard: (height: number, how: 'resize' | 'overlay' | 'event') => Promise<void>
  /** The panel opened by half: the page keeps its size and only its first `height` pixels are on the screen. Not `stable`: it is being dragged. */
  sheet: (height: number, state?: { expanded?: boolean; stable?: boolean }) => Promise<void>
}

/** Before page.goto(). */
export async function hostedByTelegram(page: Page, theme: keyof typeof THEMES = 'dark'): Promise<TelegramHost> {
  const screen = page.viewportSize()!
  const shown: string[] = []
  let button: NativeButton = { is_visible: false }
  let bottomBar: string | undefined
  let keyboard = 0
  const fit = () => page.setViewportSize({ width: screen.width, height: screen.height - keyboard - (button.is_visible ? NATIVE_BUTTON : 0) })
  const receive = (name: string, data: unknown) =>
    page.evaluate(([event, value]) => (window as unknown as { Telegram: { WebView: { receiveEvent: (name: string, data: unknown) => void } } }).Telegram.WebView.receiveEvent(event as string, value), [name, data] as const)

  await page.exposeFunction('__telegramHears', async (name: string, json: string) => {
    if (name === 'web_app_set_bottom_bar_color') bottomBar = (JSON.parse(json) as { color?: string }).color
    if (name !== 'web_app_setup_main_button') return
    const before = button.is_visible
    button = JSON.parse(json) as NativeButton
    if (button.is_visible) shown.push(button.text ?? '')
    if (button.is_visible !== before) await fit()
  })
  await page.addInitScript(({ params, key, home }) => {
    const launch = JSON.parse(sessionStorage.getItem(key) ?? '{}') as Record<string, string>
    sessionStorage.setItem(key, JSON.stringify({ ...launch, tgWebAppPlatform: 'ios', tgWebAppThemeParams: params }))
    const hears = (window as unknown as { __telegramHears: (name: string, data: string) => void }).__telegramHears
    const receive = (name: string, data: unknown) => (window as unknown as { Telegram: { WebView: { receiveEvent: (name: string, data: unknown) => void } } }).Telegram.WebView.receiveEvent(name, data)
    Object.assign(window, { TelegramWebviewProxy: { postEvent: (name: string, data: string) => {
      hears(name, data)
      if (name === 'web_app_request_safe_area') setTimeout(() => receive('safe_area_changed', { top: 0, bottom: home, left: 0, right: 0 }))
    } } })
  }, { home: HOME_INDICATOR, params: JSON.stringify(THEMES[theme]), key: '__telegram__initParams' })

  return {
    button: () => button,
    shown,
    bottomBar: () => bottomBar,
    press: () => receive('main_button_pressed', null),
    sheet: (height, { expanded = false, stable = true } = {}) => receive('viewport_changed', { height, is_expanded: expanded, is_state_stable: stable }),
    keyboard: async (height, how) => {
      if (how === 'resize') {
        keyboard = height
        await fit()
      }
      if (how === 'overlay') {
        await page.evaluate((covered) => {
          Object.defineProperty(window.visualViewport!, 'height', { configurable: true, get: () => window.innerHeight - covered })
          window.visualViewport!.dispatchEvent(new Event('resize'))
        }, height)
      } else await receive('viewport_changed', { height: screen.height - height, is_expanded: true, is_state_stable: true })
    },
  }
}
