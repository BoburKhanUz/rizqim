import { Suspense, useEffect, useMemo, useState } from 'react';
import { BrowserRouter, Routes, Route, useLocation, Navigate } from 'react-router-dom';
import { QueryClientProvider } from '@tanstack/react-query';
import { queryClient } from './lib/queryClient';
import { initTelegramApp } from './lib/telegram';
import { platform } from './platform';
import { shell } from './platform/shell';
import { trackAppOpen } from './lib/analytics';
import { useAnalyticsAuth } from './hooks/useAnalytics';
import { startTelegramChrome } from './lib/twa';
import { useTelegramAuth } from './hooks/useTelegramAuth';
import { useRealtimeOrders } from './hooks/useRealtimeOrders';
import { useLanguageStore } from './store/languageStore';
import { useAuthStore } from './store/authStore';
import { RotateCw, WifiOff } from 'lucide-react';
import api from './services/api';
import PhoneVerificationModal from './components/PhoneVerificationModal';
import { ConsentNotice } from './components/ConsentNotice';
import { FullScreenLoader, ErrorFallback, RouteErrorBoundary, RouteFallback } from './components/Feedback';
import { lazyWithRetry } from './lib/lazyWithRetry';
import { loadCategoryDetail, loadOrders, loadStoreDetail, loadStores } from './lib/customerPages';
import { useLaunchNavigation } from './lib/launchStart';
import './lib/cartTabs';
import { useAppliedLook, useLook } from './lib/look';
import { getRoleHomePath, isCustomerRole } from './lib/roles';
import { useSubPage } from './lib/subPage';
import { guardPresses } from './hooks/pressGuard';
import { useKeyboard } from './platform/hooks';
import { useTelegramBackButton } from './hooks/useTelegramBackButton';
import { BottomNav } from './components/navigation/BottomNav';
import { useIsFullScreen } from './components/navigation/fullScreen';
import { FloatingCartBar } from './components/navigation/FloatingCartBar';
import { getNavItems, getRootPaths } from './components/navigation/navItems';
import { BottomDock } from './components/ui/BottomDock';
import { Button } from '@rizqim/ui';
import { DialogHost } from './components/ui/DialogHost';
import { useDeletion } from './features/account-deletion/state';
import { ShellRouting } from './features/appshell/ShellRouting';
import { useReloads } from './features/appshell/reload';
import { MainButtonHost } from './components/ui/MainButtonHost';
import { ShopButton } from './components/look/ShopButton';
import { lookTexts } from './i18n/extra/look';
import type { User } from './types';

// The customer's landing page is part of the entry bundle; every other page is its own chunk that is
// downloaded when its route is first visited (see lazyWithRetry), so a courier never downloads the
// owner screens and a customer never downloads the staff ones.
import Home from './pages/Home';

const StoreDetail = lazyWithRetry(loadStoreDetail);
const CategoryDetail = lazyWithRetry(loadCategoryDetail);
const Stores = lazyWithRetry(loadStores);
const Orders = lazyWithRetry(loadOrders);
const Cart = lazyWithRetry(() => import('./pages/Cart'));
const CustomerProfile = lazyWithRetry(() => import('./pages/CustomerProfile'));
const Success = lazyWithRetry(() => import('./pages/Success'));
const Complaints = lazyWithRetry(() => import('./pages/Complaints'));
const StoreRanking = lazyWithRetry(() => import('./pages/StoreRanking'));
const WaitingScreen = lazyWithRetry(() => import('./features/account-deletion/WaitingScreen'));
const Notifications = lazyWithRetry(() => import('./pages/Notifications'));
// The staff screens are the Telegram build's own (src/platform/telegram/routes.tsx): the installed app has none.

// Other modules (including pages owned by other people) still import these from here.
export { FullScreenLoader, ErrorFallback };

const isDebugMode = import.meta.env.VITE_APP_DEBUG === 'true';

// Debugger (only visible if VITE_APP_DEBUG=true)
interface AuthDebuggerProps {
  error: string | null;
  token: string | null;
  user: User | null;
  isAuthenticated: boolean;
}

const AuthDebugger = ({ error, token, user, isAuthenticated }: AuthDebuggerProps) => {
  if (!isDebugMode) return null;
  return (
    <div className="m-4 rounded-card border border-line bg-surface p-4 text-left text-caption">
      <h2 className="mb-2 font-bold">🛠 Debug Mode (VITE_APP_DEBUG=true)</h2>
      {error && <p className="mb-2 text-danger-soft-fg">Error: {error}</p>}
      <pre className="overflow-x-auto">
        {JSON.stringify({ isAuthenticated, user, token: token ? 'Bearer ******' : null }, null, 2)}
      </pre>
    </div>
  );
};

// Dynamic Home Route based on authenticated user's role
function HomeRoute() {
  const { user } = useAuthStore();

  const roleHome = getRoleHomePath(user?.role);
  if (roleHome) {
    return <Navigate to={roleHome} replace />;
  }
  // SaaS Magic feature has been disabled as requested by the user,
  // so that clicking Catalog always goes to the global feed.
  
  return <Home />;
}

// Hide the navigation on these screens (the order confirmation has its own way out; a store's page has the way to the cart)
const NAV_HIDDEN_PATHS = ['/success'];

// A store's menu: the cart bar stands there in place of the tabs. Its reviews (?section=reviews) have the tabs
const isMenu = (pathname: string, search: string) => pathname.startsWith('/store/') && new URLSearchParams(search).get('section') !== 'reviews';

// What is fixed at the bottom, for every role: the in-page main button and the tabs, or the cart bar; above them, on a
// customer's first launch, the consent notice.
function AppDock() {
  const { pathname, search } = useLocation();
  const { user } = useAuthStore();
  const isFullScreen = useIsFullScreen();
  const subPage = useSubPage((state) => state.open);
  // Followed for --rz-keyboard: the main button stands on the keyboard also where no tabs ask for it
  useKeyboard();
  const showCartBar = isCustomerRole(user?.role) && isMenu(pathname, search);
  const showNav = !NAV_HIDDEN_PATHS.includes(pathname) && !showCartBar && !isFullScreen && subPage === null;
  return (
    <BottomDock withNav={showNav}>
      <MainButtonHost />
      {/* First launch only, customers only: using the app = accepting the Terms and the Privacy Policy */}
      <ConsentNotice />
      {showCartBar && <FloatingCartBar />}
      {showNav && <BottomNav items={getNavItems(user?.role)} />}
    </BottomDock>
  );
}

// Asks users that have no phone number yet for one (SMS verified when the server requires it)
function PhonePromptModal() {
  const { user, updateUser, smsVerificationRequired } = useAuthStore();

  // If no authenticated user, or user already has a phone number set, don't show the modal
  if (!user || user.phone) return null;

  return (
    <PhoneVerificationModal
      onVerified={(fullPhone) => updateUser({ phone: fullPhone })}
      saveWithoutVerification={smsVerificationRequired ? undefined : async (fullPhone) => {
        // Direct save without SMS if not required
        await api.post('/user/profile', {
          name: user.name,
          phone: fullPhone,
          address: user.address || ''
        });
        updateUser({ phone: fullPhone });
      }}
    />
  );
}

// Customers are likely to open these next from the catalog: fetch them once the app is idle so the tap is instant.
function usePrefetchCustomerPages(enabled: boolean) {
  useEffect(() => {
    if (!enabled) return;
    const timer = setTimeout(() => {
      void loadStoreDetail();
      void loadCategoryDetail();
      void loadStores();
      void loadOrders();
    }, 2500);
    return () => clearTimeout(timer);
  }, [enabled]);
}

function AppContent() {
  const { isAuthenticating, error, reopen, isAuthenticated, token, user } = useTelegramAuth();
  const location = useLocation();
  // Analytics (wave P): the launch opens the session (app_open once per launch, with the kind of Telegram's
  // start_param; the launch data only tells a relaunch from a reload). Before any page's effect, so the first event of
  // a launch always carries it; sent once signed in
  useState(() => {
    const start = platform.startLink();
    return trackAppOpen(start.param, start.launch);
  });
  useAnalyticsAuth(isAuthenticating, token, user);
  const isCustomer = isCustomerRole(user?.role);
  useLaunchNavigation(); // a store link (s_<uuid>) opens that store once per launch

  const { t, language } = useLanguageStore();

  // Screen readers and hyphenation follow the language the user picked
  useEffect(() => {
    document.documentElement.lang = language;
  }, [language]);

  usePrefetchCustomerPages(isCustomer && isAuthenticated);
  useRealtimeOrders(); // order events over the socket, once signed in (a no-op without VITE_REVERB_APP_KEY)
  const rootPaths = useMemo(() => getRootPaths(user?.role), [user?.role]);
  useTelegramBackButton(rootPaths);
  const waitsForDeletion = useDeletion((state) => state.waiting !== null);
  const reloads = useReloads(); // the installed app's "try again"; always 0 in Telegram

  useEffect(() => initTelegramApp(), []);
  // Theme (data-theme + Telegram header/background colours), swipes; follows Telegram's theme changes. Again when the
  // look changes: the page behind Telegram's header has another colour then
  const look = useLook();
  useEffect(() => startTelegramChrome(), [look]);

  if (isAuthenticating) return <FullScreenLoader message={t('connecting')} />;
  
  if (error && !isAuthenticated) {
    return (
      <>
        <ErrorFallback error={error} reopen={reopen} />
        <AuthDebugger error={error} token={token} user={user} isAuthenticated={isAuthenticated} />
      </>
    );
  }

  // The account waits to be deleted: until when and the way back, in place of the app. The installed app's own is in its Gate
  if (waitsForDeletion && !platform.features.signOut) {
    return (
      <Suspense fallback={<RouteFallback />}>
        <WaitingScreen />
      </Suspense>
    );
  }

  return (
    // pt-inset / px-inset: clear of the status bar, Telegram's full-screen buttons and side cut-outs (index.css)
    <div className="relative min-h-screen pb-dock pt-inset px-inset">
      {/* The top band (0 px in the normal mode): scrolled content never runs under the status bar or Telegram's
          full-screen "Close" / "⌄ ⋯" buttons */}
      <div aria-hidden="true" data-testid="top-inset-band" className="pointer-events-none fixed inset-x-0 top-0 z-30 h-[var(--rz-inset-top)] bg-page" />
      <AuthDebugger error={error} token={token} user={user} isAuthenticated={isAuthenticated} />
      
      {/* Automatically Prompts User for Phone Number on first login if not yet provided */}
      {platform.features.phonePrompt && <PhonePromptModal />}

      {/* What the pages share (features/appshell): the kept scroll position; in the installed app also the system
          back, pull to refresh and the refresh on coming back */}
      <ShellRouting tabs={rootPaths} />

      <RouteErrorBoundary key={reloads} resetKey={location.pathname}>
        <Suspense fallback={<RouteFallback />}>
          <Routes>
            <Route path="/" element={<HomeRoute />} />
            <Route path="/store/:id" element={<StoreDetail />} />
            {/* The routes besides the customer's own: the staff screens in Telegram, none in the installed app */}
            {shell.routes()}
            <Route path="/cart" element={<Cart />} />
            <Route path="/orders/:uuid?/rate?" element={<Orders />} />
            <Route path="/profile/:page?/:item?" element={isCustomer ? <CustomerProfile /> : shell.staffProfile() ?? <CustomerProfile />} />
            <Route path="/complaints" element={<Complaints />} />
            <Route path="/success" element={<Success />} />
            <Route path="/notifications" element={<Notifications />} />
            <Route path="/category/:id" element={<CategoryDetail />} />
            <Route path="/stores" element={<Stores />} />
            <Route path="/stores/ranking" element={<StoreRanking />} />
          </Routes>
        </Suspense>
      </RouteErrorBoundary>
      
      {/* Main button fallback, cart bar and navigation, stacked; content is padded by their height (pb-dock) */}
      <AppDock />

      {/* In-app stand-ins for Telegram's popups (showAlert / showConfirm outside Telegram) */}
      <DialogHost />
    </div>
  );
}

function OfflineScreen() {
  const { t } = useLanguageStore();
  const text = lookTexts.use();
  if (useLook() === 'shop') {
    return (
      <div className="fixed inset-0 z-50 flex flex-col overflow-y-auto bg-page p-inset-screen animate-fade-in" role="alert">
        <div className="m-auto flex flex-col items-center py-6 text-center">
          <WifiOff aria-hidden="true" strokeWidth={1.5} className="size-30 text-action" />
          <h2 className="mt-7 text-hero font-extrabold text-fg">{text('offlineTitle')}</h2>
          <p className="mt-2 max-w-xs text-item leading-normal text-fg-muted">{text('offlineText')}</p>
        </div>
        <ShopButton kind="main" onClick={() => platform.reload()} className="mx-auto w-full max-w-md shrink-0">
          {text('retry')}
        </ShopButton>
      </div>
    );
  }
  return (
    <div className="fixed inset-0 z-50 flex flex-col items-center justify-center gap-3 bg-page p-inset-screen text-center animate-fade-in" role="alert">
      <span className="flex size-14 items-center justify-center rounded-full bg-danger-soft text-danger-soft-fg">
        <WifiOff aria-hidden="true" className="size-7" />
      </span>
      <h2 className="text-title font-bold text-fg">{t('offlineTitle')}</h2>
      <p className="max-w-xs text-body text-fg-muted">{t('offlineText')}</p>
      <Button icon={RotateCw} className="mt-3 w-full max-w-xs" onClick={() => platform.reload()}>
        {t('reload')}
      </Button>
    </div>
  );
}

function App() {
  useAppliedLook();
  useEffect(() => guardPresses(), []);
  const [isOffline, setIsOffline] = useState(!navigator.onLine);
  // Opened without a connection: there is nothing to show yet, whichever build it is
  const [startedOffline, setStartedOffline] = useState(isOffline);

  useEffect(() => {
    const handleOnline = () => {
      setIsOffline(false);
      setStartedOffline(false);
    };
    const handleOffline = () => setIsOffline(true);

    window.addEventListener('online', handleOnline);
    window.addEventListener('offline', handleOffline);

    return () => {
      window.removeEventListener('online', handleOnline);
      window.removeEventListener('offline', handleOffline);
    };
  }, []);

  // The installed app keeps its page and says so in a line above it (features/appshell/AppFrame.tsx)
  if (isOffline && (startedOffline || !platform.features.offlineStrip)) {
    return <OfflineScreen />;
  }

  // What stands before the app (src/platform): in Telegram, the block on direct browser access; in the installed app,
  // the sign-in screens
  return (
    <shell.Gate>
      <QueryClientProvider client={queryClient}>
        <BrowserRouter>
          <AppContent />
        </BrowserRouter>
      </QueryClientProvider>
    </shell.Gate>
  );
}

export default App;
// Force Vite HMR
