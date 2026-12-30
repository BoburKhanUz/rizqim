'use client';

import { useState, type FormEvent } from 'react';
import { ChevronRight, Plus, UserRound } from 'lucide-react';
import { Button, Card, cx, Dialog, EmptyState, Field, fieldClass, FormError, Pill } from '@rizqim/ui';
import { useChangeCourier, useCourier, useCouriers, useZones, type CourierCard, type CourierFilters, type CourierRow } from '@/lib/api/delivery';
import { errorText, fieldError } from '@/lib/errors';
import { CHIP, chipTone } from '../chip';
import { uzs } from '../finance/financeModel';
import { ReasonDialog, Row } from '../finance/ReasonDialog';
import { useT } from '../I18nProvider';
import { COURIER_TONE, thisWeek } from './deliveryModel';
import { LoadState } from './LoadState';

const STATES = ['', 'new', 'approved', 'blocked'] as const;

function StatePills({ row }: { row: CourierRow }) {
  const t = useT();
  return (
    <>
      <Pill tone={COURIER_TONE[row.state]}>{row.state_label}</Pill>
      {row.on_shift && row.state === 'approved' && <Pill tone="info">{t('delivery_shift')}</Pill>}
      {row.finishing && <Pill tone="warning">{t('delivery_finishing')}</Pill>}
    </>
  );
}

// Kuryerlar: found by name or phone, added, let in, blocked. The contract is on paper: nothing of it is asked here.
export function CouriersPanel({ canManage, onDone }: { canManage: boolean; onDone: (message: string) => void }) {
  const t = useT();
  const [filters, setFilters] = useState<CourierFilters>({ q: '', state: '' });
  const [adding, setAdding] = useState(false);
  const [open, setOpen] = useState<number | null>(null);
  const couriers = useCouriers(filters);
  const rows = couriers.data?.pages.flatMap((page) => page.data) ?? [];
  const counts = couriers.data?.pages[0]?.counts;

  return (
    <div className="flex max-w-5xl flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <input
          type="search"
          aria-label={t('delivery_search')}
          placeholder={t('delivery_search')}
          className={cx(fieldClass, 'sm:max-w-xs')}
          value={filters.q}
          onChange={(event) => setFilters({ ...filters, q: event.target.value })}
        />
        <div role="group" aria-label={t('delivery_state')} className="flex flex-wrap gap-2">
          {STATES.map((state) => {
            const label = t(`delivery_state_${state || 'all'}`);
            return (
              <button key={state} type="button" aria-pressed={filters.state === state} className={cx(CHIP, chipTone(filters.state === state))} onClick={() => setFilters({ ...filters, state })}>
                {state && counts ? t('delivery_chip', { label, count: counts[state] }) : label}
              </button>
            );
          })}
        </div>
        {canManage && (
          <Button icon={Plus} onClick={() => setAdding(true)} className="sm:ml-auto">
            {t('delivery_add')}
          </Button>
        )}
      </div>
      {!couriers.data ? (
        <LoadState query={couriers} />
      ) : rows.length === 0 ? (
        <EmptyState icon={UserRound} title={t('delivery_couriersEmpty')} />
      ) : (
        <Card padded={false}>
          <ul aria-label={t('delivery_couriersList')} className="divide-y divide-line">
            {rows.map((row) => (
              <li key={row.id}>
                <button type="button" onClick={() => setOpen(row.id)} className="flex min-h-14 w-full items-center gap-3 px-4 py-3 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand">
                  <span className="flex min-w-0 flex-1 flex-col gap-1">
                    <span className="flex flex-wrap items-center gap-2">
                      <span className="break-words text-body font-bold text-fg">{row.name}</span>
                      <StatePills row={row} />
                    </span>
                    <span className="flex flex-wrap gap-x-3 text-footnote text-fg-muted">
                      <span>{row.phone}</span>
                      <span>{row.zone?.name ?? t('delivery_noZone')}</span>
                    </span>
                  </span>
                  <span className="text-right text-footnote text-fg-muted">{t('delivery_unpaidShort', { amount: uzs(row.unpaid) })}</span>
                  <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
                </button>
              </li>
            ))}
          </ul>
        </Card>
      )}
      {couriers.hasNextPage && (
        <Button variant="secondary" loading={couriers.isFetchingNextPage} onClick={() => void couriers.fetchNextPage()}>
          {t('delivery_loadMore')}
        </Button>
      )}
      {adding && (
        <AddDialog
          onClose={() => setAdding(false)}
          onAdded={(card) => {
            setAdding(false);
            setOpen(card.id);
            onDone(t('delivery_added'));
          }}
        />
      )}
      {open !== null && <CourierDialog key={open} id={open} canManage={canManage} onClose={() => setOpen(null)} onDone={onDone} />}
    </div>
  );
}

function AddDialog({ onClose, onAdded }: { onClose: () => void; onAdded: (card: CourierCard) => void }) {
  const t = useT();
  const change = useChangeCourier();
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('+998');
  const problems = { name: fieldError(change.error, 'name'), phone: fieldError(change.error, 'phone') };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!change.isPending) change.mutate({ kind: 'add', name: name.trim(), phone: phone.trim() }, { onSuccess: onAdded });
  };
  return (
    <Dialog open title={t('delivery_add')} description={t('delivery_addText')} busy={change.isPending} closeLabel={t('close')} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        <Field label={t('delivery_name')} error={problems.name}>
          {(control) => <input {...control} data-autofocus required maxLength={100} autoComplete="off" className={fieldClass} value={name} onChange={(event) => setName(event.target.value)} />}
        </Field>
        <Field label={t('delivery_phone')} error={problems.phone}>
          {(control) => <input {...control} required type="tel" autoComplete="off" className={fieldClass} value={phone} onChange={(event) => setPhone(event.target.value)} />}
        </Field>
        <FormError message={change.error && !problems.name && !problems.phone ? errorText(change.error, t) : null} />
        <Button type="submit" loading={change.isPending} disabled={name.trim() === '' || phone.replace(/\D/g, '').length < 9}>
          {t('delivery_add')}
        </Button>
      </form>
    </Dialog>
  );
}

// The courier's card: where they work, what they earned in a period, what nobody has paid them yet, and the one decision
// their state leaves: let in or block
function CourierDialog({ id, canManage, onClose, onDone }: { id: number; canManage: boolean; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const [typed, setTyped] = useState(() => thisWeek());
  // The last whole period: a date half typed asks for nothing
  const [period, setPeriod] = useState(typed);
  const [blocking, setBlocking] = useState(false);
  const courier = useCourier(id, period);
  const zones = useZones(canManage);
  const change = useChangeCourier();
  const card = courier.data;

  if (blocking && card) {
    return (
      <ReasonDialog
        title={`${t('delivery_block')}: ${card.name}`}
        text={t('delivery_blockText')}
        submitLabel={t('delivery_block')}
        tone="danger"
        busy={change.isPending}
        error={change.error ? errorText(change.error, t) : null}
        reasonError={fieldError(change.error, 'reason')}
        onClose={() => setBlocking(false)}
        onSubmit={(reason) =>
          change.mutate(
            { kind: 'block', id, reason },
            {
              onSuccess: (done) => {
                setBlocking(false);
                onDone(t(done.finishing ? 'delivery_blockedFinishing' : 'delivery_blocked'));
              },
            },
          )
        }
      />
    );
  }

  const dates = (['from', 'to'] as const).map((edge) => (
    <Field key={edge} label={t(`delivery_${edge}`)}>
      {(control) => (
        <input
          {...control}
          type="date"
          required
          className={fieldClass}
          value={typed[edge]}
          min={edge === 'to' ? typed.from : undefined}
          max={edge === 'from' ? typed.to : undefined}
          onChange={(event) => {
            const next = { ...typed, [edge]: event.target.value };
            setTyped(next);
            if (next.from && next.to && next.from <= next.to) setPeriod(next);
          }}
        />
      )}
    </Field>
  ));

  return (
    <Dialog open title={card?.name ?? t('loading')} busy={change.isPending} closeLabel={t('close')} onClose={onClose}>
      {!card ? (
        <LoadState query={courier} />
      ) : (
        <div className="flex flex-col gap-4">
          <div className="flex flex-wrap items-center gap-2">
            <StatePills row={card} />
            <a href={`tel:${card.phone}`} className="text-body text-link">
              {card.phone}
            </a>
          </div>
          {card.block_reason && <p className="break-words text-footnote text-fg-muted">{`${t('delivery_blockReason')}: ${card.block_reason}`}</p>}
          {canManage ? (
            <Field label={t('delivery_zone')}>
              {(control) => (
                <select
                  {...control}
                  className={fieldClass}
                  value={card.zone?.id ?? ''}
                  disabled={change.isPending || !zones.data}
                  onChange={(event) => change.mutate({ kind: 'zone', id, zone_id: event.target.value ? Number(event.target.value) : null }, { onSuccess: () => onDone(t('delivery_saved')) })}
                >
                  <option value="">{t('delivery_noZone')}</option>
                  {(zones.data ?? (card.zone ? [card.zone] : [])).map((zone) => (
                    <option key={zone.id} value={zone.id}>
                      {zone.name}
                    </option>
                  ))}
                </select>
              )}
            </Field>
          ) : (
            <dl>
              <Row label={t('delivery_zone')} value={card.zone?.name ?? t('delivery_noZone')} />
            </dl>
          )}
          <div className="grid grid-cols-2 gap-3">{dates}</div>
          <dl className="divide-y divide-line">
            <Row label={t('delivery_deliveries')} value={t('delivery_count', { count: card.earnings.deliveries })} />
            <Row label={t('delivery_earned')} value={uzs(card.earnings.total)} strong />
            <Row label={t('delivery_paid')} value={uzs(card.earnings.paid)} />
            <Row label={t('delivery_unpaid')} value={uzs(card.earnings.unpaid)} />
            <Row label={t('delivery_unpaidAll')} value={uzs(card.unpaid)} strong />
          </dl>
          <FormError message={change.error ? errorText(change.error, t) : null} />
          {canManage && (
            <div className="flex gap-2 [&>*]:flex-1">
              {card.state !== 'blocked' && (
                <Button
                  variant="secondary"
                  onClick={() => {
                    change.reset();
                    setBlocking(true);
                  }}
                >
                  {t('delivery_block')}
                </Button>
              )}
              {card.state !== 'approved' && (
                <Button loading={change.isPending && change.variables.kind === 'approve'} disabled={change.isPending} onClick={() => change.mutate({ kind: 'approve', id }, { onSuccess: () => onDone(t('delivery_approved')) })}>
                  {t('delivery_approve')}
                </Button>
              )}
            </div>
          )}
        </div>
      )}
    </Dialog>
  );
}
