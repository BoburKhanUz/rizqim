'use client';

import Link from 'next/link';
import { useMemo, useState } from 'react';
import { Undo2 } from 'lucide-react';
import { Button, Card, formatDate, formatOrderCode, InlineError, Section, Skeleton } from '@rizqim/ui';
import { SETTLE_EARLIER_MAX, useRefundsOwed, type OwedRefund } from '@/lib/api/orders';
import { errorText } from '@/lib/errors';
import { useT } from '../I18nProvider';
import { SettledEarlierDialog } from './OrderDialogs';
import { exactMoney } from './ordersModel';

// L review, D4: money to be returned by hand that nobody wrote down as returned. Refunds made before RIZQIM could record
// them are marked here several at once, and no customer is told; a refund made today is marked on its order's card.

const OWED_BY = { store_own_account: 'orders_owedByStore', store_cash: 'orders_owedByCash' } as const;

export function RefundsOwedSection({ onDone }: { onDone: (message: string) => void }) {
  const t = useT();
  const owed = useRefundsOwed();
  const [open, setOpen] = useState(false);
  const [picked, setPicked] = useState<ReadonlySet<string>>(new Set());
  const [confirming, setConfirming] = useState(false);
  const rows = useMemo(() => owed.data?.pages.flatMap((page) => page.data) ?? [], [owed.data]);
  const count = owed.data?.pages[0]?.count ?? 0;
  // Only what is still on the list, with the sum on screen
  const chosen = rows.filter((row) => picked.has(row.uuid));

  if (owed.isError && !owed.data) {
    return (
      <div className="mb-4 max-w-5xl">
        <InlineError title={t('orders_owedLoadError')} message={errorText(owed.error, t)} retryLabel={t('retry')} retrying={owed.isFetching} onRetry={() => void owed.refetch()} />
      </div>
    );
  }
  if (!owed.data) return <Skeleton className="mb-4 h-14 max-w-5xl" />;
  if (count === 0) return null;

  const toggle = (uuid: string, on: boolean) =>
    setPicked((previous) => {
      const next = new Set(previous);
      if (on) next.add(uuid);
      else next.delete(uuid);
      return next;
    });

  return (
    <Section title={t('orders_owedTitle', { count })} className="mb-4 max-w-5xl">
      <Card padded={false}>
        <div className="flex flex-wrap items-center gap-3 px-4 py-3">
          <Undo2 aria-hidden="true" className="size-4 shrink-0 text-warning-soft-fg" />
          <p className="min-w-0 flex-1 basis-60 text-footnote text-fg">{t('orders_owedText')}</p>
          <Button variant="ghost" aria-expanded={open} onClick={() => setOpen((value) => !value)}>
            {open ? t('orders_owedHide') : t('orders_owedShow')}
          </Button>
        </div>
        {open && (
          <>
            <ul aria-label={t('orders_owedList')} className="divide-y divide-line border-t border-line">
              {rows.map((row) => (
                <OwedRow key={row.uuid} row={row} checked={picked.has(row.uuid)} onChange={(on) => toggle(row.uuid, on)} />
              ))}
            </ul>
            <div className="flex flex-wrap items-center gap-2 border-t border-line px-4 py-3">
              {owed.hasNextPage && (
                <Button variant="ghost" loading={owed.isFetchingNextPage} onClick={() => void owed.fetchNextPage()}>
                  {t('orders_loadMore')}
                </Button>
              )}
              <Button variant="ghost" onClick={() => setPicked(chosen.length > 0 ? new Set() : new Set(rows.slice(0, SETTLE_EARLIER_MAX).map((row) => row.uuid)))}>
                {chosen.length > 0 ? t('orders_owedPickNone') : t('orders_owedPickAll', { count: Math.min(rows.length, SETTLE_EARLIER_MAX) })}
              </Button>
              <Button variant="secondary" disabled={chosen.length === 0 || chosen.length > SETTLE_EARLIER_MAX} onClick={() => setConfirming(true)}>
                {t('orders_owedSettle', { count: chosen.length })}
              </Button>
              {chosen.length > SETTLE_EARLIER_MAX && (
                <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
                  {t('orders_owedTooMany', { max: SETTLE_EARLIER_MAX })}
                </p>
              )}
            </div>
          </>
        )}
      </Card>
      {confirming && (
        <SettledEarlierDialog
          orders={chosen}
          onClose={() => setConfirming(false)}
          onDone={(message) => {
            setConfirming(false);
            setPicked(new Set());
            onDone(message);
          }}
        />
      )}
    </Section>
  );
}

function OwedRow({ row, checked, onChange }: { row: OwedRefund; checked: boolean; onChange: (on: boolean) => void }) {
  const t = useT();
  const code = formatOrderCode(row);
  const since = row.since ?? row.created_at;
  return (
    <li className="flex items-center gap-3 px-4 py-2">
      <label className="flex min-h-11 min-w-0 flex-1 cursor-pointer items-center gap-3">
        <input type="checkbox" className="size-5 shrink-0 accent-[var(--color-brand)]" checked={checked} onChange={(event) => onChange(event.target.checked)} />
        <span className="min-w-0 break-words text-footnote text-fg">
          {[code, row.store?.name, exactMoney(row.amount), t(row.refund_by ? OWED_BY[row.refund_by] : 'orders_owedByRizqim'), since ? formatDate(since, 'uz') : null].filter(Boolean).join(' · ')}
        </span>
      </label>
      <Link href={`/orders/${row.uuid}`} aria-label={t('orders_open', { code })} className="inline-flex min-h-11 items-center text-footnote font-bold text-fg underline">
        {t('orders_owedCard')}
      </Link>
    </li>
  );
}
