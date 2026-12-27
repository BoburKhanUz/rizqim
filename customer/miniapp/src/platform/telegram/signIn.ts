// Through lib/telegram, not ./webapp: that module is the one the unit tests replace with a fake WebApp
import { getInitData, tg } from '../../lib/telegram';
import { clearSession, sessionToken } from '../../lib/session';
import { isSignInRunning, signInWithTelegram } from '../../lib/telegramSignIn';
import type { PlatformAccount } from '../types';

// PlatformAccount.renew: POST /auth/telegram with this launch's initData (lib/telegramSignIn.ts: one at a time).
// Resolves with the new token, or null when re-authentication isn't possible (no initData, rejected, offline).
export async function renew(): Promise<string | null> {
  const initData = getInitData();
  if (!initData && !isSignInRunning()) return null;
  const outcome = await signInWithTelegram(initData, tg.initDataUnsafe?.start_param || null);
  return outcome.ok ? outcome.token : null;
}

// PlatformAccount.endsSession: a new token refused as well, whatever the answer says
export const endsSession: PlatformAccount['endsSession'] = () => true;

// PlatformAccount.accessToken: the stored token of the Telegram user who has the app open (lib/session.ts)
export function accessToken(): Promise<string | null> {
  return Promise.resolve(sessionToken());
}

// PlatformAccount.leave: Telegram's account is the account, so there is only this session to drop
export function leave(): void {
  clearSession();
}
