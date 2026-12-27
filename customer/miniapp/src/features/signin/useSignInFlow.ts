import { useCallback, useEffect, useRef, useState } from 'react';
import { UZ_PHONE_PREFIX } from '../../lib/phone';
import { readFailure, readSignIn, type Account, type ClosedReason, type Failure, type ServerAnswer, type SignInResult } from './answers';
import type { SignInPort } from './port';

export type Step =
  | { name: 'phone' }
  | { name: 'code' }
  | { name: 'approval'; token: string; matchCode: string }
  | { name: 'claim'; token: string; month: string }
  | { name: 'choose'; token: string; accounts: Account[] }
  | { name: 'closed'; reason: ClosedReason };

/** The server lets one approval be asked for 40 times a minute. */
export const POLL_MS = 3_000;
export const RESEND_AFTER_MS = 60_000;

// These end the way that was begun: only a new code helps
const START_OVER: readonly Failure['code'][] = ['approvalDenied', 'approvalExpired', 'claimExpired', 'selectionInvalid'];

const broken: ServerAnswer = { status: 0, data: null, message: '', retryAfter: null };

/** The steps from a phone number to a session. One request at a time; an answer to a step that was left is dropped. */
export function useSignInFlow(port: SignInPort) {
  const [step, setStep] = useState<Step>({ name: 'phone' });
  const [phone, setPhone] = useState('');
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<Failure | null>(null);
  const [resendAt, setResendAt] = useState(0);
  const [resent, setResent] = useState(false);
  // Counts what the person asked for: the answer to an older question changes nothing
  const turn = useRef(0);
  const running = useRef(false);
  // The question to Telegram that is on its way, and an "approved" that came while something else was asked: the server
  // says it once
  const polling = useRef<Promise<void> | null>(null);
  const approved = useRef<SignInResult | null>(null);

  const go = useCallback((next: Step, problem: Failure | null = null) => {
    turn.current += 1;
    approved.current = null;
    setStep(next);
    setFailure(problem);
    setResent(false);
  }, []);

  const follow = useCallback(
    async (result: SignInResult): Promise<void> => {
      switch (result.kind) {
        case 'signedIn':
          // Signed in: the screens give way to the app (the build's gate)
          if (!(await port.enter(result.data))) setFailure({ code: 'server' });
          return;
        case 'approval':
          return go({ name: 'approval', token: result.token, matchCode: result.matchCode });
        case 'claim':
          return go({ name: 'claim', token: result.token, month: result.openedMonth });
        case 'choose':
          return go({ name: 'choose', token: result.token, accounts: result.accounts });
        case 'closed':
          return go({ name: 'closed', reason: result.reason });
        case 'pending':
          return;
        case 'failed':
          if (START_OVER.includes(result.failure.code)) return go({ name: 'phone' }, result.failure);
          setFailure(result.failure);
      }
    },
    [go, port],
  );

  // Something the person asked for: nothing else can be asked meanwhile
  const run = useCallback(async (work: () => Promise<void>) => {
    if (running.current) return;
    running.current = true;
    turn.current += 1;
    setBusy(true);
    setFailure(null);
    setResent(false);
    try {
      await work();
    } catch {
      setFailure({ code: 'server' });
    } finally {
      running.current = false;
      setBusy(false);
    }
  }, []);

  const send = async (again: boolean): Promise<void> => {
    const ready = again ? 'open' : await port.ready();
    if (ready === 'off') return go({ name: 'closed', reason: 'customer_app_off' });
    if (ready === 'outdated') return;
    const answer = await port.sendCode(`${UZ_PHONE_PREFIX}${phone}`).catch(() => broken);
    if (answer.status !== 200) {
      const refused = readSignIn(answer);
      if (refused.kind === 'closed') return go({ name: 'closed', reason: refused.reason });
      setFailure(readFailure(answer, 'send'));
      return;
    }
    setResendAt(Date.now() + RESEND_AFTER_MS);
    if (again) setResent(true);
    else go({ name: 'code' });
  };

  const ask = (question: () => Promise<ServerAnswer>, what: 'code' | 'step' = 'step') =>
    run(async () => follow(readSignIn(await question(), what)));

  // While Telegram has not answered: every 3 s, and at once when the person comes back from there
  const waitingFor = step.name === 'approval' ? step.token : null;
  useEffect(() => {
    if (waitingFor === null) return;
    let over = false;
    let asking = false;
    let notBefore = 0;
    const poll = async () => {
      if (over || asking || running.current || Date.now() < notBefore) return;
      asking = true;
      const mine = turn.current;
      const answer = await port.approval({ approval_token: waitingFor }).catch(() => broken);
      asking = false;
      if (over) return;
      const result = readSignIn(answer);
      if (mine !== turn.current) {
        if (result.kind !== 'pending' && result.kind !== 'failed') approved.current = result;
        return;
      }
      if (result.kind === 'pending') return setFailure(null);
      if (result.kind === 'failed' && !START_OVER.includes(result.failure.code)) {
        // No connection, a limit, a server in trouble: the question stays open
        if (result.failure.code === 'tooMany') notBefore = Date.now() + (result.failure.waitSeconds ?? 60) * 1000;
        else setFailure(result.failure);
        return;
      }
      await follow(result);
    };
    const look = () => {
      if (!asking) polling.current = poll();
    };
    const timer = setInterval(look, POLL_MS);
    const stop = port.onReturn(look);
    return () => {
      over = true;
      clearInterval(timer);
      stop();
    };
  }, [waitingFor, port, follow]);

  return {
    step,
    phone,
    busy,
    failure,
    resendAt,
    resent,
    setPhone: (digits: string) => {
      setPhone(digits);
      setFailure(null);
    },
    clearFailure: () => setFailure(null),
    sendCode: () => run(() => send(false)),
    resendCode: () => run(() => send(true)),
    verify: (code: string) => ask(() => port.verify({ phone: `${UZ_PHONE_PREFIX}${phone}`, code }), 'code'),
    withoutTelegram: (token: string) =>
      run(async () => {
        const mine = turn.current;
        const result = readSignIn(await port.decline({ approval_token: token }));
        // Refused perhaps because the approval came first
        if (result.kind === 'failed') await polling.current;
        await follow((result.kind === 'failed' && mine === turn.current && approved.current) || result);
      }),
    claim: (token: string, answer: 'mine' | 'not_mine') => ask(() => port.claim({ claim_token: token, answer })),
    choose: (token: string, ref: string) => ask(() => port.selectAccount({ selection_token: token, ref })),
    toPhone: () => go({ name: 'phone' }),
  };
}

export type SignInFlow = ReturnType<typeof useSignInFlow>;
