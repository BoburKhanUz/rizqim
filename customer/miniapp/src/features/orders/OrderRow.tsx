import { Link } from 'react-router-dom';
import { cx } from '@rizqim/ui';
import { FOCUS } from '../../components/look/classes';
import { formatDate, formatMoney, formatOrderCode } from '../../lib/format';
import { getOrderStatusLook } from '../../lib/orderStatus';
import { hapticFeedback } from '../../lib/telegram';
import { useLanguageStore } from '../../store/languageStore';
import type { Order } from '../../types';
import { OrderNotices } from './OrderNotices';
import { moneyOf, storeNameOf } from './orderView';

// A finished order in the history: a line that leads to its page, and under it what became of its money
export function OrderRow({ order }: { order: Order }) {
  const { t, language } = useLanguageStore();
  const code = formatOrderCode(order);
  const storeName = storeNameOf(order);
  const { icon: Icon, badge, labelKey } = getOrderStatusLook(order.status);
  const statusKey = moneyOf(order).statusKey ?? labelKey;
  return (
    <article data-testid="order-card" className="flex flex-col pb-2.5 not-has-[>:nth-child(2)]:pb-0">
      <Link to={`/orders/${order.uuid}`} onClick={() => hapticFeedback('light')} className={cx('flex items-center gap-3.5 rounded-control py-2.5', FOCUS)}>
        <span aria-hidden="true" data-testid="order-status-mark" className={cx('flex size-[54px] shrink-0 items-center justify-center rounded-field', badge)}>
          <Icon className="size-6" />
        </span>
        <span className="min-w-0 flex-1">
          <strong className="block text-item font-bold break-words" data-testid={storeName ? 'order-store' : undefined}>
            {storeName || code}
          </strong>
          <span className="block text-note break-words text-fg-muted">
            <span>{statusKey ? t(statusKey) : order.status}</span>, <span className="whitespace-nowrap">{formatDate(order.created_at, language)}</span>
            {storeName && (
              <>
                {', '}
                <span className="whitespace-nowrap">{code}</span>
              </>
            )}
          </span>
        </span>
        <strong className="shrink-0 text-body font-bold whitespace-nowrap">{formatMoney(order.total_price, language)}</strong>
      </Link>
      <OrderNotices order={order} />
    </article>
  );
}
