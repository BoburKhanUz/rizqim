// The session of the installed app. The native plugin holds it (./SessionBridge.ts); this page knows the 15-minute access
// token, in memory only (store/authStore.ts, which the app never writes to the device), and who the person is.
import { AxiosError, isAxiosError } from 'axios';
import { create } from 'zustand';
import { clearSession } from '../../../lib/session';
import { authClient } from '../../../services/authClient';
import { useAuthStore } from '../../../store/authStore';
import { useConsentStore } from '../../../store/consentStore';
import type { ApiUser, Store } from '../../../types';
import { closeStoresOf, forgetOthersThan, openStoresOf } from './accountStores';
import { sessionBridge } from './bridge';
import { attemptSaved } from '../storage/accountStorage';
import { identity } from './identity';
import { loadPendingCode } from '../signin/pendingCode';

export type SessionPhase =
  /** Asking the plugin. */
  | 'starting'
  | 'signedOut'
  /** Whose session it is nobody could say now: the first sign-in was cut off and there is no connection, or the phone cannot open its store. */
  | 'unreachable'
  | 'signedIn';

/**
 * Why the sign-in screen is shown again ('left': the person signed out; 'notHeld': they did, and the phone could not write
 * it down). null: nothing to explain (first start).
 */
export type Farewell = 'left' | 'ended' | 'notMe' | 'erased' | 'notHeld' | null;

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
// The account whose person was not asked for a name yet: the app may be closed at that question
const ASK_NAME_KEY = 'ask-name';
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
/** By this phone's clock, which may be wrong by any amount: a token is never older or younger than its arrival makes it. */
let expiresAt = 0;
let arrivedAt = 0;
let starting: Promise<void> | null = null;
let renewing: Promise<string | null> | null = null;
let changing = false;

/** The server's AUTH_ACCESS_TOKEN_TTL. With a shorter one the first 401 renews the token (services/api.ts). */
const TOKEN_LIFE_MS = 15 * 60_000;

// "Before it came": the clock was set back meanwhile, and nobody knows the token's age
const isStale = () => Date.now() > expiresAt - RENEW_AHEAD_MS || Date.now() < arrivedAt;

/**
 * `iso`: the server's word for a token that may be older than its arrival here (kept by the plugin), read by this phone's
 * clock. Left out for one that comes straight from a renewal: with the clock ahead, its date would say "renew" for ever.
 */
function noteExpiry(iso?: unknown): void {
  arrivedAt = Date.now();
  const at = typeof iso === 'string' ? Date.parse(iso) : NaN;
  expiresAt = Math.min(Number.isNaN(at) ? Infinity : at, arrivedAt + TOKEN_LIFE_MS);
}

/** Keeps who the person is with the plugin, so that the next start needs no network. */
export function keepPerson(person: Person): void {
  void sessionBridge().store.set(PERSON_KEY, JSON.stringify(person)).catch(() => {});
}

function forget(key: string): void {
  void sessionBridge().store.remove(key).catch(() => {});
}

/** The name was given, or the person does not want to. */
export function nameAnswered(): void {
  useSession.setState({ isNew: false });
  forget(ASK_NAME_KEY);
}

const mustAskName = async (person: Person): Promise<boolean> =>
  (await sessionBridge().store.get(ASK_NAME_KEY).catch(() => null)) === String(person.user.id);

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
  const isNew = data.is_new_user === true;
  forgetOthersThan(String(person.user.id));
  await enter(data.token, person);
  keepPerson(person);
  if (isNew) void sessionBridge().store.set(ASK_NAME_KEY, String(person.user.id)).catch(() => {});
  else forget(ASK_NAME_KEY);
  // The sign-in screen carried the consent sentence: marked before the app is there, or it would show it once more
  useConsentStore.getState().markNoticeSeen();
  useSession.setState({ phase: 'signedIn', farewell: null, isNew, deletion: readDeletion(data.deletion) });
  return true;
}

function leave(farewell: Farewell): void {
  epoch += 1;
  renewing = null;
  changing = true;
  const account = identity();
  // The token and what was read with it go first, then the person's stores
  clearSession();
  // A session the server ended is not the person's wish: their cart waits for them
  closeStoresOf(account, farewell === 'ended');
  changing = false;
  useSession.setState({ phase: 'signedOut', farewell, isNew: false, deletion: null });
}

/** Signs out: this phone forgets the person at once; the plugin tells the server (and again later if it could not). */
export async function endSession(farewell: Farewell = 'left'): Promise<void> {
  leave(farewell);
  const mine = epoch;
  // An attempt still on its way to the native store would land there after the plugin has emptied it
  const landing = attemptSaved();
  if (landing) await landing;
  // Somebody signed in while it landed: the plugin would sign them out
  if (mine !== epoch) return;
  const outcome = await sessionBridge().signOut().catch(() => null);
  if (outcome?.held === false && mine === epoch) useSession.setState({ farewell: 'notHeld' });
}

// api.ts takes a rejection for "no answer": the request fails, the person stays signed in
const unanswered = () => new AxiosError('The session could not be renewed: no answer', AxiosError.ERR_NETWORK);

async function runRenewal(): Promise<string | null> {
  const mine = epoch;
  const outcome = await sessionBridge().refresh().catch(() => ({ state: 'unavailable', status: 0 }) as const);
  if (mine !== epoch) return useAuthStore.getState().token;
  if (outcome.state === 'renewed') {
    noteExpiry();
    // While starting nobody is in the store yet: the caller takes the token
    if (useAuthStore.getState().user) useAuthStore.setState({ token: outcome.session.accessToken });
    return outcome.session.accessToken;
  }
  if (outcome.state === 'unavailable') throw unanswered();
  if (outcome.reason === 'account_erased') {
    // Nobody comes back to that account: what the plugin keeps for it goes too (the open attempt has the phone, the address)
    await endSession('erased');
    return null;
  }
  // The plugin has wiped the session; who the person was is the page's own to forget
  forget(PERSON_KEY);
  leave('ended');
  return null;
}

/** One POST /auth/refresh at a time, shared by everyone who asks meanwhile. */
export function renewSession(): Promise<string | null> {
  if (renewing) return renewing;
  const run: Promise<string | null> = runRenewal().finally(() => {
    if (renewing === run) renewing = null;
  });
  renewing = run;
  return run;
}

/** A renewed token that was refused with a 401 all the same. */
let refusedToken: string | null = null;

/**
 * PlatformAccount.renew: after a 401. Not again for a token that was itself no help: whatever goes on asking would renew for
 * ever. Its time running out renews it as always, and the next one is given its chance.
 */
export async function renewRefused(): Promise<string | null> {
  const { token } = useAuthStore.getState();
  if (token !== null && token === refusedToken && !isStale()) throw unanswered();
  return renewSession();
}

/**
 * PlatformAccount.endsSession: only the server's own word ends a session here. A 401 without its `reason` can be anybody's on
 * the way, and a session that is over is told by the renewal.
 */
export function endsSession(body: unknown, sentWith: string | null): boolean {
  if (isRecord(body) && isRecord(body.data) && typeof body.data.reason === 'string') return true;
  refusedToken = sentWith;
  return false;
}

/** PlatformAccount.accessToken: the current token, renewed first when it is about to run out. */
export async function freshToken(): Promise<string | null> {
  const { token } = useAuthStore.getState();
  if (!token || !isStale()) return token;
  // No connection: the old token is still the best there is
  return renewSession().catch(() => useAuthStore.getState().token);
}

interface Known {
  /** The one that was good. */
  token: string;
  person: Person;
  deletion: PendingDeletion | null;
}

async function askWho(token: string): Promise<Known | null> {
  const { data } = await authClient.get<{ data?: Record<string, unknown> }>('/user', { headers: { Authorization: `Bearer ${token}` } });
  const person = readPerson(data?.data);
  return person && { token, person, deletion: readDeletion(data?.data?.deletion) };
}

async function whoIs(token: string): Promise<Known | null> {
  try {
    return await askWho(token);
  } catch (error) {
    if (!isAxiosError(error) || error.response?.status !== 401) return null;
  }
  // It has run out, whatever this phone's clock says of it. Once: a new one that is refused too is no matter of time
  const renewed = await renewSession().catch(() => null);
  return renewed === null ? null : askWho(renewed).catch(() => null);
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
  const held = await sessionBridge().current().catch(() => 'unknown' as const);
  if (mine !== epoch) return;
  if (held === 'unknown') {
    useSession.setState({ phase: 'unreachable' });
    return;
  }
  if (!held) {
    // Killed while the person looked for the code: the sign-in goes on from there
    await loadPendingCode(false);
    if (mine !== epoch) return;
    useSession.setState({ phase: 'signedOut' });
    return;
  }
  noteExpiry(held.accessTokenExpiresAt);
  void loadPendingCode(true);
  const person = await storedPerson();
  let token: string | null = held.accessToken;
  if (isStale()) {
    // The account is named before the renewal, so that a session the server ended takes this person's stores with it
    if (person) await openStoresOf(String(person.user.id));
    token = await renewSession().catch(() => held.accessToken);
    if (token === null) return;
  }
  if (person) {
    const isNew = await mustAskName(person);
    if (mine !== epoch) return;
    await enter(token, person);
    useSession.setState({ phase: 'signedIn', isNew });
    return;
  }
  // Signed in, but the app was closed before it wrote down who
  const known = await whoIs(token);
  if (mine !== epoch) return;
  if (!known) {
    useSession.setState({ phase: 'unreachable' });
    return;
  }
  const isNew = await mustAskName(known.person);
  await enter(known.token, known.person);
  keepPerson(known.person);
  useSession.setState({ phase: 'signedIn', isNew, deletion: known.deletion });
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
