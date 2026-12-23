'use client';

import { Printer } from 'lucide-react';
import { Button, Card } from '@rizqim/ui';
import { unitLabel, useStockCountVariance, type StockVarianceRow } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { exactMoney } from '../../costing/ingredients/shared';
import { DataTable, Td, Th } from '../../reports/ui';
import { formatStock, isBelowZero, LoadError, PartialNote } from '../balances/shared';

// "Farq hisoboti" of a posted count. So'm columns follow the server's sees_money, never a permission check here.
export function CountVariance({ uuid }: { uuid: string }) {
  const { t, language } = useI18n();
  const query = useStockCountVariance(uuid, true);
  if (query.isPending) return <p className="text-body text-fg-muted">{t('loading')}</p>;
  if (query.isError) return <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />;
  const { rows, totals, sees_money } = query.data;
  const money = sees_money === true;
  return (
    <Card className="flex flex-col gap-3 print:border-0 print:p-0 print:shadow-none" role="region" aria-label={t('cnt_varianceTitle')}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-headline font-bold text-fg">{t('cnt_varianceTitle')}</h2>
        <div className="print:hidden">
          <Button variant="secondary" icon={Printer} onClick={() => window.print()}>
            {t('cnt_print')}
          </Button>
        </div>
      </div>
      <p className="text-footnote text-fg-muted">{t('cnt_varianceHint')}</p>
      {money && totals && (
        <dl className="flex flex-wrap gap-6 text-body">
          <div>
            <dt className="text-footnote text-fg-muted">{t('cnt_shortage')}</dt>
            <dd data-testid="shortage" className="font-bold text-danger-soft-fg">
              {exactMoney(totals.shortage_amount, language)}
              {totals.shortage_amount_partial && <PartialNote />}
            </dd>
          </div>
          <div>
            <dt className="text-footnote text-fg-muted">{t('cnt_surplus')}</dt>
            <dd data-testid="surplus" className="font-bold text-success-soft-fg">
              {exactMoney(totals.surplus_amount, language)}
              {totals.surplus_amount_partial && <PartialNote />}
            </dd>
          </div>
        </dl>
      )}
      <DataTable caption={t('cnt_varianceTitle')}>
        <thead>
          <tr>
            <Th>{t('cnt_colIngredient')}</Th>
            <Th numeric>{t('cnt_colOpening')}</Th>
            <Th numeric>{t('cnt_colReceipts')}</Th>
            <Th numeric>{t('cnt_colTheoretical')}</Th>
            <Th numeric>{t('cnt_colWaste')}</Th>
            <Th numeric>{t('cnt_colClosing')}</Th>
            <Th numeric>{t('cnt_colActual')}</Th>
            <Th numeric>{t('cnt_colVariance')}</Th>
            <Th numeric>{t('cnt_colPercent')}</Th>
            {money && <Th numeric>{t('cnt_colAmount')}</Th>}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <VarianceRow key={row.ingredient_id} row={row} money={money} />
          ))}
        </tbody>
      </DataTable>
    </Card>
  );
}

function VarianceRow({ row, money }: { row: StockVarianceRow; money: boolean }) {
  const { t, language } = useI18n();
  const show = (value: string | null, signed = false) => (row.first_count || value === null ? '—' : formatStock(value, language, signed));
  // More gone than explained is a shortage
  const tone = row.variance === null || !/[1-9]/.test(row.variance) ? undefined : isBelowZero(row.variance) ? 'font-bold text-success-soft-fg' : 'font-bold text-danger-soft-fg';
  return (
    <tr>
      <Td>
        <span className="font-bold">{row.name}</span>
        {row.base_unit && <span className="text-footnote text-fg-muted"> ({unitLabel(row.base_unit, language)})</span>}
        {row.first_count && (
          <span className="block text-footnote text-fg-muted">
            {t('cnt_flag_first')}:{' '}
            {t('cnt_flag_first_detail', { expected: formatStock(row.expected, language), counted: formatStock(row.counted, language), difference: formatStock(row.difference, language, true) })}
          </span>
        )}
        {(row.negative_before || row.no_receipts) && <span className="block text-footnote font-bold text-warning-soft-fg">{t('cnt_flag_noReceipts')}</span>}
        {row.late_postings > 0 && <span className="block text-footnote text-fg-muted">{t('cnt_flag_late', { n: row.late_postings })}</span>}
      </Td>
      <Td numeric>{show(row.opening)}</Td>
      <Td numeric>{show(row.receipts)}</Td>
      <Td numeric>{show(row.theoretical)}</Td>
      <Td numeric>{show(row.waste)}</Td>
      <Td numeric>{row.first_count ? formatStock(row.counted, language) : show(row.closing)}</Td>
      <Td numeric>{show(row.actual_usage)}</Td>
      <Td numeric className={tone}>
        {show(row.variance, true)}
      </Td>
      <Td numeric>{row.first_count || row.variance_percent === null ? '—' : `${formatStock(row.variance_percent, language, true)}%`}</Td>
      {money && <Td numeric>{row.first_count || row.variance_amount == null ? '—' : exactMoney(row.variance_amount, language)}</Td>}
    </tr>
  );
}
