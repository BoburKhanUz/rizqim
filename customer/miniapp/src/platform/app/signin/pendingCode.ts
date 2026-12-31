// The code that was sent and not used yet (features/signin/pendingCode.ts), for an app that is killed meanwhile. It names a
// phone number, so it lies in the plugin's encrypted store, never in localStorage (SessionBridge.store).
import { CODE_LIFE_MS, isAlive, readPendingCode, type PendingCode } from '../../../features/signin/pendingCode';
import { sessionBridge } from '../session/bridge';

export const PENDING_CODE_KEY = 'signin-code';

let pending: PendingCode | null = null;
let ending: ReturnType<typeof setTimeout> | undefined;
let writes: Promise<unknown> = Promise.resolve();

// One after another: a record that is taken back must not be written after it is gone
function write(text: string | null): void {
  const { store } = sessionBridge();
  writes = writes.then(() => (text === null ? store.remove(PENDING_CODE_KEY) : store.set(PENDING_CODE_KEY, text))).catch(() => {});
}

function hold(code: PendingCode | null): void {
  clearTimeout(ending);
  pending = code;
  if (code) ending = setTimeout(() => keepPendingCode(null), code.sentAt + CODE_LIFE_MS - Date.now());
}

/** null: used, given up, or over. */
export function keepPendingCode(code: PendingCode | null): void {
  if (code === null && pending === null) return;
  hold(code);
  write(code && JSON.stringify(code));
}

export const pendingCode = (): PendingCode | null => (pending && isAlive(pending) ? pending : null);

/** At the start of the app. `signedIn`: the code did its work, and the app was killed before it was forgotten. */
export async function loadPendingCode(signedIn: boolean): Promise<void> {
  const text = await sessionBridge().store.get(PENDING_CODE_KEY).catch(() => null);
  if (text === null) return;
  hold(signedIn ? null : readPendingCode(text));
  if (pending === null) write(null);
}
