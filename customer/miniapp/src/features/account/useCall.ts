import { useRef, useState } from 'react';
import type { ServerAnswer } from '../signin/answers';
import { answerOf } from '../account-deletion/server';

const RESEND_AFTER_MS = 60_000;
export const inAMinute = () => Date.now() + RESEND_AFTER_MS;

export const isOk = (answer: ServerAnswer) => answer.status >= 200 && answer.status < 300;

/** One request at a time, however fast it is pressed. */
export function useCall() {
  const [busy, setBusy] = useState(false);
  const running = useRef(false);
  const call = async (request: () => Promise<{ status?: number; data?: unknown }>): Promise<ServerAnswer | null> => {
    if (running.current) return null;
    running.current = true;
    setBusy(true);
    const answer = await answerOf(request());
    running.current = false;
    setBusy(false);
    return answer;
  };
  return { busy, call };
}
