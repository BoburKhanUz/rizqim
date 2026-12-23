'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useState } from 'react';
import { Warehouse } from 'lucide-react';
import { Card, CardSkeletons, cx, EmptyState, Field, fieldClass, formatDate, PageHeader } from '@rizqim/ui';
import { unitLabel, useStockBalances, type StockBalance } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { exactMoney } from '../../costing/ingredients/shared';
import { DataTable, Td, Th } from '../../reports/ui';
import { formatStock, isBelowZero, LoadError, StockGate, type StockContext } from './shared';

// /stock "Qoldiq": what each ingredient of one branch holds now; a row opens its history
export function BalancesView() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('stock_balancesTitle')} subtitle={t('stock_balancesSubtitle')} />
      <StockGate>{(context) => <Balances {...context} />}</StockGate>
    </>
  );
}

const historyHref = (branchId: number, ingredientId: number) => `/stock/movements?branch=${branchId}&ingredient=${ingredientId}`;

function Balances({ branchId, money }: StockContext) {
  const { t } = useI18n();
  const [search, setSearch] = useState('');
  const [onlyNegative, setOnlyNegative] = useState(false);
  const [onlyMoved, setOnlyMoved] = useState(false);
  const query = useStockBalances(branchId);
  const q = search.trim().toLowerCase();
  const all = query.data?.balances ?? [];
  // The server leaves the so'm fields out for some people even with the permission
  const showMoney = money && query.data?.sees_money === true;
  const list = all.filter(
    (row) => row.name.toLowerCase().includes(q) && (!onlyNegative || isBelowZero(row.quantity)) && (!onlyMoved || row.moved),
  );

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-4">
        <Field label={t('stock_search')} className="min-w-56">
          {(control) => <input {...control} className={fieldClass} value={search} onChange={(event) => setSearch(event.target.value)} />}
        </Field>
        <Check label={t('stock_onlyNegative')} checked={onlyNegative} onChange={setOnlyNegative} />
        <Check label={t('stock_onlyMoved')} checked={onlyMoved} onChange={setOnlyMoved} />
        <Link className="inline-flex min-h-11 items-center px-2 text-footnote font-bold underline" href={`/stock/movements?branch=${branchId}`}>
          {t('stock_toMovements')}
        </Link>
      </div>
      {query.isPending ? (
        <CardSkeletons count={2} lines={3} label={t('loading')} />
      ) : query.isError ? (
        <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : all.length === 0 ? (
        <EmptyState icon={Warehouse} title={t('stock_empty')} text={t('stock_emptyText')} />
      ) : list.length === 0 ? (
        <EmptyState icon={Warehouse} title={t('stock_noMatch')} />
      ) : (
        <Card>
          <DataTable caption={t('stock_balancesTitle')}>
            <thead>
              <tr>
                <Th>{t('stock_colIngredient')}</Th>
                <Th numeric>{t('stock_colQuantity')}</Th>
                <Th>{t('stock_colUnit')}</Th>
                <Th>{t('stock_colLastIn')}</Th>
                {showMoney && <Th numeric>{t('stock_colAvgCost')}</Th>}
                {showMoney && <Th numeric>{t('stock_colValue')}</Th>}
              </tr>
            </thead>
            <tbody>
              {list.map((row) => (
                <BalanceRow key={row.ingredient_id} row={row} branchId={branchId} money={showMoney} />
              ))}
            </tbody>
          </DataTable>
        </Card>
      )}
    </div>
  );
}

function BalanceRow({ row, branchId, money }: { row: StockBalance; branchId: number; money: boolean }) {
  const { t, language } = useI18n();
  const router = useRouter();
  const negative = isBelowZero(row.quantity);
  const href = historyHref(branchId, row.ingredient_id);
  return (
    // The name is the keyboard's way in; the rest of the row is a bigger target for the mouse
    <tr data-negative={negative || undefined} className={cx('cursor-pointer', negative && 'bg-danger-soft')} onClick={() => router.push(href)}>
      <Td>
        <Link className="font-bold underline-offset-2 hover:underline" href={href} aria-label={t('stock_historyNamed', { name: row.name })} onClick={(event) => event.stopPropagation()}>
          {row.name}
        </Link>
        {negative && <span className="block text-footnote font-bold text-danger-soft-fg">{t('stock_negativeHint')}</span>}
      </Td>
      <Td numeric className={negative ? 'font-bold text-danger-soft-fg' : undefined}>
        {formatStock(row.quantity, language)}
      </Td>
      <Td muted>{row.base_unit ? unitLabel(row.base_unit, language) : '—'}</Td>
      <Td muted>{row.last_in_at ? formatDate(row.last_in_at, language) : '—'}</Td>
      {money && <Td numeric>{row.avg_cost != null ? exactMoney(row.avg_cost, language) : '—'}</Td>}
      {money && <Td numeric>{row.value != null ? exactMoney(row.value, language) : '—'}</Td>}
    </tr>
  );
}

function Check({ label, checked, onChange }: { label: string; checked: boolean; onChange: (checked: boolean) => void }) {
  return (
    <label className="inline-flex min-h-11 items-center gap-2 text-body text-fg">
      <input type="checkbox" className="size-5" checked={checked} onChange={(event) => onChange(event.target.checked)} />
      {label}
    </label>
  );
}
