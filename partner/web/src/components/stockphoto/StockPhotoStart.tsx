'use client';

import Link from 'next/link';
import { Camera, CheckCircle2 } from 'lucide-react';
import { Button, buttonClasses, formatMoney } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { useJustDone } from '../photo/hooks';
import { OpenLine } from '../photo/OpenLine';
import type { ApplyResult } from './api';
import { isMore } from './decimal';
import { photoHref, STOCK_ROOT, stockPhoto } from './kind';

// What the "Kirim" page says about photos: what was just taken into stock, the two ways to begin, and the photos that wait.

export const useStockPhotoDone = () => useJustDone<ApplyResult>(STOCK_ROOT);

// "7 ta masalliq omborga kirdi", said once: the next visit to the page does not have it
export function StockPhotoDone({ done }: { done: ApplyResult }) {
  const { t, language } = useI18n();
  return (
    <div role="status" className="flex items-center gap-3 rounded-card bg-success-soft px-4 py-3.5 text-body text-success-soft-fg">
      <CheckCircle2 aria-hidden="true" className="size-6 shrink-0" />
      <div>
        <p className="font-bold">{t('sph_done', { n: done.lines })}</p>
        {isMore(done.total) && <p>{t('sph_done_total', { sum: formatMoney(done.total, language) })}</p>}
      </div>
    </div>
  );
}

export function StockPhotoStart({ branchId, onByHand }: { branchId: number; onByHand: () => void }) {
  const { t } = useI18n();
  return (
    <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,8.5rem),1fr))] gap-2 sm:max-w-md">
      <Link href={photoHref(branchId)} className={buttonClasses({ className: 'min-h-13 px-2!' })}>
        <Camera aria-hidden="true" className="size-5 shrink-0" />
        {t('ph_start')}
      </Link>
      <Button variant="secondary" className="min-h-13 bg-surface! px-2!" onClick={onByHand}>
        {t('ph_by_hand')}
      </Button>
    </div>
  );
}

export const StockPhotoOpen = ({ branchId }: { branchId: number }) => <OpenLine key={branchId} kind={stockPhoto(branchId)} href={photoHref(branchId)} count={(current) => current.lines.length} />;
