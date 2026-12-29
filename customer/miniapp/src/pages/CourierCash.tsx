import { useState } from 'react';
import { ChevronDown, MapPinOff, ShieldAlert, Wallet } from 'lucide-react';
import {
  CASH_PERMISSION,
  cashAccountActions,
  cashAmountText,
  cashLimitLabel,
  cashMark,
  cashMost,
  cashStanding,
  cashStandingText,
  cashText,
  cashToHandOver,
  cashWaiting,
  courierContact,
  dispatchErrorText,
  dispatchText,
  dueBeyondDebt,
  useCashEntries,
  useCourierCashAccounts,
  useLiveCouriers,
  useMyPermissions,
  useOpenDeliveries,
  useOpenCashMoves,
  type CashAccountAction,
  type CourierCashAccount,
  type Delivery,
  type LiveCourier,
} from '@rizqim/staff';
import { CashEntries } from '../components/staff/CashEntries';
import { CashIssues } from '../components/staff/CashIssues';
import { CashMarkPill } from '../components/staff/CashMarkPill';
import { CashMoveDialog } from '../components/staff/CashMoveDialog';
import { CASH_TEXT } from '../components/staff/cashWords';
import { CourierEarningsPart } from '../components/staff/CourierEarningsPart';
import { Pill } from '../components/staff/Pill';
import { Button, Card, CardSkeletons, cx, EmptyState, InlineError, PageHeader } from '../components/ui';
import { useStaffCash } from '../hooks/useKeptCash';
import { useStaffText } from '../hooks/useStaffText';
import { toAmount } from '../lib/money';
import { getPollInterval, POLL_INTERVAL_MS } from '../lib/polling';
import { hapticFeedback } from '../lib/telegram';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { useRealtimeStore } from '../store/realtimeStore';

type CashOrder = { uuid: string; code: string; total: string };
const NO_DELIVERIES: Delivery[] = [];
// Offered beside the field: what the courier has to hand over, or all there is to give back or to write off
const OFFER = { receive: cashToHandOver, payout: (account: CourierCashAccount) => account.max_payout, shortage: (account: CourierCashAccount) => account.balance, charge: () => undefined };

// Phase 7 (K2): the couriers' cash for a manager without a computer: who owes, who has paid for which order, taking and
// giving money, and what has to be decided. Opened from the orders screen of a store whose server keeps the cash.
export default function CourierCash() {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const { kept, unknown, app } = useStaffCash();
  const permissions = useMyPermissions({ enabled: kept });
  const pollMs = getPollInterval(POLL_INTERVAL_MS.managerOrders, useRealtimeStore((state) => state.connected));
  const may = permissions.data?.permissions ?? [];
  const mayCash = kept && may.includes(CASH_PERMISSION);
  const accounts = useCourierCashAccounts({ enabled: mayCash, refetchInterval: pollMs });
  // Which order waits for whom; without orders.assign_courier only what the account itself lists
  const seesDeliveries = mayCash && may.includes('orders.assign_courier');
  const deliveries = useOpenDeliveries({ enabled: seesDeliveries, refetchInterval: pollMs });
  // K3: when each phone was last heard; a store that does not follow its couriers is asked this once
  const live = useLiveCouriers({ enabled: seesDeliveries, refetchInterval: pollMs, onlyTracked: true });

  const header = <PageHeader title={tx('title')} subtitle={tx('subtitle')} back />;
  const page = (children: React.ReactNode) => (
    <div className="flex flex-col gap-4 px-4 pt-2 animate-fade-in">
      {header}
      {children}
    </div>
  );

  // Opened directly on a new device
  if (unknown && app.loading) return page(<CardSkeletons count={3} lines={3} label={tx('loading')} />);
  if (unknown && app.failed) return page(<InlineError title={tx('loadError')} onRetry={app.retry} />);
  if (!kept) return page(<EmptyState icon={Wallet} title={tx('offTitle')} text={tx('offText')} />);
  const failed = permissions.isError && !permissions.data ? permissions : accounts.isError && !accounts.data ? accounts : null;
  if (failed) return page(<InlineError title={tx('loadError')} message={dispatchErrorText(failed.error, language)} retrying={failed.isFetching} onRetry={() => void failed.refetch()} />);
  if (permissions.data && !mayCash) return page(<EmptyState icon={ShieldAlert} title={tx('noRightTitle')} text={tx('noRightText')} />);
  if (!accounts.data) return page(<CardSkeletons count={3} lines={3} label={tx('loading')} />);

  const open = deliveries.data ?? NO_DELIVERIES;
  const waitingFor = (account: CourierCashAccount) => open.filter((delivery) => delivery.courier?.id === account.courier.id && cashMark(account, delivery) !== null);
  // Whoever has something to settle first; the rest as the server lists them
  const rank = (account: CourierCashAccount) => (account.due_orders.length > 0 ? 0 : toAmount(account.balance) !== 0 || toAmount(account.held) > 0 ? 1 : 2);
  const sorted = [...accounts.data].sort((a, b) => rank(a) - rank(b));
  return page(
    <>
      {accounts.isError && <p className="text-footnote text-fg-muted">{tx('stale')}</p>}
      <CashIssues permissions={may} refetchInterval={pollMs} />
      {sorted.length === 0 ? (
        <EmptyState icon={Wallet} title={tx('emptyTitle')} text={tx('emptyText')} />
      ) : (
        <ul className="flex flex-col gap-3">
          {sorted.map((account) => (
            <li key={account.courier.id}>
              <Account account={account} live={live.data?.find((one) => one.courier.id === account.courier.id)} waiting={waitingFor(account)} toTake={cashWaiting(open.filter((delivery) => delivery.courier?.id === account.courier.id))} listed={!seesDeliveries || !deliveries.data} permissions={may} />
            </li>
          ))}
        </ul>
      )}
      <CourierEarningsPart refetchInterval={pollMs} />
    </>,
  );
}

// `waiting`: their orders at the store that say something about cash; `toTake`: what all of those will take
function Account({ account, live, waiting, toTake, listed, permissions }: { account: CourierCashAccount; live: LiveCourier | undefined; waiting: Delivery[]; toTake: number; listed: boolean; permissions: readonly string[] }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const viewerId = useAuthStore((state) => state.user?.id ?? null);
  const [action, setAction] = useState<CashAccountAction | null>(null);
  const [history, setHistory] = useState(false);
  const [done, setDone] = useState('');
  const [nonCash, setNonCash] = useState<CashOrder | null>(null);
  const { name } = account.courier;
  const standing = cashStanding(account, toTake);
  const contact = live ? courierContact(live, language) : null;
  const actions = cashAccountActions(account, permissions, viewerId, useOpenCashMoves(account.courier.id));
  const written = ({ balance }: { balance: string }) => {
    setAction(null);
    setNonCash(null);
    // What the account became is on the card; said here only when it is a debt or nothing
    const owes = toAmount(balance);
    setDone(tx('done', { standing: owes < 0 ? '' : cashStandingText(owes > 0 ? { kind: 'owes', amount: balance } : { kind: 'even' }, language) }).trim());
  };
  return (
    <Card className="flex flex-col gap-3">
      <article aria-label={name} className="flex flex-col gap-3">
        <div className="flex flex-col gap-1">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="min-w-0 flex-1 break-words text-body font-bold text-fg">{name}</h2>
            {!account.courier.active && <Pill>{tx('former')}</Pill>}
          </div>
          <p className={cx('text-body font-bold', standing.kind === 'owes' ? 'text-danger-soft-fg' : 'text-fg')}>{cashStandingText(standing, language)}</p>
          {toAmount(account.held) > 0 && <p className="text-footnote text-fg-muted">{cashAmountText('held', account.held, language)}</p>}
          <p className="text-footnote text-fg-muted">{cashLimitLabel(account.limit, language)}</p>
          {contact && (
            <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-footnote text-fg-muted">
              <Pill tone={contact.online ? 'success' : 'danger'}>{contact.label}</Pill>
              {contact.seen}
            </p>
          )}
        </div>
        {contact?.mock && (
          <p className="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg">
            <MapPinOff aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            <span>
              <span className="block font-bold">{contact.mock}</span> {dispatchText('mockLocationHint', language)}
            </span>
          </p>
        )}

        {waiting.length > 0 && (
          <ul aria-label={tx('ordersOf', { name })} className="flex flex-col gap-2">
            {waiting.map((delivery) => (
              <li key={delivery.uuid} className="flex flex-col gap-1">
                <span className="text-footnote font-bold text-fg">{delivery.order_code}</span>
                <CashMarkPill account={account} delivery={delivery} besideDebt />
              </li>
            ))}
          </ul>
        )}
        {listed && account.due_orders.length > 0 && (
          <ul aria-label={tx('ordersOf', { name })} className="flex flex-col gap-1">
            {account.due_orders.map((order) => (
              <li key={order.delivery_uuid} className="text-footnote text-warning-soft-fg">
                <span className="font-bold">{order.order_code}</span>
                {toAmount(dueBeyondDebt(account, order.due)) > 0 && `: ${cashAmountText('markOwes', dueBeyondDebt(account, order.due), language)}`}
              </li>
            ))}
          </ul>
        )}

        {account.due_orders.length > 0 && <p className="text-footnote font-bold text-warning-soft-fg">{cashAmountText('toHandOver', cashToHandOver(account), language)}</p>}

        <p role="status" className={done ? 'text-footnote font-bold text-success-soft-fg' : 'sr-only'}>
          {done}
        </p>
        {actions.length > 0 && (
          <div className="flex flex-col gap-2">
            {actions.map((kind) => (
              <Button
                key={kind}
                fullWidth
                variant={kind === 'receive' ? 'primary' : 'secondary'}
                aria-label={tx('actionOf', { name, action: cashText(kind, language) })}
                onClick={() => {
                  hapticFeedback('light');
                  setDone('');
                  setAction(kind);
                }}
              >
                {cashText(kind, language)}
              </Button>
            ))}
          </div>
        )}

        <button
          type="button"
          aria-expanded={history}
          onClick={() => setHistory((value) => !value)}
          className="-mb-1 flex min-h-11 cursor-pointer items-center gap-2 border-t border-line pt-1 text-left text-footnote font-bold text-fg-muted focus-visible:outline-2 focus-visible:outline-brand"
        >
          <span className="flex-1">{tx('history')}</span>
          <ChevronDown aria-hidden="true" className={cx('size-5 shrink-0 transition-transform', history && 'rotate-180')} />
        </button>
        {history && <History courierId={account.courier.id} name={name} onNonCash={account.courier.id === viewerId ? undefined : setNonCash} />}
      </article>
      {action && <CashMoveDialog kind={action} courier={account.courier} balance={account.balance} max={cashMost(action, account)} offer={OFFER[action](account)} onClose={() => setAction(null)} onDone={written} />}
      {nonCash && <CashMoveDialog kind="non_cash" courier={account.courier} order={nonCash} onClose={() => setNonCash(null)} onDone={written} />}
    </Card>
  );
}

function History({ courierId, name, onNonCash }: { courierId: number; name: string; onNonCash: ((order: CashOrder) => void) | undefined }) {
  const tx = useStaffText(CASH_TEXT);
  const entries = useCashEntries(courierId);
  return (
    <CashEntries
      label={tx('historyOf', { name })}
      entries={entries.data?.pages.flatMap((page) => page.entries)}
      error={entries.error}
      fetching={entries.isFetching}
      hasMore={entries.hasNextPage}
      onMore={() => void entries.fetchNextPage()}
      onRetry={() => void entries.refetch()}
      onNonCash={onNonCash}
    />
  );
}
