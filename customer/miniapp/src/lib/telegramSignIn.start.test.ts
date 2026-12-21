import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { makeStore, makeUser } from '../test/factories';
import { authClient } from '../services/authClient';
import { useLaunchStart } from './launchStart';
import { resetSignIn, signInWithTelegram } from './telegramSignIn';

const UUID = '0b6f1c9e-1a2b-4c3d-8e4f-0123456789ab';
const user = makeUser({ role: 'customer' });

function answer(extra: Record<string, unknown>) {
  vi.spyOn(authClient, 'post').mockResolvedValue({
    data: { success: true, data: { token: 'tok', user, store: makeStore(), sms_verification_required: false, ...extra } },
  });
}

beforeEach(() => {
  resetSignIn();
  useLaunchStart.getState().setStart(null);
  Object.defineProperty(window, 'Telegram', { configurable: true, value: { WebApp: { initDataUnsafe: { user: { id: user.telegram_id } } } } });
});
afterEach(() => Reflect.deleteProperty(window, 'Telegram'));

describe('sign-in answer: data.start', () => {
  it('returns and exposes start', async () => {
    answer({ start: { kind: 'store', store_uuid: UUID } });
    const outcome = await signInWithTelegram('initData', `s_${UUID}`);
    expect(outcome).toEqual({ ok: true, token: 'tok', start: { kind: 'store', store_uuid: UUID } });
    expect(useLaunchStart.getState().start).toEqual({ kind: 'store', store_uuid: UUID });
  });

  it('is fine when an old server omits it', async () => {
    answer({});
    const outcome = await signInWithTelegram('initData', null);
    expect(outcome).toEqual({ ok: true, token: 'tok' });
    expect(useLaunchStart.getState().start).toBeNull();
  });
});
