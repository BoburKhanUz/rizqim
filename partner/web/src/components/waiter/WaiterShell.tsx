'use client';

import { createContext, useContext, useEffect, useRef, type ReactNode } from 'react';
import { useRouter } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { LogOut, WifiOff } from 'lucide-react';
import { posProblemOf, refreshPosMenu, usePosBootstrap, type PosBootstrap } from '@rizqim/staff';
import { Button, IconButton, InlineError } from '@rizqim/ui';
import { useAuth } from '../AuthProvider';
import { FullPageStatus } from '../FullPageStatus';
import { useT } from '../I18nProvider';
import { KitchenSilence } from '../shell/KitchenSilence';
import { useOnline } from './useOnline';
import { useWaiterLive, type ConnectWaiterEcho } from './useWaiterLive';

// Polling while the live channel is down, and the slow safety net while it is up
export const WAITER_POLL_MS = 15_000;
export const WAITER_LIVE_POLL_MS = 60_000;
const BOOTSTRAP_POLL_MS = 5 * 60_000;

export interface Waiter {
  bootstrap: PosBootstrap;
  user: PosBootstrap['user'];
  online: boolean;
  pollMs: number;
}

const WaiterContext = createContext<Waiter | null>(null);

export function useWaiter(): Waiter {
  const value = useContext(WaiterContext);
  if (!value) throw new Error('useWaiter must be used inside <WaiterShell>');
  return value;
}

// The frame of the phone screens: the session, who may be here, the branch and the live channel. Outside the panel's
// AppShell on purpose: no sidebar, one narrow column.
export function WaiterShell({ children, connect }: { children: ReactNode; connect?: ConnectWaiterEcho }) {
  const t = useT();
  const router = useRouter();
  const { state, retry, logout } = useAuth();
  useEffect(() => {
    if (state.status === 'anonymous') router.replace('/login');
  }, [state.status, router]);

  if (state.status === 'loading' || state.status === 'anonymous') return <FullPageStatus />;
  if (state.status === 'error') {
    return (
      <FullPageStatus>
        <InlineError title={t('loadErrorTitle')} message={t('networkError')} retryLabel={t('retry')} onRetry={retry} className="w-full max-w-md" />
      </FullPageStatus>
    );
  }
  const refusal = !state.access.permissions.includes('orders.manage') ? t('waiter_noAccess') : state.access.branchId === null ? t('waiter_noBranch') : null;
  if (refusal) {
    return (
      <FullPageStatus>
        <div role="alert" className="flex max-w-md flex-col items-center gap-4 rounded-card border border-line bg-surface p-6 text-center">
          <p className="text-body text-fg">{refusal}</p>
          <Button variant="secondary" icon={LogOut} onClick={() => void logout()}>
            {t('waiter_logout')}
          </Button>
        </div>
      </FullPageStatus>
    );
  }
  return (
    <WaiterFrame branchId={state.access.branchId as number} connect={connect} onLogout={() => void logout()}>
      {children}
    </WaiterFrame>
  );
}

function WaiterFrame({ branchId, connect, onLogout, children }: { branchId: number; connect?: ConnectWaiterEcho; onLogout: () => void; children: ReactNode }) {
  const t = useT();
  const online = useOnline();
  const queryClient = useQueryClient();
  const live = useWaiterLive(branchId, connect);
  const boot = usePosBootstrap(undefined, { refetchInterval: BOOTSTRAP_POLL_MS });

  // The menu moved on: read it again
  const version = boot.data?.menu_version;
  const seen = useRef(version);
  useEffect(() => {
    if (seen.current !== undefined && version !== seen.current) refreshPosMenu(queryClient);
    seen.current = version;
  }, [version, queryClient]);

  if (!boot.data) {
    if (!online || boot.isError) {
      return (
        <FullPageStatus>
          <InlineError
            title={t('loadErrorTitle')}
            message={boot.isError ? posProblemOf(boot.error).message : t('waiter_offline')}
            retryLabel={t('waiter_retry')}
            onRetry={() => void boot.refetch()}
            className="w-full max-w-md"
          />
        </FullPageStatus>
      );
    }
    return <FullPageStatus />;
  }

  const value: Waiter = { bootstrap: boot.data, user: boot.data.user, online, pollMs: live ? WAITER_LIVE_POLL_MS : WAITER_POLL_MS };
  return (
    <WaiterContext.Provider value={value}>
      <div className="mx-auto flex min-h-screen w-full max-w-lg flex-col md:max-w-3xl">
        <header className="flex items-center gap-2 border-b border-line bg-surface px-3 py-1">
          <p className="min-w-0 flex-1 truncate text-footnote text-fg-muted">
            <span className="font-bold text-fg">{boot.data.branch.name}</span> · {boot.data.user.name}
          </p>
          <IconButton icon={LogOut} label={t('waiter_logout')} onClick={onLogout} />
        </header>
        <main className="flex min-w-0 flex-1 flex-col gap-3 p-3">
          <KitchenSilence />
          {children}
        </main>
      </div>
    </WaiterContext.Provider>
  );
}

// The red "Aloqa yo'q" strip of a screen: the phone is offline, or its latest read got no answer
export function OfflineBanner({ show }: { show: boolean }) {
  const t = useT();
  if (!show) return null;
  return (
    <p role="status" className="sticky top-0 z-20 flex items-center gap-2 rounded-control bg-danger px-3 py-2.5 text-footnote font-bold text-on-danger">
      <WifiOff aria-hidden="true" className="size-4 shrink-0" />
      {t('waiter_offline')}
    </p>
  );
}

// A failed read that means "no connection" rather than a refusal
export const isLostRead = (error: unknown): boolean => {
  if (!error) return false;
  const { kind } = posProblemOf(error);
  return kind === 'network' || kind === 'server';
};
