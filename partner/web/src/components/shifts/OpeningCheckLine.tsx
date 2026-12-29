'use client';

import { formatMoney } from '@rizqim/ui';
import { readOpeningCheck } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

// Wave L: the shift opened with another sum than was counted at the last close of its drawer: by how much and why.
// Nothing where the sums are the same (or an older server does not tell)
export function OpeningCheckLine({ shift, till }: { shift: unknown; till?: string }) {
  const { t, language } = useI18n();
  const check = readOpeningCheck(shift);
  if (!check) return null;
  const amount = Number(check.difference);
  const text = t('shift_openingDiff', {
    previous: formatMoney(check.previousClose, language),
    difference: `${amount < 0 ? '−' : '+'}${formatMoney(Math.abs(amount), language)}`,
    reason: t(`shift_openingReason_${check.reason ?? 'none'}`) + (check.note ? ` (${check.note})` : ''),
  });
  return <p className="rounded-control bg-warning-soft px-3 py-2 text-footnote font-bold text-warning-soft-fg">{till ? `${till}: ${text}` : text}</p>;
}
