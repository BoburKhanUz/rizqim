'use client';

import Link from 'next/link';
import { useState } from 'react';
import { Carrot, History, Pencil, Plus, Trash2, Undo2 } from 'lucide-react';
import { Button, Card, CardSkeletons, ConfirmDialog, EmptyState, Field, fieldClass, formatDate, InlineError, Notice, PageHeader, Pill } from '@rizqim/ui';
import { useCostingIngredients, useDeleteCostingIngredient, useRestoreCostingIngredient, type CostingIngredient } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { useMenuAccess } from '../../menu/access';
import { describeError } from '../../menu/serverError';
import { DataTable, Td, Th } from '../../reports/ui';
import { IngredientDialog } from './IngredientDialog';
import { PriceHistoryDialog } from './PriceHistoryDialog';
import { CostingGate, ErrorText, exactMoney } from './shared';

// /costing/ingredients "Masalliqlar": the ingredient list with today's price of each
export function IngredientsView() {
  const { t } = useI18n();
  return (
    <>
      <PageHeader title={t('cost_ingTitle')} subtitle={t('cost_ingSubtitle')} />
      <CostingGate>{(canManage) => <IngredientList canManage={canManage} />}</CostingGate>
    </>
  );
}

function IngredientList({ canManage }: { canManage: boolean }) {
  const { t, language } = useI18n();
  // A2: stock-in for this ingredient
  const canReceive = useMenuAccess().can('stock.manage');
  const [archived, setArchived] = useState(false);
  const [search, setSearch] = useState('');
  const [notice, setNotice] = useState<string | null>(null);
  const [editing, setEditing] = useState<CostingIngredient | 'new' | null>(null);
  const [history, setHistory] = useState<CostingIngredient | null>(null);
  const [deleting, setDeleting] = useState<CostingIngredient | null>(null);
  const query = useCostingIngredients({ archived });
  const remove = useDeleteCostingIngredient(() => {
    setDeleting(null);
    setNotice(t('cost_ingRemoved'));
  });
  const restore = useRestoreCostingIngredient(() => setNotice(t('cost_ingRestored')));
  const q = search.trim().toLowerCase();
  const list = (query.data ?? []).filter((item) => item.name.toLowerCase().includes(q));

  return (
    <div className="flex flex-col gap-4">
      <Notice message={notice} />
      <ErrorText message={restore.error ? describeError(restore.error, t).message : null} />
      <div className="flex flex-wrap items-end gap-2">
        <Field label={t('cost_search')} className="min-w-[min(100%,14rem)]">
          {(control) => <input {...control} className={fieldClass} value={search} onChange={(event) => setSearch(event.target.value)} />}
        </Field>
        {canManage && !archived && (
          <Button icon={Plus} onClick={() => setEditing('new')}>
            {t('cost_ingAdd')}
          </Button>
        )}
        <Button variant="secondary" onClick={() => setArchived(!archived)}>
          {archived ? t('cost_ingShowActive') : t('cost_ingShowArchived')}
        </Button>
      </div>
      {query.isPending ? (
        <CardSkeletons count={2} lines={3} label={t('loading')} />
      ) : query.isError ? (
        <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
      ) : list.length === 0 ? (
        <EmptyState icon={Carrot} title={archived ? t('cost_ingArchivedEmpty') : t('cost_ingEmpty')} />
      ) : (
        <Card>
          <DataTable caption={t('cost_ingTitle')}>
            <thead>
              <tr>
                <Th>{t('cost_ingName')}</Th>
                <Th>{t('cost_ingUnit')}</Th>
                <Th numeric>{t('cost_ingPrice')}</Th>
                <Th>{t('cost_ingSince')}</Th>
                <Th numeric>{t('cost_ingUsedIn')}</Th>
                <Th />
              </tr>
            </thead>
            <tbody>
              {list.map((item) => (
                <tr key={item.id}>
                  <Td>
                    <span className="font-bold">{item.name}</span>
                    {item.kind === 'prepared' && <span className="text-fg-muted"> · {t('cost_kind_prepared')}</span>}
                    {item.supplier_note && <span className="block text-footnote text-fg-muted">{item.supplier_note}</span>}
                  </Td>
                  <Td muted>{item.base_unit ? t(`cost_unit_${item.base_unit}`) : <Pill tone="warning">{t('cost_ingUnitNone')}</Pill>}</Td>
                  <Td numeric>
                    {item.price !== null && !item.price_missing ? exactMoney(item.price, language) : <Pill tone="warning">{t('cost_ingNoPrice')}</Pill>}
                  </Td>
                  <Td muted>{item.price_since ? formatDate(item.price_since, language) : '—'}</Td>
                  <Td numeric muted>
                    {item.used_in}
                  </Td>
                  <Td>
                    <div className="flex flex-wrap justify-end gap-2">
                      {item.kind === 'prepared' && !item.archived && (
                        <Link className="inline-flex min-h-11 items-center px-2 text-footnote font-bold underline" href={`/costing/recipes/ingredient/${item.id}`} aria-label={t('cost_ingRecipeNamed', { name: item.name })}>
                          {t('cost_ingRecipe')}
                        </Link>
                      )}
                      {canReceive && item.kind === 'raw' && !item.archived && item.base_unit && (
                        <Link className="inline-flex min-h-11 items-center px-2 text-footnote font-bold underline" href={`/stock/receipts?ingredient=${item.id}`} aria-label={t('rcpt_receiveNamed', { name: item.name })}>
                          {t('rcpt_receive')}
                        </Link>
                      )}
                      {item.kind === 'raw' && (
                        <Button variant="secondary" icon={History} aria-label={t('cost_ingHistoryNamed', { name: item.name })} onClick={() => setHistory(item)}>
                          {t('cost_ingHistory')}
                        </Button>
                      )}
                      {canManage && item.archived && (
                        <Button variant="secondary" icon={Undo2} loading={restore.isPending && restore.variables === item.id} onClick={() => restore.mutate(item.id)}>
                          {t('cost_ingRestore')}
                        </Button>
                      )}
                      {canManage && !item.archived && (
                        <>
                          <Button variant="ghost" icon={Pencil} aria-label={t('cost_ingEditNamed', { name: item.name })} onClick={() => setEditing(item)} />
                          <Button variant="ghost" icon={Trash2} aria-label={t('cost_ingArchiveNamed', { name: item.name })} onClick={() => setDeleting(item)} />
                        </>
                      )}
                    </div>
                  </Td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </Card>
      )}
      {editing !== null && (
        <IngredientDialog
          ingredient={editing === 'new' ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={() => {
            setEditing(null);
            setNotice(t('cost_ingSaved'));
          }}
        />
      )}
      {history && <PriceHistoryDialog ingredient={history} canManage={canManage} onClose={() => setHistory(null)} />}
      {deleting && (
        <ConfirmDialog
          title={t('cost_ingArchiveTitle')}
          text={t('cost_ingArchiveText', { name: deleting.name })}
          confirmLabel={t('cost_ingArchive')}
          cancelLabel={t('cost_cancel')}
          closeLabel={t('cost_close')}
          busy={remove.isPending}
          error={remove.error ? describeError(remove.error, t).message : null}
          onConfirm={() => remove.mutate(deleting.id)}
          onClose={() => setDeleting(null)}
        />
      )}
    </div>
  );
}
