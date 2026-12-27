import { renderHook } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// A fake Telegram WebApp: what lib/telegram exports as `tg` (the Telegram build reads it through that module)
const fake = {
  initData: 'query_id=AAH&auth_date=1800000000&hash=abc',
  initDataUnsafe: { start_param: 's_x', user: { id: 7, language_code: 'ru' } } as { start_param?: string; user?: { id: number; language_code?: string } },
  platform: 'android',
  openLink: vi.fn() as ReturnType<typeof vi.fn> | undefined,
  close: vi.fn() as ReturnType<typeof vi.fn> | undefined,
  onEvent: vi.fn(),
  offEvent: vi.fn(),
};
const hapticFeedback = vi.fn();
vi.mock('../lib/telegram', () => ({ tg: fake, hapticFeedback }));

const telegram = await import('./telegram/index');
const app = await import('./app/index');

const NATIVE_KEY = '__rizqimNative';
const setNative = (value: unknown) => Object.defineProperty(window, NATIVE_KEY, { configurable: true, value });

beforeEach(() => {
  vi.clearAllMocks();
  fake.openLink = vi.fn();
  fake.close = vi.fn();
  vi.spyOn(window, 'open').mockImplementation(() => null);
});

afterEach(() => {
  Reflect.deleteProperty(window, 'Telegram');
  Reflect.deleteProperty(window, NATIVE_KEY);
});

describe('the two builds implement one contract', () => {
  // Every module the build-time alias `#platform-impl/<name>` can name, in both folders
  const modules = (found: Record<string, () => Promise<unknown>>) =>
    Object.fromEntries(Object.entries(found).map(([path, load]) => [path.replace(/^\.\/(?:telegram|app)\//, '').replace(/\.tsx?$/, ''), load]));
  const telegramModules = modules(import.meta.glob(['./telegram/*.{ts,tsx}', '!./telegram/*.d.ts']));
  const appModules = modules(import.meta.glob('./app/*.{ts,tsx}'));
  // What only one build has, and nothing outside its folder may import
  const TELEGRAM_ONLY = ['OnlyTelegramBlocker'];
  const APP_ONLY = ['native'];
  const shared = Object.keys(telegramModules).filter((name) => !TELEGRAM_ONLY.includes(name));

  it('has the same modules in both folders', () => {
    expect(Object.keys(appModules).filter((name) => !APP_ONLY.includes(name)).sort()).toEqual([...shared].sort());
    expect(shared).toEqual(expect.arrayContaining(['index', 'webapp', 'chrome', 'launchData', 'storage', 'useAuth', 'signIn', 'shell', 'appHooks']));
  });

  it.each(shared)('%s exports the same names in both builds', async (name) => {
    const telegramExports = Object.keys((await telegramModules[name]()) as object).sort();
    const appExports = Object.keys((await appModules[name]()) as object).sort();
    // The raw WebApp object is the Telegram build's alone: the app build has no `tg` to import
    expect(appExports).toEqual(telegramExports.filter((exported) => !(name === 'webapp' && exported === 'tg')));
    if (name === 'webapp') expect(appExports).not.toContain('tg');
  });

  it('gives the device services the same members in both builds', () => {
    expect(Object.keys(app.device).sort()).toEqual(Object.keys(telegram.device).sort());
    expect(Object.keys(app.device.features).sort()).toEqual(Object.keys(telegram.device.features).sort());
  });
});

describe('Telegram build: device services', () => {
  const { device } = telegram;

  it('is the Telegram build, with none of the app-only behaviours', () => {
    expect(device.kind).toBe('telegram');
    expect(device.features).toEqual({ pullToRefresh: false, sheetSwipeToClose: false, offlineStrip: false, systemBack: false, signOut: false, phonePrompt: true });
  });

  it('opens an outside link through Telegram, else in a new tab without an opener', () => {
    device.openExternal('https://example.com/a');
    expect(fake.openLink).toHaveBeenCalledWith('https://example.com/a');
    expect(window.open).not.toHaveBeenCalled();

    fake.openLink = undefined;
    device.openExternal('https://example.com/b');
    expect(window.open).toHaveBeenCalledWith('https://example.com/b', '_blank', 'noopener');
  });

  it('opens the payment page through Telegram, else in a new tab', () => {
    device.openPayment('https://pay.example/1');
    expect(fake.openLink).toHaveBeenCalledWith('https://pay.example/1');

    fake.openLink = undefined;
    device.openPayment('https://pay.example/2');
    expect(window.open).toHaveBeenCalledWith('https://pay.example/2', '_blank');
  });

  it("shares through Telegram's own share screen", () => {
    const openTelegramLink = vi.fn();
    Object.defineProperty(window, 'Telegram', { configurable: true, value: { WebApp: { openTelegramLink } } });
    device.share('https://t.me/rizqimbot?start=rizqim_5', 'Salom & xush kelibsiz');
    expect(openTelegramLink).toHaveBeenCalledWith(
      'https://t.me/share/url?url=https%3A%2F%2Ft.me%2Frizqimbot%3Fstart%3Drizqim_5&text=Salom%20%26%20xush%20kelibsiz',
    );
  });

  it('reads the launch from the WebApp object', () => {
    expect(device.startLink()).toEqual({ param: 's_x', launch: fake.initData });
    expect(device.language()).toBe('ru');
    expect(device.hostName()).toBe('android');
  });

  it("hands out Telegram's location access and nothing else of the WebApp object", () => {
    const manager = { isInited: true, isLocationAvailable: true, init: vi.fn(), getLocation: vi.fn() };
    const host = fake as typeof fake & { LocationManager?: unknown; isVersionAtLeast?: (version: string) => boolean };
    host.LocationManager = manager;
    host.isVersionAtLeast = function (this: unknown, version: string) {
      return this === fake && version === '8.0';
    };
    const location = device.location();
    expect(Object.keys(location ?? {}).sort()).toEqual(['LocationManager', 'isVersionAtLeast']);
    expect(location?.LocationManager).toBe(manager);
    expect(location?.isVersionAtLeast?.('8.0')).toBe(true); // called on the WebApp object, as before
    delete host.isVersionAtLeast;
    expect(device.location()?.isVersionAtLeast).toBeUndefined();
    delete host.LocationManager;
  });

  it('shares nothing without Telegram when asked for the host only, else in a new tab', () => {
    device.share('https://t.me/x', 'Salom', { hostOnly: true });
    expect(window.open).not.toHaveBeenCalled();
    device.share('https://t.me/x', 'Salom');
    expect(window.open).toHaveBeenCalledWith('https://t.me/share/url?url=https%3A%2F%2Ft.me%2Fx&text=Salom', '_blank');
  });

  it('reloads the page', () => {
    const reload = vi.fn();
    vi.stubGlobal('location', { ...window.location, reload });
    device.reload();
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('never gets a second start link in one page (a launch is a new page)', () => {
    const listener = vi.fn();
    const stop = device.onStartLink(listener);
    expect(stop).toBeTypeOf('function');
    stop();
    expect(listener).not.toHaveBeenCalled();
    expect(fake.onEvent).not.toHaveBeenCalled();
  });

  it("tells background from foreground by the page's visibility", () => {
    const hidden = vi.spyOn(document, 'visibilityState', 'get');
    const background = vi.fn();
    const foreground = vi.fn();
    const stopBackground = device.lifecycle().onBackground(background);
    const stopForeground = device.lifecycle().onForeground(foreground);
    hidden.mockReturnValue('hidden');
    document.dispatchEvent(new Event('visibilitychange'));
    expect([background.mock.calls.length, foreground.mock.calls.length]).toEqual([1, 0]);
    hidden.mockReturnValue('visible');
    document.dispatchEvent(new Event('visibilitychange'));
    expect([background.mock.calls.length, foreground.mock.calls.length]).toEqual([1, 1]);
    stopBackground();
    stopForeground();
    hidden.mockReturnValue('hidden');
    document.dispatchEvent(new Event('visibilitychange'));
    expect(background).toHaveBeenCalledTimes(1);
  });

  it('closes the Mini App', () => {
    device.close();
    expect(fake.close).toHaveBeenCalledTimes(1);
  });

  it("follows Telegram's 'activated' event", () => {
    const listener = () => {};
    const stop = device.lifecycle().onActivated(listener);
    expect(fake.onEvent).toHaveBeenCalledWith('activated', listener);
    stop();
    expect(fake.offEvent).toHaveBeenCalledWith('activated', listener);
  });

  it('passes a haptic on (a tick for a selection is the chrome\'s, guarded by the client version)', () => {
    device.haptic('success');
    expect(hapticFeedback).toHaveBeenCalledWith('success');
    device.haptic();
    expect(hapticFeedback).toHaveBeenLastCalledWith('light');
    hapticFeedback.mockClear();
    device.haptic('selection'); // not hosted by a Telegram client here: nothing
    expect(hapticFeedback).not.toHaveBeenCalled();
  });

  it('has no keyboard to follow, no push, and is always current', async () => {
    expect(device.keyboard()).toEqual({ open: false, height: 0 });
    expect(await device.push().permission()).toBe('unsupported');
    expect(await device.push().token()).toBeNull();
    expect(await device.update()).toBe('ok');
  });

  it('has no version of its own to show', async () => {
    expect(await device.version()).toBeNull();
  });
});

describe('app build: harmless defaults', () => {
  const { device } = app;

  it('is the app build, with the app-only behaviours on', () => {
    expect(device.kind).toBe('app');
    expect(device.features).toEqual({ pullToRefresh: true, sheetSwipeToClose: true, offlineStrip: true, systemBack: true, signOut: true, phonePrompt: false });
  });

  it('never talks to Telegram', () => {
    device.openExternal('https://example.com/a');
    device.openPayment('https://pay.example/1');
    device.haptic('success');
    expect(fake.openLink).not.toHaveBeenCalled();
    expect(hapticFeedback).not.toHaveBeenCalled();
    expect(window.open).toHaveBeenCalledWith('https://example.com/a', '_blank', 'noopener');
    expect(window.open).toHaveBeenCalledWith('https://pay.example/1', '_blank', 'noopener');
  });

  it('has no host location, no start link, no host main button, popup or back control', () => {
    expect(device.location()).toBeNull();
    expect(device.startLink()).toEqual({ param: undefined, launch: '' });
    expect(device.mainButton()).toBeNull();
    expect(device.popup('t', 'm', [{ id: 'ok', text: 'OK' }])).toBe(false);
    expect(device.back(() => {})).toBe(false);
    expect(device.theme()).toBeNull();
    expect(device.keyboard()).toEqual({ open: false, height: 0 });
    expect(device.chrome()).toBeTypeOf('function');
  });

  it('suggests the system language only when it is one of the app\'s', () => {
    const language = vi.spyOn(navigator, 'language', 'get');
    language.mockReturnValue('ru-RU');
    expect(device.language()).toBe('ru');
    language.mockReturnValue('en-US');
    expect(device.language()).toBe('en');
    language.mockReturnValue('kk-KZ');
    expect(device.language()).toBeUndefined();
  });

  it('keeps the old module names working without Telegram', async () => {
    const chrome = await import('./app/chrome');
    const webapp = await import('./app/webapp');
    expect(chrome.isTelegramHost()).toBe(false);
    expect(chrome.supports('6.0')).toBe(false);
    expect(chrome.nativeMainButton()).toBeNull();
    expect(chrome.showTelegramBackButton(() => {})).toBe(false);
    expect(webapp.getInitData()).toBe('');
    expect(webapp.getTelegramUser()).toBeUndefined();
    expect(() => {
      webapp.initTelegramApp();
      webapp.hapticFeedback('error');
      chrome.selectionChanged();
      chrome.notificationOccurred('success');
      chrome.applySafeAreas();
      chrome.hideTelegramBackButton();
      chrome.startTelegramChrome()();
    }).not.toThrow();
  });

  it('knows nobody and cannot renew a session yet', async () => {
    const { openedBy, launchInitData } = await import('./app/launchData');
    const { launchIdentity, accountStorage } = await import('./app/storage');
    const { renew } = await import('./app/signIn');
    const { useTelegramAuth } = await import('./app/useAuth');
    expect(openedBy()).toBeNull();
    expect(launchInitData()).toBeNull();
    expect(launchIdentity()).toBeNull();
    const base = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
    expect(accountStorage(base)).toBe(base);
    expect(await renew()).toBeNull();
    expect(renderHook(() => useTelegramAuth()).result.current).toEqual({
      isAuthenticating: false, error: null, reopen: false, isAuthenticated: false, token: null, user: null,
    });
  });

  it('has no access token yet, hears a link that arrives while it runs, and reloads through the shell', async () => {
    const { accessToken } = await import('./app/signIn');
    expect(await accessToken()).toBeNull();

    vi.resetModules();
    vi.stubEnv('VITE_FAKE_NATIVE', 'true');
    const faked = (await import('./app/index')).device;
    let arrive: (opened: { param: string; id: string }) => void = () => {};
    const restart = vi.fn();
    setNative({ restart, onStartLink: (listener: typeof arrive) => { arrive = listener; return () => {}; } });
    const heard = vi.fn();
    faked.onStartLink(heard);
    arrive({ param: 's_abc', id: '7' });
    expect(heard).toHaveBeenCalledWith({ param: 's_abc', launch: '7|s_abc' });
    faked.reload();
    expect(restart).toHaveBeenCalledTimes(1);
    expect(faked.lifecycle().onBackground(() => {})).toBeTypeOf('function');
    expect(faked.lifecycle().onForeground(() => {})).toBeTypeOf('function');
  });

  it('says which version the package is; nothing where there is no package', async () => {
    expect(await device.version()).toBeNull();
    vi.resetModules();
    vi.stubEnv('VITE_FAKE_NATIVE', 'true');
    const faked = (await import('./app/index')).device;
    setNative({ session: { device: () => Promise.resolve({ sessionDevice: null, platform: 'android', appVersion: '1.4.0' }) } });
    expect(await faked.version()).toBe('1.4.0');
    setNative({ session: { device: () => Promise.reject(new Error('broken')) } });
    expect(await faked.version()).toBeNull();
  });

  it('has no staff screens', async () => {
    const { shell } = await import('./app/shell');
    expect(shell.routes()).toBeNull();
    expect(shell.staffProfile()).toBeNull();
  });

  it('ignores a fake native bridge unless the build asked for one', async () => {
    const haptic = vi.fn();
    setNative({ haptic });
    device.haptic('success');
    expect(haptic).not.toHaveBeenCalled();

    vi.resetModules();
    vi.stubEnv('VITE_FAKE_NATIVE', 'true');
    const faked = (await import('./app/index')).device;
    let opening = 1;
    const startLink = vi.fn(() => ({ param: 's_abc', id: String(opening) }));
    setNative({ haptic, startLink, push: { token: () => Promise.resolve('device-token') } });
    faked.haptic('success');
    expect(haptic).toHaveBeenCalledWith('success');
    expect(faked.startLink()).toEqual({ param: 's_abc', launch: '1|s_abc' });
    // The same link opened again is another launch: the once-per-launch marks are keyed by it (lib/launchStart.ts)
    opening = 2;
    const { launchKey } = await import('../lib/launchStart');
    const again = faked.startLink();
    expect(again.param).toBe('s_abc');
    expect(launchKey(again.launch, again.param)).not.toBe(launchKey('1|s_abc', 's_abc'));
    expect(await faked.push().token()).toBe('device-token');
    // What the fake leaves out keeps its web default
    expect(await faked.push().permission()).toBe('unsupported');
    expect(faked.keyboard()).toEqual({ open: false, height: 0 });
  });
});

describe('the shared app hooks (frozen signatures, harmless defaults)', () => {
  it.each(['telegram', 'app'] as const)('%s: do nothing yet', async (build) => {
    const { appHooks } = build === 'telegram' ? await import('./telegram/appHooks') : await import('./app/appHooks');
    const refresh = vi.fn();
    const close = vi.fn();
    const { result } = renderHook(() => {
      appHooks.useBackLayer(true, close);
      appHooks.useResumeRefresh([['orders']], 300_000);
      return { pull: appHooks.usePullToRefresh(refresh, { enabled: true }), keyboard: appHooks.useKeyboard(), offline: appHooks.useOffline() };
    });
    expect(result.current).toEqual({ pull: { refreshing: false, indicator: null }, keyboard: { open: false, height: 0 }, offline: { offline: false } });
    expect(refresh).not.toHaveBeenCalled();
    expect(close).not.toHaveBeenCalled();
  });

  it('are what screens import from platform/hooks', async () => {
    const hooks = await import('./hooks');
    const { result } = renderHook(() => {
      hooks.useBackLayer(false, () => {});
      hooks.useResumeRefresh([['orders'], ['notifications']]);
      return [hooks.usePullToRefresh(() => {}), hooks.useKeyboard(), hooks.useOffline()];
    });
    expect(result.current).toEqual([{ refreshing: false, indicator: null }, { open: false, height: 0 }, { offline: false }]);
  });
});
