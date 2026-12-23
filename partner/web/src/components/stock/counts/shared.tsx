'use client';

import type { ReactNode } from 'react';
import { Lock } from 'lucide-react';
import { CardSkeletons, EmptyState } from '@rizqim/ui';
import type { StockCount, StockCountStatus } from '@rizqim/staff';
import { useI18n } from '../../I18nProvider';
import { useMenuAccess } from '../../menu/access';
import { Pill, type Tone } from '../../reports/ui';

// Not StockGate: a counter may hold stock.count alone, and nothing here may read the balances (the count is blind).

export interface CountAccess {
  // May review, approve, send back and read the variance (stock.adjust, the owner or a manager)
  canAdjust: boolean;
  isOwner: boolean;
  // Set for a branch-bound person
  ownBranch: number | null;
}

export function CountGate({ children }: { children: (access: CountAccess) => ReactNode }) {
  const { t } = useI18n();
  const access = useMenuAccess();
  if (access.isPending) return <CardSkeletons count={2} lines={2} label={t('loading')} />;
  if (!access.can('stock.adjust') && !access.can('stock.count')) return <EmptyState icon={Lock} title={t('cnt_forbidden')} />;
  return <>{children({ canAdjust: access.approves, isOwner: access.role === 'owner', ownBranch: access.branchScoped ? access.branchId : null })}</>;
}

const TONES: Record<StockCountStatus, Tone> = { draft: 'neutral', submitted: 'warning', posted: 'success', cancelled: 'danger' };

export function StatusPill({ status }: { status: StockCount['status'] }) {
  const { t } = useI18n();
  return <Pill tone={TONES[status]}>{t(`cnt_st_${status}`)}</Pill>;
}
