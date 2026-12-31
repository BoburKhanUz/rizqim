'use client';

import { ConfirmDialog } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import type { useDiscard } from './hooks';
import type { PhotoKind } from './kind';

// Asked before the photos and what was read from them are thrown away
export function DiscardDialog({ words, discard, onDiscarded, onClose }: { words: PhotoKind['words']; discard: ReturnType<typeof useDiscard>; onDiscarded: () => void; onClose: () => void }) {
  const t = useT();
  return (
    <ConfirmDialog
      title={t('ph_discard_title')}
      text={t(`${words}_discard_text`)}
      confirmLabel={t('ph_discard_yes')}
      cancelLabel={t('ph_discard_no')}
      closeLabel={t('ph_close')}
      busy={discard.isPending}
      error={discard.error ? describeError(discard.error, t).message : null}
      onConfirm={() => discard.mutate(undefined, { onSuccess: (gone) => gone && onDiscarded() })}
      onClose={onClose}
    />
  );
}
