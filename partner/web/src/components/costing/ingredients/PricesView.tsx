'use client';

import { useState } from 'react';
import { Carrot } from 'lucide-react';
import { Button, Card, CardSkeletons, EmptyState, fieldClass, InlineError, Notice, PageHeader } from '@rizqim/ui';
import { useCostingIngredients, useSetIngredientPrices } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { describeError } from '../../menu/serverError';
import { DataTable, Td, Th } from '../../reports/ui';
import { CostingGate, decimalInput, ErrorText, exactMoney } from './shared';

const MAX_ROWS = 200;

// /costing/prices "Bugungi bozor narxlari": type the prices that changed and save them at once (all or nothing)
export function PricesView() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('cost_pricesTitle')} subtitle={t('cost_pricesSubtitle')} />
      <CostingGate>{(canManage) => <PriceList canManage={canManage} />}</CostingGate>
    </>
  );
}

function PriceList({ canManage }: { canManage: boolean }) {
  const { t, language } = useI18n();
  const query = useCostingIngredients({ kind: 'raw' });
  const [typed, setTyped] = useState<Record<number, string>>({});
  const [invalid, setInvalid] = useState<number[]>([]);
  // The ids in the order they were sent: the server's errors are keyed by that position
  const [sent, setSent] = useState<number[]>([]);
  const [notice, setNotice] = useState<string | null>(null);
  const save = useSetIngredientPrices((result) => {
    setTyped({});
    setNotice(t('cost_pricesSaved', { changed: result.changed.length, unchanged: result.unchanged.length }));
  });

  if (query.isPending) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  if (query.isError) return <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />;

  const list = query.data.filter((item) => item.base_unit !== null && !item.archived);
  const unitless = query.data.filter((item) => item.base_unit === null && !item.archived);
  const filled = list.filter((item) => (typed[item.id] ?? '').trim() !== '');
  const error = save.error ? describeError(save.error, t) : null;

  const rowError = (id: number) => {
    if (invalid.includes(id)) return t('cost_priceInvalid');
    const at = sent.indexOf(id);
    return at < 0 ? undefined : (error?.fields[`prices.${at}.price`] ?? error?.fields[`prices.${at}.ingredient_id`]);
  };

  const submit = () => {
    const rows = filled.map((item) => ({ ingredient_id: item.id, price: decimalInput(typed[item.id] as string, { decimals: 4 }) }));
    const bad = rows.filter((row) => row.price === null).map((row) => row.ingredient_id);
    setInvalid(bad);
    setNotice(null);
    if (bad.length > 0) return;
    setSent(rows.map((row) => row.ingredient_id));
    save.mutate(rows as { ingredient_id: number; price: string }[]);
  };

  if (list.length === 0 && unitless.length === 0) return <EmptyState icon={Carrot} title={t('cost_pricesEmpty')} />;

  return (
    <div className="flex flex-col gap-4">
      <Notice message={notice} />
      {unitless.length > 0 && <p className="text-footnote text-fg-muted">{t('cost_pricesNoUnit', { list: unitless.map((item) => item.name).join(', ') })}</p>}
      <Card>
        <DataTable caption={t('cost_pricesTitle')}>
          <thead>
            <tr>
              <Th>{t('cost_ingName')}</Th>
              <Th numeric>{t('cost_pricesCurrent')}</Th>
              {canManage && <Th>{t('cost_pricesNewColumn')}</Th>}
            </tr>
          </thead>
          <tbody>
            {list.map((item) => {
              const problem = rowError(item.id);
              return (
                <tr key={item.id}>
                  <Td>
                    {item.name} <span className="text-fg-muted">/ {t(`cost_unit_${item.base_unit as 'kg'}`)}</span>
                  </Td>
                  <Td numeric muted>
                    {item.price === null ? t('cost_ingNoPrice') : exactMoney(item.price, language)}
                  </Td>
                  {canManage && (
                    <Td>
                      <input
                        inputMode="decimal"
                        className={`${fieldClass} max-w-40`}
                        aria-label={t('cost_pricesInput', { name: item.name })}
                        aria-invalid={problem !== undefined}
                        value={typed[item.id] ?? ''}
                        onChange={(event) => {
                          setTyped((current) => ({ ...current, [item.id]: event.target.value }));
                          setInvalid((current) => current.filter((id) => id !== item.id));
                        }}
                      />
                      <ErrorText message={problem} />
                    </Td>
                  )}
                </tr>
              );
            })}
          </tbody>
        </DataTable>
      </Card>
      {canManage && (
        <div className="flex flex-col items-start gap-2">
          {filled.length > MAX_ROWS && <ErrorText message={t('cost_pricesTooMany')} />}
          <Button loading={save.isPending} disabled={filled.length === 0 || filled.length > MAX_ROWS} onClick={submit}>
            {t('cost_pricesSave', { n: filled.length })}
          </Button>
          <ErrorText message={error && Object.keys(error.fields).length === 0 ? error.message : null} />
        </div>
      )}
    </div>
  );
}
