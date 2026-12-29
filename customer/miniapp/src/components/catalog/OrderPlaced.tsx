import { useEffect, useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, CircleX, Clock, CreditCard } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { ORDERS_KEY } from '../../hooks/useOrders';
import { usePlacedOrder } from '../../hooks/usePlacedOrder';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { loadOrders } from '../../lib/customerPages';
import { showAlert } from '../../lib/dialogs';
import { formatTime } from '../../lib/format';
import { isAwaitingOnlinePayment, isPaidUndecided, payOrder } from '../../lib/orderPayment';
import { hapticFeedback } from '../../lib/telegram';
import { useBackLayer } from '../../platform/hooks';
import { useLanguageStore } from '../../store/languageStore';
import { Button, buttonClasses, Spinner } from '../ui';
import { PushAsk } from './PushAsk';

// An online order that is placed but not paid yet: its uuid (to ask for the payment link again) and until when it waits
export interface AwaitedPayment {
  orderUuid: string;
  expiresAt?: string | null;
}

// "Your order was placed": the cart shows it right after checkout, and /success shows it for an order opened by id.
// Only what is true is said: the order number the server gave, and where to follow the order. No made-up progress.
// An online order nobody paid yet is not "accepted": the screen says the payment is awaited and offers to pay
// (audit au4 F2: the payment page may have been closed, and the order is cancelled when it stays unpaid).
export function OrderPlaced({ orderNumber, awaitedPayment }: { orderNumber?: string; awaitedPayment?: AwaitedPayment | null }) {
  return awaitedPayment ? <AwaitedOrder orderNumber={orderNumber} awaitedPayment={awaitedPayment} /> : <Confirmation orderNumber={orderNumber} state="placed" />;
}

// Coming back from the payment page proves nothing: what the order is now, only the server says
function AwaitedOrder({ orderNumber, awaitedPayment }: { orderNumber?: string; awaitedPayment: AwaitedPayment }) {
  const { t } = useLanguageStore();
  const tx = checkoutTexts.use();
  const queryClient = useQueryClient();
  const order = usePlacedOrder(awaitedPayment.orderUuid);
  const [paying, setPaying] = useState(false);

  const pay = async () => {
    if (paying) return;
    hapticFeedback('medium');
    setPaying(true);
    const result = await payOrder(awaitedPayment.orderUuid);
    setPaying(false);
    if (!result.ok) {
      hapticFeedback('error');
      if (result.stale) void queryClient.invalidateQueries({ queryKey: ORDERS_KEY });
      void showAlert(t(result.messageKey));
    }
  };

  // Not read yet: it was placed a moment ago and is not paid
  const state = order === null || isAwaitingOnlinePayment(order) ? 'awaiting' : isClosed(order.status) ? 'closed' : order.payment_status === 'paid' ? 'paid' : 'placed';
  const undecided = state === 'paid' && order !== null && isPaidUndecided(order) ? tx('paidUndecided') : undefined;
  const money = state !== 'closed' ? undefined : order?.payment_status === 'paid' ? tx('closedPaid') : order?.payment_status === 'refunded' ? tx('closedRefunded') : undefined;
  const payBy = awaitedPayment.expiresAt ? formatTime(awaitedPayment.expiresAt) : '';
  return (
    <Confirmation
      orderNumber={orderNumber}
      state={state}
      note={money ?? undecided}
      payment={
        state === 'awaiting'
          ? {
              hint: `${t('orderAwaitingPaymentHint')} ${payBy ? t('orderAwaitingPaymentUntil', { time: payBy }) : ''}`,
              button: (
                <Button size="lg" fullWidth icon={CreditCard} loading={paying} onClick={() => void pay()}>
                  {paying ? t('orderPayOpening') : t('orderPay')}
                </Button>
              ),
            }
          : undefined
      }
    />
  );
}

const isClosed = (status: string) => ['canceled', 'rejected', 'refunded'].includes(status);

type PlacedState = 'placed' | 'awaiting' | 'paid' | 'closed';

const MARKS = {
  placed: { icon: CheckCircle2, classes: 'bg-success-soft text-success-soft-fg' },
  paid: { icon: CheckCircle2, classes: 'bg-success-soft text-success-soft-fg' },
  awaiting: { icon: Clock, classes: 'bg-warning-soft text-warning-soft-fg' },
  closed: { icon: CircleX, classes: 'bg-danger-soft text-danger-soft-fg' },
};

function Confirmation({ orderNumber, state, note, payment }: { orderNumber?: string; state: PlacedState; note?: string; payment?: { hint: string; button: ReactNode } }) {
  const { t } = useLanguageStore();
  const tx = checkoutTexts.use();
  const navigate = useNavigate();
  // The orders page is its own chunk, and the router navigates in a React transition: until the chunk has arrived the
  // confirmation stays on screen (the route fallback is not shown). So the chunk is fetched as soon as the order is
  // placed (a failed fetch is retried by the route itself), and the tapped link shows a spinner until the page replaces it.
  const [opening, setOpening] = useState(false);
  useEffect(() => {
    loadOrders().catch(() => {});
  }, []);
  // The installed app's back leads to the order, never to the cart it came from (nothing in Telegram)
  useBackLayer(true, () => navigate('/orders', { replace: true }));

  const { icon: Mark, classes } = MARKS[state];
  const title = { placed: t('orderPlacedTitle'), awaiting: t('orderAwaitingPaymentTitle'), paid: tx('paidTitle'), closed: tx('orderClosedTitle') }[state];

  return (
    <div className="flex flex-col items-center gap-6 px-6 pb-4 pt-16 text-center animate-fade-in">
      <span className={`flex size-20 items-center justify-center rounded-full animate-scale-up ${classes}`}>
        <Mark aria-hidden="true" className="size-10" />
      </span>
      <div className="flex flex-col gap-2">
        <h1 className="text-title font-bold text-fg">{title}</h1>
        {orderNumber && (
          <p className="text-body text-fg-muted">
            {t('orderPlacedNumber')}: <span className="font-bold text-fg">#{orderNumber}</span>
          </p>
        )}
        {payment && (
          <p className="mx-auto max-w-xs text-footnote text-fg-muted" data-testid="order-awaiting-payment">
            {payment.hint}
          </p>
        )}
        {note && <p className="mx-auto max-w-xs text-body text-fg">{note}</p>}
        {state !== 'closed' && <p className="mx-auto max-w-xs text-footnote text-fg-muted">{t('orderPlacedHint')}</p>}
      </div>
      <div className="flex w-full max-w-xs flex-col gap-2">
        {payment?.button}
        <Link
          to="/orders"
          replace
          aria-busy={opening || undefined}
          onClick={() => {
            hapticFeedback('medium');
            setOpening(true);
          }}
          className={buttonClasses({ size: 'lg', fullWidth: true, variant: payment ? 'secondary' : undefined })}
        >
          {opening && <Spinner className="size-5" />}
          {t('orderPlacedTrack')}
        </Link>
        {/* The catalog (Home) is part of the entry bundle: it opens at once, there is nothing to wait for */}
        <Link to="/" onClick={() => hapticFeedback('light')} className={buttonClasses({ variant: 'secondary', size: 'lg', fullWidth: true })}>
          {t('orderPlacedToCatalog')}
        </Link>
      </div>
      <PushAsk />
    </div>
  );
}
