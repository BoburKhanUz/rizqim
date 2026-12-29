'use client';

import { PrinterX } from 'lucide-react';
import { useKitchenSilence } from '@rizqim/staff';
import { cx } from '@rizqim/ui';
import { useT } from '../I18nProvider';

// "Marka chiqmayapti: kassani tekshiring" (docs/POS_SPEC.md 2.8): kitchen tickets wait and no till prints them. One quiet
// line that comes and goes by itself; an answer that did not come shows nothing. `showBranch`: the person sees several
// branches, so the line names the silent ones.
export function KitchenSilence({ branchId, showBranch = false, className }: { branchId?: number; showBranch?: boolean; className?: string }) {
  const t = useT();
  const { data, isError } = useKitchenSilence(branchId);
  if (!data?.silent || isError) return null;
  const names = showBranch ? data.branches.map((branch) => branch.name).join(', ') : '';
  return (
    <p role="status" className={cx('flex items-center gap-2 rounded-control bg-warning-soft px-3 py-2 text-footnote font-medium text-warning-soft-fg print:hidden', className)}>
      <PrinterX aria-hidden="true" className="size-4 shrink-0" />
      {names ? `${names}: ${t('kds_paperSilent')}` : t('kds_paperSilent')}
    </p>
  );
}
