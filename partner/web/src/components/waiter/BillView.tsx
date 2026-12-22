'use client';

import { posProblemOf, usePosOrderBills, type PosOrder } from '@rizqim/staff';
import { Dialog, formatMoney, InlineError, Spinner } from '@rizqim/ui';
import { useI18n, useT } from '../I18nProvider';
import { useWaiter } from './WaiterShell';

// What the till billed and took, read only: bills are made and paid at the till
export function BillView({ order, onClose }: { order: PosOrder; onClose: () => void }) {
  const t = useT();
  const { language } = useI18n();
  const { pollMs } = useWaiter();
  const query = usePosOrderBills(order.uuid, { refetchInterval: pollMs, refetchOnMount: 'always' });
  const data = query.data;
  return (
    <Dialog open title={t('waiter_billTitle')} description={t('waiter_billHint')} closeLabel={t('waiter_close')} onClose={onClose}>
      {!data && query.isError && (
        <InlineError title={t('loadErrorTitle')} message={posProblemOf(query.error).message} retryLabel={t('waiter_retry')} onRetry={() => void query.refetch()} />
      )}
      {!data && !query.isError && <Spinner />}
      {data && (
        <div className="flex flex-col gap-3 text-footnote text-fg">
          {data.order.bills_out_of_date && <p className="font-bold text-warning-soft-fg">{t('waiter_billStale')}</p>}
          {data.bills.length === 0 && <p>{t('waiter_billNone')}</p>}
          {data.bills.map((bill) => (
            <section key={bill.uuid} className="flex flex-col gap-1 rounded-card border border-line p-3">
              <h3 className="flex justify-between gap-2 text-body font-bold">
                <span>
                  {t('waiter_billNumber', { n: bill.number })}
                  {bill.status === 'void' || bill.status === 'voided' ? ` · ${t('waiter_billVoid')}` : ''}
                </span>
                <span>{formatMoney(bill.total, language)}</span>
              </h3>
              <ul>
                {bill.items.map((item) => (
                  <li key={item.order_item_id} className="flex justify-between gap-2">
                    <span>
                      {item.product_name}
                      {item.variant_name ? ` (${item.variant_name})` : ''} × {item.quantity}
                    </span>
                    <span>{formatMoney(item.amount, language)}</span>
                  </li>
                ))}
              </ul>
            </section>
          ))}
          <dl className="flex flex-col gap-1 rounded-card bg-surface-2 p-3 font-bold">
            <div className="flex justify-between gap-2">
              <dt>{t('waiter_total')}</dt>
              <dd>{formatMoney(data.order.total_price, language)}</dd>
            </div>
            <div className="flex justify-between gap-2">
              <dt>{t('waiter_billed')}</dt>
              <dd>{formatMoney(data.order.billed_amount, language)}</dd>
            </div>
            <div className="flex justify-between gap-2">
              <dt>{t('waiter_paid')}</dt>
              <dd>{formatMoney(data.order.paid_amount, language)}</dd>
            </div>
          </dl>
        </div>
      )}
    </Dialog>
  );
}
