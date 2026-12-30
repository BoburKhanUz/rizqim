'use client';

import { Bike, CalendarClock, Clock, ShoppingBag, Utensils } from 'lucide-react';
import { Button, cx, formatMoney, formatOrderCode, StatusBadge, type ButtonVariant } from '@rizqim/ui';
import { actionLabel, fleetLine, isTillUnpaid, pickupForLaterWords, type OrderAction, type OrderActionId, type SeenAlert, type StaffOrder } from '@rizqim/staff';
import { orderTypeLabel, statusLabel } from '@/lib/labels';
import { useI18n } from '../I18nProvider';
import { channelLabel, waitingOf, type WaitTone } from './boardModel';
import { SeenAlertStrip } from './SeenAlertStrip';

const TYPE_ICON = { delivery: Bike, pickup: ShoppingBag, dine_in: Utensils } as const;

const WAIT_CLASS: Record<WaitTone, string> = {
  calm: 'bg-surface-2 text-fg-muted',
  warning: 'bg-warning-soft text-warning-soft-fg',
  late: 'bg-danger-soft text-danger-soft-fg',
};

const ITEMS_SHOWN = 3;

interface OrderCardProps {
  order: StaffOrder;
  now: number;
  // What is offered on the card itself (the rest is in the detail): the next step, or both ways out of a ready order without a
  // courier (`quiet`: the one drawn quieter, lesserStep)
  steps: OrderAction[];
  quiet: OrderActionId | null;
  busyAction: string | null;
  showBranch: boolean;
  // Phase 8 (H1-W): somebody has to have seen this paid order; null: nothing to say
  seen: SeenAlert | null;
  onSee: (seen: SeenAlert) => void;
  onOpen: () => void;
  onAction: (action: OrderAction) => void;
}

export function actionVariant(action: OrderAction, quiet: OrderActionId | null = null): ButtonVariant {
  if (action.id === quiet) return 'secondary';
  if (action.destructive) return 'danger';
  return action.id === 'mark_ready' || action.id === 'hand_over' || action.id === 'confirm_delivery' ? 'success' : 'primary';
}

// One order on the board: number, type and channel, how long it has waited, the items, the total and its next step.
export function OrderCard({ order, now, steps, quiet, busyAction, showBranch, seen, onSee, onOpen, onAction }: OrderCardProps) {
  const { t, language } = useI18n();
  const code = formatOrderCode(order);
  const waiting = waitingOf(order, now);
  const later = pickupForLaterWords(order, language, now);
  // The card does not show the address: once the store brings it itself, it comes with the line
  const fleet = fleetLine(order.fleet, language, [order.delivery?.address, order.customer?.phone]);
  const TypeIcon = TYPE_ICON[order.type as keyof typeof TYPE_ICON] ?? ShoppingBag;
  const extra = order.items.length - ITEMS_SHOWN;
  const inKitchen = order.status === 'accepted' || order.status === 'preparing';

  return (
    <article
      aria-label={code}
      data-status={order.status}
      className={cx(
        'flex cursor-pointer flex-col gap-2 rounded-card border border-line p-3 transition-shadow hover:shadow-md',
        // Greyed: not the store's work until it is paid
        order.awaits_payment ? 'bg-surface-2' : 'bg-surface',
        order.status === 'new' && !order.awaits_payment && 'border-l-4 border-l-warning',
      )}
      onClick={onOpen}
    >
      <div className="flex items-center justify-between gap-2">
        <button
          type="button"
          className="min-h-11 rounded-control text-left text-headline font-bold text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
          aria-label={t('board_open', { code })}
          onClick={(event) => {
            event.stopPropagation();
            onOpen();
          }}
        >
          {code}
        </button>
        {order.awaits_payment && (
          <span className="inline-flex items-center gap-1 rounded-full bg-surface px-2 py-1 text-caption font-bold text-fg-muted" data-testid="awaits-payment">
            <Clock aria-hidden="true" className="size-3.5" />
            {t('board_awaitsPayment')}
          </span>
        )}
        {waiting && (
          <span
            className={cx('inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-1 text-caption font-bold', WAIT_CLASS[waiting.tone])}
            title={t('board_waiting', { time: t('board_waitingShort', { n: waiting.minutes }) })}
            data-tone={waiting.tone}
          >
            <Clock aria-hidden="true" className="size-3.5" />
            {waiting.minutes < 1 ? t('board_justNow') : t('board_waitingShort', { n: waiting.minutes })}
          </span>
        )}
      </div>

      <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-footnote text-fg-muted">
        <span className="inline-flex items-center gap-1 text-fg">
          <TypeIcon aria-hidden="true" className="size-4" />
          {orderTypeLabel(language, order.type)}
        </span>
        <span aria-hidden="true">·</span>
        <span>{channelLabel(t, order.channel)}</span>
        {order.table_ref && (
          <>
            <span aria-hidden="true">·</span>
            <span>{t('board_table', { table: order.table_ref })}</span>
          </>
        )}
      </p>

      {later && (
        <p className="flex flex-wrap items-center gap-x-1.5 rounded-control bg-info-soft px-2 py-1 text-footnote font-bold text-info-soft-fg" data-testid="pickup-for-later">
          <CalendarClock aria-hidden="true" className="size-4" />
          {later.forTime}
          {later.cook && <span className="font-normal">{later.cook}</span>}
        </p>
      )}

      {(order.customer?.name || (showBranch && order.branch_name)) && (
        <div className="text-footnote text-fg">
          {order.customer?.name && <p className="truncate">{order.customer.name}</p>}
          {/* Whose order it is has to be read whole */}
          {showBranch && order.branch_name && <p className="text-fg-muted [overflow-wrap:anywhere]">{order.branch_name}</p>}
        </div>
      )}

      <ul className="flex flex-col gap-0.5 text-footnote text-fg">
        {order.items.slice(0, ITEMS_SHOWN).map((item) => (
          <li key={item.id} className="flex justify-between gap-2">
            <span className="line-clamp-2 min-w-0 [overflow-wrap:anywhere]">
              {item.product_name}
              {item.variant_name ? ` (${item.variant_name})` : ''}
            </span>
            <span className="shrink-0 font-medium">{item.quantity_label}</span>
          </li>
        ))}
        {extra > 0 && <li className="text-fg-muted">{t('board_itemsMore', { n: extra })}</li>}
      </ul>

      {inKitchen && (
        // The column holds both the accepted and the started ones: the card says which this one is
        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-caption font-medium text-fg-muted">
          <StatusBadge status={order.status} label={statusLabel(language, order.status, order.type)} />
          {order.items_total > 0 && <span>{t('board_kitchenProgress', { ready: order.items_ready, total: order.items_total })}</span>}
        </p>
      )}
      {fleet ? (
        <p className={cx('text-caption [overflow-wrap:anywhere]', order.fleet?.state === 'yours' ? 'font-bold text-warning-soft-fg' : 'text-fg-muted')}>{fleet}</p>
      ) : (
        order.courier?.name && <p className="text-caption text-fg-muted">{t('board_courier', { name: order.courier.name })}</p>
      )}

      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="font-bold text-fg">{formatMoney(order.total_price, language)}</span>
        {(order.status === 'canceled' || order.status === 'rejected' || order.status === 'refunded' || order.status === 'delivered') && (
          <StatusBadge status={order.status} label={statusLabel(language, order.status, order.type)} />
        )}
      </div>

      {isTillUnpaid(order) && (
        <p role="note" className="rounded-control bg-warning-soft px-2 py-1 text-footnote font-bold text-warning-soft-fg">
          {t('board_tillUnpaid')}
        </p>
      )}

      {seen && <SeenAlertStrip seen={seen} onSee={() => onSee(seen)} />}

      {steps.map((step) => (
        <Button
          key={step.id}
          variant={actionVariant(step, quiet)}
          loading={busyAction === step.id}
          disabled={busyAction !== null && busyAction !== step.id}
          onClick={(event) => {
            event.stopPropagation();
            onAction(step);
          }}
        >
          {actionLabel(step.id, language)}
        </Button>
      ))}
    </article>
  );
}
