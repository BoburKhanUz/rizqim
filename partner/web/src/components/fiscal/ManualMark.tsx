'use client';

import { useFiscalManualPhoto, type FiscalManualMark } from '@rizqim/staff';
import { BlobImage, InlineError, Skeleton, formatDateTime } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { errorText } from '../management/errors';
import { Box, Row } from './WhatHappened';

// The receipt of another till that was written down for this one: what the paper says, who wrote it, and its photo (only who may
// mark a receipt may open it)
export function ManualMark({ uuid, mark, canSeePhoto }: { uuid: string; mark: FiscalManualMark; canSeePhoto: boolean }) {
  const { t, language } = useI18n();
  return (
    <section aria-label={t('fiscal_rc_mark_title')} className="flex flex-col gap-2 rounded-control border border-line p-3">
      <h3 className="text-body font-bold text-fg">{t('fiscal_rc_mark_title')}</h3>
      <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-footnote">
        <Row label={t('fiscal_rc_mm_terminal')} value={mark.terminal} mono />
        <Row label={t('fiscal_rc_mm_number')} value={mark.number} mono />
        <Row label={t('fiscal_rc_mm_issuedAt')} value={formatDateTime(mark.issued_at, language)} />
        <Row label={t('fiscal_rc_colSign')} value={mark.sign} mono />
        <Row label={t('fiscal_rc_mm_reason')} value={mark.reason} />
        <Row label={t('fiscal_rc_mark_by')} value={mark.by_rizqim ? t('fiscal_rc_mark_byRizqim') : mark.marked_by?.name} />
        <Row label={t('fiscal_rc_mark_approvedBy')} value={mark.approved_by?.name} />
        <Row label={t('fiscal_rc_mark_at')} value={formatDateTime(mark.created_at, language)} />
        {mark.has_photo && !canSeePhoto && <Row label={t('fiscal_rc_mm_photo')} value={t('fiscal_rc_mark_photoHidden')} />}
      </dl>
      {mark.may_be_registered && <Box tone="warning">{t('fiscal_rc_mark_mayBe')}</Box>}
      {mark.has_photo && canSeePhoto && <MarkPhoto uuid={uuid} />}
    </section>
  );
}

function MarkPhoto({ uuid }: { uuid: string }) {
  const { t } = useI18n();
  const photo = useFiscalManualPhoto(uuid);
  if (photo.data) return <BlobImage blob={photo.data} alt={t('fiscal_rc_mm_photo')} openLabel={t('fiscal_rc_mark_photoOpen')} failedText={t('fiscal_rc_mark_photoFailed')} />;
  if (photo.isError) return <InlineError title={t('fiscal_rc_mark_photoFailed')} message={errorText(photo.error, t)} retryLabel={t('retry')} retrying={photo.isFetching} onRetry={() => void photo.refetch()} />;
  return (
    <div role="status" aria-busy="true" aria-label={t('fiscal_rc_mark_photoLoading')}>
      <Skeleton className="h-40 w-full" />
    </div>
  );
}
