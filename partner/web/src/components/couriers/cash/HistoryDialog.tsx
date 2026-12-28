'use client';

import { Button, CardSkeletons, Dialog, formatDateTime, InlineError } from '@rizqim/ui';
import { cashEntryLabel, nonCashEntries, useCashEntries, type CourierCashAccount } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { StaleNote } from '../parts';
import type { NonCashEntry } from './dialogs';
import { cashMoney, signOf } from './money';
import { balanceText, cashErrorText } from './words';

// The entries of a courier's account, the newest first, 50 at a time. Nothing in it changes or disappears: a mistake is put right
// by another entry. A cash order that turns out to be paid by transfer is taken off the debt from here.
export function HistoryDialog({ account, onClose, onNonCash }: { account: CourierCashAccount; onClose: () => void; onNonCash: (entry: NonCashEntry) => void }) {
  const { t, language } = useI18n();
  const list = useCashEntries(account.courier.id);
  const entries = list.data?.pages.flatMap((page) => page.entries) ?? [];
  // An order's cash is taken off once; what undid it is newer than its `collected`, so already read
  const undoable = new Map(nonCashEntries(entries).map((entry) => [entry.uuid, entry]));

  return (
    <Dialog
      open
      title={t('cour_cash_historyTitle', { name: account.courier.name })}
      closeLabel={t('cour_dec_close')}
      onClose={onClose}
      footer={
        <Button variant="secondary" onClick={onClose}>
          {t('cour_dec_close')}
        </Button>
      }
    >
      <StaleNote show={list.isError && list.data !== undefined} />
      {list.isError && !list.data ? (
        <InlineError title={t('loadErrorTitle')} message={cashErrorText(list.error, t, language)} retryLabel={t('retry')} retrying={list.isFetching} onRetry={() => void list.refetch()} />
      ) : !list.data ? (
        <CardSkeletons count={3} lines={2} label={t('loading')} />
      ) : entries.length === 0 ? (
        <p className="py-4 text-body text-fg-muted">{t('cour_cash_historyEmpty')}</p>
      ) : (
        <ul aria-label={t('cour_cash_historyTitle', { name: account.courier.name })} className="flex flex-col divide-y divide-line">
          {entries.map((entry) => {
            const cashOrder = undoable.get(entry.uuid);
            return (
              <li key={entry.uuid} className="flex flex-col gap-1 py-3">
                <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                  <p className="min-w-0 break-words text-body font-bold text-fg">
                    {cashEntryLabel(entry.type, language)}
                    {entry.order_code && ` · ${entry.order_code}`}
                  </p>
                  <p className="text-body font-bold text-fg">
                    {signOf(entry.amount) > 0 ? '+' : ''}
                    {cashMoney(entry.amount, language)}
                  </p>
                </div>
                <p className="text-footnote text-fg-muted">
                  {formatDateTime(entry.created_at, language)}. {t('cour_cash_historyBalance', { balance: balanceText(entry.balance_after, t, language) })}
                </p>
                {entry.note && <p className="break-words text-footnote text-fg">{entry.note}</p>}
                {cashOrder && (
                  <Button variant="ghost" className="self-start" aria-label={t('cour_cash_nonCashAria', { code: cashOrder.order_code })} onClick={() => onNonCash(cashOrder)}>
                    {t('cour_cash_nonCash')}
                  </Button>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {list.hasNextPage && (
        <Button variant="secondary" className="self-start" loading={list.isFetchingNextPage} onClick={() => void list.fetchNextPage()}>
          {t('cour_del_more')}
        </Button>
      )}
    </Dialog>
  );
}
