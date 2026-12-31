'use client';

import Link from 'next/link';
import { ChevronRight, Images } from 'lucide-react';
import { Spinner } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { useImport, useOpenImport } from './hooks';
import type { PhotoImport, PhotoKind } from './kind';

// One line on the page the photos belong to, which leads back to those that are being read or wait to be checked.
// `count`: how many dishes or lines an import holds.
export function OpenLine<Import extends PhotoImport>({ kind, href, count }: { kind: PhotoKind<Import>; href: string; count: (current: Import) => number }) {
  const t = useT();
  const open = useOpenImport(kind, true).data ?? null;
  const current = useImport(kind, open?.id ?? null, open).data;
  if (!current || current.status === 'applied' || current.status === 'discarded') return null;
  const reading = current.status === 'reading';
  const failed = current.status === 'failed' || (!reading && count(current) === 0);
  return (
    <div role="status" className="mb-4">
      <Link
        href={href}
        className="flex min-h-13 items-center gap-3 rounded-card border border-line bg-surface px-4 py-3 text-body font-bold text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
      >
        {reading ? <Spinner className="size-5 shrink-0 text-brand" /> : <Images aria-hidden="true" className="size-5 shrink-0 text-brand" />}
        <span className="min-w-0 flex-1">{reading ? t('ph_line_reading') : failed ? t('ph_line_failed') : t(`${kind.words}_line_ready`, { n: count(current) })}</span>
        <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-fg-subtle" />
      </Link>
    </div>
  );
}
