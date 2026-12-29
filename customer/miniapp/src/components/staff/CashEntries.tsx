import { cashEntryLabel, cashText, dispatchErrorText, nonCashEntries, type CashEntry } from '@rizqim/staff';
import { useStaffText } from '../../hooks/useStaffText';
import { formatDateTime, formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { useLanguageStore } from '../../store/languageStore';
import { Button, InlineError, Skeleton } from '../ui';
import { CASH_TEXT } from './cashWords';

interface CashEntriesProps {
  label: string;
  entries: CashEntry[] | undefined;
  error: unknown;
  fetching: boolean;
  hasMore: boolean;
  onMore: () => void;
  onRetry: () => void;
  // The staff's view: the customer of this order had paid by a transfer
  onNonCash?: (order: { uuid: string; code: string; total: string }) => void;
}

// What makes up a courier's balance, the newest first. Plus: the courier owes more; minus: less.
export function CashEntries({ label, entries, error, fetching, hasMore, onMore, onRetry, onNonCash }: CashEntriesProps) {
  const language = useLanguageStore((state) => state.language);
  const tx = useStaffText(CASH_TEXT);
  if (!entries) {
    if (error) return <InlineError title={tx('loadError')} message={dispatchErrorText(error, language)} retrying={fetching} onRetry={onRetry} className="py-4" />;
    return (
      <div role="status" aria-label={tx('loading')}>
        <Skeleton className="h-16 rounded-control" />
      </div>
    );
  }
  if (entries.length === 0) return <p className="text-footnote text-fg-muted">{tx('historyEmpty')}</p>;
  const movable = new Map((onNonCash ? nonCashEntries(entries) : []).map((entry) => [entry.uuid, entry]));
  const nonCashButton = (uuid: string) => {
    const entry = movable.get(uuid);
    if (!entry) return null;
    const words = cashText('non_cash', language);
    return (
      <Button variant="secondary" className="mt-1" aria-label={tx('actionOf', { name: entry.order_code, action: words })} onClick={() => onNonCash?.({ uuid: entry.order_uuid, code: entry.order_code, total: entry.amount })}>
        {words}
      </Button>
    );
  };
  return (
    <div className="flex flex-col gap-2">
      <ul aria-label={label} className="flex flex-col divide-y divide-line">
        {entries.map((entry) => (
          <li key={entry.uuid} className="flex items-start justify-between gap-3 py-2">
            <div className="min-w-0 flex-1">
              <p className="break-words text-footnote font-medium text-fg">
                {cashEntryLabel(entry.type, language)}
                {entry.order_code && ` · ${entry.order_code}`}
              </p>
              <p className="text-caption text-fg-muted">{formatDateTime(entry.created_at, language)}</p>
              {entry.note && <p className="break-words text-caption text-fg-muted">{entry.note}</p>}
              {nonCashButton(entry.uuid)}
            </div>
            <span className="shrink-0 whitespace-nowrap text-footnote font-bold text-fg">
              {toAmount(entry.amount) > 0 ? '+' : '−'}
              {formatMoney(Math.abs(toAmount(entry.amount)), language)}
            </span>
          </li>
        ))}
      </ul>
      {hasMore && (
        <Button variant="secondary" fullWidth loading={fetching} onClick={onMore}>
          {tx('more')}
        </Button>
      )}
    </div>
  );
}
