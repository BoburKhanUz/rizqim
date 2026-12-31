import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createBridge, type Effects, type ShellPlugins } from './bridge';
import type { SessionPlugin } from './session';

const ORDER = '0190a3b0-0000-7000-8000-0000000000c1';
const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

type Handler = (event: never) => void;

// The Capacitor side: every plugin records its calls, and `emit` plays the phone's part
function fakeShell({ push = true, permission = 'granted' as string, token = 'token-1' as string | null, payment = true } = {}) {
  const handlers = new Map<string, Handler[]>();
  const listen = (plugin: string) =>
    vi.fn((event: string, handler: Handler) => {
      const key = `${plugin}.${event}`;
      handlers.set(key, [...(handlers.get(key) ?? []), handler]);
      return Promise.resolve({ remove: async () => {} });
    });
  const emit = (key: string, event: unknown = {}) => {
    for (const handler of handlers.get(key) ?? []) handler(event as never);
  };
  const state = { permission, token };
  const plugins = {
    platform: 'android',
    shell: {
      info: vi.fn(async () => ({ push })),
      openExternal: vi.fn(async () => {}),
      copiedText: vi.fn(async (): Promise<{ text?: string; at?: number }> => ({})),
      ready: vi.fn(async () => {}),
    },
    app: { addListener: listen('app'), minimizeApp: vi.fn(async () => {}) },
    browser: {
      addListener: listen('browser'),
      open: vi.fn(() => (payment ? Promise.resolve() : Promise.reject(new Error('Unable to display URL')))),
    },
    push: {
      addListener: listen('push'),
      checkPermissions: vi.fn(async () => ({ receive: state.permission })),
      requestPermissions: vi.fn(async () => {
        if (state.permission === 'prompt') state.permission = 'granted';
        return { receive: state.permission };
      }),
      register: vi.fn(async () => {
        if (state.token) emit('push.registration', { value: state.token });
        else emit('push.registrationError', { error: 'SERVICE_NOT_AVAILABLE' });
      }),
    },
    session: {} as SessionPlugin,
  } satisfies ShellPlugins;
  return { plugins, emit, state, heard: () => [...handlers.keys()] };
}

function fakeEffects(who: string | null = '7') {
  let account = who;
  const watchers = new Set<() => void>();
  const effects = {
    account: () => account,
    onAccount: (listener: () => void) => void watchers.add(listener),
    sendToken: vi.fn((token: string) => Promise.resolve(void token)),
    reread: vi.fn(),
    openPath: vi.fn(),
  } satisfies Effects;
  return {
    effects,
    become(next: string | null) {
      account = next;
      watchers.forEach((watcher) => watcher());
    },
  };
}

beforeEach(() => localStorage.clear());

async function start(shellOptions: Parameters<typeof fakeShell>[0] = {}, who: string | null = '7') {
  const shell = fakeShell(shellOptions);
  const account = fakeEffects(who);
  const bridge = createBridge(shell.plugins, () => Promise.resolve(account.effects));
  await settle();
  return { ...shell, ...account, bridge };
}

describe('the way out of the app', () => {
  it('hands addresses to the system, and shares through Telegram’s own page', async () => {
    const { bridge, plugins } = await start();
    bridge.openExternal('https://maps.example/1');
    expect(plugins.shell.openExternal).toHaveBeenCalledWith({ url: 'https://maps.example/1' });
    bridge.share('https://t.me/b?start=1', 'Salom & xush');
    expect(plugins.shell.openExternal).toHaveBeenLastCalledWith({ url: 'https://t.me/share/url?url=https%3A%2F%2Ft.me%2Fb%3Fstart%3D1&text=Salom%20%26%20xush' });
  });

  it('opens only an https payment page, in a tab over the app', async () => {
    const { bridge, plugins } = await start();
    for (const url of ['http://pay.example/1', 'javascript:alert(1)', 'intent://x', '']) bridge.openPayment(url);
    expect(plugins.browser.open).not.toHaveBeenCalled();
    bridge.openPayment('https://pay.example/1');
    expect(plugins.browser.open).toHaveBeenCalledWith({ url: 'https://pay.example/1' });
  });

  it('opens the payment page in the browser itself where no tab can be shown', async () => {
    const { bridge, plugins } = await start({ payment: false });
    bridge.openPayment('https://pay.example/1');
    await settle();
    expect(plugins.shell.openExternal).toHaveBeenCalledWith({ url: 'https://pay.example/1' });
  });
});

describe('the clipboard', () => {
  it('hands over what the phone found, and nothing where it finds none or has no such thing', async () => {
    const { bridge, plugins } = await start();
    expect(await bridge.copiedText(17)).toBeNull();
    expect(plugins.shell.copiedText).toHaveBeenCalledWith({ after: 17 });
    plugins.shell.copiedText.mockResolvedValueOnce({ text: '482193', at: 18 });
    expect(await bridge.copiedText(17)).toEqual({ text: '482193', at: 18 });
    plugins.shell.copiedText.mockRejectedValueOnce(new Error('not implemented'));
    expect(await bridge.copiedText(17)).toBeNull();
  });
});

describe('back and the front', () => {
  it('gives each press to who listens, and never closes the app when nobody does', async () => {
    const { bridge, plugins, emit } = await start();
    emit('app.backButton', { canGoBack: true });
    expect(plugins.app.minimizeApp).toHaveBeenCalledTimes(1);
    const back = vi.fn();
    const stop = bridge.onBack(back);
    emit('app.backButton', { canGoBack: false });
    expect(back).toHaveBeenCalledTimes(1);
    expect(plugins.app.minimizeApp).toHaveBeenCalledTimes(1);
    stop();
    bridge.toBackground();
    expect(plugins.app.minimizeApp).toHaveBeenCalledTimes(2);
  });

  it('says when the app came to the front, not when it left', async () => {
    const { bridge, emit } = await start();
    const active = vi.fn();
    const stop = bridge.onActive(active);
    emit('app.appStateChange', { isActive: false });
    expect(active).not.toHaveBeenCalled();
    emit('app.appStateChange', { isActive: true });
    expect(active).toHaveBeenCalledTimes(1);
    stop();
    emit('app.appStateChange', { isActive: true });
    expect(active).toHaveBeenCalledTimes(1);
  });
});

describe('links', () => {
  it('the return from the payment page only reads again', async () => {
    const { emit, effects, bridge } = await start();
    for (const url of [`rizqim://pay/${ORDER}`, `https://links.rizqim.uz/p/${ORDER}`]) emit('app.appUrlOpen', { url });
    await settle();
    expect(effects.reread).toHaveBeenCalledTimes(2);
    expect(effects.openPath).not.toHaveBeenCalled();
    expect(effects.sendToken).toHaveBeenCalledTimes(1); // the start's own; a link sends nothing
    expect(bridge.startLink()).toBeUndefined();
  });

  it('closing the payment tab reads again too', async () => {
    const { emit, effects } = await start();
    emit('browser.browserFinished');
    await settle();
    expect(effects.reread).toHaveBeenCalledTimes(1);
  });

  it.each(['https://evil.example/p/1', 'rizqim://order/1', `rizqim://pay/${ORDER}/cancel`])('%s changes nothing: the person may be in the middle of an order', async (url) => {
    const { emit, effects } = await start();
    emit('app.appUrlOpen', { url });
    await settle();
    expect(effects.openPath).not.toHaveBeenCalled();
    expect(effects.reread).not.toHaveBeenCalled();
  });
});

describe('notifications', () => {
  const tap = (id: string, data: Record<string, unknown>) => ({ actionId: 'tap', notification: { id, data } });

  it('a tap opens the page of its type and is told to who listens', async () => {
    const { bridge, emit, effects } = await start();
    const open = vi.fn();
    bridge.push.onOpen(open);
    emit('push.pushNotificationActionPerformed', tap('m1', { type: 'order_updates', order_uuid: ORDER, 'google.sent_time': 17 }));
    await settle();
    expect(effects.openPath).toHaveBeenCalledExactlyOnceWith('/orders');
    expect(open).toHaveBeenCalledExactlyOnceWith({ type: 'order_updates', order_uuid: ORDER });
  });

  it('tapped before the app listens (it was closed): the first listener gets it, once', async () => {
    const { bridge, emit } = await start();
    emit('push.pushNotificationActionPerformed', tap('m1', { type: 'order_updates', order_uuid: 'old' }));
    emit('push.pushNotificationActionPerformed', tap('m2', { type: 'order_updates', order_uuid: ORDER }));
    const [first, second] = [vi.fn(), vi.fn()];
    const stop = bridge.push.onOpen(first);
    expect(first).toHaveBeenCalledExactlyOnceWith({ type: 'order_updates', order_uuid: ORDER });
    stop();
    bridge.push.onOpen(second);
    expect(second).not.toHaveBeenCalled();
  });

  it('a sign-in notice and an unknown type open no page', async () => {
    const { emit, effects } = await start();
    emit('push.pushNotificationActionPerformed', tap('m1', { type: 'new_device_sign_in', notice_id: '7' }));
    await settle();
    expect(effects.openPath).not.toHaveBeenCalled();
    emit('push.pushNotificationActionPerformed', tap('m2', { type: 'something_new' }));
    await settle();
    expect(effects.openPath).not.toHaveBeenCalled();
  });

  it('the same tap handed over again (the app opened from the recents after it was closed) opens nothing', async () => {
    const first = await start();
    first.emit('push.pushNotificationActionPerformed', tap('m1', { type: 'order_updates' }));
    await settle();
    const second = await start();
    second.emit('push.pushNotificationActionPerformed', tap('m1', { type: 'order_updates' }));
    await settle();
    expect(second.effects.openPath).not.toHaveBeenCalled();
  });

  it('without Google services or keys it is silent: unsupported, no question, no listener', async () => {
    const { bridge, plugins, heard } = await start({ push: false });
    await expect(bridge.push.permission()).resolves.toBe('unsupported');
    await expect(bridge.push.request()).resolves.toBe('unsupported');
    await expect(bridge.push.token()).resolves.toBeNull();
    expect(plugins.push.requestPermissions).not.toHaveBeenCalled();
    expect(plugins.push.register).not.toHaveBeenCalled();
    expect(heard().filter((name) => name.startsWith('push.'))).toEqual([]);
  });

  it('a shell that cannot say what it has counts as one without notifications', async () => {
    const shell = fakeShell();
    shell.plugins.shell.info.mockRejectedValue(new Error('x'));
    const bridge = createBridge(shell.plugins, () => Promise.resolve(fakeEffects().effects));
    await expect(bridge.push.permission()).resolves.toBe('unsupported');
  });

  it('asks nothing at the start; the answer to the question is the system’s', async () => {
    const { bridge, plugins, effects } = await start({ permission: 'prompt' });
    expect(plugins.push.requestPermissions).not.toHaveBeenCalled();
    expect(plugins.push.register).not.toHaveBeenCalled();
    await expect(bridge.push.permission()).resolves.toBe('prompt');
    await expect(bridge.push.token()).resolves.toBeNull();
    await expect(bridge.push.request()).resolves.toBe('granted');
    await settle();
    expect(effects.sendToken).toHaveBeenCalledExactlyOnceWith('token-1');
    await expect(bridge.push.token()).resolves.toBe('token-1');
  });

  it.each([['denied', 'denied'], ['prompt-with-rationale', 'prompt']])('reads the system’s %s as %s', async (permission, expected) => {
    const { bridge } = await start({ permission });
    await expect(bridge.push.permission()).resolves.toBe(expected);
  });

  it('a token Google does not give is no token, and no error', async () => {
    const { bridge, effects } = await start({ token: null });
    await expect(bridge.push.token()).resolves.toBeNull();
    expect(effects.sendToken).not.toHaveBeenCalled();
  });
});

describe('the token at the server', () => {
  it('is sent once per token, and again when Google changes it', async () => {
    const { emit, effects } = await start();
    expect(effects.sendToken.mock.calls).toEqual([['token-1']]);
    emit('app.appStateChange', { isActive: true });
    emit('push.registration', { value: 'token-1' });
    await settle();
    expect(effects.sendToken).toHaveBeenCalledTimes(1);
    emit('push.registration', { value: 'token-2' });
    await settle();
    expect(effects.sendToken.mock.calls).toEqual([['token-1'], ['token-2']]);
  });

  it('waits for somebody to sign in, and is sent again for the next person', async () => {
    const { effects, become, plugins } = await start({}, null);
    expect(plugins.push.register).not.toHaveBeenCalled();
    become('7');
    await settle();
    become(null);
    await settle();
    become('7');
    await settle();
    become('8');
    await settle();
    expect(effects.sendToken).toHaveBeenCalledTimes(3);
  });

  it('that did not get through is sent when the app is next in front', async () => {
    const shell = fakeShell();
    const account = fakeEffects();
    account.effects.sendToken.mockRejectedValueOnce(new Error('offline'));
    createBridge(shell.plugins, () => Promise.resolve(account.effects));
    await settle();
    expect(account.effects.sendToken).toHaveBeenCalledTimes(1);
    shell.emit('app.appStateChange', { isActive: true });
    await settle();
    expect(account.effects.sendToken).toHaveBeenCalledTimes(2);
  });

  it('is asked for when the permission was given in the phone’s settings', async () => {
    const { state, emit, effects } = await start({ permission: 'denied' });
    expect(effects.sendToken).not.toHaveBeenCalled();
    state.permission = 'granted';
    emit('app.appStateChange', { isActive: true });
    await settle();
    expect(effects.sendToken).toHaveBeenCalledTimes(1);
  });
});

describe('the start screen', () => {
  it('goes when the page has drawn something', async () => {
    document.body.innerHTML = '<div id="root"></div>';
    const { plugins } = await start();
    await new Promise((resolve) => setTimeout(resolve, 60));
    expect(plugins.shell.ready).not.toHaveBeenCalled();
    document.getElementById('root')!.append('Rizqim');
    await vi.waitFor(() => expect(plugins.shell.ready).toHaveBeenCalledTimes(1));
    document.body.innerHTML = '';
  });
});
