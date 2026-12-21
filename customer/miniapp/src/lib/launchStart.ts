import { useEffect } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { create } from 'zustand';
import { useAuthStore } from '../store/authStore';
import { isCustomerRole } from './roles';
import { useSessionStatus } from './session';

// Where a launch link sends a customer (design 8). POST /auth/telegram answers `data.start {kind, store_uuid}` (what the
// launch was, as Telegram SIGNED it); a store link (`s_<uuid>`) or a store's campaign opens that store's page, once per
// launch. An old server sends no `start` (or the sign-in failed): the local `s_<uuid>` start_param alone still opens the
// store. Once the server answered a start, it decides: no store there means nothing opens.

export interface LaunchStart {
  kind?: string | null;
  store_uuid?: string | null;
}

interface LaunchStartState {
  start: LaunchStart | null;
  setStart: (start: LaunchStart | null) => void;
}

// The `start` of this page's sign-in answer (null: none yet, or an old server that omits it)
export const useLaunchStart = create<LaunchStartState>((set) => ({ start: null, setStart: (start) => set({ start }) }));

export const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

// The uuid of a valid `s_<uuid>` start_param (lower-case), else null. `store_<uuid>` (legacy) is not this link.
export function storeUuidOfParam(param: string | null | undefined): string | null {
  if (!param || param.length > 512 || !param.toLowerCase().startsWith('s_')) return null;
  const uuid = param.slice(2);
  return UUID_RE.test(uuid) ? uuid.toLowerCase() : null;
}

// The store to open: the server's (a valid uuid). The local `s_<uuid>` launch param is only a fallback for an old server
// or a failed sign-in (no `start` at all): once the server answered a start of any kind with no store (a link that is
// not live), nothing opens, whatever the local param says.
export function launchStoreUuid(start: LaunchStart | null | undefined, param: string | null | undefined): string | null {
  if (start) {
    const fromServer = start.store_uuid;
    return typeof fromServer === 'string' && UUID_RE.test(fromServer) ? fromServer.toLowerCase() : null;
  }
  return storeUuidOfParam(param);
}

// One launch = one start_param + one signed auth_date (both are inside initData, so its hash tells launches apart)
function hash(text: string): string {
  let h = 5381;
  for (let i = 0; i < text.length; i++) h = ((h * 33) ^ text.charCodeAt(i)) >>> 0;
  return h.toString(36);
}

// `extra` (the answered start) tells launches apart where initData is empty (dev mock mode)
export function launchKey(initData: string, param: string | null | undefined, extra = ''): string {
  const authDate = /(?:^|&)auth_date=(\d+)/.exec(initData)?.[1] ?? '';
  return `rz:launch-nav:${hash(initData || `${param ?? ''}|${authDate}|${extra}`)}`;
}

const doneInMemory = new Set<string>();

function wasDone(key: string): boolean {
  if (doneInMemory.has(key)) return true;
  try {
    return window.sessionStorage.getItem(key) !== null;
  } catch {
    return false;
  }
}

function markDone(key: string): void {
  doneInMemory.add(key);
  try {
    window.sessionStorage.setItem(key, '1');
  } catch {
    // storage unavailable: the in-memory marker still covers this page load
  }
}

// Tests start from a clean page
export function resetLaunchNavigation(): void {
  doneInMemory.clear();
}

// Navigates a signed-in customer to the launch's store, once per launch, only from the landing page (a reload or a
// deep link already on another page, and Back to "/", never jump again). Staff and owners are never moved.
export function useLaunchNavigation(): void {
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const user = useAuthStore((s) => s.user);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const start = useLaunchStart((s) => s.start);
  // The server's answer is not in yet: a persisted session must not jump on the local param before it
  const signingIn = useSessionStatus((s) => s.signingIn);

  useEffect(() => {
    if (signingIn || !isAuthenticated || !user || !isCustomerRole(user.role)) return;
    // The same source the sign-in reads (hooks/useTelegramAuth.ts)
    const webApp = window.Telegram?.WebApp;
    const param = webApp?.initDataUnsafe?.start_param;
    const uuid = launchStoreUuid(start, param);
    if (!uuid) return;
    const key = launchKey(webApp?.initData ?? '', param, `${start?.kind ?? ''}|${start?.store_uuid ?? ''}`);
    if (wasDone(key)) return;
    markDone(key);
    if (pathname !== '/') return; // already deep-linked elsewhere (reload, invite, legacy flow): keep it
    navigate(`/store/${uuid}`, { replace: true });
  }, [signingIn, isAuthenticated, user, start, pathname, navigate]);
}
