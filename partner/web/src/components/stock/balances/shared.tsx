'use client';

import { useState, type ReactNode } from 'react';
import { Lock } from 'lucide-react';
import { CardSkeletons, EmptyState, InlineError, type Language } from '@rizqim/ui';
import { useI18n } from '../../I18nProvider';
import { useMenuAccess } from '../../menu/access';
import { BranchSelect, useBranchChoice } from '../../menu/BranchChoice';
import { describeError } from '../../menu/serverError';

// Shared by the balance and movement pages. Nothing is calculated here: these helpers only format the server's strings.

const LOCALE: Record<Language, string> = { uz: 'ru-RU', ru: 'ru-RU', en: 'en-US' };

// A decimal quantity string with at most three decimals ("-1 234,5"); the string is formatted exactly, not as a float
export function formatStock(value: string, language: Language, signed = false): string {
  const format = new Intl.NumberFormat(LOCALE[language], { maximumFractionDigits: 3, signDisplay: signed ? 'exceptZero' : 'negative' });
  return format.format(value as unknown as number);
}

export const isBelowZero = (value: string): boolean => value.startsWith('-') && /[1-9]/.test(value);

export interface StockContext {
  // The branch shown
  branchId: number;
  // The so'm columns: only with costs.view or costs.manage (the server leaves the fields out otherwise)
  money: boolean;
}

// The pages open with stock.view or stock.manage, on one branch: the top bar's, else the page's own picker (starting at
// `initialBranch`, the branch a link came from). A branch-bound person who may not list the branches still sees theirs.
export function StockGate({ initialBranch, children }: { initialBranch?: number; children: (context: StockContext) => ReactNode }) {
  const { t } = useI18n();
  const access = useMenuAccess();
  if (access.isPending) return <CardSkeletons count={2} lines={2} label={t('loading')} />;
  if (!access.can('stock.view') && !access.can('stock.manage')) return <EmptyState icon={Lock} title={t('stock_forbidden')} />;
  return (
    <BranchGate initialBranch={initialBranch} ownBranch={access.branchScoped ? access.branchId : null} money={access.can('costs.view') || access.can('costs.manage')}>
      {children}
    </BranchGate>
  );
}

function BranchGate({ initialBranch, ownBranch, money, children }: { initialBranch?: number; ownBranch: number | null; money: boolean; children: (context: StockContext) => ReactNode }) {
  const { t } = useI18n();
  const choice = useBranchChoice();
  const [picked, setPicked] = useState(false);
  const linked = !picked && !choice.followsScope && choice.branches.some((branch) => branch.id === initialBranch) ? (initialBranch as number) : null;
  const branchId = linked ?? choice.branchId ?? ownBranch;

  if (branchId === null) {
    if (choice.isPending) return <CardSkeletons count={2} lines={2} label={t('loading')} />;
    if (choice.isError) return <InlineError title={t('loadErrorTitle')} message={t('networkError')} retryLabel={t('retry')} retrying={choice.isFetching} onRetry={choice.refetch} />;
    return <EmptyState icon={Lock} title={t('stock_empty')} />;
  }

  return (
    <div className="flex flex-col gap-4">
      {!choice.followsScope && choice.branches.length > 0 && (
        <BranchSelect
          branches={choice.branches}
          value={branchId}
          onChange={(id) => {
            setPicked(true);
            choice.choose(id);
          }}
          className="max-w-sm"
        />
      )}
      {children({ branchId, money })}
    </div>
  );
}

// A failed read, with the server's own words
export function LoadError({ error, retrying, onRetry }: { error: unknown; retrying: boolean; onRetry: () => void }) {
  const { t } = useI18n();
  return <InlineError title={t('loadErrorTitle')} message={describeError(error, t).message} retryLabel={t('retry')} retrying={retrying} onRetry={onRetry} />;
}
