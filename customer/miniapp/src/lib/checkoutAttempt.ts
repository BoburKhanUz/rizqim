import { isAxiosError } from 'axios';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { cartAttemptStorage } from '../store/cartStore';
import type { ApiErrorBody, ApiResponse } from '../types';
import { createCheckoutAttempt, newIdempotencyKey, type OpenAttempt } from './idempotency';

// One press makes one order, whatever happens to the answer (docs/PHASE9_PLAN.md 3.3). An attempt that was sent and not
// answered stays open: on this device it is known by its key only, and what became of it is asked from the server (GET
// /checkout/attempts/{key}), never guessed. While it is open:
//   - the same order goes again with the same key (the server answers with the first one);
//   - a changed order goes only once the server has said what became of the open one, or, where the server cannot say,
//     when the person decided so.
//
// The attempt is kept twice: with the cart (store/cartStore.ts; in the installed app that part is in the native store),
// and as a record of its own that outlives an emptied cart and is shared by all the tabs of one Telegram Web. The
// record holds no address and no note, only the key and what tells one order from another.

export const RECORD_NAME = 'checkout-attempt';
// The server keeps a key for 24 hours; asked later it knows nothing of an order that was made
const KEY_LIFE_MS = 23 * 60 * 60 * 1000;
const ASK_TIMEOUT_MS = 10_000;
const UUID = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;

/** How the wait for an order the server is still working on goes (changed by the tests only). */
export const waits = { poll: 2_500, tries: 24 };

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
  at: number;
}

export interface OpenedAttempt {
  key: string;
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

/** The attempt nobody knows the outcome of; null: there is none. */
export function openAttempt(): OpenedAttempt | null {
  const record = readRecord();
  if (record && !isOld(record.at)) {
    return { key: record.key, isFor: (body) => record.body === digest(body), hasItems: (items) => record.items === digest(items) };
  }
  const kept = cartAttemptStorage.get();
  if (!kept || kept.settled || isOld(kept.at) || !UUID.test(kept.key)) return null;
  return {
    key: kept.key,
    isFor: (body) => kept.fingerprint === JSON.stringify(body),
    hasItems: (items) => digest(itemsOf(kept)) === digest(items),
  };
}

const attempt = createCheckoutAttempt(newIdempotencyKey, cartAttemptStorage);

function begin(body: Body): { key: string; first: boolean } {
  const open = openAttempt();
  const key = open ? open.key : attempt.keyFor(body);
  const at = Date.now();
  // Before the request leaves: this page may not be there when the answer comes
  cartAttemptStorage.set({ key, fingerprint: JSON.stringify(body), at });
  writeRecord({ key, body: digest(body), items: digest(body.items), at });
  return { key, first: open === null };
}

function settle(): void {
  const kept = cartAttemptStorage.get();
  if (kept) cartAttemptStorage.set({ ...kept, settled: true });
  writeRecord(null);
}

function finish(): void {
  attempt.finish();
  writeRecord(null);
}

type Answer =
  | { state: 'placed'; order: PlacedOrder }
  | { state: 'in_progress' }
  | { state: 'not_sent' }
  // `offline`: nobody answered; else the server cannot tell (switched off, not built yet)
  | { state: 'unknown'; offline: boolean };

async function ask(key: string): Promise<Answer> {
  try {
    const { data } = await api.get<ApiResponse<{ state?: string } & PlacedOrder>>(`/checkout/attempts/${key}`, { timeout: ASK_TIMEOUT_MS });
    if (data?.data?.state === 'placed') return { state: 'placed', order: data.data };
    if (data?.data?.state === 'in_progress') return { state: 'in_progress' };
    return { state: 'unknown', offline: false };
  } catch (error) {
    const response = isAxiosError<{ data?: { reason?: unknown } | null }>(error) ? error.response : undefined;
    // Only the endpoint's own 404 says so: a server without the endpoint answers 404 too
    if (response?.status === 404 && response.data?.data?.reason === 'not_found') return { state: 'not_sent' };
    return { state: 'unknown', offline: response === undefined || (response.status >= 500 && response.status !== 501) };
  }
}

const pause = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

async function askUntilKnown(key: string, onWaiting: () => void): Promise<Answer> {
  let answer = await ask(key);
  if (answer.state === 'in_progress') onWaiting();
  for (let tries = 1; answer.state === 'in_progress' && tries < waits.tries; tries++) {
    await pause(waits.poll);
    answer = await ask(key);
  }
  return answer;
}

// The server's last word on this key. A repeat that was turned away at the door (429, 401 ...) says nothing about the
// first request, except a 422: that one came from the order itself
function isRefusal(error: unknown, first: boolean): boolean {
  const response = isAxiosError<ApiErrorBody>(error) ? error.response : undefined;
  if (!response) return false;
  if (response.status === 422) return true;
  if (!first || response.status < 400 || response.status >= 500 || response.status === 408) return false;
  // 409 without a reason: the same key is being worked on
  const data = response.data?.data;
  return response.status !== 409 || Boolean(data && !Array.isArray(data) && data.reason);
}

export type SendResult =
  | { kind: 'placed'; order: PlacedOrder }
  /** Nothing was sent: the open attempt turned out to be an order. `sameItems`: of the very dishes in this cart. */
  | { kind: 'earlier'; order: PlacedOrder; sameItems: boolean }
  /** The server said no: nothing was ordered. */
  | { kind: 'refused'; error: unknown }
  /** No answer, and the server never got it: nothing was ordered. */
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

// One order at a time over all the windows of this person. Without the Web Locks API the shared record still holds
async function alone(run: () => Promise<SendResult>): Promise<SendResult> {
  const locks = typeof navigator === 'undefined' ? undefined : navigator.locks;
  if (!locks) return run();
  return locks.request(recordKey() ?? RECORD_NAME, { ifAvailable: true }, (lock) => (lock ? run() : Promise.resolve<SendResult>({ kind: 'elsewhere' })));
}

export function sendOrder({ body, post, mayStartNew, onWaiting }: SendOptions): Promise<SendResult> {
  return alone(async () => {
    const open = openAttempt();
    if (open && !open.isFor(body)) {
      const earlier = await askUntilKnown(open.key, onWaiting);
      if (earlier.state === 'placed') {
        finish();
        return { kind: 'earlier', order: earlier.order, sameItems: open.hasItems(body.items) };
      }
      if (earlier.state === 'in_progress') return { kind: 'waiting' };
      if (earlier.state === 'unknown') {
        if (earlier.offline) return { kind: 'unsure' };
        if (!(await mayStartNew())) return { kind: 'left' };
      }
      settle();
    }

    const { key, first } = begin(body);
    let failure: unknown;
    try {
      const answer = await post(key);
      if (answer?.success) {
        finish();
        return { kind: 'placed', order: answer.data ?? {} };
      }
    } catch (error) {
      failure = error;
    }
    if (isRefusal(failure, first)) {
      settle();
      return { kind: 'refused', error: failure };
    }
    const outcome = await askUntilKnown(key, onWaiting);
    if (outcome.state === 'placed') {
      finish();
      return { kind: 'placed', order: outcome.order };
    }
    if (outcome.state === 'in_progress') return { kind: 'waiting' };
    // Still open: a request that is late on its way can yet arrive
    return { kind: outcome.state === 'not_sent' ? 'notSent' : 'failed', error: failure };
  });
}

/**
 * Asks what became of the open attempt (the cart opened, the app came back). null: there is nothing to say.
 * `items`: the dishes in the cart at the time of the answer.
 */
export async function recoverAttempt(items: () => unknown, onWaiting: () => void): Promise<Extract<SendResult, { kind: 'earlier' | 'waiting' | 'unsure' }> | { kind: 'notSent' } | null> {
  const open = openAttempt();
  if (!open) return null;
  const answer = await askUntilKnown(open.key, onWaiting);
  // Answered, or begun anew, meanwhile
  if (openAttempt()?.key !== open.key) return null;
  if (answer.state === 'placed') {
    const sameItems = open.hasItems(items());
    finish();
    return { kind: 'earlier', order: answer.order, sameItems };
  }
  if (answer.state === 'in_progress') return { kind: 'waiting' };
  if (answer.state === 'not_sent') {
    settle();
    return { kind: 'notSent' };
  }
  return answer.offline ? { kind: 'unsure' } : null;
}
