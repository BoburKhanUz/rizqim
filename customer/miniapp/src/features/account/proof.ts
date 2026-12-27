import type { User } from '../../types';

// An account without Telegram has only its number: after 180 days without a proof a sign-in opens a new account, so it is
// offered from day 150 (docs/PHASE9_PLAN.md 3.1, H5; the same rule as the app's own reminder, src/platform/app/gate/proof.ts)
const OFFER_AFTER_MS = 150 * 86_400_000;

export function proofIsOld(user: Pick<User, 'phone' | 'telegram_id' | 'phone_verified_at'>, now = Date.now()): boolean {
  if (!user.phone || (user.telegram_id && !String(user.telegram_id).startsWith('temp_'))) return false;
  const proved = Date.parse(user.phone_verified_at ?? '');
  return Number.isNaN(proved) || now - proved >= OFFER_AFTER_MS;
}
