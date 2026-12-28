'use client';

import { TriangleAlert } from 'lucide-react';
import type { CourierWork, FeatureFlag, FlagStoreRow } from '@/lib/api/system';
import { useT } from '../I18nProvider';

// Phase 7 (K1): switching a store's courier app off ends its couriers' shifts at once, and the orders they carry are finished
// the old way. The operator sees both numbers before the press; the switch itself is never blocked.

export const COURIER_APP = 'courier_app';

const total = (work: CourierWork | null | undefined): number => (work ? work.live_deliveries + work.open_shifts : 0);

// Whether the change leaves a store that uses the courier app without it ('reset': its own value is forgotten)
export function turnsCourierAppOff(change: { flag: string; active: boolean } | 'reset', row: FlagStoreRow, flags: readonly FeatureFlag[]): boolean {
  if (!row.flags[COURIER_APP]?.active) return false;
  if (change === 'reset') return flags.find((flag) => flag.name === COURIER_APP)?.default === false;
  return change.flag === COURIER_APP && !change.active;
}

// Under the switch in the list: what is going on now. With the app off: what is left to finish the old way.
export function CourierWorkLine({ work, active }: { work: CourierWork | null | undefined; active: boolean }) {
  const t = useT();
  if (!work || (!active && total(work) === 0)) return null;
  return (
    <p className="basis-full pb-1 text-caption text-fg-muted">
      {t(active ? 'system_courier_now' : 'system_courier_left', { deliveries: work.live_deliveries, shifts: work.open_shifts })}
    </p>
  );
}

// In the dialog, before the reason
export function CourierSwitchNote({ work, checking, failed }: { work: CourierWork | null | undefined; checking: boolean; failed: boolean }) {
  const t = useT();
  const busy = total(work) > 0;
  return (
    <div role="status" className={`flex flex-col gap-1 rounded-control px-3 py-2.5 text-footnote ${busy || failed ? 'bg-warning-soft text-warning-soft-fg' : 'bg-surface-2 text-fg'}`}>
      <p className="flex items-center gap-2 font-bold">
        {(busy || failed) && <TriangleAlert aria-hidden="true" className="size-4 shrink-0" />}
        {failed || !work ? t('system_courier_unknown') : busy ? t('system_courier_busy', { deliveries: work.live_deliveries, shifts: work.open_shifts }) : t('system_courier_idle')}
      </p>
      <p>{t('system_courier_offText')}</p>
      {checking && <p>{t('system_courier_checking')}</p>}
    </div>
  );
}
