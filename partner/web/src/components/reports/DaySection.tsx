'use client';

import { useState } from 'react';
import { Field, fieldClass, InlineError, Skeleton, cx } from '@rizqim/ui';
import { getApiErrorMessage } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { DailySettingsCard } from './DailySettingsCard';
import { DayReportCard } from './DayReportCard';
import { useDayReport } from './dayApi';
import { addDays, isDay } from './period';

// "Kunlik": one business day (yesterday's by default, or the one a link named) as the server counted it, and the owner's Telegram settings under it
export function DaySection({ storeToday, branchId, day = null }: { storeToday: string | null; branchId: number | null; day?: string | null }) {
  const { t, language } = useI18n();
  const [picked, setPicked] = useState<string | null>(day);
  const yesterday = storeToday ? addDays(storeToday, -1) : null;
  const date = picked ?? yesterday;
  const valid = date !== null && isDay(date);
  const report = useDayReport(valid ? { date, ...(branchId ? { branch_id: branchId } : {}) } : null);

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-4 rounded-card border border-line bg-surface p-4">
        <Field label={t('dr_date')} hint={t('dr_dateHint')}>
          {(props) => <input {...props} type="date" className={cx(fieldClass, 'w-auto min-w-[min(100%,10rem)]')} value={date ?? ''} max={storeToday ?? undefined} onChange={(event) => setPicked(event.target.value || null)} />}
        </Field>
      </div>

      {report.isError && !report.data ? (
        <InlineError title={t('dr_loadError')} message={getApiErrorMessage(report.error) ?? t('dr_loadErrorText')} retryLabel={t('retry')} retrying={report.isFetching} onRetry={() => void report.refetch()} />
      ) : report.data ? (
        <div className={cx(report.isFetching && 'opacity-60 transition-opacity')} aria-busy={report.isFetching || undefined}>
          <DayReportCard report={report.data} language={language} />
        </div>
      ) : valid || storeToday === null ? (
        <Skeleton className="h-64 w-full" aria-label="" />
      ) : null}

      <DailySettingsCard resendDate={yesterday ?? ''} />
    </div>
  );
}
