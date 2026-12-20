'use client';

import { useState } from 'react';
import { Download } from 'lucide-react';
import { Button, Card, cx } from '@rizqim/ui';
import { getApiErrorMessage, ReportDownloadError } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { useI18n } from '../I18nProvider';
import { useDownloadAccounting, type RangeQuery } from './dayApi';
import { saveBlob } from './download';
import { RangePicker, resolveRange, type RangeState } from './RangePicker';

export function accountingErrorMessage(error: unknown, t: Translate): string {
  if (error instanceof ReportDownloadError) {
    if (error.rateLimited) return error.retryAfter ? t('dr_ac_rate', { seconds: error.retryAfter }) : t('dr_ac_rateNoWait');
    if (error.status === 403) return t('dr_ac_forbidden');
    if (error.status === 422) return error.fieldError('to') ?? error.fieldError('from') ?? getApiErrorMessage(error) ?? t('dr_ac_failed');
  }
  return t('dr_ac_failed');
}

// "Buxgalteriya": the period and branch, and the accountant's workbook (xlsx) the server builds
export function AccountingSection({ storeToday, branchId }: { storeToday: string | null; branchId: number | null }) {
  const { t } = useI18n();
  const [state, setState] = useState<RangeState>({ preset: 'thisMonth', custom: {} });
  const [notice, setNotice] = useState<{ tone: 'ok' | 'error'; text: string } | null>(null);
  const { range, problem } = resolveRange(state, storeToday);
  const download = useDownloadAccounting({
    onSuccess: ({ blob, filename }) => {
      saveBlob(blob, filename);
      setNotice({ tone: 'ok', text: t('dr_ac_done', { name: filename }) });
    },
    onError: (error) => setNotice({ tone: 'error', text: accountingErrorMessage(error, t) }),
  });
  const query: RangeQuery | null = range ? { from: range.from, to: range.to, ...(branchId ? { branch_id: branchId } : {}) } : null;

  return (
    <div className="flex flex-col gap-6">
      <RangePicker state={state} onChange={(next) => { setState(next); setNotice(null); }} problem={problem} storeToday={storeToday} />
      <Card className="flex flex-col gap-3">
        <h2 className="text-headline font-bold text-fg">{t('dr_ac_title')}</h2>
        <p className="text-body text-fg-muted">{t('dr_ac_text')}</p>
        <p className="rounded-control bg-warning-soft px-3 py-2.5 text-footnote text-warning-soft-fg">{t('dr_ac_note')}</p>
        <div>
          <Button
            icon={Download}
            loading={download.isPending}
            disabled={query === null}
            onClick={() => {
              if (!query) return;
              setNotice(null);
              download.mutate(query);
            }}
          >
            {download.isPending ? t('dr_ac_downloading') : t('dr_ac_download')}
          </Button>
        </div>
        {notice && (
          <p role={notice.tone === 'error' ? 'alert' : 'status'} className={cx('text-footnote font-bold', notice.tone === 'error' ? 'text-danger-soft-fg' : 'text-success-soft-fg')}>
            {notice.text}
          </p>
        )}
      </Card>
    </div>
  );
}
