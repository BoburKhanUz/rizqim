// Where the installed app keeps one person's stores (lib/userStorage.ts, USER_STORE_NAMES).
//
// In Telegram the person is known before the first store is created and never changes in a page. Here somebody signs in, out,
// and maybe in as somebody else while the page lives, so the key is looked up on every call:
//   - nobody signed in: nothing is read or written on the device;
//   - 'auth-storage' (the access token and the person): never on the device; the native plugin holds the session;
//   - 'cart-storage': localStorage under the account's own key, WITHOUT the open checkout attempt (its body has the phone and
//     the address), which goes to the native store;
//   - the rest: localStorage under the account's own key.
import type { StateStorage } from 'zustand/middleware';
import { identity } from '../session/identity';
import { sessionBridge } from '../session/bridge';

const SESSION_STORE = 'auth-storage';
const CART_STORE = 'cart-storage';
export const ATTEMPT_KEY = 'checkout-attempt';

interface Saved {
  state?: { checkoutAttempt?: unknown } & Record<string, unknown>;
  version?: number;
}

const local = (): Storage | null => {
  try {
    return window.localStorage;
  } catch {
    return null;
  }
};

const keyOf = (name: string, account: string) => `${name}:${account}`;

const parse = (raw: string | null): Saved | null => {
  try {
    return raw === null ? null : (JSON.parse(raw) as Saved | null);
  } catch {
    return null;
  }
};

// The attempt as it was last handed to the native store, so that a changed quantity does not write it again
let attempt: string | null = null;
let writes: Promise<unknown> = Promise.resolve();

function saveAttempt(value: unknown): void {
  const next = value === null || value === undefined ? null : JSON.stringify(value);
  if (next === attempt) return;
  attempt = next;
  const { store } = sessionBridge();
  // One after another: "placed" must not be overtaken by the attempt before it
  writes = writes.then(() => (next === null ? store.remove(ATTEMPT_KEY) : store.set(ATTEMPT_KEY, next))).catch(() => {});
}

/** Resolves once every attempt handed over so far is in the native store. */
export const attemptSaved = (): Promise<unknown> => writes;

async function readCart(raw: string | null): Promise<string | null> {
  await writes;
  const kept = await sessionBridge().store.get(ATTEMPT_KEY).catch(() => null);
  attempt = kept;
  if (kept === null) return raw;
  const saved = parse(raw) ?? { state: {}, version: 0 };
  try {
    return JSON.stringify({ ...saved, state: { ...saved.state, checkoutAttempt: JSON.parse(kept) as unknown } });
  } catch {
    return raw;
  }
}

/** Forgets what this module remembers of the account that is leaving (the native store is wiped by the sign-out). */
export function forgetAttempt(): void {
  attempt = null;
}

const accountStore: StateStorage = {
  getItem: (name) => {
    const account = identity();
    if (account === null || name === SESSION_STORE) return null;
    let raw: string | null = null;
    try {
      raw = local()?.getItem(keyOf(name, account)) ?? null;
    } catch {
      // blocked storage: starts empty
    }
    return name === CART_STORE ? readCart(raw) : raw;
  },
  setItem: (name, value) => {
    const account = identity();
    if (account === null || name === SESSION_STORE) return;
    let text = value;
    if (name === CART_STORE) {
      const saved = parse(value);
      if (saved?.state) {
        const { checkoutAttempt, ...state } = saved.state;
        saveAttempt(checkoutAttempt);
        text = JSON.stringify({ ...saved, state });
      }
    }
    try {
      local()?.setItem(keyOf(name, account), text);
    } catch {
      // full or blocked: the store lives on in memory
    }
  },
  removeItem: (name) => {
    const account = identity();
    if (account === null || name === SESSION_STORE) return;
    if (name === CART_STORE) saveAttempt(null);
    try {
      local()?.removeItem(keyOf(name, account));
    } catch {
      // blocked
    }
  },
};

/**
 * PlatformAccount.storage. `base` was chosen when the page loaded, before anybody signed in, and every per-user store holds
 * on to it: it is turned, in place, into the storage of whoever is signed in at each call.
 */
export function followAccount(base: StateStorage): StateStorage {
  return Object.assign(base, accountStore);
}
