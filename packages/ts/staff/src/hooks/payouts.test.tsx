import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useRequestPayout } from './business';
import { json, makeQueryClient, mockFetch, ok, wrapperFor } from '../test/helpers';

afterEach(() => vi.unstubAllGlobals());

const ROOT = '/api/v1/owner/payouts';
const payout = { id: 3, status: 'pending' };
const input = { amount: 50000, card_number: '8600123412341234' };

// Audit au4 F6: a payout request is money: a double tap or a retry after a lost answer must not ask for it twice. One
// Idempotency-Key per form attempt, kept until the server answered it.
describe('payout request', () => {
  it('keeps the key of a lost or unanswered request, and takes a new one after an answer or for another request', async () => {
    const answers = [
      () => Promise.reject(new TypeError('Failed to fetch')),
      () => json({ success: false, message: 'Server Error' }, 500),
      () => json({ success: false, message: 'Hali bajarilmoqda.' }, 409),
      () => ok(payout),
      () => json({ success: false, message: 'Hamyonda mablag\' yetarli emas.' }, 422),
      () => ok(payout),
    ];
    const { calls } = mockFetch({ [`POST ${ROOT}`]: () => answers.shift()!(), 'GET /api/v1/owner/finance': () => ok({}) });
    const { result } = renderHook(() => useRequestPayout(), { wrapper: wrapperFor(makeQueryClient()) });
    for (let i = 0; i < 6; i++) {
      await act(() => result.current.mutateAsync(input).then(() => undefined, () => undefined));
    }

    const keys = calls.filter((call) => call.method === 'POST').map((call) => call.headers.get('Idempotency-Key'));
    expect(keys).toHaveLength(6);
    expect(keys[0]).toBeTruthy();
    // The lost answer, the server error and the "still running" 409 are the same attempt: the same key
    expect(new Set(keys.slice(0, 4)).size).toBe(1);
    // Answered (created, then refused): each next press is a new attempt
    expect(keys[4]).not.toBe(keys[3]);
    expect(keys[5]).not.toBe(keys[4]);
  });

  it('takes a new key when the form changed after a lost answer (the server refuses a key reused for another body)', async () => {
    const answers = [() => Promise.reject(new TypeError('Failed to fetch')), () => ok(payout)];
    const { calls } = mockFetch({ [`POST ${ROOT}`]: () => answers.shift()!(), 'GET /api/v1/owner/finance': () => ok({}) });
    const { result } = renderHook(() => useRequestPayout(), { wrapper: wrapperFor(makeQueryClient()) });

    await act(() => result.current.mutateAsync(input).then(() => undefined, () => undefined));
    await act(() => result.current.mutateAsync({ ...input, amount: 60000 }).then(() => undefined, () => undefined));

    const posts = calls.filter((call) => call.method === 'POST');
    expect(posts[0]!.headers.get('Idempotency-Key')).toBeTruthy();
    expect(posts[1]!.headers.get('Idempotency-Key')).not.toBe(posts[0]!.headers.get('Idempotency-Key'));
    expect(await posts[1]!.json()).toEqual({ ...input, amount: 60000 });
  });
});
