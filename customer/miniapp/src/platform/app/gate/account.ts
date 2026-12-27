// What the app asks about the signed-in person at every start and return: the account itself (a deletion asked for on another
// phone, a new name), a sign-in from a new phone, whether this version may still order.
import { useEffect } from 'react';
import { isAxiosError } from 'axios';
import { create } from 'zustand';
import api from '../../../services/api';
import { useAuthStore } from '../../../store/authStore';
import { onPageVisible } from '../../visibility';
import { native } from '../native';
import { sessionBridge } from '../session/bridge';
import { endSession, freshToken, keepPerson, readDeletion, readPerson, useSession } from '../session/session';
import { answerOf } from '../signin/port';
import { loadAppConfig } from './appConfig';
import { SNOOZE_KEY } from './proof';
import { readFailure, type Failure } from '../../../features/signin/answers';

export interface SignInNotice {
  id: string;
  device: string;
  at: string;
}

interface AccountState {
  notice: SignInNotice | null;
  /** The offer to prove the number again may be shown: it was not put off, or that time is over. */
  mayOffer: boolean;
}

export const useAccount = create<AccountState>()(() => ({ notice: null, mayOffer: false }));

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

// An answer about the account asked for before the last change (a cancelled deletion, a proved number) is not taken
let change = 0;

export async function refreshPerson(): Promise<void> {
  const mine = change;
  const who = useAuthStore.getState().user?.id;
  const answer = await answerOf(api.get('/user'));
  const person = answer.status === 200 ? readPerson(answer.data) : null;
  if (!person || mine !== change || useAuthStore.getState().user?.id !== who || person.user.id !== who) return;
  const { token, setAuth } = useAuthStore.getState();
  if (!token) return;
  setAuth(token, person.user, person.store, person.sms_verification_required);
  keepPerson(person);
  useSession.setState({ deletion: readDeletion(answer.data?.deletion) });
}

async function askNotice(): Promise<void> {
  const answer = await answerOf(api.get('/me/sign-in-notice'));
  if (answer.status !== 200) return;
  const notice = answer.data?.notice;
  useAccount.setState({
    notice:
      isRecord(notice) && typeof notice.id === 'string'
        ? { id: notice.id, device: typeof notice.device_name === 'string' ? notice.device_name : '', at: typeof notice.signed_in_at === 'string' ? notice.signed_in_at : '' }
        : null,
  });
}

/** null: done, whatever the server had to say about it. */
export async function answerNotice(notice: SignInNotice, answer: 'me' | 'not_me'): Promise<Failure | null> {
  const reply = await answerOf(api.post(`/me/sign-in-notice/${encodeURIComponent(notice.id)}/answer`, { answer }));
  // 404, 409: it was answered on another phone
  if (![200, 404, 409].includes(reply.status)) return readFailure(reply);
  useAccount.setState({ notice: null });
  // The server has signed every phone out, this one too
  if (reply.status === 200 && answer === 'not_me') await endSession('notMe');
  return null;
}

export async function cancelDeletion(): Promise<Failure | null> {
  const reply = await answerOf(api.post('/me/deletion/cancel'));
  // 409 not_requested: cancelled already
  if (reply.status !== 200 && reply.data?.reason !== 'not_requested') return readFailure(reply);
  change += 1;
  useSession.setState({ deletion: null });
  return null;
}

export async function saveName(name: string): Promise<Failure | null> {
  const reply = await answerOf(api.post('/user/profile', { name }));
  if (reply.status !== 200) return readFailure(reply, 'name');
  rememberUser({ name });
  return null;
}

function rememberUser(changes: { name: string } | { phone_verified_at: string }): void {
  change += 1;
  useAuthStore.getState().updateUser(changes);
  const { user, store, smsVerificationRequired } = useAuthStore.getState();
  // `balance` is a number here and a decimal string from the server: the store takes both (lib/user.ts)
  const person = user && readPerson({ user, store, sms_verification_required: smsVerificationRequired });
  if (person) keepPerson(person);
}

const withoutSpaces = (phone: string) => phone.replace(/[^\d+]/g, '');

export async function sendProofCode(): Promise<Failure | null> {
  const reply = await answerOf(api.post('/phone/send-code', { phone: withoutSpaces(useAuthStore.getState().user?.phone ?? '') }));
  return reply.status === 200 ? null : readFailure(reply, 'send');
}

export async function proveNumber(code: string): Promise<Failure | null> {
  const reply = await answerOf(api.post('/phone/verify-code', { phone: withoutSpaces(useAuthStore.getState().user?.phone ?? ''), code }));
  if (reply.status !== 200) return readFailure(reply, 'code');
  rememberUser({ phone_verified_at: new Date().toISOString() });
  return null;
}

export function snoozeProof(until: number): void {
  useAccount.setState({ mayOffer: false });
  void sessionBridge().store.set(SNOOZE_KEY, String(until)).catch(() => {});
}

async function readSnooze(): Promise<void> {
  const kept = await sessionBridge().store.get(SNOOZE_KEY).catch(() => null);
  useAccount.setState({ mayOffer: Date.now() >= (Number(kept) || 0) });
}

// Any request may be the first to hear that the account is on its way out or gone. After services/api.ts, which has by
// then tried to renew the session on a 401 and signed out
api.interceptors.response.use(undefined, (error: unknown) => {
  const data = isAxiosError(error) ? (error.response?.data as { data?: unknown } | undefined)?.data : undefined;
  if (isRecord(data) && useSession.getState().phase === 'signedIn' && data.reason === 'deletion_pending') useSession.setState({ deletion: readDeletion(data) });
  if (isRecord(data) && useSession.getState().phase === 'signedOut' && data.reason === 'account_erased') useSession.setState({ farewell: 'erased' });
  return Promise.reject(error);
});

const RENEW_CHECK_MS = 30_000;

/** Runs while somebody is signed in. */
export function useAccountWatch(): void {
  useEffect(() => {
    let last = 0;
    const look = () => {
      // The shell's signal and the page's own visibility arrive together
      if (Date.now() - last < 1_000) return;
      last = Date.now();
      void freshToken().then((token) => {
        if (!token) return;
        void refreshPerson();
        void askNotice();
        void loadAppConfig();
      });
    };
    void readSnooze();
    look();
    const stops = [native().onActive(look), onPageVisible(look)];
    // The token is renewed a minute before it runs out while the app is looked at; in the background it may run out
    const timer = setInterval(() => {
      if (document.visibilityState === 'visible') void freshToken();
    }, RENEW_CHECK_MS);
    return () => {
      stops.forEach((stop) => stop());
      clearInterval(timer);
      useAccount.setState({ notice: null, mayOffer: false });
    };
  }, []);
}
