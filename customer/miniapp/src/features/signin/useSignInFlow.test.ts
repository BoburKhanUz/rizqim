import { act, renderHook, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import approved from '../../../../../packages/api-spec/fixtures/customer/approval.200.approved.json';
import expired from '../../../../../packages/api-spec/fixtures/customer/approval.410.expired.json';
import required from '../../../../../packages/api-spec/fixtures/customer/verify.202.approval_required.json';
import known from '../../../../../packages/api-spec/fixtures/customer/verify.200.known.json';
import type { ServerAnswer } from './answers';
import type { SignInPort } from './port';
import { useSignInFlow } from './useSignInFlow';

const answer = (status: number, body: { data: unknown }): ServerAnswer => ({ status, data: body.data as Record<string, unknown>, message: '', retryAfter: null });

function later() {
  let give: (value: ServerAnswer) => void = () => {};
  const promise = new Promise<ServerAnswer>((resolve) => (give = resolve));
  return { promise, give };
}

// Waiting for Telegram, with one question about it on its way and "I can't open Telegram" pressed meanwhile
async function pressedMeanwhile() {
  let back = () => {};
  const approval = later();
  const decline = later();
  const port = {
    ready: () => Promise.resolve('open' as const),
    verify: () => Promise.resolve(answer(202, required)),
    approval: vi.fn(() => approval.promise),
    decline: vi.fn(() => decline.promise),
    enter: vi.fn(() => Promise.resolve(true)),
    pendingCode: () => null,
    keepPendingCode: () => {},
    onReturn: (listener: () => void) => ((back = listener), () => {}),
  } as unknown as SignInPort;
  const { result } = renderHook(() => useSignInFlow(port));
  await act(() => result.current.verify('123456'));
  act(() => back());
  expect(port.approval).toHaveBeenCalledTimes(1);
  let pressed = Promise.resolve();
  act(() => {
    pressed = result.current.withoutTelegram('<approval-token>');
  });
  return { result, port, approval, decline, pressed: () => pressed };
}

// The server says "approved" once: whoever loses that answer has to begin again
describe('"approved" that comes while something else was asked', () => {
  it.each(['before', 'after'])('is followed when the other question failed, arriving %s its answer', async (order) => {
    const { result, approval, decline, pressed } = await pressedMeanwhile();
    await act(async () => {
      if (order === 'before') approval.give(answer(200, approved));
      await Promise.resolve();
      decline.give(answer(410, expired));
      await new Promise((resolve) => setTimeout(resolve));
      if (order === 'after') approval.give(answer(200, approved));
      await pressed();
    });
    expect(result.current.step).toMatchObject({ name: 'claim', token: '<claim-token>' });
    expect(result.current.failure).toBeNull();
    expect(result.current.busy).toBe(false);
  });

  it('is dropped when the other question signed the person in', async () => {
    const { result, port, approval, decline, pressed } = await pressedMeanwhile();
    await act(async () => {
      approval.give(answer(200, approved));
      await Promise.resolve();
      decline.give(answer(200, known));
      await pressed();
    });
    await waitFor(() => expect(port.enter).toHaveBeenCalledTimes(1));
    expect(result.current.step.name).toBe('approval');
  });

  it('is dropped when the person went back to the number', async () => {
    const { result, approval, decline, pressed } = await pressedMeanwhile();
    act(() => result.current.toPhone());
    await act(async () => {
      approval.give(answer(200, approved));
      decline.give(answer(0, { data: null }));
      await pressed();
    });
    expect(result.current.step.name).toBe('phone');
  });
});
