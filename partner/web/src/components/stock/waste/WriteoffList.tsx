'use client';

import { useState } from 'react';
import { Trash2 } from 'lucide-react';
import { Button, Card, CardSkeletons, ConfirmDialog, EmptyState, Field, fieldClass, formatDateTime } from '@rizqim/ui';
import { unitLabel, useStockWriteoffs, useVoidStockWriteoff, type StockPeriodQuery, type StockWriteoff } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { exactMoney } from '../../costing/ingredients/shared';
import { describeError } from '../../menu/serverError';
import { DataTable, Pill, Td, Th } from '../../reports/ui';
import { formatStock, LoadError, PartialNote } from '../balances/shared';

// The write-offs of a period, newest first. Only stock.adjust may void one
export function WriteoffList({ period, canVoid, onVoided }: { period: StockPeriodQuery; canVoid: boolean; onVoided: (already: boolean) => void }) {
  const { t, language } = useI18n();
  const query = useStockWriteoffs(period);
  const [voiding, setVoiding] = useState<StockWriteoff | null>(null);
  const list = query.data?.pages.flatMap((page) => page.writeoffs) ?? [];
  // The server says whether this person is sent so'm figures
  const money = query.data?.pages[0]?.sees_money === true;

  return (
    <Card className="flex flex-col gap-3" aria-label={t('sc_list')}>
      <h2 className="text-headline font-bold text-fg">{t('sc_list')}</h2>
      {query.isPending ? (
        <CardSkeletons count={1} lines={3} label={t('loading')} />
      ) : query.isError && !query.data ? (
        <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : list.length === 0 ? (
        <EmptyState icon={Trash2} title={t('sc_listEmpty')} />
      ) : (
        <DataTable caption={t('sc_list')}>
          <thead>
            <tr>
              <Th>{t('sc_colDate')}</Th>
              <Th>{t('sc_reason')}</Th>
              <Th>{t('sc_colLines')}</Th>
              {money && <Th numeric>{t('sc_colAmount')}</Th>}
              <Th>{t('sc_colWho')}</Th>
              <Th />
            </tr>
          </thead>
          <tbody>
            {list.map((writeoff) => (
              <tr key={writeoff.uuid}>
                <Td muted className="whitespace-nowrap">
                  {formatDateTime(writeoff.written_at, language)}
                </Td>
                <Td>
                  {t(`sc_reason_${writeoff.reason}`)}
                  {writeoff.note && <span className="block text-footnote text-fg-muted">{writeoff.note}</span>}
                </Td>
                <Td>
                  <ul className={writeoff.voided_at ? 'text-fg-muted line-through' : undefined}>
                    {writeoff.lines.map((line, index) => (
                      <li key={`${line.ingredient_id}-${index}`}>
                        {line.name ?? '—'}: {formatStock(line.quantity, language)} {line.base_unit ? unitLabel(line.base_unit, language) : ''}
                      </li>
                    ))}
                  </ul>
                </Td>
                {money && (
                  <Td numeric>
                    {writeoff.total_amount == null ? '—' : exactMoney(writeoff.total_amount, language)}
                    {writeoff.total_amount != null && writeoff.total_amount_partial && <PartialNote />}
                  </Td>
                )}
                <Td muted>{writeoff.created_by_name ?? '—'}</Td>
                <Td>
                  {writeoff.voided_at ? (
                    <>
                      <Pill tone="danger">{t('sc_voided')}</Pill>
                      {writeoff.void_reason && <span className="block text-footnote text-fg-muted">{writeoff.void_reason}</span>}
                    </>
                  ) : (
                    canVoid && (
                      <Button variant="ghost" aria-label={t('sc_voidNamed', { date: formatDateTime(writeoff.written_at, language) })} onClick={() => setVoiding(writeoff)}>
                        {t('sc_void')}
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
            {t('stock_loadMore')}
          </Button>
        </div>
      )}
      {voiding && (
        <VoidDialog
          writeoff={voiding}
          onClose={() => setVoiding(null)}
          onDone={(already) => {
            setVoiding(null);
            onVoided(already);
          }}
        />
      )}
    </Card>
  );
}

function VoidDialog({ writeoff, onClose, onDone }: { writeoff: StockWriteoff; onClose: () => void; onDone: (already: boolean) => void }) {
  const { t } = useI18n();
  const [reason, setReason] = useState('');
  const [missing, setMissing] = useState(false);
  const remove = useVoidStockWriteoff((voided) => onDone(voided.already === true));
  const tooShort = [...reason.trim()].length < 2;
  return (
    <ConfirmDialog
      title={t('sc_voidTitle')}
      text={t('sc_voidText')}
      confirmLabel={t('sc_void')}
      cancelLabel={t('sc_close')}
      closeLabel={t('sc_close')}
      busy={remove.isPending}
      error={remove.error ? describeError(remove.error, t).message : null}
      onClose={onClose}
      onConfirm={() => (tooShort ? setMissing(true) : remove.mutate({ uuid: writeoff.uuid, reason: reason.trim() }))}
      extra={
        <Field label={t('sc_voidReason')} error={missing && tooShort ? t('sc_voidReasonNeeded') : undefined}>
          {(control) => <input {...control} className={fieldClass} value={reason} maxLength={255} onChange={(event) => setReason(event.target.value)} />}
        </Field>
      }
    />
  );
}
