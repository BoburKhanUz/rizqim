import { describe, expect, it } from 'vitest';
import { mayStayOpen } from './outdatedPaths';
import { proofState } from './proof';

const now = Date.parse('2027-01-15T10:00:00Z');
const daysAgo = (days: number) => new Date(now - days * 86_400_000).toISOString();
const person = (phone_verified_at: string | null, telegram_id: string | null = null) => ({ telegram_id, phone: '+998901234567', phone_verified_at });

describe('how old the proof of the number is', () => {
  it.each([
    [149, 'fresh'],
    [150, 'offer'],
    [151, 'offer'],
    [179, 'offer'],
    [180, 'forced'],
    [181, 'forced'],
  ])('%i days: %s', (days, state) => {
    expect(proofState(person(daysAgo(days)), now)).toBe(state);
  });

  it('an account with Telegram is never asked', () => {
    expect(proofState(person(daysAgo(400), '555'), now)).toBe('fresh');
  });

  it('a placeholder is no Telegram account', () => {
    expect(proofState(person(daysAgo(181), 'temp_abc'), now)).toBe('forced');
  });

  it('an unknown date only offers, and no number asks nothing', () => {
    expect(proofState(person(null), now)).toBe('offer');
    expect(proofState({ ...person(daysAgo(400)), phone: null }, now)).toBe('fresh');
    expect(proofState(null, now)).toBe('fresh');
  });
});

describe('what an outdated version may still show', () => {
  it.each(['/orders', '/orders/', '/notifications', '/profile', '/complaints', '/success'])('%s', (path) => {
    expect(mayStayOpen(path)).toBe(true);
  });
  it.each(['/', '/cart', '/stores', '/store/1', '/ordersx'])('not %s', (path) => {
    expect(mayStayOpen(path)).toBe(false);
  });
});
