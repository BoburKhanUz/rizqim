'use client';

import { useState } from 'react';
import { Lock, Plus, Store } from 'lucide-react';
import { Button, CardSkeletons, EmptyState, InlineError, Notice, PageHeader } from '@rizqim/ui';
import { useStockPurchases, type StockPurchase } from '@rizqim/staff';
import { addDays, todayIn } from '@/lib/storeTime';
import { useAccess } from '../../AuthProvider';
import { useI18n } from '../../I18nProvider';
import { BranchSelect, useBranchChoice } from '../../menu/BranchChoice';
import { useCan } from '../../management/access';
import { DEFAULT_TIMEZONE } from '../../reports/period';
import { PurchasesBlock } from './PurchasesBlock';
import { ReceiptForm } from './ReceiptForm';
import { ReceiptList } from './ReceiptList';

// What another page sends the person here with: an expense of a shift report, or an ingredient
export interface ReceiptsLink {
  expense?: string;
  branch?: number;
  day?: string;
  ingredient?: number;
}

// /stock/receipts "Kirim": the stock-in form, the bozorlik expenses and the receipts of one branch
export function ReceiptsView({ link = {} }: { link?: ReceiptsLink }) {
  const { t } = useI18n();
  const access = useCan();
  const title = <PageHeader title={t('rcpt_title')} subtitle={t('rcpt_subtitle')} />;
  if (!access.ready) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  const canManage = access.can('stock.manage');
  if (!canManage && !access.can('stock.view')) {
    return (
      <>
        {title}
        <EmptyState icon={Lock} title={t('rcpt_forbidden')} />
      </>
    );
  }
  return (
    <>
      {title}
      <Receipts link={link} canManage={canManage} money={access.can('costs.view') || access.can('costs.manage')} canAddIngredient={access.can('costs.manage')} />
    </>
  );
}

function Receipts({ link, canManage, money, canAddIngredient }: { link: ReceiptsLink; canManage: boolean; money: boolean; canAddIngredient: boolean }) {
  const { t } = useI18n();
  const choice = useBranchChoice();
  const timezone = useAccess()?.timezone ?? DEFAULT_TIMEZONE;
  const today = todayIn(timezone);
  const [notice, setNotice] = useState<string | null>(null);
  // The form that is open; `n` makes each opening a new stock-in (a new idempotency key)
  const [form, setForm] = useState<{ n: number; branchId: number; expense: StockPurchase | null; ingredientId: number | null } | null>(null);
  // The link is followed once: closing the form does not bring it back
  const [linkDone, setLinkDone] = useState(false);

  const open = (branchId: number, expense: StockPurchase | null = null, ingredientId: number | null = null) => {
    setNotice(null);
    setLinkDone(true);
    setForm((current) => ({ n: (current?.n ?? 0) + 1, branchId, expense, ingredientId }));
  };

  // An expense named in the address is looked for around its day, in its own branch
  const linkedBranch = link.branch ?? choice.branchId;
  const wanted = canManage && !linkDone && link.expense && linkedBranch ? link.expense : null;
  const day = link.day ?? today;
  const linked = useStockPurchases(wanted ? { branch_id: linkedBranch!, from: addDays(day, -1), to: addDays(day, 1) } : null);
  const found = wanted ? linked.data?.find((purchase) => purchase.uuid === wanted) : undefined;
  if (found) open(linkedBranch!, found);
  else if (canManage && !linkDone && !link.expense && link.ingredient && choice.branchId) open(choice.branchId, null, link.ingredient);

  if (choice.isPending) return <CardSkeletons count={2} lines={3} label={t('loading')} />;
  if (choice.isError) return <InlineError title={t('loadErrorTitle')} message={t('rcpt_branchError')} retryLabel={t('retry')} retrying={choice.isFetching} onRetry={choice.refetch} />;
  const branchId = choice.branchId;
  if (branchId === null) return <EmptyState icon={Store} title={t('rcpt_noBranch')} />;
  const nameOf = (id: number) => choice.branches.find((branch) => branch.id === id)?.name ?? `#${id}`;

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end justify-between gap-2">
        <BranchSelect
          branches={choice.branches}
          value={branchId}
          onChange={(id) => {
            choice.choose(id);
            setForm(null);
            setLinkDone(true);
          }}
          className="min-w-52"
        />
        {canManage && !form && (
          <Button icon={Plus} onClick={() => open(branchId)}>
            {t('rcpt_add')}
          </Button>
        )}
      </div>
      <Notice message={notice} />
      {wanted && linked.isError && <p role="alert" className="text-footnote font-bold text-danger-soft-fg">{t('rcpt_linkFailed')}</p>}
      {wanted && linked.isSuccess && !found && <p role="alert" className="text-footnote font-bold text-warning-soft-fg">{t('rcpt_linkMissing')}</p>}
      {form && (
        <ReceiptForm
          key={form.n}
          branchId={form.branchId}
          branchName={nameOf(form.branchId)}
          expense={form.expense}
          ingredientId={form.ingredientId}
          money={money}
          canAddIngredient={canAddIngredient}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null);
            setNotice(t('rcpt_saved'));
          }}
        />
      )}
      {canManage && <PurchasesBlock branchId={branchId} from={addDays(today, -30)} to={today} money={money} onReceive={(purchase) => open(branchId, purchase)} />}
      <ReceiptList branchId={branchId} money={money} canManage={canManage} onVoided={() => setNotice(t('rcpt_voidDone'))} />
    </div>
  );
}
