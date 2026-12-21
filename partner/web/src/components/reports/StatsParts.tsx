'use client';

import { useState } from 'react';
import { ChartColumn, Download } from 'lucide-react';
import { Button, Card, EmptyState, InlineError, cx } from '@rizqim/ui';
import { StaffApiError, getApiErrorMessage, getApiErrorStatus } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { exportErrorMessage } from './ExportButton';
import { saveBlob } from './download';
import { useDownloadStats, type StatsExportQuery, type StatsFormat } from './statsApi';

// Small pieces the T4 statistics screens share.

// The text for a refusal the statistics endpoints answer with, or null when it is another kind of failure
export function refusalText(error: unknown, t: Translate): string | null {
  const status = getApiErrorStatus(error);
  if (status === 403) {
    const reason = error instanceof StaffApiError ? error.reason : undefined;
    if (reason === 'store_wide_report') return t('cs_storeWide');
    if (reason === 'staff_session_not_allowed') return t('cs_pinSession');
    return t('cs_forbidden');
  }
  if (status === 422) return getApiErrorMessage(error) ?? null;
  return null;
}

// A failed block: a refusal is explained (never a crash, no retry); anything else can be retried
export function StatsProblem({ error, fetching, onRetry }: { error: unknown; fetching: boolean; onRetry: () => void }) {
  const { t } = useI18n();
  const refusal = refusalText(error, t);
  if (refusal) {
    return (
      <Card>
        <p role="alert" className="text-body text-fg">
          {refusal}
        </p>
      </Card>
    );
  }
  return <InlineError title={t('cs_loadError')} message={t('cs_loadErrorText')} retryLabel={t('retry')} retrying={fetching} onRetry={onRetry} />;
}

// "Statistika hali yig'ilmayapti": analytics is switched off platform-wide, so every figure is empty. Calm, not an error.
export function CollectingOff() {
  const { t } = useI18n();
  return <EmptyState icon={ChartColumn} title={t('cs_off_title')} text={t('cs_off_text')} />;
}

// A figure that may be "not counted": "—" with a hint (tooltip and screen reader), never 0
export function Maybe({ value, children, hint }: { value: unknown; children: React.ReactNode; hint?: string }) {
  const { t } = useI18n();
  if (value === null || value === undefined) {
    return (
      <span title={hint ?? t('cs_unavailable')} data-testid="not-counted">
        <span aria-hidden="true">{t('cs_dash')}</span>
        <span className="sr-only">{hint ?? t('cs_unavailable')}</span>
      </span>
    );
  }
  return <>{children}</>;
}

// "CSV" and "XLSX" of one block; the file is fetched with the session's token
export function StatsExport({ report, label, query }: { report: StatsExportQuery['report']; label: string; query: Omit<StatsExportQuery, 'report' | 'format'> | null }) {
  const { t } = useI18n();
  const [notice, setNotice] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);
  const [busy, setBusy] = useState<StatsFormat | null>(null);
  const download = useDownloadStats({
    onSuccess: ({ blob, filename }) => {
      saveBlob(blob, filename);
      setNotice({ tone: 'ok', text: t('report_exportDone', { name: filename }) });
    },
    onError: (error) => setNotice({ tone: 'error', text: exportErrorMessage(error, t) }),
    onSettled: () => setBusy(null),
  });
  return (
    <div className="flex flex-col gap-1.5">
      <div className="flex flex-wrap items-center gap-2" role="group" aria-label={`${t('cs_exportGroup')}: ${label}`}>
        {(['csv', 'xlsx'] as const).map((format) => (
          <Button
            key={format}
            variant="secondary"
            icon={Download}
            loading={download.isPending && busy === format}
            disabled={query === null || download.isPending}
            aria-label={`${label} ${format.toUpperCase()}`}
            onClick={() => {
              if (!query) return;
              setNotice(null);
              setBusy(format);
              download.mutate({ ...query, report, format });
            }}
          >
            {format === 'csv' ? t('cs_exportCsv') : t('cs_exportXlsx')}
          </Button>
        ))}
      </div>
      {notice && (
        <p role={notice.tone === 'error' ? 'alert' : 'status'} className={cx('text-footnote font-bold', notice.tone === 'error' ? 'text-danger-soft-fg' : 'text-success-soft-fg')}>
          {notice.text}
        </p>
      )}
    </div>
  );
}

// "2026-12" (a month bucket) as a day of that month
export const monthDay = (month: string): string => (month.length === 7 ? `${month}-01` : month);

// A percent string ("37.5") as a number for a bar's width or a cell's shade only (never printed from this)
export function percentNumber(value: string | null | undefined): number {
  const n = Number(value);
  return Number.isFinite(n) ? Math.max(0, n) : 0;
}
