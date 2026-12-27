import type { ComponentProps } from 'react';
import { Dialog as BaseDialog } from '@rizqim/ui';
import { useBackLayer } from '../../platform/hooks';
import { useLanguageStore } from '../../store/languageStore';

// The one modal of the app (docs/DESIGN.md): the look and behaviour are @rizqim/ui's; this binds the Mini App's
// language to the close button's name, and the installed app's system back to closing it (not while it is busy: the press
// is then swallowed).
export function Dialog(props: Omit<ComponentProps<typeof BaseDialog>, 'closeLabel'>) {
  const { t } = useLanguageStore();
  const { open, busy, onClose } = props;
  useBackLayer(open, () => {
    if (!busy) onClose();
  });
  return <BaseDialog closeLabel={t('close')} {...props} />;
}
