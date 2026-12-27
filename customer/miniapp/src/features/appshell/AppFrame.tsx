import { useEffect, useSyncExternalStore, type ReactNode } from 'react';
import { ArrowDown, WifiOff } from 'lucide-react';
import { Spinner } from '@rizqim/ui';
import { appShellTexts } from '../../i18n/extra/appshell';
import { queryClient } from '../../lib/queryClient';
import { connectBack } from './back';
import { isOffline, onConnectionChange } from './offline';
import { setPullIndicator } from './pull';

// A thin line under the status bar while there is no connection; the page below stays as it is (index.css moves it down
// by the line's height). The controls that write are the pages' own to switch off (platform/hooks: useOffline).
function OfflineStrip() {
  const t = appShellTexts.use();
  const offline = useSyncExternalStore(onConnectionChange, isOffline);

  useEffect(() => {
    if (!offline) return;
    const root = document.documentElement;
    root.dataset.offline = 'true';
    return () => {
      delete root.dataset.offline;
    };
  }, [offline]);

  return (
    <div role="status" className="pointer-events-none fixed inset-x-0 top-0 z-[130]">
      {offline && (
        <div data-testid="offline-strip" className="bg-page pt-[var(--rz-inset-top)]">
          <p className="flex h-[var(--rz-strip-height)] items-center justify-center gap-1.5 bg-warning-soft px-3 text-caption font-medium text-warning-soft-fg">
            <WifiOff aria-hidden="true" className="size-3.5 shrink-0" />
            <span className="truncate">{t('offline')}</span>
          </p>
        </div>
      )}
    </div>
  );
}

// The circle that comes down with the finger (pull.ts moves it, index.css draws its states)
function PullIndicator() {
  return (
    <div aria-hidden="true" className="rz-pull-clip">
      <div ref={setPullIndicator} data-testid="pull-indicator" data-pull="idle" className="rz-pull border border-line bg-surface text-brand">
        <ArrowDown className="rz-pull-arrow size-5" />
        <Spinner className="rz-pull-spinner size-5" />
      </div>
    </div>
  );
}

interface AppFrameProps {
  children: ReactNode;
  /** The system back: Android's button and gesture. Returns the unsubscribe. */
  onBack: (listener: () => void) => () => void;
  /** Puts the app in the background, as the system does with a back on the first screen. */
  toBackground: () => void;
}

/** What stands around everything in the installed app, the sign-in screens too (platform/app/shell.ts). */
export function AppFrame({ children, onBack, toBackground }: AppFrameProps) {
  useEffect(() => connectBack(onBack, toBackground), [onBack, toBackground]);

  useEffect(() => {
    // index.css: what only the installed app looks like
    document.documentElement.dataset.platform = 'app';
    // A write asked for without a connection fails at once and says so. The library's default keeps it and sends it
    // whenever the connection is back: an order or a cancellation nobody expects any more
    const defaults = queryClient.getDefaultOptions();
    queryClient.setDefaultOptions({ ...defaults, mutations: { ...defaults.mutations, networkMode: 'always' } });
    return () => {
      delete document.documentElement.dataset.platform;
      queryClient.setDefaultOptions(defaults);
    };
  }, []);

  return (
    <>
      <OfflineStrip />
      {children}
      <PullIndicator />
    </>
  );
}
