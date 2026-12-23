'use client';

import Link from 'next/link';
import { Fragment, useState } from 'react';
import { History } from 'lucide-react';
import { Button, Card, CardSkeletons, EmptyState, formatDate, PageHeader } from '@rizqim/ui';
import { STOCK_MOVEMENT_KINDS, unitLabel, useStockBalances, useStockMovements, type StockMovementKindKey, type StockMovementRow } from '@rizqim/staff';
import { inZone } from '@/lib/storeTime';
import { useI18n } from '../../I18nProvider';
import { exactMoney } from '../../costing/ingredients/shared';
import { HistoryFilters, SelectFilter, usableDates, type DateFilter } from '../../reports/HistoryFilters';
import { DataTable, Pill, Td, Th, type Tone } from '../../reports/ui';
import { formatStock, LoadError, StockGate, type StockContext } from '../balances/shared';

// /stock/movements "Harakatlar": what came in and went out of one branch, newest first, grouped by the store's day

export const MAX_DAYS = 93;
const PER_PAGE = 50;
const STORE_TIME_ZONE = 'Asia/Tashkent';

const TONE: Record<StockMovementRow['kind'], Tone> = { in: 'success', sale: 'neutral', batch_open: 'info', return: 'warning', adjust: 'warning', waste: 'danger' };

// Both ends chosen and more than MAX_DAYS days apart (the server's rule)
export const tooLong = (from?: string, to?: string): boolean => !!from && !!to && (Date.parse(to) - Date.parse(from)) / 86_400_000 > MAX_DAYS;

export function MovementsView({ branch, ingredient }: { branch?: number; ingredient?: number }) {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('stock_movementsTitle')} subtitle={t('stock_movementsSubtitle')} />
      <StockGate initialBranch={branch}>{(context) => <Movements {...context} initialIngredient={ingredient} />}</StockGate>
    </>
  );
}

function Movements({ branchId, money, initialIngredient }: StockContext & { initialIngredient?: number }) {
  const { t, language } = useI18n();
  const [ingredient, setIngredient] = useState(initialIngredient ? String(initialIngredient) : '');
  const [kind, setKind] = useState<StockMovementKindKey | ''>('');
  const [dates, setDates] = useState<DateFilter>({ from: '', to: '' });
  const usable = usableDates(dates);
  const long = tooLong(usable.from, usable.to);
  // The picker's list is the branch's balances (readable with the stock permission alone)
  const balances = useStockBalances(branchId);
  const options = (balances.data?.balances ?? []).map((row) => ({ value: String(row.ingredient_id), label: row.name }));
  const query = useStockMovements(
    usable.reversed || long
      ? null
      : {
          branch_id: branchId,
          ...(ingredient ? { ingredient_id: Number(ingredient) } : {}),
          ...(kind ? { kind } : {}),
          ...(usable.from ? { from: usable.from } : {}),
          ...(usable.to ? { to: usable.to } : {}),
          per_page: PER_PAGE,
        },
  );
  const rows = query.data?.pages.flatMap((page) => page.movements) ?? [];
  const showMoney = money && query.data?.pages[0]?.sees_money === true;
  const columns = showMoney ? 9 : 7;

  return (
    <div className="flex flex-col gap-2">
      <Link className="inline-flex min-h-11 items-center self-start text-footnote font-bold underline" href="/stock">
        {t('stock_toBalances')}
      </Link>
      <Card>
        <HistoryFilters value={dates} reversed={usable.reversed} onChange={setDates}>
          <SelectFilter label={t('stock_ingredient')} allLabel={t('stock_allIngredients')} value={ingredient} onChange={setIngredient} options={options} />
          <SelectFilter
            label={t('stock_colKind')}
            allLabel={t('stock_allKinds')}
            value={kind}
            onChange={(value) => setKind(value as StockMovementKindKey | '')}
            options={STOCK_MOVEMENT_KINDS.map((value) => ({ value, label: t(`stock_kind_${value}`) }))}
          />
        </HistoryFilters>
        {long && (
          <p role="alert" className="mb-3 text-footnote font-bold text-danger-soft-fg">
            {t('stock_tooLong')}
          </p>
        )}
        {usable.reversed || long ? null : query.isError && !query.data ? (
          <LoadError error={query.error} retrying={query.isFetching} onRetry={() => void query.refetch()} />
        ) : query.isPending ? (
          <CardSkeletons count={1} lines={4} label={t('loading')} />
        ) : rows.length === 0 ? (
          <EmptyState icon={History} title={t('stock_movementsEmpty')} />
        ) : (
          <>
            <DataTable caption={t('stock_movementsTitle')}>
              <thead>
                <tr>
                  <Th>{t('stock_colTime')}</Th>
                  <Th>{t('stock_colIngredient')}</Th>
                  <Th>{t('stock_colKind')}</Th>
                  <Th numeric>{t('stock_colChange')}</Th>
                  <Th numeric>{t('stock_colAfter')}</Th>
                  {showMoney && <Th numeric>{t('stock_colPrice')}</Th>}
                  {showMoney && <Th numeric>{t('stock_colAmount')}</Th>}
                  <Th>{t('stock_colSource')}</Th>
                  <Th>{t('stock_colWho')}</Th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row, index) => {
                  const day = dayOf(row);
                  return (
                    <Fragment key={row.id}>
                      {(index === 0 || dayOf(rows[index - 1] as StockMovementRow) !== day) && (
                        <tr>
                          <th scope="colgroup" colSpan={columns} className="border-t border-line px-3 pt-4 pb-1 text-left text-footnote font-bold text-fg">
                            {formatDate(`${day}T12:00:00`, language)}
                          </th>
                        </tr>
                      )}
                      <MovementRow row={row} money={showMoney} />
                    </Fragment>
                  );
                })}
              </tbody>
            </DataTable>
            {query.hasNextPage && (
              <div className="mt-3 flex justify-center">
                <Button variant="secondary" loading={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>
                  {t('stock_loadMore')}
                </Button>
              </div>
            )}
            {query.isFetchNextPageError && <LoadError error={query.error} retrying={query.isFetchingNextPage} onRetry={() => void query.fetchNextPage()} />}
          </>
        )}
      </Card>
    </div>
  );
}

const storeDay = (iso: string): string => inZone(iso, STORE_TIME_ZONE)?.day ?? iso.slice(0, 10);

// Days of posting: the list's order and the date filter's. A sale that arrived later (an offline till) shows its own date.
const dayOf = (row: StockMovementRow): string => storeDay(row.posted_at);

// Where the source of a row is shown; an order's line (a sale, a cooked void) has no page of its own here
function sourceHref(row: StockMovementRow): string | null {
  switch (row.source_type) {
    case 'receipt':
      return '/stock/receipts';
    case 'menu_batch':
      return '/stoplist/batches';
    case 'count':
      return row.source_uuid ? `/stock/counts/${row.source_uuid}` : '/stock/counts';
    case 'writeoff':
      return '/stock/waste';
    default:
      return null;
  }
}

function MovementRow({ row, money }: { row: StockMovementRow; money: boolean }) {
  const { t, language } = useI18n();
  const unit = row.base_unit ? ` ${unitLabel(row.base_unit, language)}` : '';
  // A voided receipt is written as a negative "in"
  const kind = row.kind === 'in' && row.quantity.startsWith('-') ? 'inVoided' : row.kind;
  const source = row.source_label ?? `${t(`stock_source_${row.source_type}`)} #${row.source_id}`;
  const happened = inZone(row.occurred_at, STORE_TIME_ZONE);
  const otherDay = happened !== null && happened.day !== dayOf(row);
  const href = sourceHref(row);
  return (
    <tr>
      <Td muted>
        {otherDay && `${formatDate(`${happened.day}T12:00:00`, language)}, `}
        {happened?.time}
      </Td>
      <Td>{row.ingredient_name}</Td>
      <Td>
        <Pill tone={kind === 'inVoided' ? 'danger' : TONE[row.kind]}>{t(`stock_kind_${kind}`)}</Pill>
      </Td>
      <Td numeric>{`${formatStock(row.quantity, language, true)}${unit}`}</Td>
      <Td numeric className={row.quantity_after.startsWith('-') ? 'font-bold text-danger-soft-fg' : undefined}>{`${formatStock(row.quantity_after, language)}${unit}`}</Td>
      {money && <Td numeric>{row.unit_cost != null ? exactMoney(row.unit_cost, language) : '—'}</Td>}
      {money && <Td numeric>{row.amount != null ? exactMoney(row.amount, language) : '—'}</Td>}
      <Td muted>
        {href ? (
          <Link className="underline" href={href}>
            {source}
          </Link>
        ) : (
          source
        )}
        {row.note && <span className="block text-footnote">{row.note}</span>}
      </Td>
      <Td muted>{row.created_by_name ?? t('stock_system')}</Td>
    </tr>
  );
}
