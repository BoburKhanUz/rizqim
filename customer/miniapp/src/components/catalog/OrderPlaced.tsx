import { useEffect, useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Check, Clock, X } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { ORDERS_KEY } from '../../hooks/useOrders';
import { usePlacedOrder } from '../../hooks/usePlacedOrder';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { loadOrders } from '../../lib/customerPages';
import { showAlert } from '../../lib/dialogs';
import { formatMoney, formatTime } from '../../lib/format';
import { isAwaitingOnlinePayment, isPaidUndecided, payOrder } from '../../lib/orderPayment';
import { useSubPageOpen } from '../../lib/subPage';
import { hapticFeedback } from '../../lib/telegram';
import { platform } from '../../platform';
import { useBackLayer } from '../../platform/hooks';
import { useLanguageStore } from '../../store/languageStore';
import { cx, Spinner } from '../ui';
import { ActionBar, ShopButton, shopButtonClasses } from '../look';
import { PushAsk } from './PushAsk';

// An online order that is placed but not paid yet: its uuid (to ask for the payment link again) and until when it waits
export interface AwaitedPayment {
  orderUuid: string;
  expiresAt?: string | null;
}

// What the page that placed it knows of the order; what it does not know is not shown
export interface PlacedSummary {
  storeName?: string;
  // How long the delivery takes, as it was quoted
  minutes?: number | null;
  // The server's total
  total?: number | null;
}

// "Your order was placed": the cart shows it right after checkout, and /success shows it for an order opened by id.
// Only what is true is said: the order number the server gave, and where to follow the order. No made-up progress.
// An online order nobody paid yet is not "accepted": the screen says the payment is awaited and offers to pay
// (audit au4 F2: the payment page may have been closed, and the order is cancelled when it stays unpaid).
export function OrderPlaced({ orderNumber, awaitedPayment, summary }: { orderNumber?: string; awaitedPayment?: AwaitedPayment | null; summary?: PlacedSummary }) {
  return awaitedPayment
    ? <AwaitedOrder orderNumber={orderNumber} awaitedPayment={awaitedPayment} summary={summary} />
    : <Confirmation orderNumber={orderNumber} state="placed" summary={summary} />;
}

// Coming back from the payment page proves nothing: what the order is now, only the server says
function AwaitedOrder({ orderNumber, awaitedPayment, summary }: { orderNumber?: string; awaitedPayment: AwaitedPayment; summary?: PlacedSummary }) {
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
      summary={summary}
      note={money ?? undecided}
      payment={
        state === 'awaiting'
          ? {
              hint: `${t('orderAwaitingPaymentHint')} ${payBy ? t('orderAwaitingPaymentUntil', { time: payBy }) : ''}`,
              button: (
                <ShopButton kind="main" fullWidth loading={paying} onClick={() => void pay()}>
                  {paying ? t('orderPayOpening') : t('orderPay')}
                </ShopButton>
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
  placed: { icon: Check, classes: 'bg-success text-on-success' },
  paid: { icon: Check, classes: 'bg-success text-on-success' },
  awaiting: { icon: Clock, classes: 'bg-sun text-on-sun' },
  closed: { icon: X, classes: 'bg-danger-soft text-danger-soft-fg' },
};

interface ConfirmationProps {
  orderNumber?: string;
  state: PlacedState;
  summary?: PlacedSummary;
  note?: string;
  payment?: { hint: string; button: ReactNode };
}

function Confirmation({ orderNumber, state, summary, note, payment }: ConfirmationProps) {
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
  // No tabs: the ways on are the buttons
  useSubPageOpen('end');

  const { icon: Mark, classes } = MARKS[state];
  const title = { placed: t('orderPlacedTitle'), awaiting: t('orderAwaitingPaymentTitle'), paid: tx('paidTitle'), closed: tx('orderClosedTitle') }[state];
  const rows = [
    orderNumber && { label: t('orderPlacedNumber'), value: `#${orderNumber}` },
    summary?.storeName && { label: t('orderPlacedStore'), value: summary.storeName },
    summary?.minutes && { label: t('cartCourier'), value: t('quoteEta', { n: summary.minutes }) },
  ].filter((row) => Boolean(row)) as { label: string; value: string }[];
  const total = summary?.total ?? null;

  return (
    <div className="flex flex-col px-5 pt-[min(8rem,15svh)] pb-4 animate-fade-in">
      <div className="flex flex-col items-center text-center">
        <span className={cx('flex size-[116px] items-center justify-center rounded-full animate-scale-up', classes)}>
          <Mark aria-hidden="true" className="size-[58px]" />
        </span>
        <h1 className="mt-6 text-hero font-extrabold text-fg">{title}</h1>
        {payment && (
          <p className="mt-2 max-w-xs text-item text-fg-muted" data-testid="order-awaiting-payment">
            {payment.hint}
          </p>
        )}
        {note && <p className="mt-2 max-w-xs text-item font-semibold text-fg">{note}</p>}
        {/* Telegram's bot tells the customer; the installed app may have no notifications */}
        {state === 'placed' && <p className="mt-2 max-w-xs text-item text-fg-muted">{t(platform.kind === 'app' ? 'orderPlacedHint' : 'orderPlacedWait')}</p>}
        {(state === 'paid' || state === 'awaiting') && <p className="mt-2 max-w-xs text-note text-fg-muted">{t('orderPlacedHint')}</p>}
      </div>
      {(rows.length > 0 || total !== null) && (
        <dl className="mt-7 flex flex-col gap-2 rounded-photo bg-soft px-4.5 py-4 text-body">
          {rows.map((row) => (
            <div key={row.label} className="flex flex-wrap justify-between gap-x-3">
              <dt className="text-fg-muted">{row.label}</dt>
              <dd className="ml-auto max-w-full text-right font-bold break-words text-fg">{row.value}</dd>
            </div>
          ))}
          {total !== null && (
            <div className="flex flex-wrap items-baseline justify-between gap-x-3 text-main font-extrabold text-fg">
              <dt>{t('total')}</dt>
              <dd className="ml-auto text-right">{formatMoney(total)}</dd>
            </div>
          )}
        </dl>
      )}
      <PushAsk />
      <ActionBar>
        {payment?.button}
        <Link
          to="/orders"
          replace
          aria-busy={opening || undefined}
          onClick={() => {
            hapticFeedback('medium');
            setOpening(true);
          }}
          className={shopButtonClasses({ kind: payment ? 'soft' : 'main', fullWidth: true })}
        >
          {opening && <Spinner className="size-5" />}
          {t('orderPlacedTrack')}
        </Link>
        {/* The catalog (Home) is part of the entry bundle: it opens at once, there is nothing to wait for */}
        <Link to="/" onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: payment ? 'link' : 'soft', fullWidth: true })}>
          {t('orderPlacedToCatalog')}
        </Link>
      </ActionBar>
    </div>
  );
}
