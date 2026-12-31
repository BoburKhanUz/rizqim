import { Banknote } from 'lucide-react';
import { SoftNotice } from '../../components/look';
import { getCustomerCancelReasonLabel } from '../../lib/cancelReasons';
import { formatMoney } from '../../lib/format';
import { useLanguageStore } from '../../store/languageStore';
import type { Order } from '../../types';
import { moneyOf } from './orderView';

// Where the money of an order is, and why it was cancelled: on the list and on the order's own page alike
export function OrderNotices({ order }: { order: Order }) {
  const { t, language } = useLanguageStore();
  const money = moneyOf(order);
  const hasReason = (order.status === 'canceled' || order.status === 'rejected') && (order.cancel_reason || order.cancel_note);
  if (!money.byStore && !money.key && money.lines.length === 0 && !hasReason) return null;

  return (
    <div className="flex flex-col gap-2.5">
      {money.byStore && (
        <div data-testid="order-refund-by-store">
          <SoftNotice icon={Banknote} title={t(money.byStore)} />
        </div>
      )}
      {(money.key || money.lines.length > 0) && (
        <div data-testid="order-money">
          <SoftNotice icon={Banknote} title={money.key ? t(money.key) : undefined}>
            {money.lines.length > 0 &&
              money.lines.map(([key, sum]) => (
                <p key={key}>
                  {t(key)}: <span className="font-bold whitespace-nowrap text-fg">{formatMoney(sum, language)}</span>
                </p>
              ))}
          </SoftNotice>
        </div>
      )}
      {hasReason && (
        <div className="flex flex-col gap-0.5 rounded-button bg-danger-soft px-4 py-3.5 text-note break-words text-danger-soft-fg">
          <span className="font-bold">{t(order.status === 'rejected' ? 'orderRejectReason' : 'orderCancelReason')}</span>
          {order.cancel_reason && <span>{getCustomerCancelReasonLabel(order.cancel_reason, language)}</span>}
          {order.cancel_note && <span className="select-text">"{order.cancel_note}"</span>}
        </div>
      )}
    </div>
  );
}
