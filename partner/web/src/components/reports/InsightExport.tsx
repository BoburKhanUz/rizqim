'use client';

import { useState } from 'react';
import { Download } from 'lucide-react';
import { Button, cx } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { exportErrorMessage } from './ExportButton';
import { saveBlob } from './download';
import { useDownloadAnalysis, type AnalysisExportQuery, type AnalysisFormat, type AnalysisReport, type CompareMode, type InsightQuery } from './salesInsightApi';

// "CSV" and "XLSX" buttons of one block: the file is fetched with the session's token (the panel's download helper)
export function InsightExport({ report, query, compare, formats = ['csv', 'xlsx'] }: { report: AnalysisReport | 'hourly'; query: InsightQuery | null; compare?: CompareMode | null; formats?: readonly AnalysisFormat[] }) {
  const { t } = useI18n();
  const [notice, setNotice] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);
  const [busy, setBusy] = useState<AnalysisFormat | null>(null);
  const download = useDownloadAnalysis({
    onSuccess: ({ blob, filename }) => {
      saveBlob(blob, filename);
      setNotice({ tone: 'ok', text: t('report_exportDone', { name: filename }) });
    },
    onError: (error) => setNotice({ tone: 'error', text: exportErrorMessage(error, t) }),
    onSettled: () => setBusy(null),
  });

  return (
    <div className="flex flex-col gap-1.5">
      <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('si_exportGroup')}>
        {formats.map((format) => (
          <Button
            key={format}
            variant="secondary"
            icon={Download}
            loading={download.isPending && busy === format}
            disabled={query === null || download.isPending}
            onClick={() => {
              if (!query) return;
              setNotice(null);
              setBusy(format);
              const request: AnalysisExportQuery = { ...query, report, format, ...(compare ? { compare } : {}) };
              download.mutate(request);
            }}
          >
            {format === 'csv' ? t('si_exportCsv') : t('si_exportXlsx')}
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
