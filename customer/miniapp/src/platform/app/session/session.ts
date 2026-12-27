// The session of the installed app. The native plugin holds it (./SessionBridge.ts); this page knows the 15-minute access
// token, in memory only (store/authStore.ts, which the app never writes to the device), and who the person is.
import { AxiosError } from 'axios';
import { create } from 'zustand';
import { clearSession } from '../../../lib/session';
import { authClient } from '../../../services/authClient';
import { useAuthStore } from '../../../store/authStore';
import { useConsentStore } from '../../../store/consentStore';
import type { ApiUser, Store } from '../../../types';
import { closeStoresOf, openStoresOf } from './accountStores';
import { sessionBridge } from './bridge';
import { identity } from './identity';

export type SessionPhase =
  /** Asking the plugin. */
  | 'starting'
  | 'signedOut'
  /** A session is held, but nobody could be asked whose it is (the first sign-in was cut off, no connection now). */
  | 'unreachable'
  | 'signedIn';

/** Why the sign-in screen is shown again. null: nothing to explain (first start, or the person signed out). */
export type Farewell = 'ended' | 'notMe' | 'erased' | null;

/** `deletion` of the sign-in answer and of GET /user, `null` when none is asked for. */
export interface PendingDeletion {
  /** ISO 8601; null: no date yet (held). */
  executeAfter: string | null;
  heldReason: string | null;
}

interface SessionState {
  phase: SessionPhase;
  farewell: Farewell;
  /** The account was opened by this sign-in: the name is asked once. */
  isNew: boolean;
  deletion: PendingDeletion | null;
}

export const useSession = create<SessionState>()(() => ({ phase: 'starting', farewell: null, isNew: false, deletion: null }));

const PERSON_KEY = 'person';
/** Renewed this long before the token runs out. */
export const RENEW_AHEAD_MS = 60_000;

interface Person {
  user: ApiUser;
  store: Store | null;
  sms_verification_required?: boolean;
}

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

export function readPerson(value: unknown): Person | null {
  if (!isRecord(value) || !isRecord(value.user) || typeof value.user.id !== 'number') return null;
  return {
    user: value.user as unknown as ApiUser,
    store: (value.store ?? null) as Store | null,
    sms_verification_required: value.sms_verification_required === true,
  };
}

export function readDeletion(value: unknown): PendingDeletion | null {
  if (!isRecord(value) || value.state === 'none') return null;
  return {
    executeAfter: typeof value.execute_after === 'string' ? value.execute_after : null,
    heldReason: typeof value.held_reason === 'string' ? value.held_reason : null,
  };
}

// Counts sign-ins and sign-outs: an answer that belongs to an earlier one changes nothing
let epoch = 0;
let expiresAt = 0;
let starting: Promise<void> | null = null;
let renewing: Promise<string | null> | null = null;
let changing = false;

const isStale = () => Date.now() > expiresAt - RENEW_AHEAD_MS;

function noteExpiry(iso: unknown): void {
  const at = typeof iso === 'string' ? Date.parse(iso) : NaN;
  // Not said: the server's 15 minutes
  expiresAt = Number.isNaN(at) ? Date.now() + 15 * 60_000 : at;
}

/** Keeps who the person is with the plugin, so that the next start needs no network. */
export function keepPerson(person: Person): void {
  void sessionBridge().store.set(PERSON_KEY, JSON.stringify(person)).catch(() => {});
}

async function enter(token: string, person: Person): Promise<void> {
  changing = true;
  try {
    // Out of the previous session first: its token never stands next to another person's stores
    if (identity() !== null && identity() !== String(person.user.id)) clearSession();
    await openStoresOf(String(person.user.id));
    useAuthStore.getState().setAuth(token, person.user, person.store, person.sms_verification_required);
  } finally {
    changing = false;
  }
}

/** A 200 of a sign-in step, whose pair the plugin has already stored. false: the answer names nobody. */
export async function beginSession(data: Record<string, unknown>): Promise<boolean> {
  const person = readPerson(data);
  if (!person || typeof data.token !== 'string' || data.token === '') return false;
  epoch += 1;
  noteExpiry(data.token_expires_at);
  await enter(data.token, person);
  keepPerson(person);
  // The sign-in screen carried the consent sentence: marked before the app is there, or it would show it once more
  useConsentStore.getState().markNoticeSeen();
  useSession.setState({ phase: 'signedIn', farewell: null, isNew: data.is_new_user === true, deletion: readDeletion(data.deletion) });
  return true;
}

function leave(farewell: Farewell): void {
  epoch += 1;
  renewing = null;
  changing = true;
  const account = identity();
  // The token and what was read with it go first, then the person's stores
  clearSession();
  closeStoresOf(account);
  changing = false;
  useSession.setState({ phase: 'signedOut', farewell, isNew: false, deletion: null });
}

/** Signs out: this phone forgets the person at once; the plugin tells the server (and again later if it could not). */
export async function endSession(farewell: Farewell = null): Promise<void> {
  leave(farewell);
  await sessionBridge().signOut().catch(() => {});
}

// api.ts takes a rejection for "no answer": the request fails, the person stays signed in
const unanswered = () => new AxiosError('The session could not be renewed: no answer', AxiosError.ERR_NETWORK);

async function runRenewal(): Promise<string | null> {
  const mine = epoch;
  const outcome = await sessionBridge().refresh().catch(() => ({ state: 'unavailable', status: 0 }) as const);
  if (mine !== epoch) return useAuthStore.getState().token;
  if (outcome.state === 'renewed') {
    noteExpiry(outcome.session.accessTokenExpiresAt);
    // While starting nobody is in the store yet: the caller takes the token
    if (useAuthStore.getState().user) useAuthStore.setState({ token: outcome.session.accessToken });
    return outcome.session.accessToken;
  }
  if (outcome.state === 'unavailable') throw unanswered();
  // The plugin has wiped its side already
  leave(outcome.reason === 'account_erased' ? 'erased' : 'ended');
  return null;
}

/** PlatformAccount.renew: one POST /auth/refresh at a time, shared by everyone who asks meanwhile. */
export function renewSession(): Promise<string | null> {
  if (renewing) return renewing;
  const run: Promise<string | null> = runRenewal().finally(() => {
    if (renewing === run) renewing = null;
  });
  renewing = run;
  return run;
}

/** PlatformAccount.accessToken: the current token, renewed first when it is about to run out. */
export async function freshToken(): Promise<string | null> {
  const { token } = useAuthStore.getState();
  if (!token || !isStale()) return token;
  // No connection: the old token is still the best there is
  return renewSession().catch(() => useAuthStore.getState().token);
}

async function whoIs(token: string): Promise<{ person: Person; deletion: PendingDeletion | null } | null> {
  try {
    const { data } = await authClient.get<{ data?: Record<string, unknown> }>('/user', { headers: { Authorization: `Bearer ${token}` } });
    const person = readPerson(data?.data);
    return person && { person, deletion: readDeletion(data?.data?.deletion) };
  } catch {
    return null;
  }
}

async function storedPerson(): Promise<Person | null> {
  try {
    const kept = await sessionBridge().store.get(PERSON_KEY);
    return kept === null ? null : readPerson(JSON.parse(kept));
  } catch {
    return null;
  }
}

async function runStart(): Promise<void> {
  useSession.setState({ phase: 'starting' });
  const mine = epoch;
  const held = await sessionBridge().current().catch(() => null);
  if (mine !== epoch) return;
  if (!held) {
    useSession.setState({ phase: 'signedOut' });
    return;
  }
  noteExpiry(held.accessTokenExpiresAt);
  const person = await storedPerson();
  let token: string | null = held.accessToken;
  if (isStale()) {
    // The account is named before the renewal, so that a session the server ended takes this person's stores with it
    if (person) await openStoresOf(String(person.user.id));
    token = await renewSession().catch(() => held.accessToken);
    if (token === null) return;
  }
  if (person) {
    await enter(token, person);
    useSession.setState({ phase: 'signedIn' });
    return;
  }
  // Signed in, but the app was closed before it wrote down who
  const known = await whoIs(token);
  if (mine !== epoch) return;
  if (!known) {
    useSession.setState({ phase: 'unreachable' });
    return;
  }
  await enter(token, known.person);
  keepPerson(known.person);
  useSession.setState({ phase: 'signedIn', deletion: known.deletion });
}

/** Asks the plugin who is signed in. Once per page; again only from 'unreachable'. */
export function startSession(): Promise<void> {
  if (starting && useSession.getState().phase !== 'unreachable') return starting;
  starting = runStart();
  return starting;
}

// The shared code signs out too (services/api.ts on a 401 nobody could recover, lib/session.ts on a session that is not
// this person's): whoever empties the auth store ends the session here as well
useAuthStore.subscribe((state) => {
  if (!changing && state.token === null && useSession.getState().phase === 'signedIn') void endSession('ended');
});
