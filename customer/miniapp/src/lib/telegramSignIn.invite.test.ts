import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { makeStore, makeUser } from '../test/factories';
import { authClient } from '../services/authClient';
import { useAuthStore } from '../store/authStore';
import { useDialogQueue } from './dialogs';
import { useLaunchStart } from './launchStart';
import { resetSignIn, signInWithTelegram } from './telegramSignIn';

// Audit S1: the server refuses a staff invite for somebody who is the owner or staff of another store (409,
// reason invite_…) and changes nothing. The person must still get into the app as who they are, and be told why the
// invite did nothing: the sign-in is posted once more without the invite, then the server's message is shown.

const user = makeUser({ role: 'owner' });
const REFUSAL = "Siz boshqa restoranda xodim yoki biznes egasi sifatida ro'yxatdan o'tgansiz, shuning uchun bu taklif qabul qilinmadi.";

function refused(reason: string) {
  return Object.assign(new Error('Request failed with status code 409'), {
    isAxiosError: true,
    response: { status: 409, data: { success: false, message: REFUSAL, data: { reason } } },
  });
}

function signedIn() {
  return { data: { success: true, data: { token: 'tok', user, store: makeStore(), sms_verification_required: false } } };
}

beforeEach(() => {
  resetSignIn();
  useLaunchStart.getState().setStart(null);
  useDialogQueue.setState({ queue: [] });
  Object.defineProperty(window, 'Telegram', { configurable: true, value: { WebApp: { initDataUnsafe: { user: { id: user.telegram_id } } } } });
});
afterEach(() => {
  Reflect.deleteProperty(window, 'Telegram');
  vi.restoreAllMocks();
});

describe('sign-in with a refused staff invite', () => {
  it('signs in without the invite and shows why it was not accepted', async () => {
    const post = vi.spyOn(authClient, 'post')
      .mockRejectedValueOnce(refused('invite_account_in_another_store'))
      .mockResolvedValueOnce(signedIn());

    const outcome = await signInWithTelegram('initData', 'invite_emp_abc');

    expect(outcome).toEqual({ ok: true, token: 'tok' });
    expect(post).toHaveBeenCalledTimes(2);
    expect((post.mock.calls[0][1] as Record<string, unknown>).skip_invite).toBeUndefined();
    expect(post.mock.calls[1][1]).toMatchObject({ initData: 'initData', start_param: 'invite_emp_abc', skip_invite: true });
    expect(useAuthStore.getState().token).toBe('tok');
    // The dialogs are loaded on demand
    await vi.waitFor(() => expect(useDialogQueue.getState().queue.map((request) => request.message)).toEqual([REFUSAL]));
  });

  it('asks once more only: a second refusal is the failure', async () => {
    const post = vi.spyOn(authClient, 'post').mockRejectedValue(refused('invite_owner_account'));

    const outcome = await signInWithTelegram('initData', 'invite_emp_abc');

    expect(outcome).toEqual({ ok: false, error: REFUSAL, launchExpired: false });
    expect(post).toHaveBeenCalledTimes(2);
  });

  it('leaves any other 409 alone', async () => {
    const post = vi.spyOn(authClient, 'post').mockRejectedValue(refused('something_else'));

    const outcome = await signInWithTelegram('initData', null);

    expect(outcome).toEqual({ ok: false, error: REFUSAL, launchExpired: false });
    expect(post).toHaveBeenCalledTimes(1);
    expect(useDialogQueue.getState().queue).toEqual([]);
  });
});
