// How long ago the number was last proved (docs/PHASE9_PLAN.md 3.1, H5). An account without Telegram has nothing but its
// number: after 180 days without a proof the next sign-in with it opens a new account. So the app offers to prove it again
// from day 150, and asks for it from day 180. The server decides nothing by this: it is the person's warning.
import type { User } from '../../../types';

export const OFFER_AFTER_DAYS = 150;
export const FORCE_AFTER_DAYS = 180;
export const SNOOZE_KEY = 'proof-snooze';
export const SNOOZE_MS = 7 * 86_400_000;

export type ProofState = 'fresh' | 'offer' | 'forced';

export function proofState(user: Pick<User, 'telegram_id' | 'phone' | 'phone_verified_at'> | null, now: number = Date.now()): ProofState {
  if (!user?.phone) return 'fresh';
  // `temp_...` stands for an invitation nobody has taken yet (types/user.ts)
  if (user.telegram_id && !user.telegram_id.startsWith('temp_')) return 'fresh';
  const proved = Date.parse(user.phone_verified_at ?? '');
  // Not known when: worth offering, not worth stopping anyone
  if (Number.isNaN(proved)) return 'offer';
  const days = (now - proved) / 86_400_000;
  if (days >= FORCE_AFTER_DAYS) return 'forced';
  return days >= OFFER_AFTER_DAYS ? 'offer' : 'fresh';
}
