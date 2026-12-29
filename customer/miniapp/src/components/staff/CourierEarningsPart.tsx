import { useState } from 'react';
import { cashMoney, dispatchErrorText, EARNINGS_TEXT, earningsRefusal, isStoreEarningsOff, localize, useMarkEarningsPaid, useStoreEarnings, validEarningsDays, type CourierEarned } from '@rizqim/staff';
import { formatDate } from '@rizqim/ui';
import { useStaffText } from '../../hooks/useStaffText';
import { logApiError } from '../../lib/apiError';
import { toAmount } from '../../lib/money';
import { hapticFeedback } from '../../lib/telegram';
import { notificationOccurred } from '../../lib/twa';
import { useLanguageStore } from '../../store/languageStore';
import { Button, Card, CardSkeletons, cx, Dialog, Field, fieldClass, InlineError } from '../ui';
import { Pill } from './Pill';

const storeToday = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tashkent', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());

// What each courier earned on the chosen days, the number they read themselves, and the mark that the store has paid it. No till
// is asked here. A server from before it shows nothing.
export function CourierEarningsPart({ refetchInterval }: { refetchInterval: number | false }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(EARNINGS_TEXT);
  const today = storeToday();
  const [days, setDays] = useState({ from: `${today.slice(0, 8)}01`, to: today });
  const valid = validEarningsDays(days.from, days.to);
  const earnings = useStoreEarnings(days.from, days.to, { enabled: valid, refetchInterval });
  const [asking, setAsking] = useState<CourierEarned | null>(null);
  const [done, setDone] = useState('');
  const mark = useMarkEarningsPaid();
  const money = (amount: string) => cashMoney(amount, language);
  const day = (value: string) => formatDate(`${value}T00:00:00`, language);
  if (isStoreEarningsOff(earnings.error)) return null;

  // The days of the answer: what is confirmed is what was read
  const shown = earnings.data;
  const refused = earningsRefusal(mark.error);
  const confirm = () => {
    if (!asking || !shown) return;
    hapticFeedback('medium');
    mark.mutate(
      { courierId: asking.courier.id, from: shown.from, to: shown.to, amount: asking.unpaid },
      {
        onSuccess: ({ paid }) => {
          notificationOccurred('success');
          setAsking(null);
          setDone(tx('done', { name: asking.courier.name, amount: money(paid) }));
        },
        onError: (error) => {
          logApiError("Failed to mark a courier's earnings as paid:", error);
          notificationOccurred('error');
        },
      },
    );
  };

  return (
    <section aria-label={tx('title')} className="flex flex-col gap-3">
      <div>
        <h2 className="text-headline font-bold text-fg">{tx('title')}</h2>
        <p className="text-footnote text-fg-muted">{tx('text')}</p>
      </div>
      {/* Date fields do not get narrower than their text by themselves: the page would be wider than the smallest phone */}
      <div className="grid grid-cols-2 gap-3 [&_input]:min-w-0 [&>*]:min-w-0">
        <Field label={tx('from')} error={valid ? undefined : tx('badDays')}>
          {(props) => <input {...props} type="date" className={fieldClass} max={today} value={days.from} onChange={(event) => setDays({ ...days, from: event.target.value })} />}
        </Field>
        <Field label={tx('to')}>{(props) => <input {...props} type="date" className={fieldClass} max={today} value={days.to} onChange={(event) => setDays({ ...days, to: event.target.value })} />}</Field>
      </div>
      <p role="status" className={done ? 'text-footnote font-bold text-success-soft-fg' : 'sr-only'}>
        {done}
      </p>
      {!valid ? null : earnings.isError && !shown ? (
        <InlineError title={tx('loadError')} message={dispatchErrorText(earnings.error, language)} retrying={earnings.isFetching} onRetry={() => void earnings.refetch()} />
      ) : !shown ? (
        <CardSkeletons count={2} lines={2} label={tx('loading')} />
      ) : shown.couriers.length === 0 ? (
        <Card>
          <p className="text-body text-fg-muted">{tx('empty')}</p>
        </Card>
      ) : (
        <ul className="flex flex-col gap-3">
          {shown.couriers.map((one) => (
            <li key={one.courier.id}>
              <Card className="flex flex-col gap-1" data-testid={`earned-${one.courier.id}`}>
                <div className="flex flex-wrap items-center gap-2">
                  <h3 className="min-w-0 flex-1 break-words text-body font-bold text-fg">{one.courier.name}</h3>
                  {!one.courier.active && <Pill>{tx('former')}</Pill>}
                </div>
                <p className="text-body font-bold text-fg">{tx('total', { amount: money(one.total) })}</p>
                <p className="text-footnote text-fg-muted">{tx('deliveries', { count: one.deliveries })}</p>
                {toAmount(one.in_cash_account) > 0 && <p className="text-footnote text-fg-muted">{tx('inCash', { amount: money(one.in_cash_account) })}</p>}
                {toAmount(one.paid) > 0 && <p className="text-footnote text-fg-muted">{tx('paid', { amount: money(one.paid) })}</p>}
                <p className={cx('text-body', toAmount(one.unpaid) > 0 ? 'font-bold text-warning-soft-fg' : 'text-fg')}>{toAmount(one.unpaid) > 0 ? tx('unpaid', { amount: money(one.unpaid) }) : tx('settled')}</p>
                {one.unpaid_all !== one.unpaid && <p className="text-footnote text-fg-muted">{tx('unpaidAll', { amount: money(one.unpaid_all) })}</p>}
                {toAmount(one.unpaid) > 0 && (
                  // While other days are being read the numbers on screen are the old ones'
                  <Button
                    fullWidth
                    className="mt-2"
                    disabled={earnings.isPlaceholderData}
                    aria-label={tx('markOf', { name: one.courier.name })}
                    onClick={() => {
                      hapticFeedback('light');
                      setDone('');
                      mark.reset();
                      setAsking(one);
                    }}
                  >
                    {tx('mark')}
                  </Button>
                )}
              </Card>
            </li>
          ))}
        </ul>
      )}
      {asking && shown && (
        <Dialog
          open
          hideClose
          role="alertdialog"
          busy={mark.isPending}
          title={tx('ask', { name: asking.courier.name, amount: money(asking.unpaid) })}
          description={tx('askText', { from: day(shown.from), to: day(shown.to) })}
          onClose={() => setAsking(null)}
          footer={
            <>
              <Button variant="secondary" disabled={mark.isPending} onClick={() => setAsking(null)}>
                {tx('back')}
              </Button>
              <Button loading={mark.isPending} onClick={confirm}>
                {tx('yes')}
              </Button>
            </>
          }
        >
          {mark.error && (
            <p role="alert" className="rounded-control bg-danger-soft px-3 py-2 text-footnote font-bold text-danger-soft-fg">
              {refused ? localize(refused, language) : dispatchErrorText(mark.error, language)}
            </p>
          )}
        </Dialog>
      )}
    </section>
  );
}
