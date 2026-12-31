'use client';

import { ConfirmDialog } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import type { useDiscard } from './hooks';

// Asked before the photos and what was read from them are thrown away
export function DiscardDialog({ discard, onDiscarded, onClose }: { discard: ReturnType<typeof useDiscard>; onDiscarded: () => void; onClose: () => void }) {
  const t = useT();
  return (
    <ConfirmDialog
      title={t('mph_discard_title')}
      text={t('mph_discard_text')}
      confirmLabel={t('mph_discard_yes')}
      cancelLabel={t('mph_discard_no')}
      closeLabel={t('mph_close')}
      busy={discard.isPending}
      error={discard.error ? describeError(discard.error, t).message : null}
      onConfirm={() => discard.mutate(undefined, { onSuccess: (gone) => gone && onDiscarded() })}
      onClose={onClose}
    />
  );
}
