'use client';

import type { ReactNode } from 'react';
import Link from 'next/link';
import { Camera, CheckCircle2 } from 'lucide-react';
import { buttonClasses } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { useJustDone } from '../photo/hooks';
import { OpenLine } from '../photo/OpenLine';
import { MENU_PHOTO, type ApplyResult } from './api';

// What the Menu page says about photos: how the open ones are doing, what was just added, and the offer of an empty menu.

export const MenuPhotoOpen = () => <OpenLine kind={MENU_PHOTO} href="/menu/photo" count={(current) => current.items.length} />;

// "19 ta taom qo'shildi", said once: the next visit to the page does not have it
export function useMenuPhotoDone(): ReactNode {
  const t = useT();
  const done = useJustDone<ApplyResult>(MENU_PHOTO.root);
  if (!done || done.created + done.repriced === 0) return null;
  const lines = [done.created > 0 && t('mph_done', { n: done.created }), done.repriced > 0 && t('mph_done_prices', { n: done.repriced })].filter(Boolean);
  return (
    <div role="status" className="mb-4 flex items-center gap-3 rounded-card bg-success-soft px-4 py-3 text-body text-success-soft-fg">
      <CheckCircle2 aria-hidden="true" className="size-6 shrink-0" />
      <div>
        {lines.map((line) => (
          <p key={String(line)} className="font-bold">
            {line}
          </p>
        ))}
        {done.created > 0 && <p>{t('mph_done_text')}</p>}
      </div>
    </div>
  );
}

// A menu with nothing on it: a photo of the paper one is the quickest beginning
export function MenuPhotoOffer() {
  const t = useT();
  return (
    <section className="mx-auto flex w-full max-w-xl flex-col items-center rounded-sheet border border-line bg-surface px-5 pb-3 pt-7 text-center">
      <div aria-hidden="true" className="relative h-49 w-62.5">
        {/* eslint-disable-next-line @next/next/no-img-element -- a small drawing of the panel itself */}
        <img src="/menu-photo/page-2.webp" alt="" className="absolute right-3 top-3.5 h-42 w-31.5 rotate-7 rounded-control" />
        {/* eslint-disable-next-line @next/next/no-img-element -- a small drawing of the panel itself */}
        <img src="/menu-photo/page-1.webp" alt="" className="absolute left-4 top-1 h-46 w-34.5 -rotate-4 rounded-control border-3 border-surface" />
      </div>
      <h2 className="mt-5 text-title font-bold text-fg">{t('mph_offer_title')}</h2>
      <p className="mt-2 text-body text-fg-muted">{t('mph_offer_text')}</p>
      <Link href="/menu/photo" className={buttonClasses({ size: 'lg', fullWidth: true, className: 'mt-5 min-h-13.5' })}>
        <Camera aria-hidden="true" className="size-5 shrink-0" />
        {t('ph_start')}
      </Link>
      <Link href="/menu/new" className={buttonClasses({ variant: 'ghost', size: 'lg', fullWidth: true, className: 'mt-1 text-body! text-fg!' })}>
        {t('ph_by_hand')}
      </Link>
    </section>
  );
}
