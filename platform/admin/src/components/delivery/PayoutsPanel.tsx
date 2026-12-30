'use client';

import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'next/navigation';
import { ChevronRight, HandCoins, ListPlus } from 'lucide-react';
import { Button, Card, Dialog, EmptyState, Field, fieldClass, FormError, Pill, Section } from '@rizqim/ui';
import { useChangePayouts, usePayoutList, usePayoutLists, type CourierPayout, type PayoutListCard, type PayWay } from '@/lib/api/delivery';
import { idempotencyKey } from '@/lib/api/orders';
import { errorText, fieldError } from '@/lib/errors';
import { when } from '@/lib/format';
import { ExportButton } from '../ExportButton';
import { uzs } from '../finance/financeModel';
import { ReasonDialog } from '../finance/ReasonDialog';
import { useT } from '../I18nProvider';
import { LIST_TONE, periodText } from './deliveryModel';
import { LoadState } from './LoadState';

// To'lovlar: once a week one list of what nobody has paid the couriers yet. One person makes it, another approves it; then the money is
// sent by hand in the bank and each courier is marked as paid.
export function PayoutsPanel({ canPay, initialList, onDone }: { canPay: boolean; initialList: number | null; onDone: (message: string) => void }) {
  const t = useT();
  const lists = usePayoutLists();
  const change = useChangePayouts();
  // The list a link names opens once: closing it takes it out of the address, which is asked again on every return. The router's address:
  // on a click on a <Link> window.location is still the page before while this one renders
  const address = useSearchParams();
  const [open, setOpen] = useState<number | null>(() => (address.has('list') ? initialList : null));
  const close = () => {
    setOpen(null);
    window.history.replaceState(null, '', '/delivery?tab=payouts');
  };
  const next = lists.data?.pages[0]?.next;
  const rows = lists.data?.pages.flatMap((page) => page.data) ?? [];

  const make = () =>
    change.mutate(
      { kind: 'make' },
      {
        onSuccess: (card) => {
          setOpen(card.id);
          onDone(t('delivery_made'));
        },
      },
    );

  return (
    <div className="flex max-w-5xl flex-col gap-4">
      {!lists.data || !next ? (
        <LoadState query={lists} />
      ) : (
        <>
          <Card className="flex flex-wrap items-center gap-3">
            <span className="flex min-w-0 flex-1 flex-col gap-1">
              <span className="text-footnote font-bold text-fg-muted">{t('delivery_nextWeek', { period: periodText(next) })}</span>
              <span className="text-body font-bold text-fg">
                {next.made ? t('delivery_nextMade') : next.couriers === 0 ? t('delivery_nextNone') : t('delivery_nextText', { couriers: next.couriers, amount: uzs(next.amount) })}
              </span>
              <FormError message={change.error ? errorText(change.error, t) : null} />
            </span>
            {canPay && !next.made && next.couriers > 0 && (
              <Button icon={ListPlus} loading={change.isPending} onClick={make}>
                {t('delivery_make')}
              </Button>
            )}
          </Card>
          <Section title={t('delivery_lists')}>
            {rows.length === 0 ? (
              <EmptyState icon={HandCoins} title={t('delivery_listsEmpty')} />
            ) : (
              <Card padded={false}>
                <ul aria-label={t('delivery_lists')} className="divide-y divide-line">
                  {rows.map((row) => (
                    <li key={row.id}>
                      <button type="button" onClick={() => setOpen(row.id)} className="flex min-h-14 w-full items-center gap-3 px-4 py-3 text-left hover:bg-surface-2 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand">
                        <span className="flex min-w-0 flex-1 flex-col gap-1">
                          <span className="flex flex-wrap items-center gap-2">
                            <span className="text-body font-bold text-fg">{periodText(row)}</span>
                            <Pill tone={LIST_TONE[row.state]}>{row.state_label}</Pill>
                          </span>
                          {row.state !== 'rejected' && <span className="text-footnote text-fg-muted">{t('delivery_listPaid', { paid: row.paid_couriers, all: row.couriers })}</span>}
                        </span>
                        <span className="text-right text-body font-bold text-fg">{uzs(row.amount)}</span>
                        <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
                      </button>
                    </li>
                  ))}
                </ul>
              </Card>
            )}
          </Section>
          {lists.hasNextPage && (
            <Button variant="secondary" loading={lists.isFetchingNextPage} onClick={() => void lists.fetchNextPage()}>
              {t('delivery_loadMore')}
            </Button>
          )}
        </>
      )}
      {open !== null && <ListDialog key={open} id={open} canPay={canPay} onClose={close} onDone={onDone} />}
    </div>
  );
}

function ListDialog({ id, canPay, onClose, onDone }: { id: number; canPay: boolean; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const list = usePayoutList(id);
  const change = useChangePayouts();
  const [step, setStep] = useState<'view' | 'reject' | CourierPayout>('view');
  const card = list.data;
  const back = () => {
    change.reset();
    setStep('view');
  };

  if (card && step === 'reject') {
    return (
      <ReasonDialog
        title={t('delivery_listReject')}
        text={t('delivery_listRejectText')}
        submitLabel={t('delivery_listReject')}
        tone="danger"
        busy={change.isPending}
        error={change.error ? errorText(change.error, t) : null}
        reasonError={fieldError(change.error, 'reason')}
        onClose={back}
        onSubmit={(reason) =>
          change.mutate(
            { kind: 'reject', id, reason },
            {
              onSuccess: () => {
                back();
                onDone(t('delivery_listRejected'));
              },
            },
          )
        }
      />
    );
  }
  if (card && typeof step === 'object') return <PayDialog list={card} payout={step} onClose={back} onDone={onDone} />;

  return (
    <Dialog open title={card ? t('delivery_listTitle', { period: periodText(card) }) : t('loading')} busy={change.isPending} closeLabel={t('close')} onClose={onClose}>
      {!card ? (
        <LoadState query={list} />
      ) : (
        <div className="flex flex-col gap-4">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-title font-bold text-fg">{uzs(card.amount)}</span>
            <Pill tone={LIST_TONE[card.state]}>{card.state_label}</Pill>
          </div>
          <div className="flex flex-col gap-1 text-footnote text-fg-muted">
            <span>{t('delivery_madeBy', { name: card.created_by?.name ?? '—', time: when(card.created_at) })}</span>
            {card.approved_by && <span>{t('delivery_approvedBy', { name: card.approved_by.name, time: when(card.approved_at) })}</span>}
            {card.state === 'rejected' && <span className="break-words">{t('delivery_rejectedBy', { name: card.rejected_by?.name ?? '—', reason: card.reject_reason ?? '—' })}</span>}
          </div>
          <ul aria-label={t('delivery_couriersList')} className="divide-y divide-line rounded-control border border-line">
            {card.payouts.map((row) => (
              <li key={row.courier.id} className="flex flex-wrap items-center gap-3 px-3 py-2">
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="break-words text-body font-bold text-fg">{row.courier.name}</span>
                  <span className="text-caption text-fg-muted">
                    {[t('delivery_payoutRow', { deliveries: row.deliveries }), row.failed_trips > 0 && t('delivery_payoutFailed', { count: row.failed_trips })].filter(Boolean).join(', ')}
                  </span>
                  {row.paid_at && (
                    <span className="break-words text-caption text-success-soft-fg">
                      {t('delivery_paidLine', { way: t(row.paid_way === 'bank' ? 'delivery_way_bank' : 'delivery_way_card'), ref: row.paid_ref ?? '—', name: row.paid_by?.name ?? '—', time: when(row.paid_at) })}
                    </span>
                  )}
                </span>
                <span className="text-body font-bold text-fg">{uzs(row.amount)}</span>
                {canPay && card.state === 'approved' && !row.paid_at && (
                  <Button variant="secondary" aria-label={t('delivery_markPaidFor', { name: row.courier.name })} onClick={() => setStep(row)}>
                    {t('delivery_markPaid')}
                  </Button>
                )}
              </li>
            ))}
          </ul>
          {canPay && card.state === 'pending' && !card.can_approve && <p className="text-footnote font-bold text-info-soft-fg">{t('delivery_waitOther')}</p>}
          <FormError message={change.error ? errorText(change.error, t) : null} />
          {canPay && card.state === 'pending' && (
            <div className="flex gap-2 [&>*]:flex-1">
              <Button variant="secondary" disabled={change.isPending} onClick={() => setStep('reject')}>
                {t('delivery_listReject')}
              </Button>
              {card.can_approve && (
                <Button loading={change.isPending} onClick={() => change.mutate({ kind: 'approve', id }, { onSuccess: () => onDone(t('delivery_listApproved')) })}>
                  {t('delivery_listApprove')}
                </Button>
              )}
            </div>
          )}
          {card.state !== 'rejected' && <ExportButton list="courierPayouts" query={{ list_id: id }} />}
        </div>
      )}
    </Dialog>
  );
}

function PayDialog({ list, payout, onClose, onDone }: { list: PayoutListCard; payout: CourierPayout; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const change = useChangePayouts();
  const [way, setWay] = useState<PayWay>('card');
  const [ref, setRef] = useState('');
  // One mark, one key: a press repeated after a lost answer is the same mark; other words are another request
  const [key, setKey] = useState(idempotencyKey);
  const typed = (set: () => void) => {
    set();
    setKey(idempotencyKey());
  };
  const problem = fieldError(change.error, 'ref');
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (change.isPending || ref.trim() === '') return;
    change.mutate(
      { kind: 'paid', id: list.id, courier_id: payout.courier.id, way, ref: ref.trim(), key },
      {
        onSuccess: () => {
          onClose();
          onDone(t('delivery_payDone', { name: payout.courier.name }));
        },
      },
    );
  };
  return (
    <Dialog open title={`${payout.courier.name}: ${uzs(payout.amount)}`} description={t('delivery_payText')} busy={change.isPending} closeLabel={t('close')} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        <Field label={t('delivery_way')}>
          {(control) => (
            <select {...control} className={fieldClass} value={way} onChange={(event) => typed(() => setWay(event.target.value as PayWay))}>
              <option value="card">{t('delivery_way_card')}</option>
              <option value="bank">{t('delivery_way_bank')}</option>
            </select>
          )}
        </Field>
        <Field label={t('delivery_ref')} error={problem}>
          {(control) => <input {...control} data-autofocus required maxLength={40} autoComplete="off" className={fieldClass} value={ref} onChange={(event) => typed(() => setRef(event.target.value))} />}
        </Field>
        <FormError message={change.error && !problem ? errorText(change.error, t) : null} />
        <Button type="submit" loading={change.isPending} disabled={ref.trim() === ''}>
          {t('delivery_markPaid')}
        </Button>
      </form>
    </Dialog>
  );
}
