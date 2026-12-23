'use client';

import { CookingPot, Trash2 } from 'lucide-react';
import { Card, CardSkeletons, EmptyState } from '@rizqim/ui';
import { unitLabel, useStockWaste, type StockPeriodQuery, type StockWaste, type StockWasteDishRow } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { exactMoney } from '../../costing/ingredients/shared';
import { DataTable, Td, Th } from '../../reports/ui';
import { formatStock, LoadError } from '../balances/shared';

// The waste of a period in two sections that are never added into one figure: ingredients that left the store room, and
// cooked food taken off a qozon (its ingredients left already). Leftovers ("unsold") are shown apart from losses.
export function WasteReport({ period }: { period: StockPeriodQuery }) {
  const { t } = useI18n();
  const query = useStockWaste(period);
  if (query.isPending) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  if (query.isError) return <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />;
  const report = query.data;
  return (
    <>
      <Ingredients report={report} />
      <Dishes report={report} />
    </>
  );
}

// The server's figure holds the priced part only: something in it was written off while it had no price
function Partial() {
  const { t } = useI18n();
  return (
    <span className="ml-1 text-footnote font-normal text-fg-muted" title={t('sc_amountPartialHint')}>
      {t('sc_amountPartial')}
    </span>
  );
}

function Total({ label, amount, partial }: { label: string; amount: string | null | undefined; partial?: boolean }) {
  const { language } = useI18n();
  if (amount == null) return null;
  return (
    <p className="text-body font-bold text-fg">
      {label}: {exactMoney(amount, language)}
      {partial && <Partial />}
    </p>
  );
}

function Ingredients({ report }: { report: StockWaste }) {
  const { t, language } = useI18n();
  const money = report.sees_money;
  return (
    <Card className="flex flex-col gap-3" aria-label={t('sc_wasteIngredients')}>
      <h2 className="text-headline font-bold text-fg">{t('sc_wasteIngredients')}</h2>
      {report.ingredients.length === 0 ? (
        <EmptyState icon={Trash2} title={t('sc_wasteEmpty')} />
      ) : (
        <DataTable caption={t('sc_wasteIngredients')}>
          <thead>
            <tr>
              <Th>{t('sc_reason')}</Th>
              <Th>{t('stock_colIngredient')}</Th>
              <Th numeric>{t('stock_colChange')}</Th>
              {money && <Th numeric>{t('sc_colAmount')}</Th>}
            </tr>
          </thead>
          <tbody>
            {report.ingredients.map((row) => (
              <tr key={`${row.reason}-${row.ingredient_id}`}>
                <Td>{t(`sc_reason_${row.reason}`)}</Td>
                <Td>{row.name ?? '—'}</Td>
                <Td numeric>
                  {formatStock(row.quantity, language)} {row.base_unit ? unitLabel(row.base_unit, language) : ''}
                </Td>
                {money && (
                  <Td numeric>
                    {row.amount == null ? '—' : exactMoney(row.amount, language)}
                    {row.amount != null && row.amount_partial && <Partial />}
                  </Td>
                )}
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
      {money && <Total label={t('sc_total')} amount={report.ingredients_amount} partial={report.ingredients_amount_partial} />}
    </Card>
  );
}

function Dishes({ report }: { report: StockWaste }) {
  const { t } = useI18n();
  const money = report.sees_money;
  const losses = report.dishes.filter((row) => row.reason !== 'unsold');
  const unsold = report.dishes.filter((row) => row.reason === 'unsold');
  return (
    <Card className="flex flex-col gap-3" aria-label={t('sc_wasteDishes')}>
      <h2 className="text-headline font-bold text-fg">{t('sc_wasteDishes')}</h2>
      <p className="text-footnote text-fg-muted">{t('sc_wasteDishesHint')}</p>
      {report.dishes.length === 0 && <EmptyState icon={CookingPot} title={t('sc_wasteEmpty')} />}
      {losses.length > 0 && <DishTable rows={losses} money={money} caption={t('sc_wasteDishes')} />}
      {money && losses.length > 0 && <Total label={t('sc_total')} amount={report.dishes_amount} />}
      {unsold.length > 0 && (
        <>
          <h3 className="text-body font-bold text-fg">{t('sc_reason_unsold')}</h3>
          <DishTable rows={unsold} money={money} caption={t('sc_reason_unsold')} />
          {money && <Total label={t('sc_unsoldTotal')} amount={report.unsold_amount} />}
        </>
      )}
    </Card>
  );
}

function DishTable({ rows, money, caption }: { rows: StockWasteDishRow[]; money: boolean; caption: string }) {
  const { t, language } = useI18n();
  return (
    <DataTable caption={caption}>
      <thead>
        <tr>
          <Th>{t('sc_colDish')}</Th>
          <Th>{t('sc_reason')}</Th>
          <Th numeric>{t('stock_colChange')}</Th>
          {money && <Th numeric>{t('sc_colAmount')}</Th>}
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={`${row.product_id}-${row.product_variant_id}-${row.reason}-${row.unit}`}>
            <Td>{[row.product_name, row.variant_name].filter(Boolean).join(' · ')}</Td>
            <Td>{t(`sc_reason_${row.reason}`)}</Td>
            <Td numeric>
              {formatStock(row.quantity, language)} {t(`sc_unit_${row.unit}`)}
            </Td>
            {money && <Td numeric>{row.amount == null ? '—' : exactMoney(row.amount, language)}</Td>}
          </tr>
        ))}
      </tbody>
    </DataTable>
  );
}
