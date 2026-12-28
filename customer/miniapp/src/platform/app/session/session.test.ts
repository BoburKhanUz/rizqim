import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { RefreshOutcome, SessionBridge } from './SessionBridge';

// The installed app's session. The unit tests are built for Telegram (#platform-impl): here the app's own modules stand
// behind that name, so the shared stores and lib/session work as they do in the app.

const bridgeHolder: { current: SessionBridge | null } = { current: null };
vi.mock('./bridge', () => ({ NO_PLUGIN: -1, sessionBridge: () => bridgeHolder.current }));

const IN_10_MIN = () => new Date(Date.now() + 600_000).toISOString();
const AGO = () => new Date(Date.now() - 1_000).toISOString();

const person = (id: number, extra: Record<string, unknown> = {}) => ({ id, uuid: `u-${id}`, name: `Person ${id}`, role: 'customer', phone: '+998901234567', telegram_id: null, balance: '0.00', ...extra });
const signInData = (id: number, extra: Record<string, unknown> = {}) => ({
  token: `access-${id}`, token_expires_at: IN_10_MIN(), user: person(id), store: null, sms_verification_required: false, is_new_user: false, deletion: null, ...extra,
});

function fakeBridge(overrides: Partial<SessionBridge> = {}) {
  const values = new Map<string, string>();
  const unused = () => Promise.reject(new Error('not used here'));
  const bridge = {
    values,
    verify: unused, selectAccount: unused, approval: unused, decline: unused, claim: unused,
    current: vi.fn(() => Promise.resolve(null)),
    refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'renewed', session: { accessToken: 'access-new', accessTokenExpiresAt: IN_10_MIN() } })),
    signOut: vi.fn(() => {
      values.clear();
      return Promise.resolve({ told: true });
    }),
    device: () => Promise.resolve({ sessionDevice: 'd', platform: 'android' as const, appVersion: '1.0.0' }),
    store: {
      get: (key: string) => Promise.resolve(values.get(key) ?? null),
      set: (key: string, value: string) => Promise.resolve(void values.set(key, value)),
      remove: (key: string) => Promise.resolve(void values.delete(key)),
    },
    ...overrides,
  };
  bridgeHolder.current = bridge;
  return bridge;
}

async function load() {
  const session = await import('./session');
  const { useAuthStore } = await import('../../../store/authStore');
  const { useCartStore } = await import('../../../store/cartStore');
  return { ...session, useAuthStore, useCartStore };
}

interface Asked {
  url: string;
  authorization: string | undefined;
}

/** The server of the page's own requests (axios): every one is noted. Before load(), which brings a new axios. */
async function serve(answerTo: (request: Asked) => { status: number; data?: unknown }): Promise<Asked[]> {
  const { AxiosError, default: axios } = await import('axios');
  const asked: Asked[] = [];
  axios.defaults.adapter = (config) => {
    if (asked.length >= 40) throw new Error('Runaway request loop');
    const request = { url: config.url ?? '', authorization: config.headers.get('Authorization')?.toString().replace('Bearer ', '') };
    asked.push(request);
    const { status, data } = answerTo(request);
    const response = { data, status, statusText: '', headers: {}, config };
    return status < 400 ? Promise.resolve(response) : Promise.reject(new AxiosError(`${status}`, AxiosError.ERR_BAD_REQUEST, config, null, response));
  };
  return asked;
}

const line = { id: 'l1', productId: 1, storeId: 's', name: 'Osh', price: 1, quantity: 1 } as never;

beforeEach(() => {
  localStorage.clear();
  vi.resetModules();
  // Registered again for every test: the module a mock once gave is kept otherwise, with the last test's person in it
  vi.doMock('#platform-impl/launchData', () => import('../launchData'));
  vi.doMock('#platform-impl/storage', () => import('../storage'));
  vi.doMock('#platform-impl/signIn', () => import('../signIn'));
});

describe('starting', () => {
  it('nobody signed in: signed out, and nothing asked of the server', async () => {
    const bridge = fakeBridge();
    const app = await load();
    expect(app.useSession.getState().phase).toBe('starting');
    await app.startSession();
    expect(app.useSession.getState().phase).toBe('signedOut');
    expect(bridge.refresh).not.toHaveBeenCalled();
  });

  it('opens with the person kept by the plugin, without waiting for the network', async () => {
    const bridge = fakeBridge({ current: () => Promise.resolve({ accessToken: 'held', accessTokenExpiresAt: IN_10_MIN() }) });
    bridge.values.set('person', JSON.stringify({ user: person(7), store: null, sms_verification_required: false }));
    const app = await load();
    await app.startSession();
    expect(app.useSession.getState().phase).toBe('signedIn');
    expect(app.useAuthStore.getState()).toMatchObject({ token: 'held', isAuthenticated: true, user: { id: 7 } });
    expect(bridge.refresh).not.toHaveBeenCalled();
  });

  it('an access token that ran out is renewed first; with no connection the app still opens with who is known', async () => {
    const bridge = fakeBridge({
      current: () => Promise.resolve({ accessToken: 'old', accessTokenExpiresAt: AGO() }),
      refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'unavailable', status: 0 })),
    });
    bridge.values.set('person', JSON.stringify({ user: person(7), store: null }));
    const app = await load();
    await app.startSession();
    expect(bridge.refresh).toHaveBeenCalledTimes(1);
    expect(app.useSession.getState().phase).toBe('signedIn');
    expect(app.useAuthStore.getState().token).toBe('old');
  });

  it('a phone that cannot open its store now: a way to try again, never the sign-in', async () => {
    const current = vi.fn((): Promise<never> => Promise.reject(new Error('session')));
    fakeBridge({ current });
    const app = await load();
    await app.startSession();
    expect(app.useSession.getState().phase).toBe('unreachable');
    current.mockResolvedValue({ accessToken: 'held', accessTokenExpiresAt: IN_10_MIN() } as never);
    bridgeHolder.current!.store.get = () => Promise.resolve(JSON.stringify({ user: person(7), store: null }));
    await app.startSession();
    expect(app.useSession.getState().phase).toBe('signedIn');
  });

  describe('nobody wrote down who it is', () => {
    const held = { current: () => Promise.resolve({ accessToken: 'held', accessTokenExpiresAt: IN_10_MIN() }) };
    const who = { status: 200, data: { data: { user: person(7), store: null } } };

    it('a token that has run out though the phone says it is good (its clock is behind) is renewed, once', async () => {
      const bridge = fakeBridge(held);
      const asked = await serve(({ authorization }) => (authorization === 'access-new' ? who : { status: 401, data: { message: 'Unauthenticated.' } }));
      const app = await load();
      await app.startSession();
      expect(app.useSession.getState().phase).toBe('signedIn');
      expect(app.useAuthStore.getState()).toMatchObject({ token: 'access-new', user: { id: 7 } });
      expect(asked.map(({ authorization }) => authorization)).toEqual(['held', 'access-new']);
      expect(bridge.refresh).toHaveBeenCalledTimes(1);
    });

    it('the new token refused as well, or no connection: a way to try again, no loop and no sign-out', async () => {
      for (const outcome of [{ state: 'renewed', session: { accessToken: 'access-new', accessTokenExpiresAt: IN_10_MIN() } }, { state: 'unavailable', status: 0 }] as RefreshOutcome[]) {
        vi.resetModules();
        const bridge = fakeBridge({ ...held, refresh: vi.fn(() => Promise.resolve(outcome)) });
        const asked = await serve(() => ({ status: 401 }));
        const app = await load();
        await app.startSession();
        expect(app.useSession.getState().phase).toBe('unreachable');
        expect(asked).toHaveLength(outcome.state === 'renewed' ? 2 : 1);
        expect(bridge.refresh).toHaveBeenCalledTimes(1);
        expect(bridge.signOut).not.toHaveBeenCalled();
      }
    });

    it('a session that turns out to be over: the sign-in, not "try again"', async () => {
      fakeBridge({ ...held, refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'ended', reason: 'refresh_expired' })) });
      await serve(() => ({ status: 401 }));
      const app = await load();
      await app.startSession();
      expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'ended' });
    });

    it('a server in trouble is no reason to renew', async () => {
      const bridge = fakeBridge(held);
      await serve(() => ({ status: 503 }));
      const app = await load();
      await app.startSession();
      expect(app.useSession.getState().phase).toBe('unreachable');
      expect(bridge.refresh).not.toHaveBeenCalled();
    });
  });

  it('the name of a new account is asked for again after a restart, until it is answered', async () => {
    const bridge = fakeBridge();
    let app = await load();
    await app.startSession();
    await app.beginSession(signInData(7, { is_new_user: true }));
    expect(app.useSession.getState().isNew).toBe(true);
    bridge.current = () => Promise.resolve({ accessToken: 'held', accessTokenExpiresAt: IN_10_MIN() });

    vi.resetModules();
    app = await load();
    await app.startSession();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedIn', isNew: true });
    app.nameAnswered();
    expect(app.useSession.getState().isNew).toBe(false);

    vi.resetModules();
    app = await load();
    await app.startSession();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedIn', isNew: false });
  });

  it('a session the server ended: signed out, told why, the person forgotten; the cart waits for them', async () => {
    localStorage.setItem('cart-storage:7', '{"state":{"items":[1]},"version":0}');
    localStorage.setItem('address-storage:7', '{"state":{},"version":0}');
    const bridge = fakeBridge({
      current: () => Promise.resolve({ accessToken: 'old', accessTokenExpiresAt: AGO() }),
      refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'ended', reason: 'refresh_expired' })),
    });
    bridge.values.set('person', JSON.stringify({ user: person(7), store: null }));
    const app = await load();
    await app.startSession();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'ended' });
    expect(app.useAuthStore.getState().token).toBeNull();
    expect(app.useCartStore.getState().items).toEqual([]);
    expect(localStorage.getItem('cart-storage:7')).toContain('[1]');
    expect(localStorage.getItem('address-storage:7')).toBeNull();
    await vi.waitFor(() => expect(bridge.values.has('person')).toBe(false));
  });
});

describe('renewing', () => {
  const signedIn = async (overrides: Partial<SessionBridge> = {}) => {
    const bridge = fakeBridge(overrides);
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    return { bridge, app };
  };

  it('is one at a time, and everyone gets the same new token', async () => {
    let answer: (outcome: RefreshOutcome) => void = () => {};
    const { bridge, app } = await signedIn({ refresh: vi.fn(() => new Promise<RefreshOutcome>((resolve) => (answer = resolve))) });
    const both = Promise.all([app.renewSession(), app.renewSession()]);
    answer({ state: 'renewed', session: { accessToken: 'second', accessTokenExpiresAt: IN_10_MIN() } });
    expect(await both).toEqual(['second', 'second']);
    expect(bridge.refresh).toHaveBeenCalledTimes(1);
    expect(app.useAuthStore.getState()).toMatchObject({ token: 'second', user: { id: 7 } });
  });

  it('no connection is not a sign-out: it rejects like a request without an answer', async () => {
    const { app } = await signedIn({ refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'unavailable', status: 503 })) });
    await expect(app.renewSession()).rejects.toMatchObject({ isAxiosError: true, code: 'ERR_NETWORK' });
    expect(app.useSession.getState().phase).toBe('signedIn');
    expect(app.useAuthStore.getState().token).toBe('access-7');
  });

  it('an ended session gives null and signs the person out', async () => {
    const { app } = await signedIn({ refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'ended', reason: null })) });
    expect(await app.renewSession()).toBeNull();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'ended' });
  });

  it('an erased account leaves nothing with the plugin either: the open attempt has the phone and the address', async () => {
    const { bridge, app } = await signedIn({ refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'ended', reason: 'account_erased' })) });
    bridge.values.set('checkout-attempt:7', '{"key":"k","fingerprint":"the phone and the address"}');
    expect(await app.renewSession()).toBeNull();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'erased' });
    expect([...bridge.values.keys()]).toEqual([]);
  });

  it('a renewal that comes back after a sign-out changes nothing', async () => {
    let answer: (outcome: RefreshOutcome) => void = () => {};
    const { app } = await signedIn({ refresh: vi.fn(() => new Promise<RefreshOutcome>((resolve) => (answer = resolve))) });
    const renewing = app.renewSession();
    await app.endSession();
    answer({ state: 'renewed', session: { accessToken: 'late', accessTokenExpiresAt: IN_10_MIN() } });
    expect(await renewing).toBeNull();
    expect(app.useAuthStore.getState().token).toBeNull();
    expect(app.useSession.getState().phase).toBe('signedOut');
  });

  it('a token about to run out is renewed before it is handed out', async () => {
    const { bridge, app } = await signedIn();
    expect(await app.freshToken()).toBe('access-7');
    expect(bridge.refresh).not.toHaveBeenCalled();
    await app.beginSession(signInData(7, { token_expires_at: new Date(Date.now() + 20_000).toISOString() }));
    expect(await app.freshToken()).toBe('access-new');
  });
});

describe('a phone whose clock is wrong', () => {
  const MINUTE = 60_000;
  // What the server says, by its own right clock
  const serverSays = () => new Date(Date.now() - ahead + 15 * MINUTE).toISOString();
  let ahead = 0;

  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
  });
  afterEach(() => {
    vi.useRealTimers();
  });

  it.each([['14 minutes ahead', 14 * MINUTE], ['a year ahead', 365 * 24 * 60 * MINUTE], ['a year behind', -365 * 24 * 60 * MINUTE], ['right', 0]])('%s: renews once in fifteen minutes, not with every look', async (_, off) => {
    ahead = off;
    const refresh = vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'renewed', session: { accessToken: 'access-new', accessTokenExpiresAt: serverSays() } }));
    fakeBridge({ refresh });
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7, { token_expires_at: serverSays() }));
    // As gate/account.ts looks: every 30 seconds, for an hour
    for (let looks = 0; looks < 120; looks++) {
      vi.setSystemTime(Date.now() + 30_000);
      await app.freshToken();
    }
    expect(refresh.mock.calls.length).toBeGreaterThanOrEqual(4);
    expect(refresh.mock.calls.length).toBeLessThanOrEqual(6);
  });

  it('a clock that was set back meanwhile makes the token old, not young', async () => {
    ahead = 60 * MINUTE;
    const bridge = fakeBridge();
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7, { token_expires_at: new Date(Date.now() + 15 * MINUTE).toISOString() }));
    vi.setSystemTime(Date.now() - 60 * MINUTE);
    await app.freshToken();
    expect(bridge.refresh).toHaveBeenCalledTimes(1);
  });
});

describe('one phone, two people', () => {
  it('the next person never sees the cart of the one before, and the phone keeps nothing of them', async () => {
    const bridge = fakeBridge();
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    app.useCartStore.getState().addItem(line, { name: 'Evos', address: 'x' } as never);
    app.useCartStore.setState({ checkoutAttempt: { key: 'k-1', fingerprint: 'phone and address' } as never });
    await vi.waitFor(() => expect(bridge.values.get('checkout-attempt:7')).toContain('k-1'));
    expect(localStorage.getItem('cart-storage:7')).toContain('Osh');
    // The attempt's body has the phone and the address: never in localStorage; nor the token
    expect(JSON.stringify({ ...localStorage })).not.toMatch(/k-1|phone and address|access-7/);

    const { leaveAccount } = await import('../../../lib/leaveAccount');
    leaveAccount();
    // Their own wish: not "your sign-in has expired"
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'left' });
    await vi.waitFor(() => expect(bridge.values.size).toBe(0));
    expect(bridge.signOut).toHaveBeenCalledTimes(1);
    expect(app.useCartStore.getState()).toMatchObject({ items: [], checkoutAttempt: null });
    expect(Object.keys(localStorage).filter((key) => key.includes(':7'))).toEqual([]);

    await app.beginSession(signInData(8));
    expect(app.useCartStore.getState().items).toEqual([]);
    expect(app.useAuthStore.getState().user?.id).toBe(8);
  });

  it('after the server ended the session the same person has the cart back, another one never sees it', async () => {
    const bridge = fakeBridge({ refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'ended', reason: null })) });
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    app.useCartStore.getState().addItem(line, { name: 'Evos', address: 'x' } as never);
    app.useCartStore.setState({ checkoutAttempt: { key: 'k-1', fingerprint: 'f' } as never });
    await vi.waitFor(() => expect(bridge.values.get('checkout-attempt:7')).toContain('k-1'));
    await app.renewSession();
    expect(app.useCartStore.getState()).toMatchObject({ items: [], checkoutAttempt: null });

    await app.beginSession(signInData(7));
    expect(app.useCartStore.getState().items).toHaveLength(1);
    expect(app.useCartStore.getState().checkoutAttempt).toMatchObject({ key: 'k-1' });

    await app.renewSession();
    await app.beginSession(signInData(8));
    expect(app.useCartStore.getState()).toMatchObject({ items: [], checkoutAttempt: null });
    expect(Object.keys(localStorage).filter((key) => key.endsWith(':7'))).toEqual([]);
  });

  it('an attempt still on its way to the native store does not land there after the sign-out', async () => {
    const bridge = fakeBridge();
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    let land = () => {};
    const set = bridge.store.set;
    bridge.store.set = (key, value) => new Promise((resolve) => (land = () => resolve(set(key, value))));
    app.useCartStore.setState({ checkoutAttempt: { key: 'k-1', fingerprint: 'f' } as never });
    await new Promise((resolve) => setTimeout(resolve));
    const leaving = app.endSession();
    land();
    await leaving;
    expect([...bridge.values.keys()]).toEqual([]);
  });

  it('the same person finds the cart and the open attempt again after the app was killed', async () => {
    localStorage.setItem('cart-storage:7', JSON.stringify({ state: { items: [line], storeName: 'Evos', storeAddress: '', specialInstructions: '' }, version: 0 }));
    const bridge = fakeBridge({ current: () => Promise.resolve({ accessToken: 'held', accessTokenExpiresAt: IN_10_MIN() }) });
    bridge.values.set('person', JSON.stringify({ user: person(7), store: null }));
    bridge.values.set('checkout-attempt:7', JSON.stringify({ key: 'k-1', fingerprint: 'f' }));
    const app = await load();
    await app.startSession();
    expect(app.useCartStore.getState().items).toHaveLength(1);
    expect(app.useCartStore.getState().checkoutAttempt).toEqual({ key: 'k-1', fingerprint: 'f' });
  });
});

describe('whoever ends the session', () => {
  it('a sign-out from the shared code (a 401 nobody could recover) ends it at the plugin too', async () => {
    const bridge = fakeBridge();
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    const { signOut } = await import('../../../lib/session');
    signOut();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'ended' });
    expect(bridge.signOut).toHaveBeenCalledTimes(1);
  });

  it('an answer without a person is not a sign-in', async () => {
    fakeBridge();
    const app = await load();
    await app.startSession();
    expect(await app.beginSession({ token: 'x' })).toBe(false);
    expect(app.useSession.getState().phase).toBe('signedOut');
  });
});

describe('a request the server refuses with a 401 (services/api.ts)', () => {
  const signedIn = async (answerTo: Parameters<typeof serve>[0], overrides: Partial<SessionBridge> = {}) => {
    let renewed = 0;
    const refresh = vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'renewed', session: { accessToken: `renewed-${++renewed}`, accessTokenExpiresAt: IN_10_MIN() } }));
    const bridge = fakeBridge({ refresh, ...overrides });
    const asked = await serve(answerTo);
    const app = await load();
    const { default: api } = await import('../../../services/api');
    await app.startSession();
    await app.beginSession(signInData(7));
    return { bridge, app, api, asked };
  };
  const bare = { status: 401, data: { message: 'Unauthenticated.' } };

  afterEach(() => {
    vi.useRealTimers();
  });

  it('is sent again with a new token', async () => {
    const { bridge, app, api } = await signedIn(({ authorization }) => (authorization === 'renewed-1' ? { status: 200, data: 'ok' } : bare));
    await expect(api.get('/orders')).resolves.toMatchObject({ data: 'ok' });
    expect(bridge.refresh).toHaveBeenCalledTimes(1);
    expect(app.useAuthStore.getState().token).toBe('renewed-1');
  });

  it.each([['the framework’s own', bare.data], ['a portal’s page', '<html>'], ['nothing', undefined], ['a reason that is none', { data: { reason: 7 } }]])('refused again without the server’s reason (%s): the request fails, the person stays signed in', async (_, data) => {
    const { bridge, app, api, asked } = await signedIn(() => ({ status: 401, data }));
    await expect(api.get('/orders')).rejects.toMatchObject({ response: { status: 401 } });
    expect(asked.map(({ authorization }) => authorization)).toEqual(['access-7', 'renewed-1']);
    expect(app.useSession.getState().phase).toBe('signedIn');
    expect(app.useAuthStore.getState()).toMatchObject({ token: 'renewed-1', user: { id: 7 } });
    expect(bridge.signOut).not.toHaveBeenCalled();
  });

  it('refused again with the server’s reason: the session is over', async () => {
    const { bridge, app, api } = await signedIn(({ authorization }) => (authorization === 'renewed-1' ? { status: 401, data: { data: { reason: 'account_erased' } } } : bare));
    await expect(api.post('/orders')).rejects.toMatchObject({ response: { status: 401 } });
    expect(app.useSession.getState().phase).toBe('signedOut');
    expect(app.useAuthStore.getState().token).toBeNull();
    expect(bridge.signOut).toHaveBeenCalledTimes(1);
  });

  it('whatever goes on asking does not renew for ever: another token was no help', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    // One address is refused, the rest of the app works
    const { bridge, app, api, asked } = await signedIn(({ url, authorization }) => (url === '/notifications' || authorization === 'access-7' ? bare : { status: 200, data: 'ok' }));
    for (let polls = 0; polls < 10; polls++) {
      await expect(api.get('/notifications')).rejects.toMatchObject({ isAxiosError: true });
      await expect(api.get('/orders')).resolves.toMatchObject({ data: 'ok' });
    }
    expect(bridge.refresh).toHaveBeenCalledTimes(1);
    expect(asked.filter(({ url }) => url === '/notifications')).toHaveLength(11);
    expect(app.useSession.getState().phase).toBe('signedIn');
    // The token's own time still renews it, and the next one is given its chance
    vi.setSystemTime(Date.now() + 15 * 60_000);
    expect(await app.freshToken()).toBe('renewed-2');
    await expect(api.get('/notifications')).rejects.toMatchObject({ response: { status: 401 } });
    expect(bridge.refresh).toHaveBeenCalledTimes(3);
  });

  it('many at once share one renewal, and none of them ends the session', async () => {
    const { bridge, app, api } = await signedIn(() => bare);
    const all = await Promise.allSettled(['/orders', '/user', '/notifications', '/stores'].map((url) => api.get(url)));
    expect(all.map(({ status }) => status)).toEqual(['rejected', 'rejected', 'rejected', 'rejected']);
    expect(bridge.refresh).toHaveBeenCalledTimes(1);
    expect(app.useSession.getState().phase).toBe('signedIn');
  });

  it('no connection for the renewal: the request fails, the person stays signed in', async () => {
    const { bridge, app, api } = await signedIn(() => bare, { refresh: vi.fn((): Promise<RefreshOutcome> => Promise.resolve({ state: 'unavailable', status: 401 })) });
    await expect(api.get('/orders')).rejects.toMatchObject({ code: 'ERR_NETWORK' });
    expect(app.useSession.getState().phase).toBe('signedIn');
    expect(bridge.signOut).not.toHaveBeenCalled();
  });
});

describe('a sign-out the phone could not write down', () => {
  it('is said on the sign-in screen, until somebody signs in', async () => {
    fakeBridge({ signOut: vi.fn(() => Promise.resolve({ told: true, held: false as const })) });
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    await app.endSession();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'notHeld' });
    await app.beginSession(signInData(8));
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedIn', farewell: null });
  });

  it('says nothing to the person who has signed in meanwhile', async () => {
    let answer: (outcome: { told: boolean; held?: false }) => void = () => {};
    fakeBridge({ signOut: vi.fn(() => new Promise<{ told: boolean; held?: false }>((resolve) => (answer = resolve))) });
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    const leaving = app.endSession();
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'left' });
    await app.beginSession(signInData(8));
    answer({ told: true, held: false });
    await leaving;
    expect(app.useSession.getState()).toMatchObject({ phase: 'signedIn', farewell: null });
  });

  it('one still waiting for the native store does not sign out whoever has signed in meanwhile', async () => {
    const bridge = fakeBridge();
    const app = await load();
    await app.startSession();
    await app.beginSession(signInData(7));
    let land = () => {};
    const { set } = bridge.store;
    bridge.store.set = (key, value) => (key.startsWith('checkout-attempt') ? new Promise((resolve) => (land = () => resolve(set(key, value)))) : set(key, value));
    app.useCartStore.setState({ checkoutAttempt: { key: 'k-1', fingerprint: 'f' } as never });
    await new Promise((resolve) => setTimeout(resolve));
    const leaving = app.endSession();
    const entering = app.beginSession(signInData(8));
    land();
    await Promise.all([leaving, entering]);
    expect(bridge.signOut).not.toHaveBeenCalled();
    expect(app.useAuthStore.getState().user?.id).toBe(8);
  });
});
