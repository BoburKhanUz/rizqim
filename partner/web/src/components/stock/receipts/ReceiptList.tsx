'use client';

import { useState } from 'react';
import { PackagePlus } from 'lucide-react';
import { Button, Card, CardSkeletons, ConfirmDialog, EmptyState, Field, fieldClass, formatDateTime, formatMoney, InlineError, Pill } from '@rizqim/ui';
import { formatQuantityNumber, useStockReceipts, useVoidStockReceipt, type StockReceipt } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { describeError } from '../../menu/serverError';
import { DataTable, Td, Th } from '../../reports/ui';
import { paperOf } from '../../stockphoto/words';

export function ReceiptList({ branchId, canManage, onVoided }: { branchId: number; canManage: boolean; onVoided: () => void }) {
  const { t, language } = useI18n();
  const query = useStockReceipts(branchId);
  const [voiding, setVoiding] = useState<StockReceipt | null>(null);
  const list = query.data?.pages.flatMap((page) => page.receipts) ?? [];
  // The server says whether this person is sent so'm figures
  const money = query.data?.pages[0]?.sees_money === true;

  return (
    <Card className="flex flex-col gap-3" aria-label={t('rcpt_list')}>
      <h2 className="text-headline font-bold text-fg">{t('rcpt_list')}</h2>
      {query.isPending ? (
        <CardSkeletons count={1} lines={3} label={t('loading')} />
      ) : query.isError && !query.data ? (
        <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : list.length === 0 ? (
        <EmptyState icon={PackagePlus} title={t('rcpt_listEmpty')} />
      ) : (
        <DataTable caption={t('rcpt_list')}>
          <thead>
            <tr>
              <Th>{t('rcpt_colDate')}</Th>
              <Th>{t('rcpt_colLines')}</Th>
              {money && <Th numeric>{t('rcpt_colTotal')}</Th>}
              <Th>{t('rcpt_colWho')}</Th>
              <Th />
            </tr>
          </thead>
          <tbody>
            {list.map((receipt) => (
              <tr key={receipt.uuid}>
                <Td muted className="whitespace-nowrap">
                  {formatDateTime(receipt.received_at, language)}
                  {receipt.cash_movement_uuid && <span className="block text-caption">{t('rcpt_fromExpense')}</span>}
                </Td>
                <Td>
                  <ul className={receipt.voided_at ? 'text-fg-muted line-through' : undefined}>
                    {receipt.lines.map((line, index) => (
                      <li key={`${line.ingredient_id}-${index}`}>
                        {line.name ?? '—'}: {formatQuantityNumber(Number(line.quantity), language)} {line.base_unit ? t(`rcpt_u_${line.base_unit}`) : ''}
                        {money && line.amount != null ? ` · ${formatMoney(line.amount, language)}` : ''}
                      </li>
                    ))}
                  </ul>
                  {paperOf(receipt, { t, language }) && <span className="block text-footnote text-fg-muted">{paperOf(receipt, { t, language })}</span>}
                  {receipt.note && <span className="block text-footnote text-fg-muted">{receipt.note}</span>}
                </Td>
                {money && <Td numeric>{receipt.total_amount == null ? '—' : formatMoney(receipt.total_amount, language)}</Td>}
                <Td muted>{receipt.created_by_name ?? '—'}</Td>
                <Td>
                  {receipt.voided_at ? (
                    <>
                      <Pill tone="danger">{t('rcpt_voided')}</Pill>
                      {receipt.void_reason && <span className="block text-footnote text-fg-muted">{receipt.void_reason}</span>}
                    </>
                  ) : (
                    canManage && (
                      <Button variant="ghost" aria-label={t('rcpt_voidNamed', { date: formatDateTime(receipt.received_at, language) })} onClick={() => setVoiding(receipt)}>
                        {t('rcpt_void')}
                      </Button>
                    )
                  )}
                </Td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
      {query.hasNextPage && (
        <div>
          <Button variant="secondary" loading={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>
            {t('rcpt_more')}
          </Button>
        </div>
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
    </Card>
  );
}

export function VoidDialog({ receipt, onClose, onDone }: { receipt: StockReceipt; onClose: () => void; onDone: () => void }) {
  const { t } = useI18n();
  const [reason, setReason] = useState('');
  const [missing, setMissing] = useState(false);
  const remove = useVoidStockReceipt(onDone);
  // As the server: at least 2 characters
  const tooShort = [...reason.trim()].length < 2;
  return (
    <ConfirmDialog
      title={t('rcpt_voidTitle')}
      text={t('rcpt_voidText')}
      confirmLabel={t('rcpt_void')}
      cancelLabel={t('rcpt_cancel')}
      closeLabel={t('rcpt_close')}
      busy={remove.isPending}
      error={remove.error ? describeError(remove.error, t).message : null}
      onClose={onClose}
      onConfirm={() => (tooShort ? setMissing(true) : remove.mutate({ uuid: receipt.uuid, reason: reason.trim() }))}
      extra={
        <Field label={t('rcpt_voidReason')} error={missing && tooShort ? t('rcpt_voidReasonNeeded') : undefined}>
          {(control) => <input {...control} className={fieldClass} value={reason} maxLength={255} onChange={(event) => setReason(event.target.value)} />}
        </Field>
      }
    />
  );
}
