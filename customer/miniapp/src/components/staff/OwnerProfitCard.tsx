import { Card, InlineError, Section, Skeleton } from '../ui';
import { formatNumber } from '../../lib/format';
import { formatDecimalMoney } from '../../lib/insightFormat';
import { useOwnerCosting } from '../../hooks/useOwnerCosting';
import { useLanguageStore } from '../../store/languageStore';
import type { CostingMenuData } from '../../services/costingApi';

// The owner's read-only margin card: the dishes with a recipe, the loss-making ones and the average food cost, at
// today's prices (GET /owner/costing/menu). Recipes and prices are edited in the partner web. Nothing here counts.

const LOSSES_SHOWN = 5;

export default function OwnerProfitCard() {
  const { t } = useLanguageStore();
  const { allowed, menu } = useOwnerCosting();
  if (!allowed) return null;

  return (
    <Section title={t('ownerCost_title')} label={t('ownerCost_title')}>
      {menu.isError && !menu.data ? (
        <InlineError onRetry={() => void menu.refetch()} retrying={menu.isFetching} />
      ) : menu.data ? (
        <Figures data={menu.data} />
      ) : (
        <Skeleton className="h-32 w-full" />
      )}
    </Section>
  );
}

function Figures({ data }: { data: CostingMenuData }) {
  const { language, t } = useLanguageStore();
  const { summary } = data;
  if (summary.with_recipe === 0) {
    return (
      <Card>
        <p className="text-footnote text-fg-muted">{t('ownerCost_noRecipes')}</p>
      </Card>
    );
  }
  const money = (value: string) => formatDecimalMoney(value, language);
  const figures = [
    { key: 'recipes', label: t('ownerCost_withRecipe'), value: `${formatNumber(summary.with_recipe, language)} / ${formatNumber(summary.dishes, language)}`, tone: 'text-fg' },
    { key: 'losses', label: t('ownerCost_lossMaking'), value: formatNumber(summary.loss_making, language), tone: summary.loss_making > 0 ? 'text-danger' : 'text-fg' },
    { key: 'food-cost', label: t('ownerCost_avgFoodCost'), value: summary.avg_food_cost_percent === null ? '—' : `${summary.avg_food_cost_percent}%`, tone: 'text-fg' },
  ];
  return (
    <Card className="flex flex-col gap-3">
      <dl className="flex flex-col gap-1">
        {figures.map((figure) => (
          <div key={figure.key} className="flex items-baseline justify-between gap-3">
            <dt className="text-body text-fg-muted">{figure.label}</dt>
            <dd data-testid={`cost-${figure.key}`} className={`text-body font-bold ${figure.tone}`}>
              {figure.value}
            </dd>
          </div>
        ))}
      </dl>
      {summary.price_missing > 0 && (
        <p className="text-footnote text-warning">
          {t('ownerCost_priceMissing')}: {formatNumber(summary.price_missing, language)}
        </p>
      )}
      {data.rows.length > 0 && (
        <div className="flex flex-col">
          <p className="text-footnote font-bold text-fg-muted">{t('ownerCost_topLosses')}</p>
          <ol className="flex flex-col">
            {data.rows.slice(0, LOSSES_SHOWN).map((row) => (
              <li key={row.variant_id} className="flex items-center justify-between gap-3 border-b border-line py-2 last:border-0">
                <span className="min-w-0">
                  <span className="block truncate text-body text-fg">{row.variant_name ? `${row.product_name} (${row.variant_name})` : row.product_name}</span>
                  {row.unit_cost !== null && (
                    <span className="block text-caption text-fg-muted">
                      {t('ownerCost_price')} {money(row.price)} · {t('ownerCost_cost')} {money(row.unit_cost)}
                    </span>
                  )}
                </span>
                {/* A loss: the server's margin is negative, only its sign is redrawn */}
                {row.margin !== null && <span className="shrink-0 text-caption font-bold text-danger">−{money(row.margin.replace(/^-/, ''))}</span>}
              </li>
            ))}
          </ol>
        </div>
      )}
      <p className="text-caption text-fg-muted">{t('ownerCost_basis')}</p>
    </Card>
  );
}
