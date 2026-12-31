import { useState, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import { ClipboardList, Clock, MapPin, Navigation, Phone, StickyNote } from 'lucide-react';
import {
  actionLabel,
  courierCancelActions,
  deliveryCodeProblem,
  dispatchErrorText,
  getOrderActions,
  getStageDurations,
  isCashBusy,
  isPosOrderRefusal,
  localize,
  orderTypeLabel,
  paymentMethodLabel,
  pickupForLaterWords,
  stageRows,
  staffText,
  statusLabel,
  takenByAnother,
  useBoardAction,
  useStaffOrder,
  isTillUnpaid,
  type DeliveryCodeProblem,
  type OrderAction,
  type StaffOrderDetail as StaffOrderDetailData,
  fleetLine,
} from '@rizqim/staff';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { useRealtimeStore } from '../store/realtimeStore';
import { hapticFeedback } from '../lib/telegram';
import { notificationOccurred } from '../lib/twa';
import { showAlert } from '../lib/dialogs';
import { useDeliveryOfOrder } from '../hooks/useDeliveryOfOrder';
import { useKeptCash } from '../hooks/useKeptCash';
import { useMainButton } from '../hooks/useMainButton';
import { useNow } from '../hooks/useNow';
import { useSeenOrders } from '../hooks/useSeenOrders';
import { useStaffText } from '../hooks/useStaffText';
import { Button, Card, CardSkeletons, EmptyState, InlineError, PageHeader, Section, StatusBadge, cx } from '../components/ui';
import { Pill } from '../components/staff/Pill';
import { OrderLines } from '../components/staff/OrderLines';
import { CancelCourierWarning } from '../components/staff/CancelCourierWarning';
import { CashLimitDialog, type CashLimitCase } from '../components/staff/CashLimitDialog';
import { DeliveryCodeDialog } from '../components/staff/DeliveryCodeDialog';
import { DeliveryDecisions } from '../components/staff/DeliveryDecisions';
import { OrderCourierCash } from '../components/staff/OrderCourierCash';
import { PickupForLater } from '../components/staff/PickupForLater';
import { SeenAlertStrip } from '../components/staff/SeenAlertStrip';
import { CHANNEL_LABELS, ORDER_TEXT } from '../components/staff/orderText';
import { StaffCancelDialog } from '../components/CancelDialogs';
import { getApiErrorMessage, getApiErrorStatus, getApiFieldError, logApiError } from '../lib/apiError';
import { getPollInterval, POLL_INTERVAL_MS, pollingQueryOptions } from '../lib/polling';
import { toAmount } from '../lib/money';
import { formatDateTime, formatKm, formatMoney, formatOrderCode, formatTime } from '../lib/format';
import { cleanAddress, mapRouteUrl, openExternalLink } from '../lib/openMap';
import { formatWaiting, isWaiting, kitchenProgress, toOrderRef, waitingMinutes, waitingTone } from '../lib/staffOrders';
import { getStaffCancelReasonLabel } from '../lib/cancelReasons';

function Row({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex items-baseline justify-between gap-3 text-body">
      <dt className="text-fg-muted">{label}</dt>
      <dd className="text-right font-medium text-fg">{children}</dd>
    </div>
  );
}

// The step the main button takes: the next one that needs neither a courier nor a reason (those are chosen on the list)
function primaryAction(order: StaffOrderDetailData): OrderAction | null {
  return getOrderActions(toOrderRef(order), 'manager').find((action) => !action.needsCourier && !action.needsReason && !action.destructive) ?? null;
}

function OrderDetailBody({ order, updatedAt }: { order: StaffOrderDetailData; updatedAt: number }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(ORDER_TEXT);
  const now = useNow();
  const code = formatOrderCode(order);
  const fleet = fleetLine(order.fleet, language);
  const money = (value: string | number | null | undefined) => formatMoney(toAmount(value), language);

  const { on: courierApp, sees, delivery, permissions, failed: deliveryFailed } = useDeliveryOfOrder(order);
  const seenOrders = useSeenOrders([order], updatedAt);
  const seen = seenOrders.of(order);
  // Phase 7 (K1): the person is the order's courier themselves, and the customer has a code
  const [codeProblem, setCodeProblem] = useState<DeliveryCodeProblem | null>(null);
  // Phase 7 (K2): the pickup was refused until the courier pays in
  const { limitOf, reread } = useKeptCash();
  const [cashLimit, setCashLimit] = useState<CashLimitCase | null>(null);
  // The cancel of an order that is with a courier; null: not asked
  const [cancelling, setCancelling] = useState<{ error: string | null } | null>(null);

  const viewerId = useAuthStore((state) => state.user?.id);
  const board = useBoardAction({
    onMutate: () => hapticFeedback('medium'),
    onSuccess: (data, { action: sent }) => {
      const taken = takenByAnother(sent, data, viewerId);
      notificationOccurred(taken ? 'warning' : 'success');
      if (taken) void showAlert(taken);
      reread();
      if (sent.to !== 'canceled') return;
      setCancelling(null);
      if (sees) void delivery.refetch();
    },
    onError: (err, { action: sent }) => {
      logApiError('Failed to update status:', err);
      notificationOccurred('error');
      const problem = deliveryCodeProblem(err);
      if (problem) return setCodeProblem(delivery.data?.code_attempts_left === 0 ? { kind: 'locked' } : problem);
      const limit = limitOf(err);
      if (limit) return setCashLimit({ order, limit });
      const message = isCashBusy(err) ? dispatchErrorText(err, language) : isPosOrderRefusal(err) ? staffText('posOrderRefused', language) : (getApiFieldError(err, 'reason') ?? getApiErrorMessage(err));
      if (sent.to === 'canceled') return setCancelling({ error: message || staffText('cancelFailed', language) });
      void showAlert(message || staffText('statusUpdateFailed', language));
    },
  });

  // Once the delivery failed, both what comes next and the cancel are decisions about it (DeliveryDecisions)
  const action = deliveryFailed ? null : primaryAction(order);
  const [cancel] = deliveryFailed ? [] : courierCancelActions(order, permissions, courierApp);
  // The one next step of the order on Telegram's main button (the fallback button elsewhere)
  useMainButton({
    hostButton: true,
    text: action ? actionLabel(action.id, language) : '',
    onClick: () => {
      if (action) board.mutate({ uuid: order.uuid, action });
    },
    progress: board.isPending,
    settle: true, // a step of an order is not taken back
    visible: action !== null,
  });

  const minutes = waitingMinutes(order, now);
  const progress = kitchenProgress(order);
  const later = pickupForLaterWords(order, language, now);
  const address = cleanAddress(order.delivery?.address, staffText('gpsLocation', language));
  const mapUrl = mapRouteUrl(order.delivery?.latitude, order.delivery?.longitude);
  const phone = order.customer?.phone;
  const timings = getStageDurations({ status_histories: order.status_history.map((entry) => ({ status: entry.status, created_at: entry.created_at })) } as never);
  const stages = timings ? stageRows(timings, language) : [];
  const channel = CHANNEL_LABELS[order.channel];
  const table = [order.hall_ref ? tx('hall', { hall: order.hall_ref }) : '', order.table_ref ? tx('table', { table: order.table_ref }) : ''].filter(Boolean).join(' · ');
  const moments: Array<[string, string | null]> = [
    [tx('createdAt'), order.created_at],
    [tx('acceptedAt'), order.accepted_at],
    [tx('preparingAt'), order.preparing_at],
    [tx('readyAt'), order.ready_at],
    [tx('closedAt'), order.closed_at],
  ];

  return (
    <div className="flex flex-col gap-4 px-4 pt-2 animate-fade-in">
      <PageHeader title={tx('orderTitle', { code })} subtitle={order.branch_name ?? undefined} back />

      <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2">
          {order.awaits_payment ? <Pill icon={Clock}>{tx('awaitsPayment')}</Pill> : <StatusBadge status={order.status} audience="staff" orderType={order.type} />}
          <span className="text-footnote text-fg-muted">
            {orderTypeLabel(order.type, language)}
            {table && ` · ${table}`}
            {order.guests_count ? ` · ${tx('guests', { n: order.guests_count })}` : ''}
          </span>
          {minutes !== null && isWaiting(order) && (
            <Pill tone={waitingTone(minutes, order.status)} icon={Clock} className="ml-auto">
              {tx('waiting', { time: formatWaiting(minutes, language) })}
            </Pill>
          )}
        </div>
        {later && <PickupForLater words={later} />}
        {progress && (
          <p className="text-footnote text-fg-muted">{tx('kitchenProgress', { ready: progress.ready, total: progress.total })}</p>
        )}
        {order.cancel_reason && (
          <div className="flex flex-col gap-0.5 rounded-control bg-danger-soft px-3 py-2 text-footnote text-danger-soft-fg">
            <span className="font-bold">{getStaffCancelReasonLabel(order.cancel_reason, language)}</span>
            {order.cancel_note && <span>"{order.cancel_note}"</span>}
          </div>
        )}
        {order.notes && (
          <p className="flex items-start gap-1.5 rounded-control bg-warning-soft px-2.5 py-2 text-body text-warning-soft-fg">
            <StickyNote aria-hidden="true" className="mt-1 size-4 shrink-0" />
            <span className="min-w-0">
              <span className="sr-only">{tx('note')}: </span>
              {order.notes}
            </span>
          </p>
        )}
      </Card>

      {seen && <SeenAlertStrip seen={seen} onSee={({ alert }) => void seenOrders.see(alert)} />}

      <DeliveryDecisions order={order} />

      {order.customer ? (
        <Section title={tx('customer')}>
          <Card className="flex flex-col gap-3">
            <div className="flex items-center gap-3">
              <div className="min-w-0 flex-1">
                <p className="truncate text-body font-bold text-fg">{order.customer.name}</p>
                <p className="truncate text-footnote text-fg-muted">{phone || staffText('noPhone', language)}</p>
              </div>
              {phone && (
                <a
                  href={`tel:${phone}`}
                  aria-label={`${tx('call')}: ${order.customer.name ?? phone}`}
                  onClick={() => hapticFeedback('light')}
                  className="inline-flex size-11 shrink-0 items-center justify-center rounded-full bg-brand-soft text-brand-soft-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                  <Phone aria-hidden="true" className="size-5" />
                </a>
              )}
            </div>
            {order.delivery?.address && (
              <div className="flex flex-col gap-2 rounded-control bg-surface-2 p-3">
                <p className="flex items-start gap-2 text-body font-medium text-fg">
                  <MapPin aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand" />
                  <span>
                    {address}
                    {order.delivery.distance_km !== undefined && <span className="whitespace-nowrap font-normal text-fg-muted"> · {formatKm(order.delivery.distance_km)}</span>}
                  </span>
                </p>
                {order.delivery.zone_name && <p className="text-footnote text-fg-muted">{tx('zone', { zone: order.delivery.zone_name })}</p>}
                {mapUrl && (
                  <Button
                    variant="secondary"
                    icon={Navigation}
                    onClick={() => {
                      hapticFeedback('light');
                      openExternalLink(mapUrl);
                    }}
                    fullWidth
                  >
                    {tx('openMap')}
                  </Button>
                )}
              </div>
            )}
            {fleet !== null ? (
              <p className={cx('text-footnote', order.fleet?.state === 'yours' ? 'font-bold text-warning-soft-fg' : 'text-fg')}>{fleet}</p>
            ) : (
              <p className="text-footnote text-fg-muted">
                {tx('courier')}: <span className="font-bold text-fg">{order.courier ? order.courier.name || staffText('courierFallback', language) : tx('noCourier')}</span>
              </p>
            )}
          </Card>
        </Section>
      ) : (
        <p className="px-1 text-footnote text-fg-muted">{tx('hiddenForRole')}</p>
      )}

      <Section title={tx('items')}>
        <Card>
          <OrderLines items={order.items} prices formatPrice={money} />
        </Card>
      </Section>

      <Section title={tx('sums')}>
        <Card>
          <dl className="flex flex-col gap-2">
            <Row label={tx('subtotal')}>{money(order.subtotal)}</Row>
            {toAmount(order.discount) > 0 && <Row label={tx('discount')}>−{money(order.discount)}</Row>}
            {toAmount(order.delivery_price) > 0 && <Row label={tx('deliveryPrice')}>{money(order.delivery_price)}</Row>}
            {toAmount(order.service_charge_amount) > 0 && <Row label={tx('serviceCharge')}>{money(order.service_charge_amount)}</Row>}
            {toAmount(order.place_fee_amount) > 0 && <Row label={tx('placeFee')}>{money(order.place_fee_amount)}</Row>}
            {toAmount(order.packaging_amount ?? 0) > 0 && <Row label={tx('packaging')}>{money(order.packaging_amount ?? 0)}</Row>}
            <div className="flex items-baseline justify-between gap-3 border-t border-line pt-2">
              <dt className="text-headline font-bold text-fg">{tx('total')}</dt>
              <dd className="text-headline font-bold text-brand">{money(order.total_price)}</dd>
            </div>
            <Row label={tx('payment')}>
              {paymentMethodLabel(order.payment_method, language)}
              {order.payment_status === 'paid' && <span className="font-bold text-success-soft-fg">{staffText('paidSuffix', language)}</span>}
            </Row>
            {isTillUnpaid(order) && (
              <p role="note" className="rounded-control bg-warning-soft px-3 py-2 text-footnote font-bold text-warning-soft-fg">
                {staffText('tillUnpaid', language)}
              </p>
            )}
            {channel && <Row label={tx('channel')}>{localize(channel, language)}</Row>}
          </dl>
        </Card>
      </Section>

      <OrderCourierCash order={order} />

      <Section title={tx('history')}>
        <Card className="flex flex-col gap-3">
          <ol className="flex flex-col gap-1.5">
            {order.status_history.map((entry, index) => (
              <li key={`${entry.status}-${index}`} className="flex items-baseline justify-between gap-3 text-body">
                <span className="font-medium text-fg">{statusLabel(entry.status, language, order.type)}</span>
                <time dateTime={entry.created_at ?? undefined} className="text-footnote text-fg-muted">
                  {formatDateTime(entry.created_at, language)}
                </time>
              </li>
            ))}
          </ol>
          {moments.some(([, value]) => value) && (
            <dl className="flex flex-col gap-1 border-t border-line pt-3 text-footnote">
              {moments
                .filter(([, value]) => value)
                .map(([label, value]) => (
                  <div key={label} className="flex justify-between gap-3">
                    <dt className="text-fg-muted">{label}</dt>
                    <dd className="font-medium text-fg">{formatTime(value)}</dd>
                  </div>
                ))}
            </dl>
          )}
          {stages.length > 0 && (
            <div className="flex flex-col gap-1 border-t border-line pt-3 text-footnote">
              <p className="font-bold text-fg-muted">{tx('stages')}</p>
              <dl className="flex flex-col gap-1">
                {stages.map(([label, value]) => (
                  <div key={label} className="flex justify-between gap-3">
                    <dt className="text-fg-muted">{label}</dt>
                    <dd className="font-bold text-fg">{value}</dd>
                  </div>
                ))}
              </dl>
            </div>
          )}
        </Card>
      </Section>

      {cancel && (
        <Button variant="danger" fullWidth disabled={board.isPending} onClick={() => setCancelling({ error: null })}>
          {actionLabel(cancel.id, language)}
        </Button>
      )}

      {cancel && cancelling && (
        <StaffCancelDialog
          order={toOrderRef(order)}
          mode="cancel"
          isPending={board.isPending}
          error={cancelling.error}
          warning={<CancelCourierWarning order={order} delivery={delivery.data ?? undefined} />}
          onClose={() => setCancelling(null)}
          onConfirm={({ reason, note }) => {
            setCancelling({ error: null });
            board.mutate({ uuid: order.uuid, action: cancel, reason, note });
          }}
        />
      )}

      {cashLimit && <CashLimitDialog {...cashLimit} onClose={() => setCashLimit(null)} onDone={() => setCashLimit(null)} />}
      {codeProblem && <DeliveryCodeDialog order={order} problem={codeProblem} onClose={() => setCodeProblem(null)} />}
    </div>
  );
}

// The order of GET /staff/orders/{uuid}: every line with its modifiers, weight and kitchen state, the notes, the sums, the
// times and the history. Kept fresh by the same polling and socket events as the list.
export default function StaffOrderDetail() {
  const { uuid } = useParams();
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(ORDER_TEXT);
  const realtimeConnected = useRealtimeStore((state) => state.connected);
  const pollMs = POLL_INTERVAL_MS.managerOrders;
  const { data: order, isLoading, error, refetch, isRefetching, dataUpdatedAt } = useStaffOrder(uuid, {
    ...pollingQueryOptions(getPollInterval(pollMs, realtimeConnected)),
    staleTime: pollMs,
    // An order that is not there (another branch's, deleted) will not appear by asking again
    retry: (failures, err) => getApiErrorStatus(err) !== 404 && failures < 2,
  });

  if (!order && isLoading) {
    return (
      <div className="flex flex-col gap-3 px-4 pt-2">
        <PageHeader title={staffText('orderWord', language)} back />
        <CardSkeletons count={3} lines={3} label={staffText('loading', language)} />
      </div>
    );
  }
  if (!order) {
    return (
      <div className="flex flex-col gap-3 px-4 pt-2">
        <PageHeader title={staffText('orderWord', language)} back />
        {getApiErrorStatus(error) === 404 ? (
          <EmptyState icon={ClipboardList} title={tx('notFound')} text={tx('notFoundText')} />
        ) : (
          <InlineError onRetry={() => void refetch()} retrying={isRefetching} />
        )}
      </div>
    );
  }
  return <OrderDetailBody order={order} updatedAt={dataUpdatedAt} />;
}
