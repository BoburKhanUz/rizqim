import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { PendingCode } from '../../../features/signin/pendingCode';
import { createBridge, type ShellPlugins } from '../native/bridge';
import type { SessionPlugin } from '../native/session';

// The bot's code, copied in Telegram: the whole app, with the phone's plugins played here.

const { held, values, phone, verify, sendCode } = vi.hoisted(() => ({
  held: { session: null as { accessToken: string; accessTokenExpiresAt: string } | null },
  values: new Map<string, string>(),
  phone: { bridge: null as unknown },
  verify: vi.fn(),
  sendCode: vi.fn(),
}));
vi.mock('../native', () => ({ native: () => phone.bridge }));
vi.mock('../session/bridge', () => ({
  NO_PLUGIN: -1,
  sessionBridge: () => ({
    verify,
    current: () => Promise.resolve(held.session),
    device: () => Promise.resolve({ sessionDevice: 'd', platform: 'android', appVersion: '1.0.0' }),
    store: {
      get: (key: string) => Promise.resolve(values.get(key) ?? null),
      set: (key: string, value: string) => Promise.resolve(void values.set(key, value)),
      remove: (key: string) => Promise.resolve(void values.delete(key)),
    },
  }),
}));
vi.mock('../../../services/authClient', () => ({ authClient: { get: () => Promise.reject(new Error('offline')), post: sendCode } }));
vi.mock('../gate/account', () => ({ useAccountWatch: () => {}, useAccount: (pick: (state: object) => unknown) => pick({ notice: null, mayOffer: false }) }));

const WRONG = { status: 422, data: { reason: 'code_invalid' }, message: '', retryAfter: null };
const MESSAGE = "RIZQIM kirish kodi: 482193\n\nHech kimga aytmang, RIZQIM xodimiga ham. Kod 5 daqiqa amal qiladi.\n\nSo'ramagan bo'lsangiz, e'tibor bermang.";
const ago = (seconds: number) => Date.now() - seconds * 1000;
const kept = (over: Partial<PendingCode> = {}) =>
  values.set('signin-code', JSON.stringify({ phone: '901234567', sent: { channel: 'telegram', botUrl: 'https://t.me/rizqim_bot' }, asked: 'auto', sentAt: ago(30), resendAt: 0, ...over } satisfies PendingCode));
const botBoxes = () => screen.findByLabelText('Code from Telegram');
const settle = () => act(() => new Promise<void>((done) => setTimeout(done, 20)));
const codesSent = () => verify.mock.calls.map(([input]) => (input as { code: string }).code);

/** The phone's clipboard; it outlives the app. `read`: how many times its text was handed over. */
const clipboard = { text: '', at: 0, read: 0 };
const copy = (text: string, at = Date.now()) => Object.assign(clipboard, { text, at });

/** The app as Android starts it, with the phone's store as it was left; the function brings it to the front again. */
async function startApp(): Promise<() => Promise<void>> {
  cleanup();
  let toFront = (): void => expect.unreachable();
  const nothing = () => Promise.resolve({ remove: () => Promise.resolve() });
  const plugins = {
    platform: 'android',
    shell: {
      info: () => Promise.resolve({ push: false }),
      openExternal: () => Promise.resolve(),
      ready: () => Promise.resolve(),
      // CopiedText.java
      copiedText: ({ after }: { after: number }) => {
        if (clipboard.at <= after) return Promise.resolve({});
        clipboard.read += 1;
        return Promise.resolve({ text: clipboard.text, at: clipboard.at });
      },
    },
    app: {
      addListener: (event: string, listener: (state: { isActive: boolean }) => void) => {
        if (event === 'appStateChange') toFront = () => listener({ isActive: true });
        return nothing();
      },
      minimizeApp: () => Promise.resolve(),
    },
    browser: { addListener: nothing, open: () => Promise.resolve() },
    push: { addListener: nothing, checkPermissions: () => Promise.resolve({ receive: 'denied' }), requestPermissions: () => Promise.resolve({ receive: 'denied' }), register: () => Promise.resolve() },
    session: {} as SessionPlugin,
  } as unknown as ShellPlugins;
  phone.bridge = createBridge(plugins, () => Promise.resolve({ account: () => null, onAccount: () => {}, sendToken: () => Promise.resolve(), reread: () => {}, openPath: () => {} }));
  vi.resetModules();
  // The unit tests are built for Telegram: the app's own modules stand behind that name (session.test.ts)
  vi.doMock('#platform-impl/launchData', () => import('../launchData'));
  vi.doMock('#platform-impl/storage', () => import('../storage'));
  vi.doMock('#platform-impl/signIn', () => import('../signIn'));
  const { useLanguageStore } = await import('../../../store/languageStore');
  useLanguageStore.setState({ language: 'en' });
  const { Gate } = await import('../Gate');
  render(<Gate><p>The app</p></Gate>);
  await settle();
  return async () => {
    act(() => toFront());
    await settle();
  };
}

beforeEach(() => {
  cleanup();
  localStorage.clear();
  values.clear();
  held.session = null;
  Object.assign(clipboard, { text: '', at: 0, read: 0 });
  vi.clearAllMocks();
  verify.mockResolvedValue(WRONG);
});

describe.each([
  ['the app still there', async (text: string, at?: number) => {
    const toFront = await startApp();
    copy(text, at);
    await toFront();
    return toFront;
  }],
  ['the app killed in between', async (text: string, at?: number) => {
    copy(text, at);
    return startApp();
  }],
] as const)('back from Telegram, %s', (_name, comeBackWith) => {
  it.each([['the six digits', '482193'], ['the whole message', MESSAGE]])('%s: in the boxes, and sent as if typed', async (_what, text) => {
    kept();
    verify.mockReturnValue(new Promise(() => {}));
    await comeBackWith(text);
    expect(await botBoxes()).toHaveValue('482193');
    expect(verify).toHaveBeenCalledExactlyOnceWith({ phone: '+998901234567', code: '482193', channel: 'telegram' });
    expect(JSON.stringify([...values, { ...localStorage }, { ...sessionStorage }])).not.toContain('482193');
  });

  it('a wrong one: the usual message, empty boxes, and the same clip never again', async () => {
    kept();
    const toFront = await comeBackWith('111111');
    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(await botBoxes()).toHaveValue('');
    await toFront();
    await startApp();
    expect(await botBoxes()).toHaveValue('');
    expect(codesSent()).toEqual(['111111']);
    expect(clipboard.read).toBe(1);
  });

  it('copied before the code was asked for: not even read', async () => {
    kept();
    await comeBackWith('482193', ago(31));
    expect(await botBoxes()).toHaveValue('');
    expect(clipboard.read).toBe(0);
    expect(verify).not.toHaveBeenCalled();
  });

  it.each(['Salom', 'Bank: 482193', '4821930', '+998901234567', ''])('another text (%j) is left alone, and read once', async (text) => {
    kept();
    const toFront = await comeBackWith(text);
    await toFront();
    await startApp();
    expect(await botBoxes()).toHaveValue('');
    expect(clipboard.read).toBe(1);
    expect(verify).not.toHaveBeenCalled();
    if (text) expect(JSON.stringify([...values])).not.toContain(text);
  });

  it('the code went by SMS: never looked at', async () => {
    kept({ sent: { channel: 'sms' }, asked: 'sms' });
    await comeBackWith('482193');
    expect(await screen.findByLabelText('SMS code')).toHaveValue('');
    expect(clipboard.read).toBe(0);
  });

  it('no code is waited for: never looked at', async () => {
    kept({ sentAt: ago(301) });
    await comeBackWith('482193');
    expect(await screen.findByLabelText('Your phone number')).toHaveValue('');
    expect(clipboard.read).toBe(0);
  });

  it('signed in: never looked at', async () => {
    held.session = { accessToken: 'a', accessTokenExpiresAt: new Date(Date.now() + 600_000).toISOString() };
    values.set('person', JSON.stringify({ user: { id: 7, uuid: 'u-7', name: 'Dilnoza', role: 'customer', phone: '+998901234567', telegram_id: null, balance: '0.00' }, store: null }));
    // Left behind by an app that was killed right after the sign-in
    kept();
    await comeBackWith('482193');
    expect(await screen.findByText('The app')).toBeInTheDocument();
    expect(clipboard.read).toBe(0);
    expect(verify).not.toHaveBeenCalled();
  });
});

it('copied while a typed code is being checked: taken as soon as that one is refused', async () => {
  kept();
  let answer: (value: unknown) => void = () => {};
  verify.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)));
  const toFront = await startApp();
  fireEvent.change(await botBoxes(), { target: { value: '111111' } });
  copy('482193');
  await toFront();
  expect(await botBoxes()).toHaveValue('111111');
  expect(clipboard.read).toBe(0);
  await act(async () => answer(WRONG));
  await settle();
  expect(codesSent()).toEqual(['111111', '482193']);
  await toFront();
  await startApp();
  expect(codesSent()).toEqual(['111111', '482193']);
});

it('after one refused clip the later ones only fill the boxes, also in an app that was killed', async () => {
  kept();
  copy('111111', ago(3));
  const toFront = await startApp();
  await screen.findByRole('alert');
  copy('222222', ago(2));
  await toFront();
  expect(await botBoxes()).toHaveValue('222222');
  copy('482193', ago(1));
  await startApp();
  expect(await botBoxes()).toHaveValue('482193');
  expect(codesSent()).toEqual(['111111']);
  fireEvent.click(screen.getByRole('button', { name: 'Continue' }));
  await settle();
  expect(codesSent()).toEqual(['111111', '482193']);
});

it('a typed code that was refused does not count: the first clip is still sent', async () => {
  kept();
  const toFront = await startApp();
  fireEvent.change(await botBoxes(), { target: { value: '111111' } });
  await screen.findByRole('alert');
  copy('482193');
  await toFront();
  expect(codesSent()).toEqual(['111111', '482193']);
});

it('no connection: the code stays in the boxes, and the button sends it again', async () => {
  kept();
  verify.mockResolvedValue({ status: 0, data: null, message: '', retryAfter: null });
  copy('482193');
  const toFront = await startApp();
  await screen.findByRole('alert');
  await toFront();
  expect(await botBoxes()).toHaveValue('482193');
  expect(verify).toHaveBeenCalledTimes(1);
  fireEvent.click(screen.getByRole('button', { name: 'Continue' }));
  await settle();
  expect(codesSent()).toEqual(['482193', '482193']);
});

it('left for an SMS, the clip is looked at no more', async () => {
  kept();
  sendCode.mockResolvedValue({ status: 200, data: { data: { code: null, channel: 'sms' } }, headers: {} });
  const toFront = await startApp();
  fireEvent.click(screen.getByRole('button', { name: 'Get the code by SMS' }));
  await screen.findByLabelText('SMS code');
  copy('482193');
  await toFront();
  expect(clipboard.read).toBe(0);
});
