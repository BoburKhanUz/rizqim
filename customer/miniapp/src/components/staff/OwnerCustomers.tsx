import { isStaffApiError } from '@rizqim/staff';
import { Card, InlineError, Skeleton } from '../ui';
import { formatNumber } from '../../lib/format';
import { useOwnerCustomers } from '../../hooks/useOwnerCustomers';
import { useLanguageStore } from '../../store/languageStore';

// "Mijozlar" of the reports page: new, returning and the repeat rate of the chosen period (GET /owner/reports/customers).
// The figures are the server's. A null figure is "not counted" (a branch-bound caller, or the nightly count has not
// run yet), never a zero. No list, names or phones are shown here.
export default function OwnerCustomers({ period }: { period: { from: string; to: string } | null }) {
  const { language } = useLanguageStore();
  const uz = language === 'uz';
  const { data, error, isLoading, refetch, isRefetching } = useOwnerCustomers(period);
  const title = uz ? 'Mijozlar' : 'Клиенты';

  if (error && !data) {
    if (isStaffApiError(error) && error.status === 403) {
      return (
        <section aria-label={title}>
          <p className="rounded-card bg-surface-2 px-4 py-3 text-footnote text-fg-muted">
            {uz ? "Mijozlar hisoboti butun restoran bo'yicha — bu lavozim uchun ko'rsatilmaydi." : 'Отчёт по клиентам — по всему ресторану, для этой должности он не показывается.'}
          </p>
        </section>
      );
    }
    return (
      <section aria-label={title}>
        <InlineError onRetry={refetch} retrying={isRefetching} />
      </section>
    );
  }

  const hint = uz ? 'Hali hisoblanmagan' : 'Ещё не посчитано';
  const summary = data?.summary;
  const noCustomers = !!data?.collecting && summary?.new === 0 && summary?.returning === 0;
  const figure = (value: string | number | null | undefined, suffix = '') =>
    isLoading || !data ? (
      <Skeleton className="inline-block h-5 w-12" />
    ) : value === null || value === undefined ? (
      <span role="img" title={hint} aria-label={hint}>—</span>
    ) : (
      `${typeof value === 'number' ? formatNumber(value, language) : value.replace('.', ',')}${suffix}`
    );

  return (
    <section aria-label={title} className="flex flex-col gap-2">
      <h2 className="text-headline font-bold text-fg">{title}</h2>
      {data && !data.collecting ? (
        <p role="status" className="rounded-card bg-surface-2 px-4 py-3 text-footnote text-fg-muted">
          {uz ? "Statistika hali yig'ilmayapti" : 'Статистика пока не собирается'}
        </p>
      ) : (
        <>
          <div className="grid grid-cols-3 gap-3">
            <Card className="flex flex-col gap-1">
              <span className="text-footnote font-medium text-fg-muted">{uz ? 'Yangi' : 'Новые'}</span>
              <span data-testid="customers-new" className="text-title font-bold text-fg">{figure(summary?.new)}</span>
            </Card>
            <Card className="flex flex-col gap-1">
              <span className="text-footnote font-medium text-fg-muted">{uz ? 'Qaytgan' : 'Вернувшиеся'}</span>
              <span data-testid="customers-returning" className="text-title font-bold text-fg">{figure(summary?.returning)}</span>
            </Card>
            <Card className="flex flex-col gap-1">
              <span className="text-footnote font-medium text-fg-muted">{uz ? 'Qaytish ulushi' : 'Доля повторных'}</span>
              <span data-testid="customers-repeat" className="text-title font-bold text-fg">{figure(summary?.repeat_rate, '%')}</span>
            </Card>
          </div>
          {data && noCustomers && (
            <p className="text-caption text-fg-muted">{uz ? "Bu davrda mijoz yo'q" : 'За этот период клиентов нет'}</p>
          )}
          {data && !noCustomers && (summary?.new === null || summary?.returning === null || summary?.repeat_rate === null) && (
            <p className="text-caption text-fg-muted">
              {uz ? "«—» — ma'lumot yo'q yoki hali hisoblanmagan" : '«—» — нет данных или ещё не посчитано'}
            </p>
          )}
        </>
      )}
    </section>
  );
}
