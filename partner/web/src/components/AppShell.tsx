'use client';

import { useEffect, useState, type ReactNode } from 'react';
import { usePathname, useRouter } from 'next/navigation';
import { LogOut, Menu, X } from 'lucide-react';
import { Button, cx, IconButton, InlineError } from '@rizqim/ui';
import { useCourierApp } from '@rizqim/staff';
import { canOpen, homePath, sectionOf, visibleNav, type NavFeature, type NavItem } from '@/lib/permissions';
import { useAuth } from './AuthProvider';
import { FullPageStatus } from './FullPageStatus';
import { useT } from './I18nProvider';
import { BillingBanner } from './billing/BillingBanner';
import { useWaitingComplaints } from './complaints/api';
import { Sidebar } from './Sidebar';
import { BranchScopeProvider } from './shell/BranchScope';
import { LiveOrdersProvider, useLiveOrders } from './shell/LiveOrders';
import { TopBar } from './shell/TopBar';

const NO_PERMISSIONS: readonly string[] = [];

// Pages that are one job from its first step to its last: they draw their own "back" bar and main button, so the bar of the panel
// and what stands above every page stay away.
const OWN_FRAME = ['/menu/photo', '/stock/receipts/photo'];

// The frame of every signed-in page: restores the session, keeps people without a session or without access out, and
// draws the sidebar. The sections a person sees follow the backend's permissions (GET /me/permissions).
export function AppShell({ children }: { children: ReactNode }) {
  const t = useT();
  const router = useRouter();
  const pathname = usePathname();
  const { state, retry, logout } = useAuth();
  const [menuOpen, setMenuOpen] = useState(false);

  useEffect(() => {
    if (state.status === 'anonymous') router.replace('/login');
  }, [state.status, router]);

  // A new page closes the drawer
  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- reacting to navigation
    setMenuOpen(false);
  }, [pathname]);

  const section = sectionOf(pathname);
  const permissions = state.status === 'ready' ? state.access.permissions : NO_PERMISSIONS;
  // Phase 7 (K1): asked once of a person who could use it; "Kuryerlar" appears when the store has the courier app on
  const app = useCourierApp(permissions);
  const courierApp = app.on === true;
  const blocked = state.status === 'ready' && section !== undefined && !canOpen(section, permissions);
  // Whoever may open nothing but "Kuryerlar" (K2: only the couriers' money is theirs) starts there; with nowhere to go, they stay
  const home = homePath(permissions) ?? (courierApp ? '/couriers' : null);
  useEffect(() => {
    // A section the backend would refuse: go to the first one the person may open
    if (blocked && home !== null) router.replace(home);
  }, [blocked, home, router]);

  if (state.status === 'loading' || state.status === 'anonymous') return <FullPageStatus />;

  if (state.status === 'error') {
    return (
      <FullPageStatus>
        <InlineError title={t('loadErrorTitle')} message={t('networkError')} retryLabel={t('retry')} onRetry={retry} className="w-full max-w-md" />
      </FullPageStatus>
    );
  }

  const features: NavFeature[] = [...(courierApp ? ['courierApp' as const] : []), ...(['owner', 'manager'].includes(state.access.role) ? ['complaints' as const] : [])];
  const nav = visibleNav(state.access.permissions, features);
  // "No access" is said only when it is known that the couriers are not theirs either
  if (nav.length === 0 && app.loading) return <FullPageStatus />;
  if (nav.length === 0 && app.failed) {
    return (
      <FullPageStatus>
        <InlineError title={t('loadErrorTitle')} message={t('networkError')} retryLabel={t('retry')} onRetry={app.retry} className="w-full max-w-md" />
      </FullPageStatus>
    );
  }
  if (nav.length === 0) {
    return (
      <FullPageStatus>
        <div role="alert" className="flex max-w-md flex-col items-center gap-4 rounded-card border border-line bg-surface p-8 text-center">
          <h1 className="text-title font-bold text-fg">{t('noAccessTitle')}</h1>
          <p className="text-footnote text-fg-muted">{t('noAccessText')}</p>
          <Button variant="secondary" icon={LogOut} onClick={() => void logout()}>
            {t('logout')}
          </Button>
        </div>
      </FullPageStatus>
    );
  }

  return (
    <BranchScopeProvider>
      <LiveOrdersProvider>
        <ShellFrame
          nav={nav}
          userName={state.userName}
          role={state.access.role}
          canPay={state.access.permissions.includes('finance.view')}
          menuOpen={menuOpen}
          onToggleMenu={() => setMenuOpen((open) => !open)}
          onLogout={() => void logout()}
        >
          {blocked ? null : children}
        </ShellFrame>
      </LiveOrdersProvider>
    </BranchScopeProvider>
  );
}

interface ShellFrameProps {
  nav: NavItem[];
  userName: string;
  role: string;
  // The person may open the plan and payment page (finance.view): the unpaid-invoice banner links to it
  canPay: boolean;
  menuOpen: boolean;
  onToggleMenu: () => void;
  onLogout: () => void;
  children: ReactNode;
}

function ShellFrame({ nav, userName, role, canPay, menuOpen, onToggleMenu, onLogout, children }: ShellFrameProps) {
  const t = useT();
  const { newCount } = useLiveOrders();
  const complaints = useWaitingComplaints(nav.some((item) => item.key === 'complaints'));
  const ownFrame = OWN_FRAME.includes(usePathname());
  return (
    <div className="min-h-screen md:flex">
      {/* Phones and narrow windows: a top bar with the menu in a drawer */}
      {!ownFrame && (
        <header className="sticky top-0 z-30 flex items-center gap-2 border-b border-line bg-surface px-2 py-1 md:hidden print:hidden">
          <IconButton icon={menuOpen ? X : Menu} label={menuOpen ? t('closeMenu') : t('openMenu')} aria-expanded={menuOpen} onClick={onToggleMenu} />
          <span className="text-headline font-bold text-fg">{t('appName')}</span>
        </header>
      )}
      {menuOpen && <div className="fixed inset-0 z-20 bg-scrim md:hidden print:hidden" data-testid="menu-scrim" onClick={onToggleMenu} />}
      <Sidebar items={nav} userName={userName} role={role} open={menuOpen} onLogout={onLogout} badges={{ orders: newCount, complaints }} />
      <main className={cx('min-w-0 flex-1 lg:p-8 print:p-0', !ownFrame && 'p-4 md:p-6')}>
        {!ownFrame && (
          <>
            <BillingBanner canPay={canPay} />
            <TopBar />
          </>
        )}
        {children}
      </main>
    </div>
  );
}
