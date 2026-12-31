import { Clock, ChevronRight, Phone } from 'lucide-react';
import { Link } from 'react-router-dom';
import { cx } from '@rizqim/ui';
import { shopButtonClasses, ShopButton } from '../../components/look';
import { FOCUS } from '../../components/look/classes';
import { OrderTracking } from '../../components/OrderTracking';
import { useOrderTracking } from '../../hooks/useOrderTracking';
import { checkoutTexts } from '../../i18n/extra/checkout';
import { orderCourierTexts } from '../../i18n/extra/orderCourier';
import { orderViewTexts } from '../../i18n/extra/orderView';
import { isCancellableByCustomer } from '../../lib/cancelReasons';
import { formatDateTime, formatMoney, formatOrderCode, formatTime } from '../../lib/format';
import { isAwaitingOnlinePayment, isPaidUndecided } from '../../lib/orderPayment';
import { getPaymentMethodLabel } from '../../lib/paymentMethod';
import { formatPickupTime } from '../../lib/pickupTime';
import { hapticFeedback } from '../../lib/telegram';
import { useLanguageStore } from '../../store/languageStore';
import type { Order } from '../../types';
import { OrderNotices } from './OrderNotices';
import { OrderSteps } from './OrderSteps';
import { dishCount, headlineOf, storeNameOf } from './orderView';
import type { Paying } from './usePayOrder';

const FLEET_KEYS: Record<string, 'fleetSearching' | 'fleetFound' | 'fleetStore' | undefined> = { searching: 'fleetSearching', found: 'fleetFound', store: 'fleetStore' };

const isToday = (value: string) => new Date(value).toDateString() === new Date().toDateString();

// An open order: what is happening now in big words, how far it is, the code for the courier, the map, and what is needed at
// the door. On the list it leads to the order's own page; there (`onPage`) the header above already names the order.
export function OrderHero({ order, paying, onPage = false }: { order: Order; paying: Paying; onPage?: boolean }) {
  const { t, language } = useLanguageStore();
  const tx = orderViewTexts.use();
  const tc = checkoutTexts.use();
  const courier = orderCourierTexts.use();
  const code = formatOrderCode(order);
  const storeName = storeNameOf(order);
  const unpaid = isAwaitingOnlinePayment(order);
  const headline = headlineOf(order);
  // Where the store follows its couriers, the lines under it say where this one is: nothing here that they may contradict
  const tracked = useOrderTracking(order);
  // Who brings it; the price is the same whoever does. A state this version does not know is not shown
  const fleetKey = order.fleet && FLEET_KEYS[order.fleet.state];
  const count = dishCount(order);
  const way = tx(order.type === 'delivery' ? 'withDelivery' : order.type === 'pickup' ? 'withPickup' : 'withDineIn');
  const method = getPaymentMethodLabel(order.payment_method, t);

  return (
    <article data-testid="order-card" className="flex flex-col">
      <div className={cx('-mx-5 flex flex-col bg-soft px-5 pt-[18px]', order.delivery_code ? 'pb-12' : 'pb-6')}>
        {!onPage && (
          <p className="mb-3.5 flex flex-wrap justify-between gap-x-3 text-note font-semibold">
            <span className="min-w-0 break-words">
              {storeName && (
                <>
                  <span data-testid="order-store">{storeName}</span>,{' '}
                </>
              )}
              <span className="whitespace-nowrap select-text">{code}</span>
            </span>
            <span className="whitespace-nowrap">{isToday(order.created_at) ? tx('given', { time: formatTime(order.created_at) }) : formatDateTime(order.created_at, language)}</span>
          </p>
        )}

        {unpaid ? (
          // Audit au4 F2: an online order nobody paid yet, with the button that opens the payment page
          <div data-testid="order-awaiting-payment">
            <div className="flex items-center gap-3">
              <span aria-hidden="true" className="flex size-[46px] shrink-0 items-center justify-center rounded-full bg-sun text-on-sun">
                <Clock className="size-6" />
              </span>
              <h2 className="min-w-0 text-screen font-extrabold break-words">{t('orderAwaitingPaymentTitle')}</h2>
            </div>
            <p className="mt-2 text-item break-words">
              {order.payment_expires_at ? `${tx('payText')} ${t('orderAwaitingPaymentUntil', { time: formatTime(order.payment_expires_at) })}` : t('orderAwaitingPaymentHint')}
            </p>
            <ShopButton kind="main" fullWidth className="mt-4" loading={paying.uuid === order.uuid} disabled={paying.off || (paying.uuid !== null && paying.uuid !== order.uuid)} onClick={() => paying.pay(order)}>
              {paying.uuid === order.uuid ? t('orderPayOpening') : `${t('orderPay')} · ${formatMoney(order.total_price, language)}`}
            </ShopButton>
          </div>
        ) : (
          <>
            <h2 className="text-hero font-extrabold break-words">{headline ? (order.delivery_code && !tracked ? courier('title') : tx(headline.title)) : order.status}</h2>
            {headline?.hint && !tracked && !isPaidUndecided(order) && <p className="mt-1.5 text-item break-words">{tx(headline.hint)}</p>}
          </>
        )}

        {isPaidUndecided(order) && (
          <p className="mt-1.5 text-item break-words" data-testid="order-paid-undecided">
            {tc('paidUndecided')}
            {isCancellableByCustomer(order) && ` ${tc('paidUndecidedCancel')}`}
          </p>
        )}
        {fleetKey && (
          <p className="mt-1.5 text-item font-bold break-words" data-testid="order-fleet">
            {t(fleetKey)}
          </p>
        )}
        {/* P6-13: the number the counter calls ("Buyurtmangiz tayyor, raqam N") */}
        {order.queue_number != null && (
          <p className="mt-3 flex flex-wrap items-baseline gap-x-2 text-item font-bold" data-testid="order-queue-number">
            {t('queueNumberLabel')}: <span className="text-hero font-extrabold">{order.queue_number}</span>
          </p>
        )}
        {/* P6-34: a pickup for later */}
        {order.pickup_at && (
          <p className="mt-3 flex flex-wrap items-baseline gap-x-2 text-item font-bold" data-testid="order-pickup-at">
            <span>{t('pickupAtLabel')}:</span> <span className="text-main font-extrabold whitespace-nowrap">{formatPickupTime(order.pickup_at, language)}</span>
          </p>
        )}

        {/* Not yet the restaurant's until it is paid */}
        {!(unpaid && order.status === 'new') && (
          <div className="mt-6 empty:hidden">
            <OrderSteps order={order} />
          </div>
        )}
      </div>

      <div className={cx('-mx-1 empty:hidden', order.delivery_code ? '-mt-7' : 'mt-4')}>
        <OrderTracking order={order} view={tracked} />
      </div>

      <div className="mt-4 empty:hidden">
        <OrderNotices order={order} />
      </div>

      {!onPage && (
        <div className="flex items-center gap-3 pt-3.5 pb-3">
          <Link to={`/orders/${order.uuid}`} onClick={() => hapticFeedback('light')} className={cx('flex min-h-[46px] min-w-0 flex-1 items-center gap-2 rounded-control', FOCUS)}>
            <span className="min-w-0 flex-1">
              <strong className="block text-headline font-bold break-words">
                {formatMoney(order.total_price, language)}, {order.payment_method === 'cash' ? method.toLowerCase() : method}
              </strong>
              <span className="block text-note break-words text-fg-muted">{count > 0 ? `${tx('dishes', { n: count })}, ${way}` : way}</span>
            </span>
            <span className="sr-only">{tx('open', { code })}</span>
            <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-muted" />
          </Link>
          {order.store_phone && (
            <a href={`tel:${order.store_phone}`} aria-label={`${tx('store')}. ${t('callStore')}: ${order.store_phone}`} onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: 'soft', size: 'sm', className: 'shrink-0' })}>
              <Phone aria-hidden="true" className="size-[19px]" />
              {tx('store')}
            </a>
          )}
        </div>
      )}
    </article>
  );
}
