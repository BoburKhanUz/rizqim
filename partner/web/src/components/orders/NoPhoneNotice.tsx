'use client';

import { useId } from 'react';
import { BellOff } from 'lucide-react';
import { noPhoneText, partnerText, useSilentBranches } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';

const NO_PERMISSIONS: readonly string[] = [];

// Phase 8 (H1-W, plan 4.4): no phone would ring for a new order of these branches. Every branch of the person is named,
// whichever one is on the screen: an order lost elsewhere is lost all the same.
export function NoPhoneNotice({ updatedAt }: { updatedAt: number }) {
  const { language } = useI18n();
  const access = useAccess();
  const titleId = useId();
  const branches = useSilentBranches({ role: access?.role ?? null, permissions: access?.permissions ?? NO_PERMISSIONS, updatedAt });
  if (branches.length === 0) return null;
  return (
    <section aria-labelledby={titleId} className="mb-4 flex items-start gap-3 rounded-card bg-danger-soft p-3 text-body text-danger-soft-fg">
      <BellOff aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
      <div className="flex min-w-0 flex-col gap-1 [overflow-wrap:anywhere]">
        <h2 id={titleId} className="font-bold">
          {partnerText('noPhoneTitle', language)}
        </h2>
        <p>{noPhoneText(branches, language)}</p>
        <p>{partnerText('noPhoneDo', language)}</p>
      </div>
    </section>
  );
}
