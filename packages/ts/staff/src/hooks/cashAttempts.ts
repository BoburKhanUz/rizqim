import type { QueryClient } from '@tanstack/react-query';
import type { StaffApi } from '../api/client';
import { cashMoveSettled, fetchCashEntries, isCashBusy, moveCourierCash, type CashEntryType, type CashMove, type CashMoveAnswer, type CashMoveKind } from '../api/courierCash';
import { newIdempotencyKey } from '../api/idempotency';
import { isUnansweredDecision } from '../orders/dispatch';
import { KEY_KEPT_MS } from './dispatch';

// Wave K2: one movement of a courier's cash is one booking, however often it is sent. A movement nobody knows the outcome of (its
// answer was lost, or the page was closed before it came) is kept until the server has settled it: per person and store
// (StaffApi `person`), courier and kind, without an end, in the browser's storage, so it outlives a reload and a new sign-in and
// is seen by every tab. Until then nothing else of its kind can be sent for that courier, and it goes again with its own key.
//   - pressed again while it runs: the same promise, no second request;
//   - `busy` at the first try: nothing was written; the same movement keeps its key for a while, another one is free to go;
//   - after a lost answer only success or a refusal of the movement itself settles it (cashMoveSettled), not 401, 403, 501, busy;
//   - settled: forgotten, so the same amount a second time is a second movement.
// Where the browser gives no storage, or nobody is named, the page itself remembers, as long as it is open.

// `at`: when it was sent first
export interface OpenCashMove {
  move: CashMove;
  key: string;
  at: number;
}
interface Attempt extends OpenCashMove {
  // Under way, or nobody knows
  open: boolean;
  lost: boolean;
  // The storage has it: once it is gone from there, another tab has settled it
  stored: boolean;
  running: Promise<CashMoveAnswer> | null;
}

const attempts = new WeakMap<QueryClient, Map<string, Attempt>>();
function attemptsOf(queryClient: QueryClient): Map<string, Attempt> {
  const known = attempts.get(queryClient) ?? new Map<string, Attempt>();
  attempts.set(queryClient, known);
  return known;
}

// An order is named only where it makes another movement of it: its cash is taken off once (409 `already_reversed`), while a
// charge about one order and a charge about none may be the same money
const slotOf = (person: string | null, courierId: number, kind: CashMoveKind, orderUuid?: string) => ['rizqim-courier-cash', person ?? '-', courierId, kind, ...(kind === 'non_cash' ? [orderUuid ?? ''] : [])].join(':');
const isSame = (a: CashMove, b: CashMove) => JSON.stringify(Object.entries(a).sort()) === JSON.stringify(Object.entries(b).sort());

// --- The browser's storage ------------------------------------------------------------------------------------------

function isOpenMove(value: unknown, kind: CashMoveKind): value is OpenCashMove {
  const { move, key, at } = (value ?? {}) as Partial<OpenCashMove>;
  if (typeof key !== 'string' || key === '' || typeof at !== 'number' || move?.kind !== kind) return false;
  return typeof (move.kind === 'non_cash' ? move.orderUuid : move.amount) === 'string';
}

// undefined: the storage cannot be read
function stored(slot: string, kind: CashMoveKind): OpenCashMove | null | undefined {
  let raw: string | null;
  try {
    raw = window.localStorage.getItem(slot);
  } catch {
    return undefined;
  }
  try {
    const value: unknown = JSON.parse(raw ?? 'null');
    return isOpenMove(value, kind) ? value : null;
  } catch {
    return null;
  }
}

// Written before the request leaves: the page may be gone before the answer comes. Never over another open movement.
function store(slot: string, { move, key, at }: OpenCashMove): boolean {
  const there = stored(slot, move.kind);
  if (there === undefined || (there && there.key !== key)) return false;
  try {
    window.localStorage.setItem(slot, JSON.stringify({ move, key, at }));
    return true;
  } catch {
    return false;
  }
}

function unstore(slot: string, { move, key }: OpenCashMove): void {
  if (stored(slot, move.kind)?.key !== key) return;
  try {
    window.localStorage.removeItem(slot);
  } catch {
    // It stays and is offered again: the same key books nothing twice
  }
}

// --- What is known of a slot ----------------------------------------------------------------------------------------

function attemptIn(queryClient: QueryClient, person: string | null, slot: string, kind: CashMoveKind): Attempt | undefined {
  const known = attemptsOf(queryClient);
  const mine = known.get(slot);
  const there = person === null ? undefined : stored(slot, kind);
  if (there && there.key !== mine?.key) {
    // From before a reload, or another tab's
    const taken: Attempt = { ...there, open: true, lost: true, stored: true, running: null };
    known.set(slot, taken);
    return taken;
  }
  if (!mine) return undefined;
  const settledElsewhere = there === null && mine.stored && mine.running === null;
  const expired = !mine.open && Date.now() - mine.at >= KEY_KEPT_MS;
  if (!settledElsewhere && !expired) return mine;
  known.delete(slot);
  return undefined;
}

// The movement that has to be settled before another of its kind, for a dialog that opens
export function openCashMove(queryClient: QueryClient, api: StaffApi, courierId: number, kind: CashMoveKind, orderUuid?: string): OpenCashMove | null {
  const person = api.person();
  const found = attemptIn(queryClient, person, slotOf(person, courierId, kind, orderUuid), kind);
  return found?.open ? { move: found.move, key: found.key, at: found.at } : null;
}

// Whoever shows which movements are open hears of a change in this tab and in the others
const listeners = new Set<() => void>();
const changed = () => listeners.forEach((listener) => listener());
export function subscribeCashMoves(listener: () => void): () => void {
  listeners.add(listener);
  window.addEventListener('storage', listener);
  return () => {
    listeners.delete(listener);
    window.removeEventListener('storage', listener);
  };
}

// Another movement was asked for while nobody knows what became of `move`: it has to be answered first
export class CashMoveUnansweredError extends Error {
  readonly move: CashMove;

  constructor(move: CashMove) {
    super('An earlier movement of this cash has not been answered');
    this.name = 'CashMoveUnansweredError';
    this.move = move;
  }
}

// --- A key the server may have forgotten ----------------------------------------------------------------------------

// The server knows the key of a hand-over for ever and books an order's transfer or charge once. A write-off, and a charge about
// no order, are held by the key alone, which it forgets after a day (config menu.idempotency.ttl_hours): from shortly before that
// on the courier's history says whether it was written.
const KEY_KNOWN_MS = 20 * 60 * 60_000;
// The device's clock and the server's need not agree
const CLOCKS_APART_MS = 60 * 60_000;
const WRITTEN_AS: Partial<Record<CashMoveKind, CashEntryType>> = { shortage: 'shortage', charge: 'adjustment' };

const isHeldByKeyAlone = (move: CashMove): move is Extract<CashMove, { reason: string }> => move.kind === 'shortage' || (move.kind === 'charge' && move.orderUuid === undefined);

async function writtenBefore(api: StaffApi, courierId: number, { move, at }: OpenCashMove): Promise<CashMoveAnswer | null> {
  const age = Date.now() - at;
  if (!isHeldByKeyAlone(move) || (age >= 0 && age < KEY_KNOWN_MS)) return null;
  let cursor: string | null = null;
  let balance: string | null = null;
  do {
    const { entries, nextCursor } = await fetchCashEntries(api, courierId, cursor);
    balance ??= entries[0]?.balance_after ?? '0.00';
    for (const entry of entries) {
      if (Date.parse(entry.created_at) < at - CLOCKS_APART_MS) return null;
      if (entry.type === WRITTEN_AS[move.kind] && entry.order_uuid === null && Math.abs(Number(entry.amount)) === Number(move.amount) && entry.note === move.reason.trim()) return { balance, held: null };
    }
    cursor = nextCursor;
  } while (cursor !== null);
  return null;
}

// --- Sending --------------------------------------------------------------------------------------------------------

// `again`: the movement a dialog still shows as unanswered. It goes with its own key, also when another tab has settled it since.
export async function sendCashMove(queryClient: QueryClient, api: StaffApi, courierId: number, move: CashMove, again?: OpenCashMove): Promise<CashMoveAnswer> {
  const known = attemptsOf(queryClient);
  const person = api.person();
  const slot = slotOf(person, courierId, move.kind, 'orderUuid' in move ? move.orderUuid : undefined);
  const found = attemptIn(queryClient, person, slot, move.kind);
  const last = again && found?.key !== again.key ? { ...again, open: true, lost: true, stored: false, running: null } : found;
  const same = last !== undefined && isSame(last.move, move);
  if (last?.running && same) return last.running;
  if (last?.open && !same) throw new CashMoveUnansweredError(last.move);

  const attempt: Attempt = { move, key: same ? last.key : newIdempotencyKey(), at: same && last.lost ? last.at : Date.now(), open: true, lost: same && last.lost, stored: false, running: null };
  attempt.stored = person !== null && store(slot, attempt);
  known.set(slot, attempt);
  changed();
  const forget = () => {
    if (known.get(slot) === attempt) known.delete(slot);
    if (person !== null) unstore(slot, attempt);
    changed();
  };
  const run = async () => {
    try {
      const answer = (attempt.lost ? await writtenBefore(api, courierId, attempt) : null) ?? (await moveCourierCash(api, courierId, move, attempt.key));
      forget();
      return answer;
    } catch (error) {
      if (isUnansweredDecision(error)) attempt.lost = true;
      else if (cashMoveSettled(error)) forget();
      else if (!attempt.lost) {
        // The first answer there is: nothing was written
        forget();
        if (isCashBusy(error)) known.set(slot, { ...attempt, open: false, stored: false, running: null });
      }
      throw error;
    } finally {
      attempt.running = null;
    }
  };
  attempt.running = run();
  return attempt.running;
}
