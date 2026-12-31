import type { AxiosInstance, AxiosResponse } from 'axios';
import { create } from 'zustand';
import api from '../../services/api';
import { authClient } from '../../services/authClient';
import { isLaunchTooOld } from '../../lib/launch';
import { useSessionStatus } from '../../lib/session';
import { launchTelegramId, userStorageKey } from '../../lib/userStorage';
import { useAddressStore } from '../../store/useAddressStore';
import { useAuthStore } from '../../store/authStore';
import { useCartStore } from '../../store/cartStore';

/** A deletion that was asked for (GET /me/deletion): waiting for its day, or held back after it. */
export interface WaitingDeletion {
  /** ISO 8601; null: no day (held). */
  executeAfter: string | null;
  heldReason: string | null;
}

interface DeletionState {
  /** The server lets people ask for a deletion now. Not said: it does not, and nothing offers it. */
  available: boolean;
  waiting: WaitingDeletion | null;
  /** The session the deletion was asked for with: the server has ended it. */
  endedToken: string | null;
}

export const useDeletion = create<DeletionState>()(() => ({ available: false, waiting: null, endedToken: null }));

type Data = Record<string, unknown>;
const record = (value: unknown): Data => (typeof value === 'object' && value !== null && !Array.isArray(value) ? (value as Data) : {});

export function readWaiting(value: unknown): WaitingDeletion | null {
  const { state, execute_after, held_reason } = record(value);
  if (state !== 'pending' && state !== 'held') return null;
  return { executeAfter: typeof execute_after === 'string' ? execute_after : null, heldReason: typeof held_reason === 'string' ? held_reason : null };
}

// Counts what this app changed itself: an answer asked for before that is not taken
let change = 0;
const sentAt = new WeakMap<object, number>();

export function setWaiting(waiting: WaitingDeletion | null): void {
  change += 1;
  useDeletion.setState({ waiting, endedToken: null });
}

/** The server took the request, and ended every session of the account with it: also the one it was sent in (`token`). */
export function deletionAsked(waiting: WaitingDeletion, token: string | null): void {
  setWaiting(waiting);
  useDeletion.setState({ endedToken: token });
  noteOnDevice(useAuthStore.getState().user?.id, waiting);
}

/**
 * Whether only opening the app again from Telegram brings a session to take the deletion back with: this one ended with
 * the request, and the launch is too old to sign in again (lib/launch.ts).
 */
export function mustReopen(): boolean {
  const { endedToken } = useDeletion.getState();
  const { token } = useAuthStore.getState();
  return endedToken !== null && (token === null || token === endedToken) && isLaunchTooOld();
}

// Whatever still ran in the background is refused by then, and signs the app out: the waiting screen, which says how to
// take the deletion back, stays in place of the general "open the app again"
useSessionStatus.subscribe(({ error }) => {
  if (error !== null && useDeletion.getState().waiting !== null && mustReopen()) useSessionStatus.setState({ error: null });
});

// The addresses, and the cart with its note, live on the device only, so the server cannot delete them. In Telegram they
// are kept under the Telegram account, which outlives ours: the device notes whose deletion is waiting and until when,
// and clears them when Telegram opens another account of ours in its place. (The installed app forgets everything at the
// sign-out, which follows the request.)
const NOTE = launchTelegramId === null ? null : userStorageKey('deletion-asked', launchTelegramId);

function noteOnDevice(userId: unknown, waiting: WaitingDeletion | null): void {
  if (NOTE === null || typeof userId !== 'number') return;
  try {
    const { user, after } = record(JSON.parse(localStorage.getItem(NOTE) ?? 'null'));
    if (waiting) localStorage.setItem(NOTE, JSON.stringify({ user: userId, after: waiting.executeAfter ?? (user === userId ? after : null) ?? null }));
    else if (user === userId) localStorage.removeItem(NOTE);
    // Another account before that day: the number or the Telegram was moved, nothing was deleted
    else if (typeof user === 'number' && Date.now() >= Date.parse(String(after))) {
      localStorage.removeItem(NOTE);
      useAddressStore.setState({ addresses: [], selectedAddressId: null });
      useCartStore.getState().clearCart();
    }
  } catch {
    // blocked or broken storage
  }
}

const isAccount = (url: string | undefined) => url === '/user' || url === '/auth/telegram';

// GET /user and the sign-in say whether the account waits; any write may be the first to hear it (409 deletion_pending)
function heard({ config, data, status }: AxiosResponse): void {
  if (sentAt.get(config) !== undefined && sentAt.get(config) !== change) return;
  const body = record(record(data).data);
  if (status === 200 && isAccount(config.url)) {
    noteOnDevice(record(body.user).id, readWaiting(body.deletion));
    useDeletion.setState({ waiting: readWaiting(body.deletion), ...(config.url === '/user' ? { available: body.account_deletion === true } : {}) });
  } else if (status === 409 && body.reason === 'deletion_pending') {
    useDeletion.setState({ waiting: { executeAfter: null, heldReason: null, ...readWaiting({ ...body, state: 'pending' }) } });
  }
}

function listen(client: AxiosInstance): void {
  // A unit test's stand-in has none
  client?.interceptors?.request.use((config) => {
    sentAt.set(config, change);
    return config;
  });
  client?.interceptors?.response.use(
    (response) => {
      heard(response);
      return response;
    },
    (error: { response?: AxiosResponse }) => {
      if (error?.response?.config) heard(error.response);
      return Promise.reject(error);
    },
  );
}
listen(api);
listen(authClient);
