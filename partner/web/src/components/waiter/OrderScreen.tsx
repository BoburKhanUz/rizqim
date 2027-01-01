'use client';

import { useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { ArrowLeft } from 'lucide-react';
import {
  canEditPosOrder,
  forgetPosAttempts,
  isFinishedStatus,
  isServablePosItem,
  isUnsentPosItem,
  posProblemOf,
  useMarkPosItemServed,
  usePosOrder,
  useRemoveUnsentPosItem,
  useRequestPosBill,
  useSendPosItems,
  useSetPosGuests,
  useStaffApi,
  type PosOrder,
  type PosOrderItem,
} from '@rizqim/staff';
import { Button, buttonClasses, Dialog, formatMoney, IconButton, InlineError, Pill, Spinner, type PillTone } from '@rizqim/ui';
import { useI18n, useT } from '../I18nProvider';
import { BillView } from './BillView';
import { MenuPanel, type CartLine } from './MenuPanel';
import { ActionNotice, AskDialog, Stepper, untabledName } from './parts';
import { useWaiterAction } from './useWaiterAction';
import { isLostRead, OfflineBanner, useWaiter } from './WaiterShell';

type Ask = { kind: 'leave' } | { kind: 'bill' } | { kind: 'remove'; item: PosOrderItem } | null;

export function OrderScreen({ uuid }: { uuid: string }) {
  const t = useT();
  const { online, pollMs } = useWaiter();
  const api = useStaffApi();
  const query = usePosOrder(uuid, { refetchInterval: pollMs });
  // Leaving the order: what was not answered is dropped (the person was told to check the order)
  useEffect(() => () => forgetPosAttempts(api, uuid), [api, uuid]);
  const offline = !online || (query.isError && isLostRead(query.error));

  if (!query.data) {
    return (
      <>
        <OfflineBanner show={offline} />
        <BackLink />
        {query.isError ? (
          <InlineError title={t('loadErrorTitle')} message={posProblemOf(query.error).message} retryLabel={t('waiter_retry')} onRetry={() => void query.refetch()} />
        ) : (
          online && <Spinner />
        )}
      </>
    );
  }
  return <Order order={query.data} offline={offline} />;
}

function BackLink() {
  const t = useT();
  return (
    <Link href="/waiter" className={buttonClasses({ variant: 'ghost', className: 'self-start' })}>
      <ArrowLeft aria-hidden="true" className="size-4" />
      {t('waiter_back')}
    </Link>
  );
}

function Order({ order, offline }: { order: PosOrder; offline: boolean }) {
  const t = useT();
  const router = useRouter();
  const { user } = useWaiter();
  const action = useWaiterAction(order.uuid);
  const send = useSendPosItems();
  const serve = useMarkPosItemServed();
  const remove = useRemoveUnsentPosItem();
  const setGuests = useSetPosGuests();
  const requestBill = useRequestPosBill();
  const [view, setView] = useState<'order' | 'menu' | 'bill'>('order');
  const [cart, setCart] = useState<CartLine[]>([]);
  const [ask, setAsk] = useState<Ask>(null);
  const [guests, setGuestsDraft] = useState<number | null>(null);
  // The newest order the screen has: a retried loop must not hold an old one
  const latest = useRef(order);
  useEffect(() => {
    latest.current = order;
  }, [order]);

  const finished = isFinishedStatus(order.status);
  const own = canEditPosOrder(order, user);
  const editable = own && !finished;
  // No button works offline or while an action is on its way or unresolved
  const disabled = offline || action.locked;

  const unsent = order.items.filter(isUnsentPosItem);
  const toSend = unsent.filter((item) => item.fire_mode !== 'hold');
  const servable = order.items.filter(isServablePosItem);
  const readyCount = order.items.filter((item) => item.kitchen_status === 'ready').length;

  const sendNow = () => {
    const change = { uuid: order.uuid, version: order.version };
    void action.run(async () => void (await send.mutateAsync(change)));
  };
  const sendHeld = (item: PosOrderItem) => {
    const change = { uuid: order.uuid, version: order.version, itemIds: [item.id] };
    void action.run(async () => void (await send.mutateAsync(change)));
  };
  const serveItems = (ids: number[]) => {
    // One line after another, each answer carrying the next version. The line whose answer was lost is kept, so
    // "Qayta urinish" repeats that very request and then goes on with the rest.
    let next = 0;
    let current = order;
    let lost: { uuid: string; version: number; itemId: number } | null = null;
    void action.run(async () => {
      for (; next < ids.length; next += 1) {
        const change = lost ?? { uuid: order.uuid, version: Math.max(current.version, latest.current.version), itemId: ids[next] as number };
        lost = change;
        try {
          current = await serve.mutateAsync(change);
        } catch (error) {
          if (!posProblemOf(error).retrySame) lost = null;
          throw error;
        }
        lost = null;
      }
    });
  };

  const back = () => {
    if (action.locked) setAsk({ kind: 'leave' });
    else router.push('/waiter');
  };

  if (view === 'menu' && editable) {
    return (
      <>
        <OfflineBanner show={offline} />
        <MenuPanel order={order} cart={cart} setCart={setCart} action={action} offline={offline} onDone={() => setView('order')} />
      </>
    );
  }

  return (
    <>
      <OfflineBanner show={offline} />
      <div className="flex items-center gap-2">
        <IconButton icon={ArrowLeft} label={t('waiter_back')} onClick={back} />
        <div className="min-w-0 flex-1">
          <h1 className="truncate text-title font-bold text-fg">{order.table?.name ?? order.table_label ?? untabledName(t, order.queue?.number, order.short_code)}</h1>
          <p className="truncate text-footnote text-fg-muted">
            {[order.hall?.name, order.waiter?.name && t('waiter_waiterName', { name: order.waiter.name })].filter(Boolean).join(' · ')}
          </p>
        </div>
        <Button variant="secondary" disabled={!editable || disabled} onClick={() => setGuestsDraft(order.guests_count ?? 1)}>
          {t('waiter_guestsN', { n: order.guests_count ?? 0 })}
        </Button>
      </div>

      {!own && <p className="rounded-control bg-warning-soft p-3 text-footnote font-bold text-warning-soft-fg">{t('waiter_readOnlyForeign', { name: order.waiter?.name ?? '' })}</p>}
      {finished && <p className="rounded-control bg-surface-2 p-3 text-footnote font-bold text-fg-muted">{t('waiter_readOnlyClosed')}</p>}
      <ActionNotice failure={action.failure} busy={action.busy} />

      {editable && servable.length > 0 && (
        <div className="flex flex-col gap-2 rounded-card bg-success-soft p-3 text-success-soft-fg">
          {readyCount > 0 && <p className="text-footnote font-bold">{t('waiter_readyN', { n: readyCount })}</p>}
          <Button variant="success" disabled={disabled} onClick={() => serveItems(servable.map((item) => item.id))}>
            {t('waiter_servedAll', { n: servable.length })}
          </Button>
        </div>
      )}

      {order.items.length === 0 ? (
        <p className="text-footnote text-fg-muted">{t('waiter_noLines')}</p>
      ) : (
        <ul className="flex flex-col gap-2">
          {order.items.map((item) => (
            <Line key={item.id} item={item}>
              {editable && isServablePosItem(item) && (
                <Button variant="success" disabled={disabled} onClick={() => serveItems([item.id])} aria-label={`${t('waiter_served')}: ${item.product_name}`}>
                  {t('waiter_served')}
                </Button>
              )}
              {editable && isUnsentPosItem(item) && item.fire_mode === 'hold' && (
                <Button disabled={disabled} onClick={() => sendHeld(item)} aria-label={`${t('waiter_sendLine')}: ${item.product_name}`}>
                  {t('waiter_sendLine')}
                </Button>
              )}
              {editable && isUnsentPosItem(item) && (
                <Button variant="ghost" disabled={disabled} onClick={() => setAsk({ kind: 'remove', item })} aria-label={`${t('waiter_remove')}: ${item.product_name}`}>
                  {t('waiter_remove')}
                </Button>
              )}
            </Line>
          ))}
        </ul>
      )}

      <Charges order={order} />
      <Button variant="ghost" onClick={() => setView('bill')}>
        {t('waiter_viewBill')}
      </Button>

      {editable && (
        <div className="sticky bottom-0 z-10 -mx-3 mt-auto flex flex-col gap-2 border-t border-line bg-surface p-3">
          {toSend.length > 0 && (
            <Button size="lg" disabled={disabled} onClick={sendNow} fullWidth>
              {t('waiter_sendN', { n: toSend.length })}
            </Button>
          )}
          <div className="flex gap-2 [&>*]:flex-1">
            {/* With nothing to send this is the next step of the order */}
            <Button variant={toSend.length > 0 ? 'secondary' : 'primary'} disabled={disabled} onClick={() => setView('menu')}>
              {t('waiter_addItems')}
              {cart.length > 0 ? ` (${cart.length})` : ''}
            </Button>
            <Button variant="secondary" disabled={disabled || order.bill_requested_at !== null || order.items.length === 0} onClick={() => setAsk({ kind: 'bill' })}>
              {order.bill_requested_at !== null ? t('waiter_billRequested') : t('waiter_requestBill')}
            </Button>
          </div>
        </div>
      )}

      {view === 'bill' && <BillView order={order} onClose={() => setView('order')} />}

      {guests !== null && (
        <Dialog
          open
          title={t('waiter_guests')}
          closeLabel={t('waiter_close')}
          onClose={() => setGuestsDraft(null)}
          footer={
            <Button
              disabled={disabled}
              onClick={() => {
                const change = { uuid: order.uuid, version: order.version, guestsCount: guests };
                setGuestsDraft(null);
                void action.run(async () => void (await setGuests.mutateAsync(change)));
              }}
            >
              {t('waiter_save')}
            </Button>
          }
        >
          <div className="flex justify-center">
            <Stepper label={t('waiter_guests')} value={String(guests)} onDown={() => setGuestsDraft(guests - 1)} onUp={() => setGuestsDraft(guests + 1)} downDisabled={guests <= 1} upDisabled={guests >= 99} />
          </div>
        </Dialog>
      )}
      {ask?.kind === 'bill' && (
        <AskDialog
          title={t('waiter_requestBill')}
          text={t('waiter_requestBillText')}
          confirmLabel={t('waiter_ask')}
          cancelLabel={t('waiter_cancel')}
          onClose={() => setAsk(null)}
          onConfirm={() => {
            const change = { uuid: order.uuid, version: order.version };
            setAsk(null);
            void action.run(async () => void (await requestBill.mutateAsync(change)));
          }}
        />
      )}
      {ask?.kind === 'remove' && (
        <AskDialog
          title={t('waiter_removeTitle')}
          text={`${ask.item.product_name} · ${ask.item.quantity_label}`}
          confirmLabel={t('waiter_remove')}
          cancelLabel={t('waiter_cancel')}
          onClose={() => setAsk(null)}
          onConfirm={() => {
            const change = { uuid: order.uuid, version: order.version, itemId: ask.item.id };
            setAsk(null);
            void action.run(async () => void (await remove.mutateAsync(change)));
          }}
        />
      )}
      {ask?.kind === 'leave' && (
        <AskDialog
          title={t('waiter_leaveTitle')}
          text={t('waiter_leaveText')}
          confirmLabel={t('waiter_leave')}
          cancelLabel={t('waiter_stay')}
          onClose={() => setAsk(null)}
          onConfirm={() => router.push('/waiter')}
        />
      )}
    </>
  );
}

const LINE_TONE: Record<string, PillTone> = { pending: 'warning', hold: 'neutral', sent: 'info', ready: 'success', served: 'neutral', void: 'danger' };

function Line({ item, children }: { item: PosOrderItem; children: React.ReactNode }) {
  const t = useT();
  const { language } = useI18n();
  const state = item.kitchen_status === 'pending' && item.fire_mode === 'hold' ? 'hold' : item.kitchen_status;
  const labels: Record<string, string> = {
    pending: t('waiter_line_pending'),
    hold: t('waiter_line_hold'),
    sent: t('waiter_line_sent'),
    ready: t('waiter_line_ready'),
    served: t('waiter_line_served'),
    void: t('waiter_line_void'),
  };
  return (
    <li className="flex flex-col gap-2 rounded-card border border-line bg-surface p-3">
      <div className="flex items-start justify-between gap-2">
        <div className={item.kitchen_status === 'void' ? 'min-w-0 line-through opacity-60' : 'min-w-0'}>
          <p className="text-body font-bold text-fg">
            {item.product_name}
            {item.variant_name ? ` (${item.variant_name})` : ''}
          </p>
          <p className="text-footnote text-fg-muted">
            {item.quantity_label} · {formatMoney(item.total_price, language)}
          </p>
          {item.modifiers.length > 0 && (
            <p className="text-footnote text-fg-muted">{item.modifiers.map((m) => (m.quantity > 1 ? `${m.name} ×${m.quantity}` : m.name)).join(', ')}</p>
          )}
          {item.note && <p className="text-footnote italic text-fg-muted">{item.note}</p>}
          {item.void_reason && <p className="text-footnote">{t('waiter_voidReason', { reason: item.void_reason })}</p>}
        </div>
        <Pill tone={LINE_TONE[state] ?? 'neutral'}>{labels[state] ?? state}</Pill>
      </div>
      <div className="flex flex-wrap justify-end gap-2 empty:hidden">{children}</div>
    </li>
  );
}

// The server's totals, shown as it sent them: the phone adds nothing up
function Charges({ order }: { order: PosOrder }) {
  const t = useT();
  const { language } = useI18n();
  const c = order.charges;
  const rows: Array<[string, string]> = [
    [t('waiter_subtotal'), c.items_subtotal],
    [t('waiter_discount'), c.discount],
    [t('waiter_serviceCharge'), c.service_charge_amount],
    [t('waiter_placeFee'), c.place_fee_amount],
    [t('waiter_roomFee'), c.room_fee_amount],
    [t('waiter_minSpendTopup'), c.min_spend_topup_amount],
    [t('waiter_packaging'), c.packaging_amount],
  ];
  return (
    <dl className="flex flex-col gap-1 rounded-card bg-surface-2 p-3 text-footnote text-fg">
      {rows
        .filter(([, amount]) => Number(amount) !== 0)
        .map(([label, amount]) => (
          <div key={label} className="flex justify-between gap-2">
            <dt>{label}</dt>
            <dd>{formatMoney(amount, language)}</dd>
          </div>
        ))}
      <div className="flex justify-between gap-2 text-headline font-bold">
        <dt>{t('waiter_total')}</dt>
        <dd>{formatMoney(c.total, language)}</dd>
      </div>
      {c.service_charge_notice && <p className="text-fg-muted">{c.service_charge_notice}</p>}
    </dl>
  );
}
