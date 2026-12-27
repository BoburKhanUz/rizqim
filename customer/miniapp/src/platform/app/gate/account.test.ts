import { act, renderHook, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { AxiosError, AxiosHeaders } from 'axios';

// What the app asks about the signed-in person, with the app's own modules behind #platform-impl (./session.test.ts)

const held = new Map<string, string>();
const signOut = vi.fn(() => {
  held.clear();
  return Promise.resolve({ told: true });
});
vi.mock('../session/bridge', () => ({
  sessionBridge: () => ({
    signOut,
    store: {
      get: (key: string) => Promise.resolve(held.get(key) ?? null),
      set: (key: string, value: string) => Promise.resolve(void held.set(key, value)),
      remove: (key: string) => Promise.resolve(void held.delete(key)),
    },
  }),
}));

const USER = { id: 1, uuid: 'u-1', name: 'Person', role: 'customer', phone: '+998 90 123-45-67', telegram_id: null, balance: '0.00', phone_verified_at: '2026-01-01T00:00:00Z' };
type Reply = { status: number; data?: unknown };
const answers = new Map<string, () => Reply | Promise<Reply>>();
const asked: Array<{ path: string; body: unknown }> = [];

async function load() {
  const api = (await import('../../../services/api')).default;
  api.defaults.adapter = async (config) => {
    const path = config.url ?? '';
    asked.push({ path, body: config.data ? (JSON.parse(String(config.data)) as unknown) : null });
    const { status, data } = await (answers.get(path) ?? (() => ({ status: 200, data: {} })))();
    const response = { status, data: { success: status === 200, message: '', data }, statusText: '', headers: new AxiosHeaders(), config };
    if (status >= 400) throw new AxiosError('refused', 'ERR_BAD_REQUEST', config, null, response);
    return response;
  };
  const session = await import('../session/session');
  const account = await import('./account');
  const { useAuthStore } = await import('../../../store/authStore');
  await session.beginSession({ token: 'access', token_expires_at: new Date(Date.now() + 600_000).toISOString(), user: USER, store: null, is_new_user: false, deletion: null });
  return { api, ...session, ...account, useAuthStore };
}

beforeEach(() => {
  localStorage.clear();
  held.clear();
  answers.clear();
  asked.length = 0;
  signOut.mockClear();
  vi.resetModules();
  vi.doMock('#platform-impl/launchData', () => import('../launchData'));
  vi.doMock('#platform-impl/storage', () => import('../storage'));
  vi.doMock('#platform-impl/signIn', () => import('../signIn'));
  answers.set('/me/sign-in-notice', () => ({ status: 200, data: { notice: null } }));
  answers.set('/user', () => ({ status: 200, data: { user: USER, store: null, deletion: null } }));
});

describe('the signed-in person', () => {
  it('an account answer asked for before the deletion was cancelled does not bring it back', async () => {
    const { refreshPerson, cancelDeletion, useSession } = await load();
    let arrive = () => {};
    answers.set('/user', () => new Promise((resolve) => (arrive = () => resolve({ status: 200, data: { user: USER, store: null, deletion: { state: 'pending', execute_after: '2027-01-29T10:00:00Z' } } }))));
    const late = refreshPerson();
    await waitFor(() => expect(asked).toHaveLength(1));
    expect(await cancelDeletion()).toBeNull();
    arrive();
    await late;
    expect(useSession.getState().deletion).toBeNull();
  });

  it('any refused request may be the first to say that the account is being deleted', async () => {
    const { api, useSession } = await load();
    answers.set('/orders', () => ({ status: 409, data: { reason: 'deletion_pending', execute_after: '2027-01-29T10:00:00Z' } }));
    await expect(api.post('/orders', {})).rejects.toBeInstanceOf(AxiosError);
    expect(useSession.getState().deletion).toEqual({ executeAfter: '2027-01-29T10:00:00Z', heldReason: null });
  });

  it('"not me" signs this phone out; an answer given on another phone only closes the window', async () => {
    const { answerNotice, useAccount, useSession } = await load();
    const notice = { id: 'n/1', device: 'Pixel 8', at: '' };
    useAccount.setState({ notice });
    answers.set('/me/sign-in-notice/n%2F1/answer', () => ({ status: 409, data: { reason: 'already_answered' } }));
    expect(await answerNotice(notice, 'not_me')).toBeNull();
    expect(useAccount.getState().notice).toBeNull();
    expect(useSession.getState().phase).toBe('signedIn');
    answers.set('/me/sign-in-notice/n%2F1/answer', () => ({ status: 200 }));
    await answerNotice(notice, 'not_me');
    expect(useSession.getState()).toMatchObject({ phase: 'signedOut', farewell: 'notMe' });
    expect(signOut).toHaveBeenCalledTimes(1);
  });

  it('a notice nobody could send stays open', async () => {
    const { answerNotice, useAccount } = await load();
    const notice = { id: 'n1', device: '', at: '' };
    useAccount.setState({ notice });
    answers.set('/me/sign-in-notice/n1/answer', () => ({ status: 503 }));
    expect(await answerNotice(notice, 'me')).not.toBeNull();
    expect(useAccount.getState().notice).toEqual(notice);
  });

  it('a proved number is remembered on the phone, asked for without the spaces of the shown number', async () => {
    const { proveNumber, useAuthStore } = await load();
    expect(await proveNumber('123456')).toBeNull();
    expect(asked.at(-1)).toEqual({ path: '/phone/verify-code', body: { phone: '+998901234567', code: '123456' } });
    expect(Date.parse(useAuthStore.getState().user!.phone_verified_at!)).toBeGreaterThan(Date.now() - 10_000);
    expect(held.get('person')).toContain(useAuthStore.getState().user!.phone_verified_at!);
  });

  it('is asked about once when the shell and the page both say that the app is back', async () => {
    const { useAccountWatch, useAccount } = await load();
    const { unmount } = renderHook(() => useAccountWatch());
    act(() => {
      document.dispatchEvent(new Event('visibilitychange'));
      document.dispatchEvent(new Event('visibilitychange'));
    });
    await waitFor(() => expect(useAccount.getState().mayOffer).toBe(true));
    await waitFor(() => expect(asked.some(({ path }) => path === '/me/sign-in-notice')).toBe(true));
    expect(asked.filter(({ path }) => path === '/user')).toHaveLength(1);
    unmount();
    expect(useAccount.getState().mayOffer).toBe(false);
  });
});
