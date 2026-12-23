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

// Next to a so'm figure that is the priced part only: something in it had no price when it was written down
export function PartialNote() {
  const { t } = useI18n();
  return (
    <span className="ml-1 text-footnote font-normal text-fg-muted" title={t('sc_amountPartialHint')}>
      {t('sc_amountPartial')}
    </span>
  );
}

export const isBelowZero = (value: string): boolean => value.startsWith('-') && /[1-9]/.test(value);

export interface StockContext {
  // The branch shown
  branchId: number;
  // The so'm columns: only with costs.view or costs.manage (the server leaves the fields out otherwise)
  money: boolean;
  // stock.manage: thresholds and write-offs
  canManage: boolean;
  // The owner or a manager with stock.adjust: voiding a write-off
  canAdjust: boolean;
  // costs.view or costs.manage: the recipe editor may be opened
  canCosting: boolean;
}

const STOCK_READERS: readonly string[] = ['stock.view', 'stock.manage'];

// The pages open with stock.view or stock.manage, on one branch: the top bar's, else the page's own picker (starting at
// `initialBranch`, the branch a link came from). A branch-bound person who may not list the branches still sees theirs.
export function StockGate({ initialBranch, anyOf = STOCK_READERS, children }: { initialBranch?: number; anyOf?: readonly string[]; children: (context: StockContext) => ReactNode }) {
  const { t } = useI18n();
  const access = useMenuAccess();
  if (access.isPending) return <CardSkeletons count={2} lines={2} label={t('loading')} />;
  if (!anyOf.some((permission) => access.can(permission))) return <EmptyState icon={Lock} title={t('stock_forbidden')} />;
  return (
    <BranchGate
      initialBranch={initialBranch}
      ownBranch={access.branchScoped ? access.branchId : null}
      rights={{
        money: access.can('costs.view') || access.can('costs.manage'),
        canManage: access.can('stock.manage'),
        canAdjust: access.approves,
        canCosting: access.can('costs.view') || access.can('costs.manage'),
      }}
    >
      {children}
    </BranchGate>
  );
}

function BranchGate({ initialBranch, ownBranch, rights, children }: { initialBranch?: number; ownBranch: number | null; rights: Omit<StockContext, 'branchId'>; children: (context: StockContext) => ReactNode }) {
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
      {children({ branchId, ...rights })}
    </div>
  );
}

// A failed read, with the server's own words
export function LoadError({ error, retrying, onRetry }: { error: unknown; retrying: boolean; onRetry: () => void }) {
  const { t } = useI18n();
  return <InlineError title={t('loadErrorTitle')} message={describeError(error, t).message} retryLabel={t('retry')} retrying={retrying} onRetry={onRetry} />;
}
