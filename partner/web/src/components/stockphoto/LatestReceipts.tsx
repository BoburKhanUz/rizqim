'use client';

import { useState } from 'react';
import { ChevronDown, PackagePlus } from 'lucide-react';
import { Button, CardSkeletons, cx, EmptyState, formatDateTime, formatMoney, InlineError, Pill } from '@rizqim/ui';
import { formatQuantityNumber, useStockReceipts, type StockReceipt } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { DEFAULT_TIMEZONE } from '../reports/period';
import { LIST } from '../photo/styles';
import { VoidDialog } from '../stock/receipts/ReceiptList';
import { paperOf, whenText } from './words';

// "Oxirgi kirimlar": one line each; a press opens what came in, the paper it is from, and the way to void it.
export function LatestReceipts({ branchId, canManage, onVoided }: { branchId: number; canManage: boolean; onVoided: () => void }) {
  const { t } = useI18n();
  const query = useStockReceipts(branchId);
  const [voiding, setVoiding] = useState<StockReceipt | null>(null);
  const list = query.data?.pages.flatMap((page) => page.receipts) ?? [];
  const money = query.data?.pages[0]?.sees_money === true;

  return (
    <section aria-label={t('sph_receipts')} className="flex flex-col gap-3">
      <h2 className="px-0.5 text-footnote font-bold text-fg-muted">{t('sph_receipts')}</h2>
      {query.isPending ? (
        <CardSkeletons count={1} lines={3} label={t('loading')} />
      ) : query.isError && !query.data ? (
        <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : list.length === 0 ? (
        <EmptyState icon={PackagePlus} title={t('rcpt_listEmpty')} />
      ) : (
        <ul className={LIST}>
          {list.map((receipt) => (
            <ReceiptRow key={receipt.uuid} receipt={receipt} money={money} canVoid={canManage} onVoid={() => setVoiding(receipt)} />
          ))}
        </ul>
      )}
      {query.hasNextPage && (
        <Button variant="secondary" className="self-center" loading={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>
          {t('rcpt_more')}
        </Button>
      )}
      {voiding && (
        <VoidDialog
          receipt={voiding}
          onClose={() => setVoiding(null)}
          onDone={() => {
            setVoiding(null);
            onVoided();
          }}
        />
      )}
    </section>
  );
}

function ReceiptRow({ receipt, money, canVoid, onVoid }: { receipt: StockReceipt; money: boolean; canVoid: boolean; onVoid: () => void }) {
  const { t, language } = useI18n();
  const timezone = useAccess()?.timezone ?? DEFAULT_TIMEZONE;
  const [open, setOpen] = useState(false);
  const voided = Boolean(receipt.voided_at);
  const paper = paperOf(receipt, { t, language });
  return (
    <li>
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen((old) => !old)}
        className="flex w-full items-center gap-3 px-4 py-[11px] text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand"
      >
        <span className="flex min-w-0 flex-1 flex-wrap justify-between gap-x-3">
          <span className="min-w-0">
            <span className="block text-body font-bold text-fg">{whenText(receipt.received_at, timezone, { t, language })}</span>
            <span className="block text-footnote text-fg-muted">
              {t('sph_count', { n: receipt.lines.length })}
              {voided && (
                <span className="ml-2 inline-block">
                  <Pill tone="danger">{t('rcpt_voided')}</Pill>
                </span>
              )}
            </span>
          </span>
          <span className="ml-auto min-w-0 text-right">
            {money && receipt.total_amount != null && <span className={cx('block text-body font-bold tabular-nums text-fg', voided && 'line-through')}>{formatMoney(receipt.total_amount, language)}</span>}
            {receipt.created_by_name && <span className="block text-footnote text-fg-muted [overflow-wrap:anywhere]">{receipt.created_by_name}</span>}
          </span>
        </span>
        <ChevronDown aria-hidden="true" className={cx('size-5 shrink-0 text-fg-subtle', open && 'rotate-180')} />
      </button>
      {open && (
        <div className="flex flex-col gap-2 px-4 pb-3 text-body text-fg">
          <ul className={cx('flex flex-col gap-1', voided && 'text-fg-muted line-through')}>
            {receipt.lines.map((line, index) => (
              <li key={`${line.ingredient_id}-${index}`} className="flex flex-wrap justify-between gap-x-3">
                <span className="min-w-0 [overflow-wrap:anywhere]">{line.name ?? '—'}</span>
                <span className="ml-auto tabular-nums text-fg-muted">
                  {formatQuantityNumber(Number(line.quantity), language)} {line.base_unit ? t(`rcpt_u_${line.base_unit}`) : ''}
                  {money && line.amount != null ? ` · ${formatMoney(line.amount, language)}` : ''}
                </span>
              </li>
            ))}
          </ul>
          {[paper, receipt.cash_movement_uuid ? t('rcpt_fromExpense') : '', receipt.note, receipt.void_reason].filter(Boolean).map((text) => (
            <p key={String(text)} className="text-footnote text-fg-muted [overflow-wrap:anywhere]">
              {text}
            </p>
          ))}
          {canVoid && !voided && (
            <Button variant="ghost" className="-ml-3 self-start" aria-label={t('rcpt_voidNamed', { date: formatDateTime(receipt.received_at, language) })} onClick={onVoid}>
              {t('rcpt_void')}
            </Button>
          )}
        </div>
      )}
    </li>
  );
}
