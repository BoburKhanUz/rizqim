import type { AxiosInstance, AxiosResponse } from 'axios';
import { create } from 'zustand';
import api from '../../services/api';
import { authClient } from '../../services/authClient';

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
}

export const useDeletion = create<DeletionState>()(() => ({ available: false, waiting: null }));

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
  useDeletion.setState({ waiting });
}

const isAccount = (url: string | undefined) => url === '/user' || url === '/auth/telegram';

// GET /user and the sign-in say whether the account waits; any write may be the first to hear it (409 deletion_pending)
function heard({ config, data, status }: AxiosResponse): void {
  if (sentAt.get(config) !== undefined && sentAt.get(config) !== change) return;
  const body = record(record(data).data);
  if (status === 200 && isAccount(config.url)) {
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
