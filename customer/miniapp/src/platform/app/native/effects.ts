// What the phone's events do in the app (./bridge.ts, Effects)
import { isSending } from '../../../lib/checkoutAttempt';
import { queryClient } from '../../../lib/queryClient';
import api from '../../../services/api';
import { useAuthStore } from '../../../store/authStore';
import { sessionBridge } from '../session/bridge';

export function account(): string | null {
  const { token, user } = useAuthStore.getState();
  return token && user ? String(user.id) : null;
}

export function onAccount(listener: () => void): void {
  let last = account();
  useAuthStore.subscribe(() => {
    const now = account();
    if (now === last) return;
    last = now;
    listener();
  });
}

export async function sendToken(token: string): Promise<void> {
  // The device the sign-in made. The sign-out takes the token off it again (docs/PUSH.md, 4)
  const { sessionDevice } = await sessionBridge().device();
  if (!sessionDevice) throw new Error('no device of the session');
  await api.put(`/devices/${encodeURIComponent(sessionDevice)}/push-token`, { push_token: token });
}

export function reread(): void {
  void queryClient.invalidateQueries(undefined, { cancelRefetch: false });
}

// The router keeps its place in history.state.idx (react-router's browser history) and follows `popstate`. Before it is
// there (the start, the sign-in screens) the address alone is set: it opens at it.
export function openPath(path: string): void {
  // Never away from an order that is being sent: its page is the one that tells what became of it
  if (isSending()) return;
  if (window.location.pathname === path) return;
  const index: unknown = (window.history.state as { idx?: unknown } | null)?.idx;
  if (typeof index !== 'number') {
    window.history.replaceState(null, '', path);
    return;
  }
  const state = { idx: index + 1, key: Math.random().toString(36).slice(2, 10), usr: null };
  window.history.pushState(state, '', path);
  window.dispatchEvent(new PopStateEvent('popstate', { state }));
}
