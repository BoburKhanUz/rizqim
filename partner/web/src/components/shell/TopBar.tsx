'use client';

import { Volume2, VolumeX } from 'lucide-react';
import { cx, IconButton } from '@rizqim/ui';
import { useCan } from '../AuthProvider';
import { useT } from '../I18nProvider';
import { BranchSwitcher, useBranchScope } from './BranchScope';
import { KitchenSilence } from './KitchenSilence';
import { POLL_MS, useLiveOrders } from './LiveOrders';

// The bar above every page: the branch picker, and for people who see orders the live status and the sound switch.
export function TopBar() {
  const t = useT();
  const seesOrders = useCan('orders.view');
  const { realtime, muted, toggleMuted, needsGesture } = useLiveOrders();
  const { branchId, branches } = useBranchScope();

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line pb-3 md:mb-6 print:hidden">
        <BranchSwitcher />
        {seesOrders && needsGesture && (
          <p role="status" className="text-caption text-fg-muted md:ml-auto">
            {t('soundNeedsClick')}
          </p>
        )}
        {seesOrders && (
          // On a phone these stand in the free right side of the header (AppShell), which is always on the screen
          <div className={cx('flex items-center justify-end gap-2 max-md:fixed max-md:right-2 max-md:top-1 max-md:z-30 max-md:max-w-[60vw]', !needsGesture && 'md:ml-auto')}>
            {realtime === 'live' ? (
              <LiveStatus status={realtime} label={t('liveOn')} />
            ) : realtime === 'connecting' ? (
              <LiveStatus status={realtime} label={t('liveConnecting')} short={t('liveConnectingShort')} hint={t('liveHint')} />
            ) : (
              <LiveStatus status={realtime} label={t('livePolling', { seconds: POLL_MS / 1000 })} short={t('livePollingShort', { seconds: POLL_MS / 1000 })} hint={t('liveHint')} />
            )}
            <IconButton
              icon={muted ? VolumeX : Volume2}
              label={muted ? t('soundUnmute') : t('soundMute')}
              aria-pressed={!muted}
              variant="surface"
              onClick={toggleMuted}
            />
          </div>
        )}
      </div>
      {seesOrders && <KitchenSilence branchId={branchId ?? undefined} showBranch={branchId === null && branches.length > 1} className="mb-4" />}
    </>
  );
}

// `short`: the words of a phone, where the pill stands beside the app's name; a screen reader and the title have them all
function LiveStatus({ status, label, short, hint }: { status: string; label: string; short?: string; hint?: string }) {
  return (
    <span
      title={hint && `${label}. ${hint}`}
      data-status={status}
      className={cx(
        'inline-flex min-h-8 min-w-0 items-center gap-2 rounded-full border border-line bg-surface px-3 text-caption font-medium text-fg max-md:gap-1.5 max-md:px-2.5',
        status !== 'live' && 'max-md:border-warning max-md:bg-warning-soft max-md:text-warning-soft-fg',
      )}
    >
      <span aria-hidden="true" className={cx('size-2.5 shrink-0 rounded-full', status === 'live' ? 'bg-success' : status === 'connecting' ? 'bg-warning' : 'bg-fg-subtle')} />
      <span className={short ? 'max-md:sr-only' : undefined}>{label}</span>
      {short && (
        <span aria-hidden="true" className="truncate md:hidden">
          {short}
        </span>
      )}
    </span>
  );
}
