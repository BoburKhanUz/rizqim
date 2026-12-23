'use client';

import { Card, formatDateTime } from '@rizqim/ui';
import { unitLabel, useStockCountReview, type StockCountAfterEntry, type StockCountDetail } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { DataTable, Td, Th } from '../../reports/ui';
import { formatStock, isBelowZero, LoadError } from '../balances/shared';

// What was typed, read only (waiting for approval, cancelled, or a counter's view of a posted count)
export function CountedLines({ detail }: { detail: StockCountDetail }) {
  const { t, language } = useI18n();
  const items = new Map(detail.ingredients.map((item) => [item.id, item]));
  return (
    <Card>
      <DataTable caption={t('cnt_colCounted')}>
        <thead>
          <tr>
            <Th>{t('cnt_colIngredient')}</Th>
            <Th numeric>{t('cnt_colCounted')}</Th>
            <Th>{t('cnt_colUnit')}</Th>
          </tr>
        </thead>
        <tbody>
          {detail.lines.map((line) => {
            const item = items.get(line.ingredient_id);
            const unit = line.base_unit ?? item?.base_unit;
            return (
              <tr key={line.ingredient_id}>
                <Td>{line.name ?? item?.name ?? `#${line.ingredient_id}`}</Td>
                <Td numeric>{formatStock(line.quantity, language)}</Td>
                <Td muted>{unit ? unitLabel(unit, language) : '—'}</Td>
              </tr>
            );
          })}
        </tbody>
      </DataTable>
    </Card>
  );
}

const differenceTone = (value: string) => (isBelowZero(value) ? 'font-bold text-danger-soft-fg' : /[1-9]/.test(value) ? 'font-bold text-success-soft-fg' : undefined);

// The approver's table of a submitted count: counted against the books, and what was entered since
export function CountReview({ uuid }: { uuid: string }) {
  const { t, language } = useI18n();
  const query = useStockCountReview(uuid, true);
  if (query.isPending) return <p className="text-body text-fg-muted">{t('loading')}</p>;
  if (query.isError) return <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />;
  const { lines, after_count: after } = query.data;
  const typed = lines.some((line) => line.entered_by?.name);
  const entries: Array<StockCountAfterEntry & { label: string }> = [
    ...after.receipts.map((entry) => ({ ...entry, label: t('cnt_afterReceipt') })),
    ...after.writeoffs.map((entry) => ({ ...entry, label: t('cnt_afterWriteoff') })),
  ];
  return (
    <>
      <Card>
        <DataTable caption={t('cnt_reviewTitle')}>
          <thead>
            <tr>
              <Th>{t('cnt_colIngredient')}</Th>
              <Th numeric>{t('cnt_colCounted')}</Th>
              <Th numeric>{t('cnt_colExpected')}</Th>
              <Th numeric>{t('cnt_colDifference')}</Th>
              <Th>{t('cnt_colUnit')}</Th>
              {typed && <Th>{t('cnt_colEnteredBy')}</Th>}
            </tr>
          </thead>
          <tbody>
            {lines.map((line) => (
              <tr key={line.ingredient_id}>
                <Td>{line.name}</Td>
                <Td numeric>{formatStock(line.counted, language)}</Td>
                <Td numeric>{formatStock(line.expected, language)}</Td>
                <Td numeric className={differenceTone(line.difference)}>
                  {formatStock(line.difference, language, true)}
                </Td>
                <Td muted>{line.base_unit ? unitLabel(line.base_unit, language) : '—'}</Td>
                {typed && <Td muted>{line.entered_by?.name ?? '—'}</Td>}
              </tr>
            ))}
          </tbody>
        </DataTable>
      </Card>
      {entries.length > 0 && (
        <Card className="flex flex-col gap-2" role="region" aria-label={t('cnt_afterTitle')}>
          <h2 className="text-headline font-bold text-warning-soft-fg">{t('cnt_afterTitle')}</h2>
          <p className="text-footnote text-fg-muted">{t('cnt_afterText')}</p>
          <ul className="flex flex-col gap-1 text-body text-fg">
            {entries.map((entry) => (
              <li key={entry.uuid}>
                <span className="font-bold">
                  {entry.label} · {formatDateTime(entry.occurred_at, language)}
                </span>
                <span className="block text-footnote">
                  {entry.lines.map((line) => `${line.name}: ${formatStock(line.quantity, language)}${line.base_unit ? ` ${unitLabel(line.base_unit, language)}` : ''}`).join(', ')}
                </span>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </>
  );
}
