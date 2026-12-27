import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import requests from '../../../../../../packages/api-spec/fixtures/customer-requests.json';
import { isSending, sendOrder } from '../../../lib/checkoutAttempt';
import { queryClient } from '../../../lib/queryClient';
import { currentTelegramId } from '../../../lib/session';
import api from '../../../services/api';
import { useAuthStore } from '../../../store/authStore';
import { sessionBridge } from '../session/bridge';
import { account, onAccount, openPath, reread, sendToken } from './effects';

vi.mock('../session/bridge', () => ({ sessionBridge: vi.fn() }));

beforeEach(() => {
  window.history.replaceState(null, '', '/cart');
});
afterEach(() => {
  vi.restoreAllMocks();
  useAuthStore.setState({ token: null, user: null });
});

describe('what the phone’s events do in the app', () => {
  it('opens a path in the running router: a page more in the history', () => {
    window.history.replaceState({ idx: 2 }, '', '/cart');
    const moved = vi.fn();
    window.addEventListener('popstate', moved, { once: true });
    const pages = window.history.length;
    openPath('/orders');
    expect(window.location.pathname).toBe('/orders');
    expect(window.history.state).toMatchObject({ idx: 3 });
    expect(window.history.length).toBe(pages + 1);
    expect(moved).toHaveBeenCalledTimes(1);
  });

  it('sets the first page before the router is there', () => {
    const pages = window.history.length;
    openPath('/orders');
    expect(window.location.pathname).toBe('/orders');
    expect(window.history.length).toBe(pages);
  });

  it('does not open the page that is open', () => {
    window.history.replaceState({ idx: 2 }, '', '/orders');
    const pages = window.history.length;
    openPath('/orders');
    expect(window.history.length).toBe(pages);
  });

  it('leaves the page where it is while an order is being sent', async () => {
    window.history.replaceState({ idx: 2 }, '', '/cart');
    let answer: (body: { success: boolean }) => void = () => {};
    const sent = sendOrder({ body: { items: [] }, post: () => new Promise((resolve) => (answer = resolve)), mayStartNew: () => Promise.resolve(false), onWaiting: () => {} });
    openPath('/orders');
    expect(window.location.pathname).toBe('/cart');
    await vi.waitFor(() => {
      answer({ success: true });
      expect(isSending()).toBe(false);
    });
    expect((await sent).kind).toBe('placed');
    openPath('/orders');
    expect(window.location.pathname).toBe('/orders');
  });

  it('reads again what is on the screen, and joins a read that runs', () => {
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries').mockResolvedValue();
    reread();
    expect(invalidate).toHaveBeenCalledExactlyOnceWith(undefined, { cancelRefetch: false });
  });

  it('names who is signed in and tells when that changes', () => {
    const changed = vi.fn();
    onAccount(changed);
    expect(account()).toBeNull();
    // The unit tests run with Telegram's half of the platform, whose guard keeps only the Telegram user's own session
    useAuthStore.setState({ token: 't', user: { id: 7, telegram_id: currentTelegramId() } as never });
    expect(account()).toBe('7');
    expect(changed).toHaveBeenCalledTimes(1);
    useAuthStore.setState({ token: 't2' });
    expect(changed).toHaveBeenCalledTimes(1);
  });

  it('gives the token to the device of the session, and makes no other one', async () => {
    vi.mocked(sessionBridge).mockReturnValue({ device: async () => ({ sessionDevice: 'u-1', platform: 'android', appVersion: '1.2.0' }) } as never);
    const post = vi.spyOn(api, 'post').mockResolvedValue({ data: {} });
    const put = vi.spyOn(api, 'put').mockResolvedValue({ data: {} });
    await sendToken('<push-token>');
    expect(put).toHaveBeenCalledExactlyOnceWith('/devices/u-1/push-token', requests['PUT /devices/{uuid}/push-token']);
    expect(post).not.toHaveBeenCalled();
  });

  it('without a device of the session sends nothing, and says so: it is tried again', async () => {
    vi.mocked(sessionBridge).mockReturnValue({ device: async () => ({ sessionDevice: null, platform: 'android', appVersion: '1.2.0' }) } as never);
    const put = vi.spyOn(api, 'put').mockResolvedValue({ data: {} });
    await expect(sendToken('fcm')).rejects.toThrow();
    expect(put).not.toHaveBeenCalled();
  });
});
