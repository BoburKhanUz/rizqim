'use client';

import { useQueryClient } from '@tanstack/react-query';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { getApi, getSession, logout as endSession, refreshSession, setPerson, subscribeSession, type Session } from '@/lib/session/client';

export interface Permissions {
  role: string;
  permissions: string[];
  branchScoped: boolean;
  // GET /me/permissions: the person's store and own branch (null for store-wide staff), and the signed-in user's id
  storeId: number | null;
  branchId: number | null;
  userId: number | null;
  // The store's time zone (order days, report days) for staff who read orders or reports; null otherwise
  timezone: string | null;
}

export type AuthState =
  | { status: 'loading' }
  | { status: 'anonymous' }
  | { status: 'error' } // the server could not be reached while restoring the session
  | { status: 'ready'; userName: string; access: Permissions };

interface AuthValue {
  state: AuthState;
  // Loads the permissions after a sign-in (the session itself is already set by lib/session/client.ts `login`)
  start: () => void;
  retry: () => void;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthValue | null>(null);

// Restores the session on load (the refresh cookie → a new access token, single-flight), loads the person's
// permissions, and goes back to "anonymous" whenever the session ends (sign-out, a refused refresh).
export function AuthProvider({ apiBaseUrl, children }: { apiBaseUrl: string; children: ReactNode }) {
  const queryClient = useQueryClient();
  const [state, setState] = useState<AuthState>({ status: 'loading' });
  // What the screen shows, known at once: kept by an effect it lagged behind the drawn sign-in page, and another tab's
  // sign-in heard in that moment was passed over
  const status = useRef<AuthState['status']>('loading');
  const show = useCallback((next: AuthState) => {
    status.current = next.status;
    setState(next);
  }, []);
  // A newer load wins over an older one still running
  const generation = useRef(0);

  // The signed-in user's id while the state is ready (to notice another tab signing in as someone else)
  const signedInUser = useRef<number | null | undefined>(undefined);

  const loadAccess = useCallback(
    async (session: Session) => {
      const id = ++generation.current;
      const api = getApi(apiBaseUrl);
      // A session restored from the refresh cookie names its user (the device's); should it not, GET /user does
      const [{ data, error }, named] = await Promise.all([
        api.GET('/v1/me/permissions'),
        session.user ? Promise.resolve(session.user) : api.GET('/v1/user').then(({ data: me }) => (me ? { id: me.data.user.id, name: me.data.user.name ?? '' } : null)),
      ]);
      if (id !== generation.current) return;
      if (!data) {
        // A 401 here already ended the session (subscribeSession below); anything else is a failure to retry
        if (status.current !== 'anonymous') show({ status: error ? 'error' : 'anonymous' });
        return;
      }
      signedInUser.current = named?.id ?? null;
      setPerson(named?.id ?? null, data.data.store_id ?? null);
      show({
        status: 'ready',
        userName: named?.name ?? '',
        access: {
          role: data.data.role,
          permissions: data.data.permissions,
          branchScoped: data.data.branch_scoped,
          storeId: data.data.store_id ?? null,
          branchId: data.data.branch_id ?? null,
          userId: named?.id ?? null,
          timezone: data.data.timezone ?? null,
        },
      });
    },
    [apiBaseUrl, show],
  );

  const restore = useCallback(async () => {
    show({ status: 'loading' });
    const outcome = await refreshSession();
    if (outcome.status === 'ok') await loadAccess(outcome.session);
    else show({ status: outcome.status === 'denied' ? 'anonymous' : 'error' });
  }, [loadAccess, show]);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- restoring the session is the effect's job
    void restore();
  }, [restore]);

  useEffect(
    () =>
      subscribeSession((session, fromOtherTab) => {
        if (!session) {
          generation.current++;
          signedInUser.current = undefined;
          setPerson(null, null);
          // The next person to sign in on this screen must not see the previous one's orders
          queryClient.clear();
          show({ status: 'anonymous' });
          return;
        }
        // Another tab signed in (this one shows the sign-in page), or signed in as someone else: follow it
        if (!fromOtherTab) return;
        const known = signedInUser.current;
        if (known === undefined) {
          if (status.current === 'anonymous' || status.current === 'error') {
            show({ status: 'loading' });
            void loadAccess(session);
          }
        } else if (session.user && known !== null && session.user.id !== known) {
          queryClient.clear();
          show({ status: 'loading' });
          void loadAccess(session);
        }
      }),
    [queryClient, loadAccess, show],
  );

  const value = useMemo<AuthValue>(
    () => ({
      state,
      start: () => {
        const session = getSession();
        if (!session) return;
        show({ status: 'loading' });
        void loadAccess(session);
      },
      retry: () => void restore(),
      logout: async () => {
        generation.current++;
        await endSession();
        show({ status: 'anonymous' });
      },
    }),
    [state, loadAccess, restore, show],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

// The signed-in person's access (null until it is loaded): the role, permissions, store and branch
// The session state, or null outside the provider (a test of one page)
export function useOptionalAuth(): AuthValue | null {
  return useContext(AuthContext);
}

// Outside the provider (a test of one page): null.
export function useAccess(): Permissions | null {
  const value = useContext(AuthContext);
  return value?.state.status === 'ready' ? value.state.access : null;
}

// Whether the signed-in person has any of `permissions` (the backend still checks every request)
export function useCan(...permissions: string[]): boolean {
  const access = useAccess();
  return access !== null && permissions.some((permission) => access.permissions.includes(permission));
}

export function useAuth(): AuthValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth must be used inside <AuthProvider>');
  return value;
}
