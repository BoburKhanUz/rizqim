import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useAccountReminder, useSendAccountReminder } from '../hooks/accounts';
import { json, makeQueryClient, mockFetch, ok, wrapperFor } from '../test/helpers';

afterEach(() => vi.unstubAllGlobals());

const ROOT = '/api/v1/pos/customer-accounts/a1/reminder';
const preview = { text: 'Matn', channels: { telegram: true }, enabled: true, cooldown_days: 3, can_send: true, reason: null, reason_text: null, last_reminded_at: null, next_allowed_at: null };
const sent = { channel: 'telegram', last_reminded_at: '2026-12-22T07:00:00.000000Z', next_allowed_at: '2026-12-25T07:00:00.000000Z' };

describe('nasiya reminder', () => {
  it('reads the preview, with the branch only when one is chosen', async () => {
    const { calls } = mockFetch({ [`GET ${ROOT}`]: () => ok(preview) });
    const wrapper = wrapperFor(makeQueryClient());
    const all = renderHook(() => useAccountReminder('a1'), { wrapper });
    await waitFor(() => expect(all.result.current.data?.text).toBe('Matn'));
    expect(new URL(calls[0]!.url).search).toBe('');
    const one = renderHook(() => useAccountReminder('a1', 2), { wrapper });
    await waitFor(() => expect(one.result.current.data).toBeDefined());
    expect(new URL(calls.at(-1)!.url).searchParams.get('branch_id')).toBe('2');
  });

  it('keeps the key of a lost or unanswered send, and takes a new one after an answer', async () => {
    const answers = [
      () => Promise.reject(new TypeError('Failed to fetch')),
      () => json({ success: false, message: 'Server Error' }, 500),
      () => json({ success: false, message: 'Hali bajarilmoqda.' }, 409),
      () => ok(sent),
      () => json({ success: false, message: 'Yaqinda yuborilgan.', data: { reason: 'reminder_cooldown' } }, 422),
      () => ok(sent),
    ];
    const { calls } = mockFetch({ [`POST ${ROOT}`]: () => answers.shift()!() });
    const { result } = renderHook(() => useSendAccountReminder(), { wrapper: wrapperFor(makeQueryClient()) });
    for (let i = 0; i < 6; i++) {
      await act(() => result.current.mutateAsync({ uuid: 'a1', branchId: 2 }).then(() => undefined, () => undefined));
    }
    const keys = calls.map((call) => call.headers.get('Idempotency-Key'));
    expect(keys[0]).toBeTruthy();
    expect(new Set(keys.slice(0, 4)).size).toBe(1);
    expect(keys[4]).not.toBe(keys[3]);
    expect(keys[5]).not.toBe(keys[4]);
    expect(await calls[0]!.json()).toEqual({ branch_id: 2 });
  });
});
