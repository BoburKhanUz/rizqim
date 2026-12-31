import type { ReactNode } from 'react';
import { Banknote, Clock, CreditCard, MapPin, MessageSquare, Phone, TriangleAlert } from 'lucide-react';
import { Link } from 'react-router-dom';
import { ActionBar, BAND, ListRow, ShopButton, shopButtonClasses } from '../../components/look';
import { OrderReceipts } from '../../components/OrderReceipts';
import { SellerInfo } from '../../components/SellerInfo';
import { cx, PageHeader } from '../../components/ui';
import { useFullScreenPage } from '../../components/navigation/fullScreen';
import { orderViewTexts } from '../../i18n/extra/orderView';
import { isCancellableByCustomer } from '../../lib/cancelReasons';
import { formatDateTime, formatMoney, formatOrderCode, formatTime } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { isAwaitingOnlinePayment } from '../../lib/orderPayment';
import { getOrderStatusLook } from '../../lib/orderStatus';
import { getPaymentMethodLabel } from '../../lib/paymentMethod';
import { formatPickupTime } from '../../lib/pickupTime';
import { formatLineQuantity, isMeasuredUnit } from '../../lib/quantity';
import { hapticFeedback } from '../../lib/telegram';
import { useLanguageStore } from '../../store/languageStore';
import type { Order, OrderItem, PaymentStatus } from '../../types';
import { AddressText } from '../address/AddressText';
import { OrderHero } from './OrderHero';
import { OrderNotices } from './OrderNotices';
import { isOpenOrder, moneyOf, storeNameOf } from './orderView';
import type { Paying } from './usePayOrder';

// The colour of the payment status text (a *-soft-fg token: readable on the page in both themes)
const PAYMENT_STATUS_TEXT: Record<PaymentStatus, { labelKey: `paymentStatus_${PaymentStatus}`; color: string }> = {
  pending: { labelKey: 'paymentStatus_pending', color: 'text-warning-soft-fg' },
  paid: { labelKey: 'paymentStatus_paid', color: 'text-success-soft-fg' },
  failed: { labelKey: 'paymentStatus_failed', color: 'text-danger-soft-fg' },
  cancelled: { labelKey: 'paymentStatus_cancelled', color: 'text-danger-soft-fg' },
  expired: { labelKey: 'paymentStatus_expired', color: 'text-fg-muted' },
  refunded: { labelKey: 'paymentStatus_refunded', color: 'text-info-soft-fg' },
};

function Sum({ label, note, children }: { label: ReactNode; note?: ReactNode; children: ReactNode }) {
  return (
    <div className="flex items-baseline justify-between gap-3">
      <dt className="min-w-0 break-words text-fg-muted">
        {label}
        {note}
      </dt>
      <dd className="shrink-0 font-semibold whitespace-nowrap">{children}</dd>
    </div>
  );
}

function Dish({ item }: { item: OrderItem }) {
  const { t, language } = useLanguageStore();
  const tx = orderViewTexts.use();
  return (
    <li className="flex items-start justify-between gap-3.5 py-2.5">
      <span className="min-w-0 flex-1">
        <strong className="block text-item font-bold break-words">{item.product_name || t('orderItemFallback')}</strong>
        <span className="block text-note break-words text-fg-muted">
          {item.variant_name && <span>{item.variant_name}, </span>}
          <span className="whitespace-nowrap">{isMeasuredUnit(item.unit) ? formatLineQuantity(item.quantity, item.unit, language) : tx('pieces', { n: item.quantity })}</span>
        </span>
        {item.combo_parts?.map((part, index) => (
          <span key={`combo-${index}`} className="block text-note break-words text-fg-muted">
            {part.label}
          </span>
        ))}
        {item.modifiers?.map((modifier) => (
          <span key={modifier.uuid} className="block text-note break-words text-fg-muted">
            {modifier.name}
            {modifier.quantity > 1 ? ` × ${modifier.quantity}` : ''}
          </span>
        ))}
      </span>
      <strong className="shrink-0 text-body leading-[22px] font-bold whitespace-nowrap">
        {formatMoney(item.total_price ? toAmount(item.total_price) : toAmount(item.unit_price) * item.quantity, language)}
      </strong>
    </li>
  );
}

function Status({ order }: { order: Order }) {
  const { t, language } = useLanguageStore();
  const { icon: Icon, badge, labelKey } = getOrderStatusLook(order.status);
  const statusKey = moneyOf(order).statusKey ?? labelKey;
  return (
    <div className="flex flex-col gap-2.5">
      <div className={cx('flex items-center gap-3 rounded-photo px-[18px] py-4', badge)} data-testid="order-status">
        <Icon aria-hidden="true" className="size-[26px] shrink-0" />
        <strong className="min-w-0 text-headline font-extrabold break-words">{statusKey ? t(statusKey) : order.status}</strong>
      </div>
      <OrderNotices order={order} />
      {order.queue_number != null && (
        <p className="text-item" data-testid="order-queue-number">
          {t('queueNumberLabel')}: <strong className="font-bold">{order.queue_number}</strong>
        </p>
      )}
      {order.pickup_at && (
        <p className="text-item" data-testid="order-pickup-at">
          <span>{t('pickupAtLabel')}:</span> <strong className="font-bold whitespace-nowrap">{formatPickupTime(order.pickup_at, language)}</strong>
        </p>
      )}
    </div>
  );
}

// An online order nobody paid yet: until when, and what it is, before everything else
function Unpaid({ order }: { order: Order }) {
  const { t, language } = useLanguageStore();
  const tx = orderViewTexts.use();
  const until = order.payment_expires_at ? t('orderAwaitingPaymentUntil', { time: '{{time}}' }).split('{{time}}') : null;
  const rows: [string, ReactNode][] = [[t('orderId'), formatOrderCode(order)]];
  const storeName = storeNameOf(order);
  if (storeName) rows.push([tx('store'), <span key="store" data-testid="order-store">{storeName}</span>]);
  if (order.status !== 'new') {
    const { labelKey } = getOrderStatusLook(order.status);
    rows.push([t('status'), <span key="status" data-testid="order-status">{labelKey ? t(labelKey) : order.status}</span>]);
  }
  if (order.queue_number != null) rows.push([t('queueNumberLabel'), <span key="queue" data-testid="order-queue-number">{order.queue_number}</span>]);
  if (order.pickup_at) rows.push([t('pickupAtLabel'), <span key="pickup" data-testid="order-pickup-at" className="whitespace-nowrap">{formatPickupTime(order.pickup_at, language)}</span>]);
  return (
    <div className="flex flex-col items-center gap-3 pt-6 text-center">
      <span aria-hidden="true" className="flex size-[116px] items-center justify-center rounded-full bg-sun text-on-sun">
        <Clock className="size-14" />
      </span>
      <div data-testid="order-awaiting-payment">
        <h2 className="mt-3 text-hero font-extrabold break-words">{t('orderAwaitingPaymentTitle')}</h2>
        <p className="mt-2 text-item break-words text-fg-muted">
          {until ? (
            <>
              {tx('payText')} {until[0]}
              <strong className="font-bold text-fg">{formatTime(order.payment_expires_at)}</strong>
              {until[1]}
            </>
          ) : (
            t('orderAwaitingPaymentHint')
          )}
        </p>
      </div>
      <dl className="mt-3 flex w-full flex-col gap-2.5 rounded-photo bg-soft px-[18px] py-4 text-left">
        {rows.map(([label, value]) => (
          <div key={label} className="flex flex-wrap items-baseline justify-between gap-x-3">
            <dt className="text-fg-muted">{label}</dt>
            <dd className="min-w-0 font-semibold break-words">{value}</dd>
          </div>
        ))}
        <div className="flex flex-wrap items-baseline justify-between gap-x-3 text-headline font-extrabold">
          <dt>{t('total')}</dt>
          <dd className="whitespace-nowrap">{formatMoney(order.total_price, language)}</dd>
        </div>
      </dl>
    </div>
  );
}

interface OrderPageProps {
  order: Order;
  paying: Paying;
  onCancel: (order: Order) => void;
}

// One order: where it is (or how it ended), what is in it, what it cost, where it goes, and what can be done about it
export function OrderPage({ order, paying, onCancel }: OrderPageProps) {
  const { t, language } = useLanguageStore();
  const tx = orderViewTexts.use();
  const code = formatOrderCode(order);
  const storeName = storeNameOf(order);
  const unpaid = isAwaitingOnlinePayment(order);
  const open = isOpenOrder(order);
  const canceled = order.status === 'canceled' || order.status === 'rejected';
  const paymentStatus = PAYMENT_STATUS_TEXT[order.payment_status]; // undefined for a status this app doesn't know yet
  const packaging = order.packaging_lines?.filter((line) => !line.removed) ?? [];
  const cancellable = isCancellableByCustomer(order);
  useFullScreenPage(unpaid);

  const complain = (className: string) => (
    <Link to={`/complaints?orderId=${order.id}`} state={{ orderId: order.id }} onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: 'soft', className })}>
      {t('orderComplain')}
    </Link>
  );
  const cancel = cancellable && (
    <ShopButton kind="soft" disabled={paying.off} onClick={() => onCancel(order)} className="min-w-0 flex-1 text-danger-soft-fg">
      {t('orderCancel')}
    </ShopButton>
  );

  return (
    <div className="flex flex-col px-5 pb-4">
      <PageHeader back title={tx('orderTitle', { code })} subtitle={formatDateTime(order.created_at, language)} />

      {unpaid ? (
        <Unpaid order={order} />
      ) : (
        <div className="mt-2 mb-2 flex flex-col gap-2.5">
          {storeName && (
            <p className="text-item font-bold break-words" data-testid="order-store">
              {storeName}
            </p>
          )}
          {open ? <OrderHero order={order} paying={paying} onPage /> : <Status order={order} />}
        </div>
      )}

      <ul aria-label={tx('items')} className={cx('flex flex-col py-1', unpaid && 'mt-5 border-t-8 border-soft -mx-5 px-5')}>
        {order.items?.map((item, index) => <Dish key={index} item={item} />)}
      </ul>

      <dl className={cx(BAND, 'flex flex-col gap-1.5 py-4')}>
        <Sum label={t('subtotal')}>{formatMoney(order.subtotal, language)}</Sum>
        {toAmount(order.discount) > 0 && <Sum label={tx('discount')}>−{formatMoney(order.discount, language)}</Sum>}
        {/* P6-34: the packaging lines, each its own line (a removed one is not shown) */}
        {packaging.map((line) => (
          <div key={line.rule_id} data-testid="order-packaging-line">
            <Sum label={line.name} note={<> × {line.quantity} <span className="text-note">({t('packagingLabel')})</span></>}>
              {formatMoney(toAmount(line.amount), language)}
            </Sum>
          </div>
        ))}
        {order.type !== 'dine_in' && (
          <Sum label={order.type === 'delivery' ? tx('delivery') : t('pickup')}>{toAmount(order.delivery_price) > 0 ? formatMoney(order.delivery_price, language) : tx('free')}</Sum>
        )}
        <div className="mt-1 flex items-baseline justify-between gap-3 text-headline font-extrabold">
          <dt>{t('total')}</dt>
          <dd className="whitespace-nowrap">{formatMoney(order.total_price, language)}</dd>
        </div>
      </dl>

      <div className={cx(BAND, 'divide-y divide-line py-1')}>
        {order.address && (
          <ListRow
            icon={MapPin}
            title={<span className="select-text"><AddressText>{order.address}</AddressText></span>}
            note={t(order.type === 'delivery' ? 'deliveryAddress' : 'pickupAddress')}
          />
        )}
        <ListRow
          icon={order.payment_method === 'cash' ? Banknote : CreditCard}
          title={getPaymentMethodLabel(order.payment_method, t)}
          note={t('orderPaymentMethod')}
          value={
            <>
              <span className="sr-only">{t('orderPaymentStatus')}: </span>
              <span className={cx('text-body font-bold', paymentStatus?.color ?? 'text-fg')}>{paymentStatus ? t(paymentStatus.labelKey) : order.payment_status}</span>
            </>
          }
        />
        {order.store_phone && (
          <a href={`tel:${order.store_phone}`} onClick={() => hapticFeedback('light')} className="flex min-h-[62px] items-center gap-3.5 py-2 focus-visible:outline-2 focus-visible:outline-brand">
            <Phone aria-hidden="true" className="size-[22px] shrink-0" />
            <span className="min-w-0">
              <span className="block text-item font-bold break-words">{order.store_phone}</span>
              <span className="block text-note text-fg-muted">{t('callStore')}</span>
            </span>
          </a>
        )}
        {order.notes && <ListRow icon={MessageSquare} title={<span className="select-text">"{order.notes}"</span>} note={tx('note')} />}
      </div>

      {/* Wave P: the fiscal receipts (sale, refund) and who sold the order */}
      {((order.receipts?.length ?? 0) > 0 || order.seller) && (
        <div className="flex flex-col gap-3 pt-3 empty:hidden">
          <OrderReceipts receipts={order.receipts} />
          <SellerInfo seller={order.seller} />
        </div>
      )}

      {(unpaid || canceled) && (
        <div className="flex flex-wrap gap-3 pt-3">
          {complain('min-w-0 flex-1')}
          {cancel}
        </div>
      )}

      <ActionBar>
        {unpaid ? (
          <>
            <ShopButton kind="main" fullWidth loading={paying.uuid === order.uuid} disabled={paying.off} onClick={() => paying.pay(order)}>
              {paying.uuid === order.uuid ? t('orderPayOpening') : t('orderPay')}
            </ShopButton>
            <Link to="/" className={shopButtonClasses({ kind: 'soft', fullWidth: true })}>
              {tx('home')}
            </Link>
          </>
        ) : canceled ? (
          <Link to="/stores" onClick={() => hapticFeedback('light')} className={shopButtonClasses({ kind: 'main', fullWidth: true })}>
            {tx('otherStore')}
          </Link>
        ) : (
          <div className="flex gap-3">
            {complain('min-w-0 flex-1 px-3')}
            {cancel}
            {order.status === 'delivered' && (
              <Link to={`/orders/${order.uuid}/rate`} onClick={() => hapticFeedback('medium')} className={shopButtonClasses({ kind: 'ink', className: 'min-w-0 flex-1 px-3' })}>
                {t('orderRate')}
              </Link>
            )}
          </div>
        )}
      </ActionBar>
    </div>
  );
}

export function OrderNotFound() {
  const tx = orderViewTexts.use();
  return (
    <div className="flex flex-col px-5 pb-4">
      <PageHeader back title={tx('notFound')} />
      <div className="flex flex-col items-center gap-3 py-14 text-center">
        <span aria-hidden="true" className="flex size-[116px] items-center justify-center rounded-full bg-soft">
          <TriangleAlert className="size-12" />
        </span>
        <p className="mt-2 max-w-xs text-item break-words text-fg-muted">{tx('notFoundText')}</p>
        <Link to="/orders" replace className={shopButtonClasses({ kind: 'ink', className: 'mt-2' })}>
          {tx('toOrders')}
        </Link>
      </div>
    </div>
  );
}
