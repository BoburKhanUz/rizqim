'use client';

import { useState } from 'react';
import { Button, Card, CardSkeletons, ConfirmDialog, cx, Field, fieldClass, formatDate, formatDateTime, InlineError, Pill } from '@rizqim/ui';
import { cashMoney, EARNINGS_REASON_MAX, EARNINGS_TEXT, earningsRefusal, earningsUndoRefusal, fillParams, isStoreEarningsOff, localize, useMarkEarningsPaid, useStoreEarnings, useUndoEarningsPaid, validEarningsDays, type CourierEarned, type EarningsMark } from '@rizqim/staff';
import { todayIn } from '@/lib/storeTime';
import { useI18n } from '../../I18nProvider';
import { Part, StaleNote } from '../parts';
import { signOf } from './money';
import { cashErrorText } from './words';

const dayText = (day: string, language: Parameters<typeof formatDate>[1]) => formatDate(`${day}T00:00:00`, language);

// What each courier earned on the chosen days, the number they read themselves, and the mark that the store has paid it, which can
// be undone with a reason. No till is asked here. A server from before it shows nothing.
export function EarningsPart({ pollInterval, onDone }: { pollInterval: number; onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const tx = (key: keyof typeof EARNINGS_TEXT, params?: Record<string, string | number>) => fillParams(localize(EARNINGS_TEXT[key], language), params);
  const today = todayIn('Asia/Tashkent');
  const [days, setDays] = useState({ from: `${today.slice(0, 8)}01`, to: today });
  const valid = validEarningsDays(days.from, days.to);
  const earnings = useStoreEarnings(days.from, days.to, { enabled: valid, refetchInterval: pollInterval });
  const [asking, setAsking] = useState<CourierEarned | null>(null);
  const mark = useMarkEarningsPaid();
  const [undoing, setUndoing] = useState<{ one: CourierEarned; paid: EarningsMark } | null>(null);
  const [reason, setReason] = useState('');
  const [checked, setChecked] = useState(false);
  const undo = useUndoEarningsPaid();
  const money = (amount: string) => cashMoney(amount, language);
  if (isStoreEarningsOff(earnings.error)) return null;

  // The days of the answer: what is confirmed is what was read
  const shown = earnings.data;
  const refused = earningsRefusal(mark.error);
  const confirm = () => {
    if (!asking || !shown) return;
    mark.mutate(
      { courierId: asking.courier.id, from: shown.from, to: shown.to, amount: asking.unpaid },
      {
        onSuccess: ({ paid }) => {
          setAsking(null);
          onDone(tx('done', { name: asking.courier.name, amount: money(paid) }));
        },
      },
    );
  };

  const undoRefused = earningsUndoRefusal(undo.error);
  const confirmUndo = () => {
    if (!undoing) return;
    setChecked(true);
    if (reason.trim() === '') return;
    undo.mutate(
      { courierId: undoing.one.courier.id, paidAt: undoing.paid.paid_at, amount: undoing.paid.amount, reason: reason.trim() },
      {
        onSuccess: ({ unpaid }) => {
          setUndoing(null);
          onDone(tx('undone', { name: undoing.one.courier.name, amount: money(unpaid) }));
        },
      },
    );
  };

  return (
    <Part title={tx('title')} text={tx('text')}>
      <div className="flex flex-wrap items-end gap-3">
        <Field label={tx('from')} error={valid ? undefined : tx('badDays')}>
          {(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto')} max={today} value={days.from} onChange={(event) => setDays({ ...days, from: event.target.value })} />}
        </Field>
        <Field label={tx('to')}>{(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto')} max={today} value={days.to} onChange={(event) => setDays({ ...days, to: event.target.value })} />}</Field>
      </div>
      <StaleNote show={earnings.isError && shown !== undefined} />
      {shown?.pay_mode === 'none' && <p className="rounded-control bg-warning-soft px-3 py-2 text-footnote font-bold text-warning-soft-fg">{tx('noPayNow')}</p>}
      {!valid ? null : earnings.isError && !shown ? (
        <InlineError title={tx('loadError')} message={cashErrorText(earnings.error, t, language)} retryLabel={t('retry')} retrying={earnings.isFetching} onRetry={() => void earnings.refetch()} />
      ) : !shown ? (
        <CardSkeletons count={2} lines={2} label={t('loading')} />
      ) : shown.couriers.length === 0 ? (
        <Card>
          <p className="text-body text-fg-muted">{tx('empty')}</p>
        </Card>
      ) : (
        <ul aria-label={tx('title')} className="grid grid-cols-1 items-stretch gap-3 lg:grid-cols-2">
          {shown.couriers.map((one) => (
            <li key={one.courier.id} className="min-w-0">
              <Card className="flex h-full flex-col gap-2" data-testid={`earned-${one.courier.id}`}>
                <div className="flex flex-wrap items-center gap-2">
                  <h3 className="min-w-0 flex-1 break-words text-headline font-bold text-fg">{one.courier.name}</h3>
                  {!one.courier.active && <Pill tone="neutral">{tx('former')}</Pill>}
                </div>
                <p className="text-body font-bold text-fg">{tx('total', { amount: money(one.total) })}</p>
                <div className="text-footnote text-fg-muted">
                  <p>{tx('deliveries', { count: one.deliveries })}</p>
                  {(one.without_pay ?? 0) > 0 && <p>{tx('withoutPay', { count: one.without_pay ?? 0 })}</p>}
                  {(one.app_off ?? 0) > 0 && <p>{tx('appOff', { count: one.app_off ?? 0 })}</p>}
                  {signOf(one.in_cash_account) !== 0 && <p>{tx('inCash', { amount: money(one.in_cash_account) })}</p>}
                  {signOf(one.paid) !== 0 && <p>{tx('paid', { amount: money(one.paid) })}</p>}
                </div>
                <p className={cx('text-body', signOf(one.unpaid) > 0 ? 'font-bold text-warning-soft-fg' : 'text-fg')}>{signOf(one.unpaid) > 0 ? tx('unpaid', { amount: money(one.unpaid) }) : tx('settled')}</p>
                {one.unpaid_all !== one.unpaid && <p className="text-footnote text-fg-muted">{tx('unpaidAll', { amount: money(one.unpaid_all) })}</p>}
                {(one.payments ?? []).map((paid) => (
                  <div key={paid.paid_at} className="flex flex-wrap items-center gap-2 text-footnote text-fg-muted">
                    <p className="min-w-0 flex-1 break-words">{tx('markLine', { amount: money(paid.amount), time: formatDateTime(paid.paid_at, language), who: paid.paid_by ? `, ${paid.paid_by}` : '' })}</p>
                    <Button
                      variant="secondary"
                      disabled={earnings.isPlaceholderData}
                      aria-label={tx('undoOf', { name: one.courier.name, amount: money(paid.amount) })}
                      onClick={() => {
                        onDone(null);
                        undo.reset();
                        setReason('');
                        setChecked(false);
                        setUndoing({ one, paid });
                      }}
                    >
                      {tx('undo')}
                    </Button>
                  </div>
                ))}
                {signOf(one.unpaid) > 0 && (
                  <div className="mt-auto pt-1">
                    {/* While other days are being read the numbers on screen are the old ones' */}
                    <Button
                      disabled={earnings.isPlaceholderData}
                      aria-label={tx('markOf', { name: one.courier.name })}
                      onClick={() => {
                        onDone(null);
                        mark.reset();
                        setAsking(one);
                      }}
                    >
                      {tx('mark')}
                    </Button>
                  </div>
                )}
              </Card>
            </li>
          ))}
        </ul>
      )}
      {asking && shown && (
        <ConfirmDialog
          title={tx('ask', { name: asking.courier.name, amount: money(asking.unpaid) })}
          text={tx('askText', { from: dayText(shown.from, language), to: dayText(shown.to, language) })}
          confirmLabel={tx('yes')}
          cancelLabel={tx('back')}
          closeLabel={tx('close')}
          busy={mark.isPending}
          tone="primary"
          error={mark.error ? (refused ? localize(refused, language) : cashErrorText(mark.error, t, language)) : null}
          onConfirm={confirm}
          onClose={() => setAsking(null)}
        />
      )}
      {undoing && (
        <ConfirmDialog
          title={tx('undoAsk', { name: undoing.one.courier.name, amount: money(undoing.paid.amount) })}
          text={tx('undoText', { from: dayText(undoing.paid.from, language), to: dayText(undoing.paid.to, language) })}
          confirmLabel={tx('undoYes')}
          cancelLabel={tx('back')}
          closeLabel={tx('close')}
          busy={undo.isPending}
          error={undo.error ? (undoRefused ? localize(undoRefused, language) : cashErrorText(undo.error, t, language)) : null}
          extra={
            <Field label={tx('undoReason')} error={checked && reason.trim() === '' ? tx('undoReasonMissing') : undefined}>
              {(control) => <textarea {...control} rows={2} maxLength={EARNINGS_REASON_MAX} disabled={undo.isPending} className={`${fieldClass} text-body`} value={reason} onChange={(event) => setReason(event.target.value)} />}
            </Field>
          }
          onConfirm={confirmUndo}
          onClose={() => setUndoing(null)}
        />
      )}
    </Part>
  );
}
