import { useEffect, useState } from 'react';
import { CheckCircle2, Clock, CreditCard } from 'lucide-react';
import { Link } from 'react-router-dom';
import { loadOrders } from '../../lib/customerPages';
import { showAlert } from '../../lib/dialogs';
import { formatTime } from '../../lib/format';
import { payOrder } from '../../lib/orderPayment';
import { hapticFeedback } from '../../lib/telegram';
import { useLanguageStore } from '../../store/languageStore';
import { Button, buttonClasses, Spinner } from '../ui';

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
  const { t } = useLanguageStore();
  // The orders page is its own chunk, and the router navigates in a React transition: until the chunk has arrived the
  // confirmation stays on screen (the route fallback is not shown). So the chunk is fetched as soon as the order is
  // placed (a failed fetch is retried by the route itself), and the tapped link shows a spinner until the page replaces it.
  const [opening, setOpening] = useState(false);
  const [paying, setPaying] = useState(false);
  useEffect(() => {
    loadOrders().catch(() => {});
  }, []);

  const pay = async () => {
    if (!awaitedPayment || paying) return;
    hapticFeedback('medium');
    setPaying(true);
    const result = await payOrder(awaitedPayment.orderUuid);
    setPaying(false);
    if (!result.ok) {
      hapticFeedback('error');
      void showAlert(t(result.messageKey));
    }
  };

  const payBy = awaitedPayment?.expiresAt ? formatTime(awaitedPayment.expiresAt) : '';
  const trackClasses = buttonClasses({ size: 'lg', fullWidth: true, variant: awaitedPayment ? 'secondary' : undefined });

  return (
    <div className="flex flex-col items-center gap-6 px-6 pb-4 pt-16 text-center animate-fade-in">
      {awaitedPayment ? (
        <span className="flex size-20 items-center justify-center rounded-full bg-warning-soft text-warning-soft-fg animate-scale-up">
          <Clock aria-hidden="true" className="size-10" />
        </span>
      ) : (
        <span className="flex size-20 items-center justify-center rounded-full bg-success-soft text-success-soft-fg animate-scale-up">
          <CheckCircle2 aria-hidden="true" className="size-10" />
        </span>
      )}
      <div className="flex flex-col gap-2">
        <h1 className="text-title font-bold text-fg">{t(awaitedPayment ? 'orderAwaitingPaymentTitle' : 'orderPlacedTitle')}</h1>
        {orderNumber && (
          <p className="text-body text-fg-muted">
            {t('orderPlacedNumber')}: <span className="font-bold text-fg">#{orderNumber}</span>
          </p>
        )}
        {awaitedPayment && (
          <p className="mx-auto max-w-xs text-footnote text-fg-muted" data-testid="order-awaiting-payment">
            {t('orderAwaitingPaymentHint')} {payBy ? t('orderAwaitingPaymentUntil', { time: payBy }) : ''}
          </p>
        )}
        <p className="mx-auto max-w-xs text-footnote text-fg-muted">{t('orderPlacedHint')}</p>
      </div>
      <div className="flex w-full max-w-xs flex-col gap-2">
        {awaitedPayment && (
          <Button size="lg" fullWidth icon={CreditCard} loading={paying} onClick={() => void pay()}>
            {paying ? t('orderPayOpening') : t('orderPay')}
          </Button>
        )}
        <Link
          to="/orders"
          aria-busy={opening || undefined}
          onClick={() => {
            hapticFeedback('medium');
            setOpening(true);
          }}
          className={trackClasses}
        >
          {opening && <Spinner className="size-5" />}
          {t('orderPlacedTrack')}
        </Link>
        {/* The catalog (Home) is part of the entry bundle: it opens at once, there is nothing to wait for */}
        <Link to="/" onClick={() => hapticFeedback('light')} className={buttonClasses({ variant: 'secondary', size: 'lg', fullWidth: true })}>
          {t('orderPlacedToCatalog')}
        </Link>
      </div>
    </div>
  );
}
