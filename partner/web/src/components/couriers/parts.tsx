'use client';

import type { ReactNode } from 'react';
import { useT } from '../I18nProvider';

// A titled part of the page, a real <h2> (the page has one <h1>)
export function Part({ title, text, action, children }: { title: string; text?: string; action?: ReactNode; children: ReactNode }) {
  return (
    <section aria-label={title} className="flex flex-col gap-3">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="min-w-0">
          <h2 className="text-headline font-bold text-fg">{title}</h2>
          {text && <p className="text-footnote text-fg-muted">{text}</p>}
        </div>
        {action}
      </div>
      {children}
    </section>
  );
}

// The last read failed, but what was read before is still shown
export function StaleNote({ show }: { show: boolean }) {
  const t = useT();
  if (!show) return null;
  return (
    <p role="status" className="rounded-control bg-warning-soft px-3 py-2 text-footnote text-warning-soft-fg">
      {t('cour_stale')}
    </p>
  );
}
