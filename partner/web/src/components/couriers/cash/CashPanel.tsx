'use client';

import { useState } from 'react';
import { Wallet } from 'lucide-react';
import { Button, Card, CardSkeletons, cx, EmptyState, formatDateTime, InlineError, Pill } from '@rizqim/ui';
import { cashAmountText, cashMost, cashToHandOver, dueBeyondDebt, isStaffApiError, useCourierCashAccounts, useOpenCashMoves, type CourierCashAccount } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { useLiveOrders } from '../../shell/LiveOrders';
import { Part, StaleNote } from '../parts';
import { AmountDialog, LimitDialog, NonCashDialog, type AmountAction, type NonCashEntry } from './dialogs';
import { EarningsPart } from './EarningsPart';
import { HistoryDialog } from './HistoryDialog';
import { addMoney, cashMoney, signOf } from './money';
import { balanceText, cashErrorText, limitText } from './words';

type Asking =
  | { what: AmountAction | 'limit' | 'history'; account: CourierCashAccount }
  | { what: 'nonCash'; account: CourierCashAccount; entry: NonCashEntry };

// The couriers' accounts (courier_cash.manage): who owes whom, and what is done about it. Former and blocked couriers stay in the
// list while money is open. The limit of one courier is a setting of the store and needs staff.manage, as on the server.
export function CashPanel({ permissions, onDone }: { permissions: readonly string[]; onDone: (message: string | null) => void }) {
  const { t, language } = useI18n();
  const { courierPollInterval } = useLiveOrders();
  const accounts = useCourierCashAccounts({ refetchInterval: courierPollInterval, retry: false });
  const [asking, setAsking] = useState<Asking | null>(null);
  const mayLimit = permissions.includes('staff.manage');
  // The orders are searched with orders.view; without it a debt is written down without an order
  const mayFindOrder = permissions.includes('orders.view');
  const close = () => setAsking(null);
  const done = (message: string) => {
    onDone(message);
    close();
  };

  const all = accounts.data ?? [];
  const total = (sign: 1 | -1) => all.filter((one) => signOf(one.balance) === sign).reduce((sum, one) => addMoney(String(sum), one.balance), 0);
  const [owes, owed] = [total(1), total(-1)];
  // The server's routes are there before its accounts are (501): not a fault, and trying again now changes nothing
  const notYet = isStaffApiError(accounts.error) && accounts.error.reason === 'not_implemented';

  return (
    <>
      <Part title={t('cour_cash_title')} text={t('cour_cash_text')}>
        <StaleNote show={accounts.isError && accounts.data !== undefined} />
        {accounts.isError && !accounts.data ? (
          notYet ? (
            <Card>
              <EmptyState icon={Wallet} title={t('cour_cash_notYetTitle')} text={t('cour_cash_err_notYet')} className="py-8" />
            </Card>
          ) : (
            <InlineError title={t('loadErrorTitle')} message={cashErrorText(accounts.error, t, language)} retryLabel={t('retry')} retrying={accounts.isFetching} onRetry={() => void accounts.refetch()} />
          )
        ) : !accounts.data ? (
          <CardSkeletons count={2} lines={4} label={t('loading')} />
        ) : all.length === 0 ? (
          <Card>
            <EmptyState icon={Wallet} title={t('cour_cash_empty')} text={t('cour_cash_emptyText')} className="py-8" />
          </Card>
        ) : (
          <>
            {(owes > 0 || owed < 0) && (
              <div className="flex flex-col gap-0.5 text-body text-fg">
                {owes > 0 && <p className="font-bold">{t('cour_cash_total', { amount: cashMoney(owes, language) })}</p>}
                {owed < 0 && <p>{t('cour_cash_totalOwed', { amount: cashMoney(-owed, language) })}</p>}
              </div>
            )}
            <ul aria-label={t('cour_cash_title')} className="grid grid-cols-1 items-stretch gap-3 lg:grid-cols-2">
              {all.map((account) => (
                <li key={account.courier.id} className="min-w-0">
                  <AccountCard
                    account={account}
                    mayLimit={mayLimit}
                    onAsk={(what) => {
                      onDone(null);
                      setAsking({ what, account });
                    }}
                  />
                </li>
              ))}
            </ul>
          </>
        )}

        {/* The account as it was when the dialog opened: the confirmation is about the balance the person saw */}
        {asking && asking.what !== 'limit' && asking.what !== 'history' && asking.what !== 'nonCash' && <AmountDialog action={asking.what} account={asking.account} mayFindOrder={mayFindOrder} onClose={close} onDone={done} />}
        {asking?.what === 'limit' && <LimitDialog account={asking.account} onClose={close} onDone={done} />}
        {asking?.what === 'history' && <HistoryDialog account={asking.account} onClose={close} onNonCash={(entry) => setAsking({ what: 'nonCash', account: asking.account, entry })} />}
        {asking?.what === 'nonCash' && <NonCashDialog account={asking.account} entry={asking.entry} onClose={close} onDone={done} />}
      </Part>
      <EarningsPart pollInterval={courierPollInterval} onDone={onDone} />
    </>
  );
}

function AccountCard({ account, mayLimit, onAsk }: { account: CourierCashAccount; mayLimit: boolean; onAsk: (what: AmountAction | 'limit' | 'history') => void }) {
  const { t, language } = useI18n();
  const { courier, balance, held } = account;
  const sign = signOf(balance);
  // With an unanswered movement the button stays although nothing is left to take: it has to be settled
  const open = useOpenCashMoves(courier.id);
  return (
    <Card className="flex h-full flex-col gap-3" data-testid={`cash-${courier.id}`}>
      <div className="flex flex-wrap items-center gap-2">
        <h3 className="min-w-0 flex-1 break-words text-headline font-bold text-fg">{courier.name}</h3>
        {!courier.active && <Pill tone="neutral">{t('cour_cash_gone')}</Pill>}
      </div>
      <div>
        <p className={cx('text-body font-bold', sign > 0 ? 'text-warning-soft-fg' : sign < 0 ? 'text-info-soft-fg' : 'text-fg')}>{balanceText(balance, t, language)}</p>
        {sign < 0 && <p className="text-footnote text-fg-muted">{t('cour_cash_owedWhy')}</p>}
      </div>
      {signOf(held) !== 0 && (
        <div className="text-footnote">
          <p className="font-medium text-fg">{t('cour_cash_held', { amount: cashMoney(held, language) })}</p>
          <p className="text-fg-muted">{t('cour_cash_heldWhy')}</p>
        </div>
      )}
      {account.due_orders.length > 0 && (
        <div className="rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg">
          <p className="font-bold">{t('cour_cash_due')}</p>
          <ul>
            {account.due_orders.map((order) => (
              <li key={order.delivery_uuid}>
                {order.order_code}
                {signOf(dueBeyondDebt(account, order.due)) > 0 && `: ${cashMoney(dueBeyondDebt(account, order.due), language)}`}
              </li>
            ))}
          </ul>
          <p className="mt-1 font-bold">{cashAmountText('toHandOver', cashToHandOver(account), language)}</p>
        </div>
      )}
      <div className="text-footnote text-fg-muted">
        <p>
          <span className="font-medium text-fg">{t('cour_cash_limitLabel')}</span> {limitText(account.limit, t, language)}
        </p>
        {account.limit_own && <p>{t('cour_cash_limitOwn')}</p>}
        <p>{account.last_received_at ? t('cour_cash_last', { time: formatDateTime(account.last_received_at, language) }) : t('cour_cash_never')}</p>
      </div>
      <div role="group" aria-label={t('cour_cash_actions', { name: courier.name })} className="mt-auto flex flex-wrap gap-2 border-t border-line pt-3">
        {(signOf(cashMost('receive', account) ?? 0) > 0 || open.includes('receive')) && <Button onClick={() => onAsk('receive')}>{t('cour_cash_receive')}</Button>}
        {(signOf(cashMost('payout', account) ?? 0) > 0 || open.includes('payout')) && <Button onClick={() => onAsk('payout')}>{t('cour_cash_payout')}</Button>}
        <Button variant="secondary" onClick={() => onAsk('history')}>
          {t('cour_cash_history')}
        </Button>
        {mayLimit && courier.active && (
          <Button variant="secondary" onClick={() => onAsk('limit')}>
            {t('cour_cash_limit')}
          </Button>
        )}
        {(sign > 0 || open.includes('shortage')) && (
          <Button variant="ghost" onClick={() => onAsk('shortage')}>
            {t('cour_cash_shortage')}
          </Button>
        )}
        <Button variant="ghost" onClick={() => onAsk('charge')}>
          {t('cour_cash_charge')}
        </Button>
      </div>
    </Card>
  );
}
