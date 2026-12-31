'use client';

import { useMemo, useState } from 'react';
import { CardSkeletons } from '@rizqim/ui';
import { useAccess } from '../AuthProvider';
import { useI18n } from '../I18nProvider';
import { useCan } from '../management/access';
import { useBranchChoice } from '../menu/BranchChoice';
import { DEFAULT_TIMEZONE } from '../reports/period';
import { useFeature } from '../photo/hooks';
import { PhotoFlow } from '../photo/PhotoFlow';
import type { ApplyResult, StockImport } from './api';
import { Checking } from './Checking';
import { expenseOf, stockDraft } from './draft';
import { RECEIPTS, stockPhoto } from './kind';
import { paperOf, whenText } from './words';

const resultOf = (current: StockImport): ApplyResult | null => current.result;

// /stock/receipts/photo: a stock receipt from photos of an invoice or of the market list.
// `branch`, `expense`: what the page before was about; without them it is the branch the panel shows.
export function StockPhotoView({ branch, expense }: { branch?: number; expense?: string }) {
  const words = useI18n();
  const { t } = words;
  const access = useCan();
  const canManage = access.ready && access.can('stock.manage');
  const feature = useFeature('stock_photo', canManage);
  const choice = useBranchChoice();
  const branchId = branch ?? choice.branchId;
  const many = choice.branches.length > 1;
  // New photos in place of those that were taken for an expense
  const [tied, setTied] = useState<string | null>(null);
  const money = expense ?? tied;
  const kind = useMemo(() => stockPhoto(branchId, money, many && branchId !== null ? `${RECEIPTS}?branch=${branchId}` : RECEIPTS), [branchId, money, many]);
  const me = useAccess();
  const userId = me?.userId ?? null;
  const draft = useMemo(() => stockDraft(userId, branchId), [userId, branchId]);
  const name = many ? choice.branches.find((one) => one.id === branchId)?.name : undefined;

  // The person came with an expense, and what is open is another paper
  const noticeOf = ({ id, paper, created_at }: StockImport): string | null => {
    if (!expense || expenseOf(id) === expense) return null;
    const known = paperOf({ document_number: paper.number, document_date: paper.date, supplier: paper.supplier }, words);
    return t('sph_open_paper', { paper: known || whenText(created_at, me?.timezone ?? DEFAULT_TIMEZONE, words) });
  };

  if (!access.ready || (canManage && choice.isPending)) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  return (
    <PhotoFlow
      kind={kind}
      draft={draft}
      on={!canManage ? false : feature.data}
      failed={feature.isError && feature.data === undefined ? feature : choice.isError && branchId === null ? { error: null, isFetching: choice.isFetching, refetch: choice.refetch } : null}
      note={name && `${t('rcpt_formBranch', { name })}.`}
      noticeOf={noticeOf}
      onStartOver={(id) => setTied(expenseOf(id))}
      resultOf={resultOf}
      Check={Checking}
    />
  );
}
