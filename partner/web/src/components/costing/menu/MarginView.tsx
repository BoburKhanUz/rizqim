'use client';

import Link from 'next/link';
import { useState } from 'react';
import { UtensilsCrossed } from 'lucide-react';
import { Card, CardSkeletons, cx, EmptyState, Field, fieldClass, InlineError, PageHeader, formatNumber } from '@rizqim/ui';
import {
  getApiErrorMessage,
  useCostingMenu,
  useCostingWhatIf,
  type CostingMenu,
  type CostingMenuModifier,
  type CostingMenuRow,
  type WhatIfResult,
  type WhatIfRow,
  type WhatIfModifier,
} from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { DataTable, Pill, Td, Th } from '../../reports/ui';
import { foodCostTone, isNegative, money, percent, signedMoney, isZero } from './format';
import { CostsForbidden, Stat, useCostsAccess } from './shared';
import { WhatIfPanel } from './WhatIfPanel';

type Filter = 'all' | 'loss' | 'noRecipe';
type Sort = 'name' | 'foodCost' | 'marginAsc' | 'marginDesc';
const FILTERS: readonly Filter[] = ['all', 'loss', 'noRecipe'];
const SORTS: readonly Sort[] = ['name', 'foodCost', 'marginAsc', 'marginDesc'];

const itemName = (item: CostingMenuRow) => (item.variant_name ? `${item.product_name} (${item.variant_name})` : item.product_name);

// Ordering only (no arithmetic on money); a dish without a figure goes last
const by = (value: (item: CostingMenuRow) => string | null, direction: 1 | -1) => (a: CostingMenuRow, b: CostingMenuRow) => {
  const x = value(a);
  const y = value(b);
  if (x === null || y === null) return (x === null ? 1 : 0) - (y === null ? 1 : 0);
  return (Number(x) < Number(y) ? -1 : Number(x) > Number(y) ? 1 : 0) * direction;
};

const COMPARE: Record<Sort, (a: CostingMenuRow, b: CostingMenuRow) => number> = {
  name: (a, b) => itemName(a).localeCompare(itemName(b)),
  foodCost: by((item) => item.food_cost_percent, -1),
  marginAsc: by((item) => item.margin, 1),
  marginDesc: by((item) => item.margin, -1),
};

// /costing/menu (costs.view): what every dish costs today and what is left of its price
export function MarginView() {
  const { t } = useI18n();
  const access = useCostsAccess();
  const menu = useCostingMenu(access.allowed);

  if (access.ready && !access.allowed) return <CostsForbidden title={t('cr_menuTitle')} />;

  return (
    <>
      <PageHeader title={t('cr_menuTitle')} subtitle={t('cr_menuSubtitle')} />
      {menu.isError ? (
        <InlineError title={t('loadErrorTitle')} message={getApiErrorMessage(menu.error) ?? t('loadErrorText')} retryLabel={t('retry')} retrying={menu.isFetching} onRetry={() => void menu.refetch()} />
      ) : !menu.data ? (
        <CardSkeletons count={3} lines={3} label={t('loading')} />
      ) : menu.data.rows.length === 0 ? (
        <EmptyState icon={UtensilsCrossed} title={t('cr_emptyTitle')} text={t('cr_emptyText')} />
      ) : (
        <MarginBody menu={menu.data} />
      )}
    </>
  );
}

function MarginBody({ menu }: { menu: CostingMenu }) {
  const { t, language } = useI18n();
  const whatIf = useCostingWhatIf();
  const [category, setCategory] = useState('');
  const [filter, setFilter] = useState<Filter>('all');
  const [sort, setSort] = useState<Sort>('name');
  const result: WhatIfResult | null = whatIf.data ?? null;

  const categories = [...new Map(menu.rows.flatMap((item) => (item.category_id === null ? [] : [[item.category_id, item.category_name ?? `#${item.category_id}`] as const]))).entries()];
  const rows = menu.rows
    .filter((item) => category === '' || String(item.category_id) === category)
    .filter((item) => (filter === 'loss' ? item.loss_making : filter === 'noRecipe' ? item.status === 'no_recipe' : true))
    .sort(COMPARE[sort]);

  const ifRows = new Map((result?.rows ?? []).map((item) => [item.variant_id, item]));
  // Dishes whose several variants are costed through the dish's own recipe: its yield is in batch units and each
  // variant costs its consumption of one (the place where a yield typed in sold pieces gives a cost that is too low)
  const dishRecipeCount = new Map<number, number>();
  for (const item of menu.rows) {
    if (item.recipe_target === 'product') dishRecipeCount.set(item.product_id, (dishRecipeCount.get(item.product_id) ?? 0) + 1);
  }
  const ifModifiers = new Map((result?.modifiers ?? []).map((item) => [item.modifier_id, item]));
  const { summary } = menu;
  const missingNames = new Map(menu.missing_ingredients.map((ingredient) => [ingredient.id, ingredient.name]));

  return (
    <div className="flex flex-col gap-6">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Stat label={t('cr_dishes')} value={formatNumber(summary.dishes, language)} />
        <Stat label={t('cr_withRecipe')} value={formatNumber(summary.with_recipe, language)} />
        <Stat label={t('cr_lossMaking')} value={formatNumber(summary.loss_making, language)} tone={summary.loss_making > 0 ? 'danger' : undefined} />
        <Stat label={t('cr_avgFoodCost')} value={percent(summary.avg_food_cost_percent, language)} />
      </div>

      <WhatIfPanel active={result !== null} busy={whatIf.isPending} error={whatIf.error} onRun={(prices) => whatIf.mutate(prices)} onClear={() => whatIf.reset()} />

      <Card className="flex flex-col gap-4">
        <div className="flex flex-wrap items-end gap-3">
          <Field label={t('cr_category')}>
            {(props) => (
              <select {...props} className={cx(fieldClass, 'w-auto')} value={category} onChange={(event) => setCategory(event.target.value)}>
                <option value="">{t('cr_allCategories')}</option>
                {categories.map(([id, name]) => (
                  <option key={id} value={id}>
                    {name}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label={t('cr_filter')}>
            {(props) => (
              <select {...props} className={cx(fieldClass, 'w-auto')} value={filter} onChange={(event) => setFilter(event.target.value as Filter)}>
                {FILTERS.map((id) => (
                  <option key={id} value={id}>
                    {t(id === 'all' ? 'cr_filterAll' : id === 'loss' ? 'cr_filterLoss' : 'cr_filterNoRecipe')}
                  </option>
                ))}
              </select>
            )}
          </Field>
          <Field label={t('cr_sort')}>
            {(props) => (
              <select {...props} className={cx(fieldClass, 'w-auto')} value={sort} onChange={(event) => setSort(event.target.value as Sort)}>
                {SORTS.map((id) => (
                  <option key={id} value={id}>
                    {t(`cr_sort_${id}` as const)}
                  </option>
                ))}
              </select>
            )}
          </Field>
        </div>

        {rows.length === 0 ? (
          <p role="status" className="text-footnote text-fg-muted">
            {t('cr_noRows')}
          </p>
        ) : (
          <DataTable caption={t('cr_menuTable')}>
            <thead>
              <tr>
                <Th>{t('cr_dish')}</Th>
                <Th numeric>{t('cr_price')}</Th>
                <Th numeric>{t('cr_unitCost')}</Th>
                <Th numeric>{t('cr_foodCost')}</Th>
                <Th numeric>{t('cr_margin')}</Th>
                {result && (
                  <>
                    <Th numeric>{t('cr_wiCostIf')}</Th>
                    <Th numeric>{t('cr_wiDelta')}</Th>
                    <Th numeric>{t('cr_wiFoodIf')}</Th>
                    <Th numeric>{t('cr_wiMarginIf')}</Th>
                  </>
                )}
                <Th>{t('cr_status')}</Th>
              </tr>
            </thead>
            <tbody>
              {rows.map((item) => (
                <Line key={item.variant_id} item={item} withIf={result !== null} after={ifRows.get(item.variant_id)} missing={item.missing.flatMap((id) => missingNames.get(id) ?? [])} viaDish={item.recipe_target === 'product' && (dishRecipeCount.get(item.product_id) ?? 0) > 1} />
              ))}
            </tbody>
          </DataTable>
        )}
      </Card>

      {menu.modifiers.length > 0 && <Modifiers modifiers={menu.modifiers} after={result ? ifModifiers : null} />}
    </div>
  );
}

function Modifiers({ modifiers, after }: { modifiers: CostingMenuModifier[]; after: Map<number, WhatIfModifier> | null }) {
  const { t, language } = useI18n();
  return (
    <Card className="flex flex-col gap-3">
      <h2 className="text-headline font-bold text-fg">{t('cr_modifiers')}</h2>
      <DataTable caption={t('cr_modifiers')}>
        <thead>
          <tr>
            <Th>{t('cr_modifiers')}</Th>
            <Th numeric>{t('cr_price')}</Th>
            <Th numeric>{t('cr_unitCost')}</Th>
            <Th numeric>{t('cr_margin')}</Th>
            {after && (
              <>
                <Th numeric>{t('cr_wiCostIf')}</Th>
                <Th numeric>{t('cr_wiDelta')}</Th>
              </>
            )}
          </tr>
        </thead>
        <tbody>
          {modifiers.map((item) => (
            <tr key={item.modifier_id} className={cx(isNegative(item.margin) && 'bg-danger-soft')}>
              <Td>
                <Link href={`/costing/recipes/modifier/${item.modifier_id}`} className="font-bold underline-offset-2 hover:underline">
                  {item.name}
                </Link>
                {item.group_name && <span className="block text-caption text-fg-muted">{item.group_name}</span>}
              </Td>
              <Td numeric>{money(item.price_delta, language)}</Td>
              <Td numeric>{money(item.unit_cost, language)}</Td>
              <Td numeric>{money(item.margin, language)}</Td>
              {after && (
                <>
                  <Td numeric>{money(after.get(item.modifier_id)?.unit_cost_if, language)}</Td>
                  <Td numeric>{signedMoney(after.get(item.modifier_id)?.delta, language)}</Td>
                </>
              )}
            </tr>
          ))}
        </tbody>
      </DataTable>
    </Card>
  );
}

function Line({ item, withIf, after, missing, viaDish }: { item: CostingMenuRow; withIf: boolean; after: WhatIfRow | undefined; missing: string[]; viaDish: boolean }) {
  const { t, language } = useI18n();
  const loss = item.loss_making;
  const lossIf = isNegative(after?.margin_if);
  const delta = after?.delta ?? null;
  return (
    <tr className={cx((loss || lossIf) && 'bg-danger-soft')} data-loss={loss || undefined}>
      <Td>
        <Link href={`/costing/recipes/${item.recipe_target ?? 'variant'}/${item.recipe_target_id ?? item.variant_id}`} className="font-bold underline-offset-2 hover:underline">
          {itemName(item)}
        </Link>
        {item.shared_recipe_warning && <span className="block text-caption text-warning-soft-fg">{t('cr_sharedRecipe')}</span>}
        {viaDish && <span className="block text-caption text-fg-muted">{t('cr_dishRecipe')}</span>}
      </Td>
      <Td numeric>{money(item.price, language)}</Td>
      <Td numeric>{money(item.unit_cost, language)}</Td>
      <Td numeric>{item.food_cost_percent === null ? percent(null, language) : <Pill tone={foodCostTone(item.food_cost_percent)}>{percent(item.food_cost_percent, language)}</Pill>}</Td>
      <Td numeric className={cx(loss && 'font-bold text-danger-soft-fg')}>
        {money(item.margin, language)}
      </Td>
      {withIf && (
        <>
          <Td numeric>{money(after?.unit_cost_if, language)}</Td>
          <Td numeric className={cx(delta !== null && !isZero(delta) && (isNegative(delta) ? 'text-success-soft-fg' : 'text-danger-soft-fg'))}>
            {signedMoney(delta, language)}
          </Td>
          <Td numeric>{percent(after?.food_cost_percent_if, language)}</Td>
          <Td numeric className={cx(lossIf && 'font-bold text-danger-soft-fg')}>
            {money(after?.margin_if, language)}
          </Td>
        </>
      )}
      <Td>
        {loss ? <Pill tone="danger">{t('cr_st_loss')}</Pill> : <Pill tone={item.status === 'ok' ? 'success' : item.status === 'price_missing' ? 'warning' : 'neutral'}>{t(`cr_st_${item.status}` as const)}</Pill>}
        {missing.length > 0 && <span className="block text-caption text-fg-muted">{missing.join(', ')}</span>}
      </Td>
    </tr>
  );
}
