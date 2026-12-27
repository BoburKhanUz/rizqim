'use client';

import type { ReactNode } from 'react';
import { Phone, TriangleAlert } from 'lucide-react';
import { Button, Card, cx, formatDateTime, formatMoney, formatTime, Pill, type PillTone } from '@rizqim/ui';
import {
  deliveryDecisionLabel,
  deliveryStateLabel,
  deliveryWarnings,
  dispatchText,
  failReasonLabel,
  mainDecision,
  type DeliveryDecisionKind,
  type DeliveryRow,
  type DeliveryState,
} from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

const HALF_DAY_MS = 43_200_000;

const TONE: Record<DeliveryState, PillTone> = {
  offered: 'warning',
  accepted: 'info',
  picked_up: 'info',
  at_customer: 'info',
  failed: 'danger',
  delivered: 'success',
  canceled: 'danger',
  released: 'warning',
};

export function DeliveryCard({ row, decisions, now, showBranch, onDecide }: { row: DeliveryRow; decisions: DeliveryDecisionKind[]; now: number; showBranch: boolean; onDecide: (kind: DeliveryDecisionKind) => void }) {
  const { t, language } = useI18n();
  const { times, payment, dropoff, customer } = row;
  // The time alone today, with its date when it is older
  const when = (iso: string) => (Math.abs(now - new Date(iso).getTime()) < HALF_DAY_MS ? formatTime(iso) : formatDateTime(iso, language));
  // Whose time it is: a released delivery has nobody
  const since = !row.courier ? null : times.arrived_at ? t('cour_del_sinceArrived', { time: when(times.arrived_at) }) : times.picked_up_at ? t('cour_del_sincePicked', { time: when(times.picked_up_at) }) : times.assigned_at ? t('cour_del_sinceAssigned', { time: when(times.assigned_at) }) : null;
  const flat = dropoff ? [dropoff.entrance, dropoff.floor, dropoff.apartment] : [];
  const main = mainDecision(row, decisions);
  const amount = formatMoney(payment.total, language);

  return (
    <Card className="flex h-full flex-col gap-3" data-testid={`delivery-${row.order_code}`}>
      <div className="flex flex-wrap items-center gap-2">
        <h4 className="min-w-0 flex-1 break-words text-headline font-bold text-fg">{row.order_code}</h4>
        <Pill tone={TONE[row.state]}>{deliveryStateLabel(row.state, language)}</Pill>
      </div>
      {row.fail && (
        <p className="rounded-control bg-danger-soft px-3 py-2 text-footnote text-danger-soft-fg">
          <span className="font-bold">{t('cour_del_failed', { reason: failReasonLabel(row.fail.reason, language), time: when(row.fail.failed_at) })}</span>
          {row.fail.note ? ` ${row.fail.note}` : ''}
        </p>
      )}
      {deliveryWarnings(row).map((word) => (
        <p key={word} className="flex items-start gap-2 text-footnote font-bold text-warning-soft-fg">
          <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
          {dispatchText(word, language)}
        </p>
      ))}
      <dl className="flex flex-col gap-1.5 text-footnote">
        <Line label={t('cour_del_courier')}>
          {row.courier?.name ?? t('cour_del_noCourier')}
          {row.handover && <span className="block text-fg-muted">{t('cour_del_handover', { name: row.handover.name })}</span>}
          {since && <span className="block text-fg-muted">{since}</span>}
        </Line>
        {customer && (
          <Line label={t('cour_del_customer')}>
            {customer.first_name}
            {customer.phone && (
              <a href={`tel:${customer.phone}`} aria-label={t('cour_del_callCustomer', { phone: customer.phone })} className="flex min-h-11 w-fit items-center gap-1.5 font-medium text-brand hover:underline focus-visible:outline-2 focus-visible:outline-brand">
                <Phone aria-hidden="true" className="size-4" />
                {customer.phone}
              </a>
            )}
          </Line>
        )}
        {dropoff?.address && (
          <Line label={t('cour_del_address')}>
            {dropoff.address}
            {flat.some(Boolean) && <span className="block text-fg-muted">{t('cour_del_flat', { entrance: flat[0] ?? '—', floor: flat[1] ?? '—', apartment: flat[2] ?? '—' })}</span>}
          </Line>
        )}
        <Line label={t('cour_del_payment')}>{t(payment.paid ? 'cour_del_paid' : payment.method === 'cash' ? 'cour_del_cash' : 'cour_del_unpaid', { amount })}</Line>
        {showBranch && <Line label={t('cour_del_branch')}>{row.pickup.branch_name}</Line>}
      </dl>
      {decisions.length > 0 && (
        <div role="group" aria-label={t('cour_del_actions', { code: row.order_code })} className="mt-auto flex flex-wrap gap-2 border-t border-line pt-3">
          {decisions.map((kind) => (
            <Button key={kind} variant={kind === 'cancel' ? 'ghost' : kind === main ? 'primary' : 'secondary'} className={cx(kind === 'cancel' && 'text-danger')} onClick={() => onDecide(kind)}>
              {deliveryDecisionLabel(kind, row, language)}
            </Button>
          ))}
        </div>
      )}
    </Card>
  );
}

// The label stands beside its text, and above it when large letters leave no room for both
function Line({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex flex-wrap gap-x-3">
      <dt className="min-w-20 text-fg-muted">{label}</dt>
      <dd className="min-w-0 grow basis-40 break-words text-fg">{children}</dd>
    </div>
  );
}
