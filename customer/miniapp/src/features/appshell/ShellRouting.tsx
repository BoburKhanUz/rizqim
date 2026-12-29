import { useEffect } from 'react';
import { useQueryClient, type QueryKey } from '@tanstack/react-query';
import { useLocation, useNavigate } from 'react-router-dom';
import { usePushedOrder } from '../orders/pushedOrder';
import { platform } from '../../platform';
import { usePullToRefresh, useResumeRefresh } from '../../platform/hooks';
import { nextBackStep, setPageBack } from './back';
import { TAB_STATE } from './scroll';
import { ScrollKeeper } from './ScrollKeeper';

// What the app's pages have in common, inside the router and above the routes (App.tsx). In Telegram only the kept
// scroll position is at work: the hooks do nothing there and there is no system back to follow.

// Pulled down, these pages read what they show again. A page that wants its own way calls usePullToRefresh itself:
// the one asked for last is used
const PULL_PAGES: ReadonlySet<string> = new Set(['/', '/stores', '/orders', '/notifications']);

// Back from the background: an order's state and the notifications at once, menus and what is sold out after a while
const ON_RETURN: readonly QueryKey[] = [['orders'], ['notifications']];
const AFTER_A_WHILE: readonly QueryKey[] = [['market'], ['menu-availability'], ['checkout-preview'], ['delivery-quote']];
const A_WHILE_MS = 5 * 60_000;

export function ShellRouting({ tabs }: { tabs: ReadonlySet<string> }) {
  const { pathname } = useLocation();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  usePullToRefresh(() => queryClient.refetchQueries({ type: 'active' }, { cancelRefetch: false }), { enabled: PULL_PAGES.has(pathname) });
  useResumeRefresh(ON_RETURN);
  useResumeRefresh(AFTER_A_WHILE, A_WHILE_MS);
  usePushedOrder();

  useEffect(() => {
    if (!platform.features.systemBack) return;
    return setPageBack((toBackground) => {
      // As it is now, not as last drawn: two quick presses are two steps
      const step = nextBackStep({
        layers: 0,
        pathname: window.location.pathname,
        tabs,
        hasHistory: (window.history.state?.idx ?? 0) > 0,
      });
      if (step.kind === 'history') navigate(-1);
      else if (step.kind === 'go') navigate(step.to, { replace: true });
      else if (step.kind === 'tab') navigate(step.to, { replace: true, state: TAB_STATE });
      else toBackground();
    });
  }, [navigate, tabs]);

  return <ScrollKeeper />;
}
