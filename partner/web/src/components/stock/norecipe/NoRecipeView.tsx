'use client';

import Link from 'next/link';
import { useState } from 'react';
import { BookOpen } from 'lucide-react';
import { Card, CardSkeletons, EmptyState, formatDate, PageHeader } from '@rizqim/ui';
import { useStockNoRecipe } from '@rizqim/staff';
import { addDays, todayIn } from '@/lib/storeTime';
import { useAccess } from '../../AuthProvider';
import { useI18n } from '../../I18nProvider';
import { exactMoney } from '../../costing/ingredients/shared';
import { HistoryFilters, usableDates, type DateFilter } from '../../reports/HistoryFilters';
import { DEFAULT_TIMEZONE } from '../../reports/period';
import { DataTable, Td, Th } from '../../reports/ui';
import { formatStock, LoadError, StockGate, type StockContext } from '../balances/shared';
import { tooLong } from '../movements/MovementsView';

const READERS = ['stock.view', 'stock.manage', 'costs.view', 'costs.manage'];

// /stock/no-recipe "Retseptsiz taomlar": what was sold (or cooked in a qozon) without a recipe, so nothing left the stock
export function NoRecipeView() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('sc_noRecipeTitle')} subtitle={t('sc_noRecipeSubtitle')} />
      <StockGate anyOf={READERS}>{(context) => <NoRecipe {...context} />}</StockGate>
    </>
  );
}

function DishName({ href, product, variant, link }: { href: string; product: string; variant: string | null; link: boolean }) {
  const name = [product, variant].filter(Boolean).join(' · ');
  return link ? (
    <Link className="font-bold underline underline-offset-2" href={href}>
      {name}
    </Link>
  ) : (
    <span className="font-bold">{name}</span>
  );
}

function NoRecipe({ branchId, canCosting }: StockContext) {
  const { t, language } = useI18n();
  const today = todayIn(useAccess()?.timezone ?? DEFAULT_TIMEZONE);
  const [dates, setDates] = useState<DateFilter>(() => ({ from: addDays(today, -29), to: today }));
  const usable = usableDates(dates);
  const long = tooLong(usable.from, usable.to);
  const query = useStockNoRecipe(usable.reversed || long ? null : { branch_id: branchId, ...(usable.from ? { from: usable.from } : {}), ...(usable.to ? { to: usable.to } : {}) });
  const data = query.data;
  const money = data?.sees_money === true;

  if (data && !data.store_has_recipes) {
    return (
      <Card className="flex flex-col items-center gap-2">
        <EmptyState icon={BookOpen} title={t('sc_firstRecipe')} text={t('sc_firstRecipeText')} />
        {canCosting && (
          <Link className="inline-flex min-h-11 items-center text-body font-bold underline" href="/costing/recipes">
            {t('sc_toCosting')}
          </Link>
        )}
      </Card>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      <Card>
        <HistoryFilters value={dates} reversed={usable.reversed} onChange={setDates}>
          {null}
        </HistoryFilters>
        {long && (
          <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
            {t('stock_tooLong')}
          </p>
        )}
      </Card>
      {usable.reversed || long ? null : query.isError ? (
        <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : !data ? (
        <CardSkeletons count={1} lines={4} label={t('loading')} />
      ) : data.dishes.length === 0 && data.batches.length === 0 ? (
        <EmptyState icon={BookOpen} title={t('sc_noRecipeEmpty')} />
      ) : (
        <>
          {data.dishes.length > 0 && (
            <Card>
              <DataTable caption={t('sc_noRecipeTitle')}>
                <thead>
                  <tr>
                    <Th>{t('sc_colDish')}</Th>
                    <Th numeric>{t('sc_colSold')}</Th>
                    <Th>{t('sc_colLastSold')}</Th>
                    {money && <Th numeric>{t('sc_colRevenue')}</Th>}
                  </tr>
                </thead>
                <tbody>
                  {data.dishes.map((row) => (
                    <tr key={row.product_variant_id}>
                      <Td>
                        <DishName href={`/costing/recipes/variant/${row.product_variant_id}`} product={row.product_name} variant={row.variant_name} link={canCosting} />
                      </Td>
                      <Td numeric>{formatStock(row.quantity, language)}</Td>
                      <Td muted>{row.last_sold_at ? formatDate(row.last_sold_at, language) : '—'}</Td>
                      {money && <Td numeric>{row.revenue == null ? '—' : exactMoney(row.revenue, language)}</Td>}
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </Card>
          )}
          {data.batches.length > 0 && (
            <Card className="flex flex-col gap-3" aria-label={t('sc_batches')}>
              <h2 className="text-headline font-bold text-fg">{t('sc_batches')}</h2>
              <DataTable caption={t('sc_batches')}>
                <thead>
                  <tr>
                    <Th>{t('sc_colDish')}</Th>
                    <Th numeric>{t('sc_colBatches')}</Th>
                  </tr>
                </thead>
                <tbody>
                  {data.batches.map((row) => (
                    <tr key={`${row.product_id}-${row.product_variant_id}`}>
                      <Td>
                        <DishName href={row.product_variant_id === null ? `/costing/recipes/product/${row.product_id}` : `/costing/recipes/variant/${row.product_variant_id}`} product={row.product_name} variant={row.variant_name} link={canCosting} />
                      </Td>
                      <Td numeric>{row.batches}</Td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </Card>
          )}
        </>
      )}
    </div>
  );
}
