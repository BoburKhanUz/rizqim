'use client';

import { useId, useState } from 'react';
import { BellOff, ChevronDown } from 'lucide-react';
import { cx } from '@rizqim/ui';
import { noPhoneText, partnerText, useSilentBranches } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';

const NO_PERMISSIONS: readonly string[] = [];

// Phase 8 (H1-W, plan 4.4): no phone would ring for a new order of these branches. Every branch of the person is named,
// whichever one is on the screen: an order lost elsewhere is lost all the same. On a phone it is one red line that opens
// on a tap: the waiting orders stay on the first screen.
export function NoPhoneNotice({ updatedAt }: { updatedAt: number }) {
  const { t, language } = useI18n();
  const access = useAccess();
  const titleId = useId();
  const textId = useId();
  const [open, setOpen] = useState(false);
  const branches = useSilentBranches({ role: access?.role ?? null, permissions: access?.permissions ?? NO_PERMISSIONS, updatedAt });
  if (branches.length === 0) return null;
  return (
    <section aria-labelledby={titleId} className="relative mb-4 flex items-start gap-3 rounded-card bg-danger-soft p-3 text-body text-danger-soft-fg">
      <BellOff aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
      <div className="flex min-w-0 flex-1 flex-col gap-1 [overflow-wrap:anywhere] max-md:pr-8">
        <h2 id={titleId} aria-label={partnerText('noPhoneTitle', language)} className="font-bold">
          <span className="max-md:hidden">{partnerText('noPhoneTitle', language)}</span>
          <span aria-hidden="true" className="md:hidden">
            {t('board_noPhoneShort')}
          </span>
        </h2>
        <div id={textId} className={cx('flex flex-col gap-1', !open && 'max-md:hidden')}>
          <p>{noPhoneText(branches, language)}</p>
          <p>{partnerText('noPhoneDo', language)}</p>
        </div>
      </div>
      <button
        type="button"
        aria-expanded={open}
        aria-controls={textId}
        aria-label={t('board_noPhoneMore')}
        onClick={() => setOpen((now) => !now)}
        className="absolute inset-0 flex items-start justify-end rounded-card p-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger md:hidden"
      >
        <ChevronDown aria-hidden="true" className={cx('size-5 transition-transform', open && 'rotate-180')} />
      </button>
    </section>
  );
}
