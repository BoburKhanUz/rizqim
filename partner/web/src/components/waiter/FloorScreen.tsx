'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { Armchair } from 'lucide-react';
import { forgetPosAttempts, posFloorTabs, useOpenPosOrder, usePosFloor, useStaffApi, type PosFloor, type PosFloorOrder, type PosFloorPlace } from '@rizqim/staff';
import { Button, Dialog, EmptyState, formatMoney, formatTime, InlineError, Pill, Spinner, Tabs, type PillTone } from '@rizqim/ui';
import { isMessageKey } from '@/i18n';
import { useI18n, useT } from '../I18nProvider';
import { ActionNotice, Stepper, untabledName } from './parts';
import { useWaiterAction } from './useWaiterAction';
import { isLostRead, OfflineBanner, useWaiter } from './WaiterShell';

type Tab = 'mine' | 'all' | 'free';

const STATUS_TONE: Record<string, PillTone> = { free: 'success', occupied: 'info', bill_printed: 'warning', overdue: 'danger', reserved_soon: 'warning' };

// "Mening stollarim": the places of the branch with their open orders
export function FloorScreen() {
  const t = useT();
  const { user, online, pollMs } = useWaiter();
  const floor = usePosFloor(undefined, { refetchInterval: pollMs });
  const [tab, setTab] = useState<Tab>('mine');
  const [opening, setOpening] = useState<PosFloorPlace | null>(null);
  const offline = !online || (floor.isError && isLostRead(floor.error));

  if (!floor.data) {
    return (
      <>
        <OfflineBanner show={offline} />
        {floor.isError ? (
          <InlineError title={t('loadErrorTitle')} message={t('networkError')} retryLabel={t('waiter_retry')} onRetry={() => void floor.refetch()} />
        ) : (
          online && <Spinner />
        )}
      </>
    );
  }

  const tabs = posFloorTabs(floor.data, user.id);
  const places = tabs[tab];
  const untabled = floor.data.untabled_orders.filter((order) => tab === 'all' || (tab === 'mine' && order.waiter?.id === user.id));
  const emptyText = tab === 'mine' ? t('waiter_emptyMine') : tab === 'free' ? t('waiter_emptyFree') : t('waiter_emptyAll');
  return (
    <>
      <OfflineBanner show={offline} />
      <h1 className="text-title font-bold text-fg">{t('waiter_title')}</h1>
      <Tabs
        idPrefix="waiter"
        label={t('waiter_tabs')}
        value={tab}
        onChange={setTab}
        tabs={[
          { id: 'mine', label: t('waiter_tabMine', { n: tabs.mine.length }) },
          { id: 'all', label: t('waiter_tabAll', { n: tabs.all.length }) },
          { id: 'free', label: t('waiter_tabFree', { n: tabs.free.length }) },
        ]}
      />
      <div role="tabpanel" id={`waiter-panel-${tab}`} aria-labelledby={`waiter-tab-${tab}`} className="flex flex-col gap-4">
        {places.length === 0 && untabled.length === 0 && <EmptyState icon={Armchair} title={emptyText} />}
        {halls(floor.data, places).map((hall) => (
          <section key={hall.id} aria-label={hall.name} className="flex flex-col gap-2">
            <h2 className="text-footnote font-bold text-fg-muted">{hall.name}</h2>
            <ul className="grid grid-cols-1 items-start gap-2 md:grid-cols-2">
              {hall.places.map((place) => (
                <PlaceCard key={place.table.id} place={place} disabled={offline} onOpen={() => setOpening(place)} />
              ))}
            </ul>
          </section>
        ))}
        {untabled.length > 0 && (
          <section aria-label={t('waiter_untabled')} className="flex flex-col gap-2">
            <h2 className="text-footnote font-bold text-fg-muted">{t('waiter_untabled')}</h2>
            {untabled.map((order) => (
              <OrderLink key={order.uuid} order={order} name={untabledName(t, order.queue_number, order.short_code)} />
            ))}
          </section>
        )}
      </div>
      {opening && <OpenDialog place={opening} offline={offline} onClose={() => setOpening(null)} />}
    </>
  );
}

function halls(floor: PosFloor, places: PosFloorPlace[]) {
  return floor.halls
    .map((hall) => ({ id: hall.id, name: hall.name, places: places.filter((place) => place.hall.id === hall.id) }))
    .filter((hall) => hall.places.length > 0);
}

function PlaceCard({ place, disabled, onOpen }: { place: PosFloorPlace; disabled: boolean; onOpen: () => void }) {
  const t = useT();
  const { table } = place;
  const state = table.service_state === 'cleaning' ? 'cleaning' : table.status;
  const key = `waiter_status_${state}`;
  const label = isMessageKey(key) ? t(key) : state;
  const free = table.orders.length === 0;
  return (
    <li className="flex flex-col gap-2 rounded-card border border-line bg-surface p-3">
      <div className="flex items-center gap-2">
        <h3 className="min-w-0 flex-1 truncate text-headline font-bold text-fg">{table.name}</h3>
        <Pill tone={STATUS_TONE[state] ?? 'neutral'}>{label}</Pill>
      </div>
      {table.reservation && <p className="text-footnote text-fg-muted">{t('waiter_reservation', { time: formatTime(table.reservation.starts_at) })}</p>}
      {table.orders.map((order) => (
        <OrderLink key={order.uuid} order={order} name={table.name} />
      ))}
      {free ? (
        <Button variant="secondary" disabled={disabled} onClick={onOpen} fullWidth aria-label={`${t('waiter_open')}: ${table.name}`}>
          {t('waiter_open')}
        </Button>
      ) : (
        // A table or a tapchan may hold several orders; a room holds one
        table.kind !== 'room' && (
          <Button variant="ghost" disabled={disabled} onClick={onOpen}>
            {t('waiter_newOrderHere')}
          </Button>
        )
      )}
    </li>
  );
}

function OrderLink({ order, name }: { order: PosFloorOrder; name: string }) {
  const t = useT();
  const { language } = useI18n();
  return (
    <Link
      href={`/waiter/order/${order.uuid}`}
      className="flex min-h-11 flex-col gap-1 rounded-control bg-surface-2 p-3 text-footnote text-fg focus-visible:outline-2 focus-visible:outline-brand"
    >
      <span className="flex justify-between gap-2 font-bold">
        <span>
          {name}
          {order.waiter?.name ? ` · ${order.waiter.name}` : ''}
        </span>
        <span>{formatMoney(order.total_price, language)}</span>
      </span>
      <span className="text-fg-muted">
        {order.guests_count !== null && `${t('waiter_guestsN', { n: order.guests_count })} · `}
        {t('waiter_minutes', { n: order.open_minutes })}
      </span>
      {order.ready_count > 0 && <span className="font-bold text-success-soft-fg">{t('waiter_readyN', { n: order.ready_count })}</span>}
      {order.unsent_count > 0 && <span className="font-bold text-warning-soft-fg">{t('waiter_unsentN', { n: order.unsent_count })}</span>}
      {order.bill_requested && !order.bill_printed && <span className="font-bold">{t('waiter_billRequestedBadge')}</span>}
    </Link>
  );
}

function OpenDialog({ place, offline, onClose }: { place: PosFloorPlace; offline: boolean; onClose: () => void }) {
  const t = useT();
  const { language } = useI18n();
  const router = useRouter();
  const api = useStaffApi();
  const [guests, setGuests] = useState(Math.min(Math.max(place.table.seats ?? 2, 1), 2));
  const open = useOpenPosOrder();
  const action = useWaiterAction();
  const submit = () => {
    const input = { tableId: place.table.id, guestsCount: guests };
    void action.run(async () => {
      const order = await open.mutateAsync(input);
      router.push(`/waiter/order/${order.uuid}`);
    });
  };
  const close = () => {
    // Given up: a later, deliberate, identical action is a new request. The floor shows whether it was opened.
    forgetPosAttempts(api);
    onClose();
  };
  return (
    <Dialog
      open
      title={t('waiter_openTitle', { place: place.table.name })}
      description={place.table.min_spend ? t('waiter_minSpend', { amount: formatMoney(place.table.min_spend, language) }) : undefined}
      closeLabel={t('waiter_close')}
      busy={action.busy}
      onClose={close}
      footer={
        <Button onClick={submit} loading={action.busy} disabled={offline || action.locked}>
          {t('waiter_open')}
        </Button>
      }
    >
      <ActionNotice failure={action.failure} busy={action.busy} />
      <div className="flex items-center justify-between gap-2">
        <span className="text-body font-bold text-fg">{t('waiter_guests')}</span>
        <Stepper
          label={t('waiter_guests')}
          value={String(guests)}
          onDown={() => setGuests((n) => n - 1)}
          onUp={() => setGuests((n) => n + 1)}
          downDisabled={action.locked || guests <= 1}
          upDisabled={action.locked || guests >= 99}
        />
      </div>
    </Dialog>
  );
}
