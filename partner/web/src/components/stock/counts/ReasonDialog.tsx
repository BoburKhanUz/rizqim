'use client';

import { useState } from 'react';
import { ConfirmDialog, Field, fieldClass } from '@rizqim/ui';
import { useI18n } from '../../I18nProvider';

// A question that needs a reason (send back, cancel)
export function ReasonDialog({ title, confirmLabel, busy, error, onConfirm, onClose }: { title: string; confirmLabel: string; busy: boolean; error: string | null; onConfirm: (reason: string) => void; onClose: () => void }) {
  const { t } = useI18n();
  const [reason, setReason] = useState('');
  return (
    <ConfirmDialog
      title={title}
      text=""
      extra={
        <Field label={t('cnt_reason')}>
          {(control) => <input {...control} className={fieldClass} value={reason} maxLength={255} onChange={(event) => setReason(event.target.value)} />}
        </Field>
      }
      error={error}
      confirmLabel={confirmLabel}
      cancelLabel={t('cnt_dialogBack')}
      closeLabel={t('cnt_close')}
      busy={busy}
      onConfirm={() => {
        if (reason.trim() !== '') onConfirm(reason.trim());
      }}
      onClose={onClose}
    />
  );
}
