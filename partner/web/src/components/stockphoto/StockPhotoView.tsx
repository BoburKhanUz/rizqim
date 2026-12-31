'use client';

import { useMemo } from 'react';
import { CardSkeletons } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { useCan } from '../management/access';
import { useBranchChoice } from '../menu/BranchChoice';
import { useFeature } from '../photo/hooks';
import { PhotoFlow } from '../photo/PhotoFlow';
import type { ApplyResult, StockImport } from './api';
import { Checking } from './Checking';
import { stockDraft } from './draft';
import { RECEIPTS, stockPhoto } from './kind';

const resultOf = (current: StockImport): ApplyResult | null => current.result;

// /stock/receipts/photo: a stock receipt from photos of an invoice or of the market list.
// `branch`, `expense`: what the page before was about; without them it is the branch the panel shows.
export function StockPhotoView({ branch, expense }: { branch?: number; expense?: string }) {
  const { t } = useI18n();
  const access = useCan();
  const canManage = access.ready && access.can('stock.manage');
  const feature = useFeature('stock_photo', canManage);
  const choice = useBranchChoice();
  const branchId = branch ?? choice.branchId;
  const many = choice.branches.length > 1;
  const kind = useMemo(() => stockPhoto(branchId, expense ?? null, many && branchId !== null ? `${RECEIPTS}?branch=${branchId}` : RECEIPTS), [branchId, expense, many]);
  const draft = useMemo(() => stockDraft(branchId), [branchId]);
  const name = many ? choice.branches.find((one) => one.id === branchId)?.name : undefined;

  if (!access.ready || (canManage && choice.isPending)) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  return (
    <PhotoFlow
      kind={kind}
      draft={draft}
      on={!canManage ? false : feature.data}
      failed={feature.isError && feature.data === undefined ? feature : choice.isError && branchId === null ? { error: null, isFetching: choice.isFetching, refetch: choice.refetch } : null}
      note={name && `${t('rcpt_formBranch', { name })}.`}
      resultOf={resultOf}
      Check={Checking}
    />
  );
}
