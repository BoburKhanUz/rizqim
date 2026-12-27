import { AxiosError, isAxiosError } from 'axios';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { cartAttemptStorage } from '../store/cartStore';
import type { ApiResponse } from '../types';
import { createCheckoutAttempt, newIdempotencyKey, type OpenAttempt } from './idempotency';

// One press makes one order, whatever happens to the answer (docs/PHASE9_PLAN.md 3.3). An attempt that was sent and not
// answered stays open: on this device it is known by its key only, and what became of it is asked from the server (GET
// /checkout/attempts/{key}), never guessed. While it is open:
//   - it is asked about first, whatever is pressed. "Not placed" is the server's promise: from then on it refuses that
//     key, also for a request that is still on its way. The attempt is closed and the next one has a key of its own;
//   - nobody can say: the same order goes again with the same key (the server answers with the first one), a changed one
//     only when the person decided so. Such an answer never counts as "not placed".
// Only a press holds the lock while it asks and sends; a look (recoverAttempt) asks without it, then closes the attempt
// under it, and only when nothing was pressed or sent since it began to ask.
//
// The attempt is kept twice: with the cart (store/cartStore.ts; in the installed app that part is in the native store),
// and as a record of its own that outlives an emptied cart and is shared by all the tabs of one Telegram Web. The
// record holds no address and no note, only the key and what tells one order from another.

export const RECORD_NAME = 'checkout-attempt';
// The server keeps a key for 24 hours; asked later it knows nothing of an order that was made
const KEY_LIFE_MS = 23 * 60 * 60 * 1000;
const ASK_TIMEOUT_MS = 10_000;
// An answer found so long after the attempt began may say what the order was then, not what it is now
const FRESH_MS = 10 * 60 * 1000;
const UUID = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;

/**
 * How long the answer to an order is waited for, and how the wait for one the server is still working on goes: longer
 * than the 60 s it holds the key for a request that died (changed by the tests only).
 */
export const waits = { answer: 45_000, poll: 2_500, tries: 32 };

/** What POST /orders answers, as far as the confirmation needs it. */
export interface PlacedOrder {
  order_number?: string | number | null;
  order_uuid?: string | null;
  uuid?: string | null;
  payment_url?: string | null;
  // Until when an online order waits for its payment before it is cancelled as unpaid
  payment_expires_at?: string | null;
  status?: string | null;
}

type Body = { items: unknown } & Record<string, unknown>;

interface AttemptRecord {
  key: string;
  body: string;
  items: string;
  /** When it was first sent: a repeat makes the server's key no younger */
  at: number;
  /** How many times it was sent */
  sent?: number;
}

export interface OpenedAttempt {
  key: string;
  at?: number;
  sent: number;
  /** Changes with everything that is done to the attempt, in any window */
  stamp: string;
  isFor: (body: Body) => boolean;
  hasItems: (items: unknown) => boolean;
}

// Tells orders apart; not for secrets (cyrb53)
function digest(value: unknown): string {
  const text = JSON.stringify(value) ?? '';
  let a = 0xdeadbeef;
  let b = 0x41c6ce57;
  for (let i = 0; i < text.length; i++) {
    const code = text.charCodeAt(i);
    a = Math.imul(a ^ code, 2654435761);
    b = Math.imul(b ^ code, 1597334677);
  }
  a = Math.imul(a ^ (a >>> 16), 2246822507) ^ Math.imul(b ^ (b >>> 13), 3266489909);
  b = Math.imul(b ^ (b >>> 16), 2246822507) ^ Math.imul(a ^ (a >>> 13), 3266489909);
  return `${(b >>> 0).toString(36)}-${(a >>> 0).toString(36)}-${text.length}`;
}

const recordKey = (): string | null => {
  const id = useAuthStore.getState().user?.id;
  return id === undefined ? null : `${RECORD_NAME}:${id}`;
};

function readRecord(): AttemptRecord | null {
  const name = recordKey();
  if (name === null) return null;
  try {
    const record = JSON.parse(localStorage.getItem(name) ?? 'null') as AttemptRecord | null;
    return record && typeof record.key === 'string' && typeof record.at === 'number' ? record : null;
  } catch {
    return null; // blocked or broken: the cart's own copy is left
  }
}

function writeRecord(record: AttemptRecord | null): void {
  const name = recordKey();
  if (name === null) return;
  try {
    if (record) localStorage.setItem(name, JSON.stringify(record));
    else localStorage.removeItem(name);
  } catch {
    // blocked or full
  }
}

const isOld = (at: number | undefined) => at !== undefined && Date.now() - at > KEY_LIFE_MS;

function itemsOf(attempt: OpenAttempt): unknown {
  try {
    return (JSON.parse(attempt.fingerprint) as { items?: unknown }).items;
  } catch {
    return undefined;
  }
}

/**
 * The attempt nobody knows the outcome of; null: there is none. One without a time was left by a former release, which
 * kept refused ones too: it counts only for the very same order (`pressed`), where it can be one already made.
 */
export function openAttempt(pressed?: Body): OpenedAttempt | null {
  const record = readRecord();
  if (record && !isOld(record.at)) {
    return {
      key: record.key,
      at: record.at,
      sent: record.sent ?? 1,
      stamp: JSON.stringify(record),
      isFor: (body) => record.body === digest(body),
      hasItems: (items) => record.items === digest(items),
    };
  }
  const kept = cartAttemptStorage.get();
  if (!kept || kept.settled || isOld(kept.at) || !UUID.test(kept.key)) return null;
  if (kept.at === undefined && (pressed === undefined || kept.fingerprint !== JSON.stringify(pressed))) return null;
  return {
    key: kept.key,
    at: kept.at,
    sent: 1,
    stamp: JSON.stringify(kept),
    isFor: (body) => kept.fingerprint === JSON.stringify(body),
    hasItems: (items) => digest(itemsOf(kept)) === digest(items),
  };
}

const attempt = createCheckoutAttempt(newIdempotencyKey, cartAttemptStorage);

/** Before the request leaves: this page may not be there when the answer comes. `open`: sent again with its key. */
function begin(body: Body, open: OpenedAttempt | null): string {
  if (open === null) cartAttemptStorage.set(null); // too old, or closed: its key is not taken again
  const key = open ? open.key : attempt.keyFor(body);
  const at = open?.at ?? Date.now();
  cartAttemptStorage.set({ key, fingerprint: JSON.stringify(body), at });
  writeRecord({ key, body: digest(body), items: digest(body.items), at, sent: (open?.sent ?? 0) + 1 });
  return key;
}

/** It is known what became of it. An attempt another window began since stays (possible without the Web Locks only). */
function close(key: string): void {
  if (doubt.key === key) doubt = NO_DOUBT;
  const record = readRecord();
  if (record && record.key !== key) {
    if (cartAttemptStorage.get()?.key === key) attempt.finish();
    return;
  }
  attempt.finish();
  writeRecord(null);
}

// The checks of the open attempt that brought nothing
const NO_DOUBT = { key: '', failed: 0, broken: false };
let doubt = NO_DOUBT;

function doubted(key: string, broken: boolean): void {
  const before = doubt.key === key ? doubt : NO_DOUBT;
  doubt = { key, failed: before.failed + 1, broken: before.broken || broken };
}

/** Whether the person may be offered to stop asking about the open attempt: the server is broken, or two checks failed. */
export function mayLeaveAttempt(): boolean {
  return (doubt.broken || doubt.failed >= 2) && (openAttempt() ?? cartAttemptStorage.get())?.key === doubt.key;
}

type Answer =
  | { state: 'placed'; order: PlacedOrder }
  | { state: 'in_progress' }
  | { state: 'not_sent' }
  // `offline`: no answer now; else the server cannot tell (switched off, not built yet)
  | { state: 'unknown'; offline: boolean; broken?: boolean };

const reasonOf = (error: unknown): unknown => {
  const data = isAxiosError<{ data?: { reason?: unknown } | null }>(error) ? error.response?.data?.data : undefined;
  return data?.reason;
};

async function ask(key: string): Promise<Answer> {
  try {
    const { data } = await api.get<ApiResponse<{ state?: string } & PlacedOrder>>(`/checkout/attempts/${key}`, { timeout: ASK_TIMEOUT_MS });
    if (data?.data?.state === 'placed') return { state: 'placed', order: data.data };
    if (data?.data?.state === 'in_progress') return { state: 'in_progress' };
    return { state: 'unknown', offline: false };
  } catch (error) {
    const status = isAxiosError(error) ? error.response?.status : undefined;
    // Only the endpoint's own 404 says so (and kills the key): a server without the endpoint answers 404 too
    if (status === 404 && reasonOf(error) === 'not_found') return { state: 'not_sent' };
    const broken = status !== undefined && status >= 500 && status !== 501;
    return { state: 'unknown', offline: status === undefined || broken || [401, 408, 429].includes(status), broken };
  }
}

const pause = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

async function askUntilKnown(key: string, onWaiting: () => void, stopped: () => boolean = () => false): Promise<Answer> {
  let answer = await ask(key);
  if (answer.state === 'in_progress' && !stopped()) onWaiting();
  for (let tries = 1; answer.state === 'in_progress' && tries < waits.tries && !stopped(); tries++) {
    await pause(waits.poll);
    if (!stopped()) answer = await ask(key);
  }
  if (!stopped() && (answer.state === 'in_progress' || answer.state === 'unknown')) doubted(key, answer.state === 'unknown' && answer.broken === true);
  return answer;
}

/** The answer, or after `waits.answer` an error like a lost connection's: what became of the order is then asked. */
async function inTime<T>(work: Promise<T>): Promise<T> {
  let timer: ReturnType<typeof setTimeout> | undefined;
  const late = new Promise<never>((_, reject) => {
    timer = setTimeout(() => reject(new AxiosError('No answer to the order in time', AxiosError.ECONNABORTED)), waits.answer);
  });
  return Promise.race([work, late]).finally(() => clearTimeout(timer));
}

// 409 without a reason: the same key is being worked on
const isAtWork = (error: unknown) => isAxiosError(error) && error.response?.status === 409 && !reasonOf(error);

// The server's last word: nothing was ordered. Only of a key that was sent once: when a repeat is turned away, the first
// request may still arrive, so the server is asked (which ends that)
function isRefusal(error: unknown): boolean {
  const status = isAxiosError(error) ? error.response?.status : undefined;
  return status !== undefined && status >= 400 && status < 500 && status !== 408 && !isAtWork(error);
}

export type SendResult =
  | { kind: 'placed'; order: PlacedOrder }
  /**
   * Nothing was sent: the open attempt turned out to be an order. `sameItems`: of the very dishes in this cart;
   * `changed`: something else than what is in this cart now (dishes, address, payment ...) was ordered.
   */
  | { kind: 'earlier'; order: PlacedOrder; sameItems: boolean; changed: boolean }
  /** The server said no: nothing was ordered. */
  | { kind: 'refused'; error: unknown }
  /** Nothing was ordered, and with that key nothing will be. `error`: what the server answered, if it did. */
  | { kind: 'notSent'; error: unknown }
  /** No usable answer, and the server could not say what became of it: the attempt stays open. */
  | { kind: 'failed'; error: unknown }
  /** The server is still working on an earlier press. */
  | { kind: 'waiting' }
  /** An earlier press is open and nobody can be asked about it now: nothing was sent. */
  | { kind: 'unsure' }
  /** ... and the person did not want a new order. */
  | { kind: 'left' }
  /** Another window is sending an order at this moment. */
  | { kind: 'elsewhere' };

export interface SendOptions {
  body: Body;
  /** POST /orders with this Idempotency-Key; resolves with the body of the answer. */
  post: (key: string) => Promise<{ success?: boolean; data?: PlacedOrder | null }>;
  /** The server cannot tell what became of the open attempt: may another order be placed? */
  mayStartNew: () => Promise<boolean>;
  /** The server is still working on it: the wait has begun. */
  onWaiting: () => void;
}

// Under the lock all the windows of this person share. `held`: false when another one has it. A browser without Web Locks,
// or whose locks do not work (a WebView, a sandboxed frame), goes without: the shared record still holds
async function underLock<T>(run: (held: boolean) => Promise<T>): Promise<T> {
  const locks = typeof navigator === 'undefined' ? undefined : navigator.locks;
  if (!locks) return run(true);
  let started: Promise<T> | undefined;
  try {
    return await locks.request(recordKey() ?? RECORD_NAME, { ifAvailable: true }, (lock) => (started = run(lock !== null)));
  } catch {
    // Once begun, it is never begun again
    return started ?? run(true);
  }
}

// A press is at work in this window
let pressing = false;
/** An order is being sent from this window, or asked about after a press. */
export const isSending = (): boolean => pressing;
// A look is closing the attempt in this window
let closing: Promise<unknown> | undefined;

async function alone<T>(run: () => Promise<T>): Promise<T | { kind: 'elsewhere' }> {
  if (pressing) return { kind: 'elsewhere' };
  pressing = true;
  try {
    await closing?.catch(() => {});
    return await underLock<T | { kind: 'elsewhere' }>((held) => (held ? run() : Promise.resolve({ kind: 'elsewhere' })));
  } finally {
    pressing = false;
  }
}

export function sendOrder({ body, post, mayStartNew, onWaiting }: SendOptions): Promise<SendResult> {
  return alone<SendResult>(async () => {
    let open = openAttempt(body);
    if (open) {
      const changed = !open.isFor(body);
      const before = await askUntilKnown(open.key, onWaiting);
      if (before.state === 'in_progress') return { kind: 'waiting' };
      if (before.state === 'unknown' && changed) {
        if (before.offline) return { kind: 'unsure' };
        if (!(await mayStartNew())) return { kind: 'left' };
      }
      // Without the lock: another window dealt with it meanwhile, and tells of it
      if (openAttempt(body)?.stamp !== open.stamp) return { kind: 'elsewhere' };
      if (before.state !== 'unknown' || changed) {
        close(open.key);
        if (before.state === 'placed') {
          return changed ? { kind: 'earlier', order: before.order, sameItems: open.hasItems(body.items), changed } : { kind: 'placed', order: before.order };
        }
        open = null;
      }
    }

    const key = begin(body, open);
    let failure: unknown;
    try {
      const answer = await inTime(post(key));
      if (answer?.success) {
        // The answer to the first request, kept since: what has the order become?
        const now = open && Date.now() - (open.at ?? 0) > FRESH_MS ? await ask(key) : null;
        close(key);
        return { kind: 'placed', order: now?.state === 'placed' ? now.order : answer.data ?? {} };
      }
    } catch (error) {
      failure = error;
    }
    if (reasonOf(failure) === 'attempt_abandoned') {
      close(key);
      return { kind: 'notSent', error: undefined };
    }
    if (open === null && isRefusal(failure)) {
      close(key);
      return { kind: 'refused', error: failure };
    }
    const outcome = await askUntilKnown(key, onWaiting);
    if (outcome.state === 'in_progress') return { kind: 'waiting' };
    if (outcome.state === 'unknown') return { kind: 'failed', error: failure };
    close(key);
    return outcome.state === 'placed' ? { kind: 'placed', order: outcome.order } : { kind: 'notSent', error: isAtWork(failure) ? undefined : failure };
  });
}

export interface RecoverOptions {
  /** The page has something else to do by the time of the answer (a press), or is gone: nothing is closed, or said. */
  busy?: () => boolean;
  /** The order as the cart would send it now; null: not known yet. */
  body?: () => Body | null;
}

/**
 * Asks what became of the open attempt (the cart opened, the app came back). null: there is nothing to say.
 * `items`: the dishes in the cart at the time of the answer.
 */
export async function recoverAttempt(
  items: () => unknown,
  onWaiting: () => void,
  { busy = () => false, body = () => null }: RecoverOptions = {},
): Promise<Extract<SendResult, { kind: 'earlier' | 'waiting' | 'unsure' }> | { kind: 'notSent' } | null> {
  const open = openAttempt();
  // Closed, sent again or begun anew meanwhile: whoever did it says what became of it
  const stopped = () => pressing || busy() || openAttempt()?.stamp !== open?.stamp;
  if (!open || stopped()) return null;
  const answer = await askUntilKnown(open.key, onWaiting, stopped);
  if (stopped()) return null;
  if (answer.state === 'in_progress') return { kind: 'waiting' };
  if (answer.state === 'unknown') return answer.offline ? { kind: 'unsure' } : null;

  // Told from inside the lock, not after it: no press can come between the attempt closed and the page knowing it
  return new Promise((resolve) => {
    const end = underLock(async (held) => {
      if (!held || stopped()) return resolve(null);
      const sameItems = open.hasItems(items());
      const now = body();
      close(open.key);
      resolve(answer.state === 'placed' ? { kind: 'earlier', order: answer.order, sameItems, changed: !sameItems || (now !== null && !open.isFor(now)) } : { kind: 'notSent' });
    }).finally(() => {
      if (closing === end) closing = undefined;
    });
    closing = end;
  });
}

/** The person no longer waits to hear of the open attempt: the next order is a new one. false: a window is sending it. */
export async function leaveAttempt(): Promise<boolean> {
  const left = await alone(async () => {
    const key = openAttempt()?.key ?? doubt.key;
    if (key) close(key);
    return true;
  });
  return left === true;
}
