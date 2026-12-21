'use client';

import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import Link from 'next/link';
import { Download, Printer } from 'lucide-react';
import { Button, Card, Field, InlineError, Skeleton, cx, fieldClass } from '@rizqim/ui';
import { getApiErrorStatus, ReportDownloadError, StaffApiError, useOwnerAnalytics } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { saveBlob } from './download';
import { DEFAULT_TIMEZONE, isDay, MAX_REPORT_DAYS, todayIn, type DayRange } from './period';
import { StatementBody, StatementHeader } from './StatementTable';
import { STATEMENT_EXPORT_LIMIT, STATEMENT_PRESETS, resolveStatementPeriod, statementKeys, statementPeriodProblem, useDownloadStatement, useStatement, type StatementFormat, type StatementPreset } from './statementApi';

// The only 403 that means "this is a report of the whole restaurant" (a branch-bound member)
const STORE_WIDE = 'store_wide_report';

const forbiddenText = (error: unknown, t: Translate): string => (error instanceof StaffApiError && error.reason === STORE_WIDE ? t('st_storeWide') : t('st_forbidden'));

// What to tell about a refused statement or file. 409 shows no figures; 403 is the store-wide rule or a plain refusal;
// 422 is the server's own field message (period too long, a start in the future, too many rows for a file). The owner's
// `too_many_rows` names no limit, so the limit of the asked `format` is said.
export function statementErrorMessage(error: unknown, t: Translate, format: StatementFormat = 'xlsx'): string {
  const status = error instanceof StaffApiError ? error.status : undefined;
  if (status === 409) return t('st_unbalanced');
  if (status === 403) return forbiddenText(error, t);
  if (error instanceof ReportDownloadError) {
    if (error.tooManyRows) return t('st_exportTooMany', { limit: error.limit ?? STATEMENT_EXPORT_LIMIT[format] });
    if (error.rateLimited) return error.retryAfter ? t('st_exportRate', { seconds: error.retryAfter }) : t('st_exportFailed');
  }
  if (status === 422 && error instanceof StaffApiError) return error.fieldError('to') ?? error.fieldError('from') ?? error.fieldError('format') ?? (error.hasServerMessage ? error.message : t('st_exportFailed'));
  return t('st_exportFailed');
}

// The statement is of the whole restaurant: what a branch-bound member is told instead of it
export function StoreWideNote() {
  const { t } = useI18n();
  return (
    <Card>
      <p role="alert" className="text-body text-fg">
        {t('st_storeWide')}
      </p>
    </Card>
  );
}

// The panel of a failed statement request
export function StatementProblem({ error, retrying, onRetry }: { error: unknown; retrying: boolean; onRetry: () => void }) {
  const { t } = useI18n();
  const status = getApiErrorStatus(error);
  if (status === 409 || status === 403) {
    return (
      <Card>
        <p role="alert" className="text-body text-fg">
          {status === 409 ? t('st_unbalanced') : forbiddenText(error, t)}
        </p>
      </Card>
    );
  }
  if (status === 422) {
    return (
      <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
        {statementErrorMessage(error, t)}
      </p>
    );
  }
  return <InlineError title={t('st_loadError')} message={t('loadErrorText')} retryLabel={t('retry')} retrying={retrying} onRetry={onRetry} />;
}

export function StatementSkeleton() {
  return (
    <div className="flex flex-col gap-4" role="status" aria-busy="true">
      <Skeleton className="h-16 w-full" />
      <Skeleton className="h-64 w-full" />
    </div>
  );
}

// The store's own calendar day: the server's for a member who may read reports (GET /owner/analytics needs
// reports.view), else the clock in the store's timezone. Null while it is not known, and when `enabled` is false
// (nothing is asked then).
export function useStoreToday(enabled = true): string | null {
  const access = useAccess();
  // Outside the provider (a test of one page) the server is asked, as for the owner
  const mayAsk = access === null || access.permissions.includes('reports.view');
  const today = useOwnerAnalytics('today', undefined, { enabled: enabled && mayAsk });
  if (!enabled) return null;
  const clock = () => todayIn(access?.timezone ?? DEFAULT_TIMEZONE);
  if (!mayAsk) return clock();
  return today.data?.period.from ?? (today.isError ? clock() : null);
}

export const printHref = (range: DayRange) => `/finance/statement/print?from=${range.from}&to=${range.to}`;
// The screen of the same period (the print page's way back)
export const statementHref = (range: DayRange | null) => (range ? `/finance/statement?from=${range.from}&to=${range.to}` : '/finance/statement');

// Davr akti: the period, the statement of the server, the files and the print page. `initialRange` is the period of a
// link (?from=&to=, the print page's way back): the screen opens on it as a custom period.
export function StatementView({ initialRange }: { initialRange?: Partial<DayRange> } = {}) {
  const { t } = useI18n();
  const queryClient = useQueryClient();
  // The statement is of the whole restaurant: a branch-bound member is told so and nothing is asked (the server would
  // refuse with 403 store_wide_report)
  const branchBound = useAccess()?.branchScoped === true;
  const storeToday = useStoreToday(!branchBound);
  const linked = initialRange?.from && initialRange.to && isDay(initialRange.from) && isDay(initialRange.to) ? { from: initialRange.from, to: initialRange.to } : null;
  const [preset, setPreset] = useState<StatementPreset>(linked ? 'custom' : 'lastMonth');
  const [custom, setCustom] = useState<Partial<DayRange>>(linked ?? {});
  const [showZero, setShowZero] = useState(false);
  const [notice, setNotice] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);

  const chosen = storeToday ? resolveStatementPeriod(preset, storeToday, custom) : null;
  const problem = storeToday ? statementPeriodProblem(chosen, storeToday) : null;
  // A custom range still being typed is not a problem to shout about yet
  const shownProblem = problem === 'missing' && preset === 'custom' ? null : problem;
  const range = chosen && !problem && !branchBound ? chosen : null;
  const statement = useStatement(range);
  // Figures, files and the print link exist only while the last answer is a statement: a refetch that was refused
  // (409/403) keeps the old data in the cache, and it must not stay on screen
  const data = statement.isSuccess && !statement.isError ? statement.data : undefined;
  const download = useDownloadStatement({
    onSuccess: ({ blob, filename }) => {
      saveBlob(blob, filename);
      setNotice({ tone: 'ok', text: t('st_exportDone', { name: filename }) });
    },
    onError: (error, input) => {
      setNotice({ tone: 'error', text: statementErrorMessage(error, t, input.format) });
      // A refused file (409 unbalanced, 403) is a refusal of the statement itself: ask again, so the body hides
      const status = getApiErrorStatus(error);
      if (status === 409 || status === 403) void queryClient.invalidateQueries({ queryKey: statementKeys.show(input.range) });
    },
  });
  const [busy, setBusy] = useState<StatementFormat | null>(null);

  const pick = (next: StatementPreset) => {
    setNotice(null);
    // "custom" starts from the period that was on screen
    if (next === 'custom' && !custom.from && chosen) setCustom(chosen);
    setPreset(next);
  };

  if (branchBound) return <StoreWideNote />;

  return (
    <div className="flex flex-col gap-6">
      <p className="text-body text-fg-muted">{t('st_intro')}</p>
      <div className="flex flex-col gap-4 rounded-card border border-line bg-surface p-4">
        <div role="group" aria-label={t('st_period')} className="flex flex-wrap gap-2">
          {STATEMENT_PRESETS.map((id) => (
            <button
              key={id}
              type="button"
              aria-pressed={preset === id}
              onClick={() => pick(id)}
              className={cx(
                'min-h-11 cursor-pointer rounded-control border px-4 text-body font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                preset === id ? 'border-brand bg-brand-soft text-brand-soft-fg' : 'border-line bg-surface-2 text-fg hover:border-brand',
              )}
            >
              {t(`st_p_${id}` as const)}
            </button>
          ))}
        </div>
        {preset === 'custom' && (
          <div className="flex flex-wrap items-end gap-3">
            <Field label={t('st_from')}>
              {(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto')} value={custom.from ?? ''} onChange={(event) => setCustom({ ...custom, from: event.target.value })} />}
            </Field>
            <Field label={t('st_to')}>
              {(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto')} value={custom.to ?? ''} onChange={(event) => setCustom({ ...custom, to: event.target.value })} />}
            </Field>
          </div>
        )}
        {shownProblem && (
          <p role="alert" className="text-footnote font-bold text-danger-soft-fg">
            {t(`st_problem_${shownProblem}` as const, { days: MAX_REPORT_DAYS })}
          </p>
        )}
      </div>

      {range && statement.isError && <StatementProblem error={statement.error} retrying={statement.isFetching} onRetry={() => void statement.refetch()} />}
      {range && statement.isPending && <StatementSkeleton />}
      {range && data && (
        <Card className={cx('flex flex-col gap-6', statement.isFetching && 'opacity-60')}>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <StatementHeader data={data} />
            <div className="flex flex-col items-end gap-2">
              <div role="group" aria-label={t('st_exportGroup')} className="flex flex-wrap justify-end gap-2">
                {(['csv', 'xlsx'] as const).map((format) => (
                  <Button
                    key={format}
                    variant="secondary"
                    icon={Download}
                    loading={download.isPending && busy === format}
                    disabled={download.isPending}
                    onClick={() => {
                      setNotice(null);
                      setBusy(format);
                      download.mutate({ range, format });
                    }}
                  >
                    {format === 'csv' ? t('st_csv') : t('st_xlsx')}
                  </Button>
                ))}
                <Link
                  href={printHref(range)}
                  className="inline-flex min-h-11 items-center gap-2 rounded-control border border-line bg-surface px-4 text-body font-bold text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                  <Printer aria-hidden="true" className="size-4" />
                  {t('st_openPrint')}
                </Link>
              </div>
              {notice && (
                <p role={notice.tone === 'error' ? 'alert' : 'status'} className={cx('max-w-md text-right text-footnote font-bold', notice.tone === 'error' ? 'text-danger-soft-fg' : 'text-success-soft-fg')}>
                  {notice.text}
                </p>
              )}
            </div>
          </div>
          <label className="flex min-h-11 w-fit cursor-pointer items-center gap-2 text-body text-fg">
            <input type="checkbox" checked={showZero} onChange={(event) => setShowZero(event.target.checked)} className="size-4 accent-brand" />
            {t('st_showZero')}
          </label>
          <StatementBody data={data} showZero={showZero} />
        </Card>
      )}
    </div>
  );
}
