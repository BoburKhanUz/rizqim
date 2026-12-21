import { useState } from 'react';
import { ChevronDown } from 'lucide-react';
import type { OkData } from '@rizqim/staff';
import { Card, InlineError, Skeleton } from '../ui';
import { formatMoney, formatNumber } from '../../lib/format';
import { useOwnerInsight } from '../../hooks/useOwnerInsight';
import { deltaText, REASONS_SHOWN, type Delta } from '../../lib/insightFormat';
import { useLanguageStore, type Language } from '../../store/languageStore';

// The owner's compact insight under the analytics figures: the weekdays, the change against the previous period and the
// top cancellation reasons (GET /owner/reports/sales?include=weekdays&compare=previous_period and /cancellations). The
// figures are the server's; nothing here counts. It asks only once the owner opens it.

type SalesInsight = OkData<'report.sales'>;
const tone = (delta: Delta | undefined) => (!delta || delta.percent === null || delta.percent === 0 ? 'text-fg-muted' : delta.percent > 0 ? 'text-success' : 'text-danger');

export default function OwnerInsight({ period }: { period: { from: string; to: string } | null }) {
  const { language, t } = useLanguageStore();
  const [open, setOpen] = useState(false);
  const { sales, cancellations } = useOwnerInsight(period, open);

  return (
    <section aria-label={t('ownerInsight_title')} className="flex flex-col gap-3">
      <button
        type="button"
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
        className="flex min-h-11 w-full items-center justify-between gap-2 rounded-card border border-line bg-surface px-4 text-body font-bold text-fg"
      >
        {t('ownerInsight_title')}
        <ChevronDown aria-hidden="true" className={`size-5 transition-transform ${open ? 'rotate-180' : ''}`} />
      </button>
      {open && (
        <div className="flex flex-col gap-3">
          {sales.isError && !sales.data ? (
            <InlineError onRetry={() => void sales.refetch()} retrying={sales.isFetching} />
          ) : sales.data ? (
            <SalesPart report={sales.data} language={language} />
          ) : (
            <Skeleton className="h-40 w-full" />
          )}
          {cancellations.isError && !cancellations.data ? (
            <InlineError onRetry={() => void cancellations.refetch()} retrying={cancellations.isFetching} />
          ) : (
            cancellations.data && <ReasonsPart report={cancellations.data} language={language} />
          )}
        </div>
      )}
    </section>
  );
}

function SalesPart({ report, language }: { report: SalesInsight; language: Language }) {
  const { t } = useLanguageStore();
  const delta = report.delta as Record<string, Delta> | undefined;
  const rows = [
    { key: 'revenue', label: t('ownerInsight_revenue'), value: formatMoney(report.summary.revenue, language), money: true },
    { key: 'orders_count', label: t('ownerInsight_orders'), value: formatNumber(report.summary.orders_count, language), money: false },
    { key: 'average_check', label: t('ownerInsight_average'), value: formatMoney(report.summary.average_check, language), money: true },
  ];
  const weekdays = report.weekdays ?? [];
  const max = Math.max(0, ...weekdays.map((row) => Number(row.revenue)));
  return (
    <>
      <Card className="flex flex-col gap-2">
        <p className="text-footnote font-bold text-fg-muted">{t('ownerInsight_vsPrevious')}</p>
        {rows.map((row) => (
          <div key={row.key} className="flex items-baseline justify-between gap-3">
            <span className="text-body text-fg-muted">{row.label}</span>
            <span className="text-right">
              <span className="block text-body font-bold text-fg">{row.value}</span>
              <span data-testid={`insight-delta-${row.key}`} className={`block text-caption font-bold ${tone(delta?.[row.key])}`}>
                {deltaText(delta?.[row.key], row.money, language)}
              </span>
            </span>
          </div>
        ))}
      </Card>
      {weekdays.length > 0 && (
        <Card className="flex flex-col gap-2">
          <p className="text-footnote font-bold text-fg-muted">{t('ownerInsight_weekdays')}</p>
          <div className="flex h-24 items-end gap-1.5" role="group" aria-label={t('ownerInsight_weekdays')}>
            {weekdays.map((row) => {
              const value = Number(row.revenue);
              const height = max > 0 && value > 0 ? Math.max((value / max) * 100, 4) : 0;
              return (
                <span
                  key={row.weekday}
                  role="img"
                  aria-label={`${row.label}: ${formatMoney(row.revenue, language)}`}
                  data-testid="insight-weekday"
                  style={{ height: `${height}%` }}
                  className={`min-w-0 flex-1 rounded-t-[3px] ${value === max && max > 0 ? 'bg-warning' : 'bg-brand opacity-70'}`}
                />
              );
            })}
          </div>
          <div className="flex gap-1.5" aria-hidden="true">
            {weekdays.map((row) => (
              <span key={row.weekday} className="min-w-0 flex-1 truncate text-center text-caption text-fg-muted">
                {row.label.slice(0, 3)}
              </span>
            ))}
          </div>
        </Card>
      )}
      <p className="text-caption text-fg-muted">{t('ownerInsight_basis')}</p>
    </>
  );
}

function ReasonsPart({ report, language }: { report: OkData<'report.cancellations'>; language: Language }) {
  const { t } = useLanguageStore();
  const reasons = report.by_reason.filter((row) => row.count > 0).slice(0, REASONS_SHOWN);
  return (
    <Card className="flex flex-col gap-1">
      <p className="text-footnote font-bold text-fg-muted">{t('ownerInsight_cancellations')}</p>
      {reasons.length === 0 ? (
        <p className="py-1 text-footnote text-fg-muted">{t('ownerInsight_noCancellations')}</p>
      ) : (
        <ol className="flex flex-col">
          {reasons.map((row) => (
            <li key={row.reason} className="flex items-center justify-between gap-3 border-b border-line py-2 last:border-0">
              <span className="min-w-0 truncate text-body text-fg">{row.label}</span>
              <span className="shrink-0 text-caption font-bold text-fg-muted">
                {formatNumber(row.count, language)} · {formatMoney(row.lost_revenue, language)}
              </span>
            </li>
          ))}
        </ol>
      )}
    </Card>
  );
}
