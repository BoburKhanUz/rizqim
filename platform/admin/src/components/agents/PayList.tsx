'use client';

import { useState, type FormEvent, type ReactNode } from 'react';
import { ArrowLeft } from 'lucide-react';
import { Button, Card, Dialog, Field, fieldClass, FormError, Pill } from '@rizqim/ui';
import { keyAfter, useApprovePayList, useMarkPaid, usePayList, useRejectPayList, type ListPayout, type PayEntry, type PayList as PayListAnswer, type PayWay } from '@/lib/api/agents';
import { idempotencyKey } from '@/lib/api/orders';
import { errorText, fieldError } from '@/lib/errors';
import { dayMonth, daySpan, monthName, when } from '@/lib/format';
import { LoadState } from '../delivery/LoadState';
import { ExportButton } from '../ExportButton';
import { uzs } from '../finance/financeModel';
import { ReasonDialog } from '../finance/ReasonDialog';
import { useT } from '../I18nProvider';
import { LIST_TONE, signed } from './agentsModel';
import { CorrectionDialog } from './CorrectionDialog';
import { PayTable, PayTiles, TypedLate } from './PayParts';

// One list: who gets what and for what. Another person than its maker approves it; then the money is sent by hand in the bank and each
// agent is marked as paid
export function PayList({ id, canPay, onBack, onDone }: { id: number; canPay: boolean; onBack: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const query = usePayList(id);
  const approve = useApprovePayList(id);
  const reject = useRejectPayList(id);
  const [rejecting, setRejecting] = useState(false);
  const [paying, setPaying] = useState<ListPayout | null>(null);
  const [correcting, setCorrecting] = useState<ListPayout['agent'] | null>(null);
  const [key, setKey] = useState(idempotencyKey);
  const list = query.data;

  const wordsOf = ({ state, approve_why_not: whyNot, paid }: PayListAnswer): string | null => {
    if (state === 'rejected') return null;
    if (state === 'pending') return whyNot ? whyNot.text : t('agents_listApproveText');
    if (paid.payouts === paid.of) return t('agents_listAllPaid');
    return t(canPay ? 'agents_listPayText' : 'agents_listPayWait');
  };
  const words = list && wordsOf(list);

  return (
    <div className="flex flex-col gap-4">
      <div>
        <Button variant="ghost" icon={ArrowLeft} className="-ml-3" onClick={onBack}>
          {t('agents_listBack')}
        </Button>
      </div>
      {!list ? (
        <LoadState query={query} />
      ) : (
        <>
          <div className="flex flex-wrap items-end justify-between gap-3">
            <div className="flex min-w-0 flex-col gap-1">
              <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h2 className="text-headline font-bold text-fg">{t('agents_payPeriod', { period: daySpan(list.period_from, list.period_to) })}</h2>
                <Pill tone={LIST_TONE[list.state]}>{list.state_label}</Pill>
              </div>
              <p className="text-footnote text-fg-muted">{t('agents_madeBy', { name: list.created_by?.name ?? '—', time: when(list.created_at) })}</p>
              {list.state === 'approved' && <p className="text-footnote text-fg-muted">{t('agents_approvedBy', { name: list.decided_by?.name ?? '—', time: when(list.decided_at) })}</p>}
              {list.state === 'rejected' && <p className="break-words text-footnote text-fg">{t('agents_rejectedBy', { name: list.decided_by?.name ?? '—', time: when(list.decided_at), reason: list.reject_reason ?? '—' })}</p>}
            </div>
            {list.state !== 'rejected' && <ExportButton list="agentPay" query={{ list_id: id }} />}
          </div>
          <PayTiles totals={list.totals} payouts={list.payouts} paysOn={list.pays_on} />
          <PayTable
            payouts={list.payouts}
            totals={list.totals}
            state={list.state === 'approved' ? (row) => (row.paid ? <Pill tone="success">{t('agents_paid')}</Pill> : <Pill tone="warning">{t('agents_notPaid')}</Pill>) : undefined}
            detail={(row) => (
              <Detail row={row} onPay={canPay && list.state === 'approved' && !row.paid ? () => setPaying(row) : undefined} onCorrect={canPay && list.state !== 'rejected' ? () => setCorrecting(row.agent) : undefined} />
            )}
          />
          {words && (
            <Card className="flex flex-wrap items-center gap-3">
              <p className="min-w-60 flex-1 text-body font-bold text-fg">{words}</p>
              {canPay && list.state === 'pending' && (
                <div className="flex gap-2 max-sm:w-full max-sm:[&>*]:flex-1">
                  <Button variant="secondary" disabled={approve.isPending} onClick={() => setRejecting(true)}>
                    {t('agents_listReject')}
                  </Button>
                  {!list.approve_why_not && (
                    <Button loading={approve.isPending} onClick={() => approve.mutate({ key }, { onSuccess: ({ message }) => onDone(message), onError: (error) => setKey(keyAfter(key, error)) })}>
                      {t('agents_listApprove')}
                    </Button>
                  )}
                </div>
              )}
              {approve.error && (
                <div className="w-full">
                  <FormError message={errorText(approve.error, t)} />
                </div>
              )}
            </Card>
          )}
        </>
      )}
      {rejecting && (
        <ReasonDialog
          title={t('agents_listReject')}
          text={t('agents_listRejectText')}
          submitLabel={t('agents_listReject')}
          tone="danger"
          busy={reject.isPending}
          error={reject.error && !fieldError(reject.error, 'reason') ? errorText(reject.error, t) : null}
          reasonError={fieldError(reject.error, 'reason')}
          onClose={() => {
            reject.reset();
            setRejecting(false);
          }}
          onSubmit={(reason) =>
            reject.mutate(
              { reason, key: idempotencyKey() },
              {
                onSuccess: ({ message }) => {
                  setRejecting(false);
                  onDone(message);
                },
              },
            )
          }
        />
      )}
      {correcting && (
        <CorrectionDialog
          agent={correcting}
          onClose={() => setCorrecting(null)}
          onDone={(message) => {
            setCorrecting(null);
            onDone(message);
          }}
        />
      )}
      {paying && (
        <PaidDialog
          list={id}
          payout={paying}
          onClose={() => setPaying(null)}
          onDone={(message) => {
            setPaying(null);
            onDone(message);
          }}
        />
      )}
    </div>
  );
}

// What was noticed beside an opening: facts to look at, none of them stops anything. `left`: whose orders still hold
function Marks({ marks, left }: { marks: NonNullable<PayEntry['marks']>; left: number | null }) {
  const t = useT();
  const facts = [
    marks.joined > 0 && t('agents_mark_joined', { count: marks.joined }),
    marks.left_out > 0 && t('agents_mark_left', { count: marks.left_out }),
    marks.near > 0 && t('agents_mark_near', { count: marks.near }),
    marks.elsewhere > 0 && t('agents_mark_elsewhere', { count: marks.elsewhere }),
    marks.new_accounts > 0 && t('agents_mark_new', { count: marks.new_accounts }),
    marks.cash_pickup > 0 && t('agents_mark_cash', { count: marks.cash_pickup }),
    marks.first_at && t('agents_mark_span', { first: when(marks.first_at), last: when(marks.last_at) }),
    marks.debt_over_limit && t('agents_mark_debt'),
  ].filter((fact) => fact !== false && fact !== null);
  return (
    <ul className="text-footnote text-fg-muted">
      <li>{t('agents_mark_counted', { count: marks.counted })}</li>
      {left !== null && left < marks.counted && <li className="font-bold text-warning-soft-fg">{t('agents_mark_gone', { count: marks.counted - left, now: left })}</li>}
      {facts.map((fact) => (
        <li key={fact}>{fact}</li>
      ))}
    </ul>
  );
}

const Line = ({ title, side, children }: { title: ReactNode; side?: string; children?: ReactNode }) => (
  <li className="flex items-start justify-between gap-4 py-2">
    <div className="flex min-w-0 flex-col gap-0.5">
      <span className="text-body text-fg [overflow-wrap:anywhere]">{title}</span>
      {children}
    </div>
    {side && <span className="shrink-0 text-body font-bold tabular-nums text-fg">{side}</span>}
  </li>
);

function Detail({ row, onPay, onCorrect }: { row: ListPayout; onPay?: () => void; onCorrect?: () => void }) {
  const t = useT();
  const of = (kind: PayEntry['kind']) => row.entries.filter((entry) => entry.kind === kind);
  const part = (title: string, lines: ReactNode[]) =>
    lines.length > 0 && (
      <section key={title} className="min-w-0">
        <h3 className="text-footnote font-bold text-fg-muted">{title}</h3>
        <ul aria-label={title} className="divide-y divide-line">
          {lines}
        </ul>
      </section>
    );
  const note = (text: string) => <span className="text-footnote text-fg-muted [overflow-wrap:anywhere]">{text}</span>;
  return (
    <div className="flex flex-col gap-4">
      {row.entries.length + row.shares.length === 0 && <p className="text-footnote text-fg-muted">{t('agents_entriesNone')}</p>}
      <TypedLate contract={row.contract} />
      <div className="grid items-start gap-x-8 gap-y-4 lg:grid-cols-2">
        {part(
          t('agents_entry_opening'),
          of('opening').map((entry) => (
            <Line key={entry.id} title={entry.place?.name ?? entry.kind_label} side={uzs(entry.amount)}>
              {note(dayMonth(entry.earned_on))}
              {entry.marks && <Marks marks={entry.marks} left={entry.counted_now} />}
            </Line>
          )),
        )}
        {part(
          t('agents_entry_share'),
          row.shares.map((share) => (
            <Line key={share.place.uuid} title={share.place.name} side={uzs(share.amount)}>
              {note(share.customers < share.orders ? t('agents_ordersOf', { count: share.orders, customers: share.customers }) : t('agents_orders', { count: share.orders }))}
              {Number(share.debt) > 0 && note(t(share.debt_over_limit ? 'agents_shareDebtOver' : 'agents_shareDebt', { sum: uzs(share.debt) }))}
            </Line>
          )),
        )}
        {part(
          t('agents_movedIn'),
          row.moved_in.map(({ place, from, at, by }) => (
            <Line key={`${place.uuid}${at}`} title={place.name}>
              {note(t('agents_movedInRow', { time: when(at), from: from?.name ?? '—', by: by?.name ?? '—' }))}
            </Line>
          )),
        )}
        {part(
          t('agents_entry_floor'),
          of('floor').map((entry) => (
            <Line key={entry.id} title={entry.floor ? t('agents_floorMonth', { month: monthName(entry.month), count: entry.floor.opened }) : monthName(entry.month)} side={uzs(entry.amount)}>
              {entry.floor && entry.floor.without_orders > 0 && note(t('agents_floorEmpty', { count: entry.floor.without_orders }))}
            </Line>
          )),
        )}
        {part(
          t('agents_entry_correction'),
          of('correction').map((entry) => (
            <Line key={entry.id} title={entry.reason} side={signed(entry.amount)}>
              {note([dayMonth(entry.earned_on), entry.place?.name, entry.by?.name].filter(Boolean).join(', '))}
            </Line>
          )),
        )}
      </div>
      {row.paid && <p className="break-words text-footnote text-success-soft-fg">{t('agents_paidLine', { way: row.paid.way_label, ref: row.paid.ref.replace(/^[№\s]+/, ''), name: row.paid.by?.name ?? '—', time: when(row.paid.at) })}</p>}
      {(onPay || onCorrect) && (
        <div className="flex flex-wrap gap-2">
          {onPay && (
            <Button aria-label={t('agents_paidFor', { name: row.agent.name })} onClick={onPay}>
              {t('agents_paid')}
            </Button>
          )}
          {onCorrect && (
            <Button variant="secondary" aria-label={t('agents_correctOf', { name: row.agent.name })} onClick={onCorrect}>
              {t('agents_correct')}
            </Button>
          )}
        </div>
      )}
    </div>
  );
}

function PaidDialog({ list, payout, onClose, onDone }: { list: number; payout: ListPayout; onClose: () => void; onDone: (message: string) => void }) {
  const t = useT();
  const mark = useMarkPaid(list);
  const [form, setForm] = useState<{ way: PayWay; ref: string }>({ way: 'card', ref: '' });
  const [key, setKey] = useState(idempotencyKey);
  // Other words are another request
  const set = (change: Partial<typeof form>) => {
    setForm((previous) => ({ ...previous, ...change }));
    setKey(idempotencyKey());
  };
  const ref = form.ref.trim();
  const problem = fieldError(mark.error, 'ref');
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (mark.isPending || ref === '') return;
    mark.mutate({ payout_id: payout.id!, way: form.way, ref, key }, { onSuccess: ({ message }) => onDone(message), onError: (error) => setKey(keyAfter(key, error)) });
  };
  return (
    <Dialog open title={`${payout.agent.name}: ${uzs(payout.net)}`} description={t('agents_payText')} busy={mark.isPending} closeLabel={t('close')} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-4">
        <Field label={t('agents_payWay')}>
          {(control) => (
            <select {...control} className={fieldClass} value={form.way} onChange={(event) => set({ way: event.target.value as PayWay })}>
              <option value="card">{t('agents_payWay_card')}</option>
              <option value="bank">{t('agents_payWay_bank')}</option>
            </select>
          )}
        </Field>
        <Field label={t('agents_payRef')} error={problem}>
          {(control) => <input {...control} data-autofocus required maxLength={40} autoComplete="off" className={fieldClass} value={form.ref} onChange={(event) => set({ ref: event.target.value })} />}
        </Field>
        <FormError message={mark.error && !problem ? errorText(mark.error, t) : null} />
        <Button type="submit" loading={mark.isPending} disabled={ref === ''}>
          {t('agents_paid')}
        </Button>
      </form>
    </Dialog>
  );
}
