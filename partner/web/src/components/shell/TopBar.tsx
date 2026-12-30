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
            <LiveStatus status={realtime} label={realtime === 'live' ? t('liveOn') : realtime === 'connecting' ? t('liveConnecting') : t('livePolling', { seconds: POLL_MS / 1000 })} hint={realtime === 'live' ? undefined : t('liveHint')} />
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

function LiveStatus({ status, label, hint }: { status: string; label: string; hint?: string }) {
  return (
    <span
      title={hint}
      data-status={status}
      className="inline-flex min-h-8 min-w-0 items-center gap-2 rounded-full border border-line bg-surface px-3 text-caption font-medium text-fg"
    >
      <span aria-hidden="true" className={cx('size-2.5 shrink-0 rounded-full', status === 'live' ? 'bg-success' : status === 'connecting' ? 'bg-warning' : 'bg-fg-subtle')} />
      <span className="truncate">{label}</span>
    </span>
  );
}
