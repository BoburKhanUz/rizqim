'use client';

import { TriangleAlert } from 'lucide-react';
import { formatMoney } from '@rizqim/ui';
import type { CourierWork, FeatureFlag, FlagStoreRow, UnsettledCourier } from '@/lib/api/system';
import { ApiError } from '@/lib/api/client';
import { useT } from '../I18nProvider';

// Phase 7 (K1): switching a store's courier app off ends its couriers' shifts at once, and the orders they carry are finished
// the old way. The operator sees both numbers before the press; neither blocks the switch.
// K2: cash the couriers have not settled with the store does. The server refuses (409 `courier_cash_outstanding`) with the sums;
// a tick and a written reason switch it off all the same: the store's owner gets the list, and the sums stay as they are.

export const COURIER_APP = 'courier_app';

const total = (work: CourierWork | null | undefined): number => (work ? work.live_deliveries + work.open_shifts : 0);
const unsettled = (work: CourierWork | null | undefined): number => work?.cash_outstanding ?? 0;

// The couriers named by the refusal; null for any other answer
export function cashRefusal(error: unknown): UnsettledCourier[] | null {
  if (!(error instanceof ApiError) || error.code !== 'courier_cash_outstanding') return null;
  return Array.isArray(error.data.couriers) ? (error.data.couriers as UnsettledCourier[]) : [];
}

// Whether the change leaves a store that uses the courier app without it ('reset': its own value is forgotten)
export function turnsCourierAppOff(change: { flag: string; active: boolean } | 'reset', row: FlagStoreRow, flags: readonly FeatureFlag[]): boolean {
  if (!row.flags[COURIER_APP]?.active) return false;
  if (change === 'reset') return flags.find((flag) => flag.name === COURIER_APP)?.default === false;
  return change.flag === COURIER_APP && !change.active;
}

// Under the switch in the list: what is going on now. With the app off: what is left to finish the old way.
export function CourierWorkLine({ work, active }: { work: CourierWork | null | undefined; active: boolean }) {
  const t = useT();
  if (!work || (!active && total(work) + unsettled(work) === 0)) return null;
  return (
    <p className="basis-full pb-1 text-caption text-fg-muted">
      {(active || total(work) > 0) && t(active ? 'system_courier_now' : 'system_courier_left', { deliveries: work.live_deliveries, shifts: work.open_shifts })}
      {unsettled(work) > 0 && <span className="block">{t('system_courier_cash', { count: unsettled(work) })}</span>}
    </p>
  );
}

// In the dialog, before the reason
export function CourierSwitchNote({ work, checking, failed }: { work: CourierWork | null | undefined; checking: boolean; failed: boolean }) {
  const t = useT();
  const cash = unsettled(work);
  const busy = total(work) + cash > 0;
  return (
    <div role="status" className={`flex flex-col gap-1 rounded-control px-3 py-2.5 text-footnote ${busy || failed ? 'bg-warning-soft text-warning-soft-fg' : 'bg-surface-2 text-fg'}`}>
      <p className="flex items-center gap-2 font-bold">
        {(busy || failed) && <TriangleAlert aria-hidden="true" className="size-4 shrink-0" />}
        {failed || !work ? t('system_courier_unknown') : total(work) > 0 ? t('system_courier_busy', { deliveries: work.live_deliveries, shifts: work.open_shifts }) : t('system_courier_idle')}
      </p>
      {cash > 0 && <p>{t('system_courier_cash', { count: cash })}</p>}
      <p>{t('system_courier_offText')}</p>
      {checking && <p>{t('system_courier_checking')}</p>}
    </div>
  );
}

// In the dialog, once the server has refused: who owes whom how much, and the way to switch it off all the same
export function CourierCashRefusal({ couriers, forced, onForce, busy }: { couriers: UnsettledCourier[]; forced: boolean; onForce: (forced: boolean) => void; busy: boolean }) {
  const t = useT();
  const money = (value: string) => formatMoney(Math.abs(Number(value)), 'uz');
  return (
    <div role="alert" className="flex flex-col gap-2 rounded-control bg-danger-soft px-3 py-2.5 text-footnote text-danger-soft-fg">
      <p className="flex items-center gap-2 font-bold">
        <TriangleAlert aria-hidden="true" className="size-4 shrink-0" />
        {t('system_courier_cashTitle')}
      </p>
      <p>{t('system_courier_cashText')}</p>
      <ul aria-label={t('system_courier_cashList')} className="flex max-h-48 flex-col gap-1 overflow-y-auto">
        {couriers.map((courier) => (
          <li key={courier.courier_id} className="[overflow-wrap:anywhere]">
            <span className="font-bold">{courier.name}</span>:{' '}
            {[
              Number(courier.balance) > 0 && t('system_courier_owes', { sum: money(courier.balance) }),
              Number(courier.balance) < 0 && t('system_courier_owed', { sum: money(courier.balance) }),
              Number(courier.held) !== 0 && t('system_courier_unbooked', { sum: money(courier.held) }),
            ]
              .filter(Boolean)
              .join(', ')}
          </li>
        ))}
      </ul>
      <label className="flex cursor-pointer items-start gap-2 font-bold">
        <input type="checkbox" checked={forced} disabled={busy} onChange={(event) => onForce(event.target.checked)} className="mt-0.5 size-5 shrink-0 accent-[var(--rz-brand)]" />
        <span className="min-w-0">{t('system_courier_force')}</span>
      </label>
      <p>{t('system_courier_forceText')}</p>
    </div>
  );
}
