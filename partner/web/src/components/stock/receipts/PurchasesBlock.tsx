'use client';

import Link from 'next/link';
import { Camera, ShoppingBasket } from 'lucide-react';
import { Button, buttonClasses, Card, CardSkeletons, EmptyState, formatDateTime, formatMoney, InlineError, Pill } from '@rizqim/ui';
import { useStockPurchases, type StockPurchase } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { describeError } from '../../menu/serverError';
import { DataTable, Td, Th } from '../../reports/ui';
import { photoHref } from '../../stockphoto/kind';

// "Bozorlik chiqimlari": the cash the shifts paid out for food in the last month, not yet received first (the server's order)
// `photo`: entering from photos is switched on, and is offered beside the form.
export function PurchasesBlock({ branchId, from, to, photo = false, onReceive }: { branchId: number; from: string; to: string; photo?: boolean; onReceive: (purchase: StockPurchase) => void }) {
  const { t, language } = useI18n();
  const query = useStockPurchases({ branch_id: branchId, from, to });
  const list = query.data?.purchases ?? [];
  // The server says whether this person is sent so'm figures
  const money = query.data?.sees_money === true;
  const sum = (value: string | undefined) => (value == null ? '—' : formatMoney(value, language));

  // The page of the photos has room only for what there is
  if (photo && query.isSuccess && list.length === 0) return null;
  return (
    <Card className="flex flex-col gap-3" aria-label={t('rcpt_purchases')}>
      <div>
        <h2 className="text-headline font-bold text-fg">{t('rcpt_purchases')}</h2>
        <p className="text-footnote text-fg-muted">{t('rcpt_purchasesHint')}</p>
      </div>
      {query.isPending ? (
        <CardSkeletons count={1} lines={3} label={t('loading')} />
      ) : query.isError ? (
        <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : list.length === 0 ? (
        <EmptyState icon={ShoppingBasket} title={t('rcpt_purchasesEmpty')} />
      ) : (
        <DataTable caption={t('rcpt_purchases')}>
          <thead>
            <tr>
              <Th>{t('rcpt_colDate')}</Th>
              <Th>{t('rcpt_colCategory')}</Th>
              <Th>{t('rcpt_colWho')}</Th>
              {money && <Th numeric>{t('rcpt_colSpent')}</Th>}
              <Th numeric>{t('rcpt_colReceived')}</Th>
              <Th />
            </tr>
          </thead>
          <tbody>
            {list.map((purchase) => (
              <tr key={purchase.uuid}>
                <Td muted className="whitespace-nowrap">
                  {formatDateTime(purchase.created_at, language)}
                </Td>
                <Td>
                  {t(`rcpt_cat_${purchase.category}`)}
                  {purchase.note && <span className="block text-footnote text-fg-muted">{purchase.note}</span>}
                </Td>
                <Td muted>{purchase.user_name ?? '—'}</Td>
                {money && <Td numeric>{sum(purchase.amount)}</Td>}
                <Td numeric>{!purchase.received ? <Pill tone="warning">{t('rcpt_notReceived')}</Pill> : money ? sum(purchase.received_amount) : <Pill tone="success">{t('rcpt_received')}</Pill>}</Td>
                <Td>
                  {photo ? (
                    <div className="flex gap-2">
                      <Link href={photoHref(branchId, purchase.uuid)} className={buttonClasses({ variant: 'secondary', className: 'whitespace-nowrap' })}>
                        <Camera aria-hidden="true" className="size-4.5 shrink-0" />
                        {t('ph_start')}
                      </Link>
                      <Button variant="ghost" className="whitespace-nowrap" onClick={() => onReceive(purchase)}>
                        {t('ph_by_hand')}
                      </Button>
                    </div>
                  ) : (
                    <Button variant="secondary" onClick={() => onReceive(purchase)}>
                      {t('rcpt_receive')}
                    </Button>
                  )}
                </Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
    </Card>
  );
}
