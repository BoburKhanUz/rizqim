import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import { cashAmountText, cashLimitLabel, cashStanding, cashStandingText, dispatchErrorText, isCourierCashOff, useOwnCash } from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { toAmount } from '../../lib/money';
import { useLanguageStore } from '../../store/languageStore';
import { Card, cx, InlineError, Skeleton } from '../ui';
import { CashEntries } from './CashEntries';
import { CASH_TEXT } from './cashWords';

// Phase 7 (K2): the courier's own account with the store: what they owe or are owed, and what it is made of.
// `waiting`: what the orders still at the store will take (cashWaiting)
export function OwnCashCard({ refetchInterval, waiting }: { refetchInterval: number; waiting: number }) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  const own = useOwnCash({ refetchInterval });
  const [history, setHistory] = useState(false);
  const account = own.data?.pages[0];
  if (!account) {
    if (!own.isError) return <Skeleton className="h-24 rounded-card" />;
    if (isCourierCashOff(own.error)) return null;
    return <InlineError title={tx('loadError')} message={dispatchErrorText(own.error, language)} retrying={own.isFetching} onRetry={() => void own.refetch()} className="py-4" />;
  }
  const standing = cashStanding(account, waiting);
  return (
    <Card className="flex flex-col gap-2" data-testid="own-cash">
      <h2 className="text-footnote font-bold text-fg-muted">{tx('myAccount')}</h2>
      <p className={cx('text-headline font-bold', standing.kind === 'owes' ? 'text-danger-soft-fg' : 'text-fg')}>{cashStandingText(standing, language, 'own')}</p>
      {toAmount(account.held) > 0 && <p className="text-footnote text-fg-muted">{cashAmountText('ownHeld', account.held, language)}</p>}
      <p className="text-footnote text-fg-muted">{cashLimitLabel(account.limit, language, 'own')}</p>
      {own.isError && <p className="text-footnote text-fg-muted">{tx('stale')}</p>}
      <button
        type="button"
        aria-expanded={history}
        onClick={() => setHistory((value) => !value)}
        className="-mb-1 flex min-h-11 cursor-pointer items-center gap-2 border-t border-line pt-1 text-left text-footnote font-bold text-fg-muted focus-visible:outline-2 focus-visible:outline-brand"
      >
        <span className="flex-1">{tx('history')}</span>
        <ChevronDown aria-hidden="true" className={cx('size-5 shrink-0 transition-transform', history && 'rotate-180')} />
      </button>
      {history && (
        <CashEntries
          label={tx('history')}
          entries={own.data?.pages.flatMap((page) => page.entries)}
          error={null}
          fetching={own.isFetchingNextPage}
          hasMore={own.hasNextPage}
          onMore={() => void own.fetchNextPage()}
          onRetry={() => void own.refetch()}
        />
      )}
    </Card>
  );
}
