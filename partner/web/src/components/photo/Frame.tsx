'use client';

import Link from 'next/link';
import { useEffect, useRef, type ReactNode } from 'react';
import { ChevronLeft } from 'lucide-react';
import { useT } from '../I18nProvider';
import { useKeyboardRoom, useWide } from './hooks';
import type { PhotoKind } from './kind';

interface FrameProps {
  kind: Pick<PhotoKind, 'words' | 'home'>;
  // The narrow bar of a phone: where the person is
  bar: string;
  title: string;
  text?: string;
  // The step came by itself or by a press: its name is read out and the keyboard goes on from there
  arrived?: boolean;
  // Beside the title on a phone
  beside?: ReactNode;
  // The main buttons of the step: in the reach of the thumb, above the keyboard; on a computer at the top right
  actions?: ReactNode;
  children?: ReactNode;
}

// One step of the way from photos to what they are read for: a screen of its own under a "back to the page" bar.
export function Frame({ kind, bar, title, text, arrived = false, beside, actions, children }: FrameProps) {
  const t = useT();
  const wide = useWide();
  useKeyboardRoom();
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    if (arrived) heading.current?.focus();
  }, [arrived]);

  const back = (
    <Link href={kind.home} aria-label={t(`${kind.words}_back`)} className="grid size-12 shrink-0 place-items-center rounded-full text-fg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand">
      <ChevronLeft aria-hidden="true" className="size-6" />
    </Link>
  );
  const h1 = (
    <h1 ref={heading} tabIndex={-1} className="min-w-0 text-2xl font-bold text-fg outline-none [overflow-wrap:anywhere]">
      {title}
    </h1>
  );

  if (wide) {
    return (
      <div className="flex flex-col gap-5">
        <header className="sticky top-0 z-20 -mx-8 -mt-8 flex min-h-20 items-center gap-1 bg-page py-3 pl-5 pr-8">
          {back}
          {h1}
          <div className="ml-auto flex shrink-0 flex-wrap justify-end gap-2 pl-4">{actions}</div>
        </header>
        {text && <p className="-mt-6 max-w-2xl pl-10 text-body text-fg-muted">{text}</p>}
        {children}
      </div>
    );
  }
  return (
    <div className="flex min-h-dvh flex-col">
      <header className="sticky top-0 z-20 flex min-h-14 items-center border-b border-line bg-surface pl-1 pr-4">
        {back}
        <p className="text-headline font-bold text-fg">{bar}</p>
      </header>
      <div className="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-4.5 px-4 pb-8 pt-5">
        <div>
          <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            {h1}
            {beside}
          </div>
          {text && <p className="mt-1 text-body text-fg-muted">{text}</p>}
        </div>
        {children}
      </div>
      {actions && (
        <div className="sticky bottom-[var(--rz-keyboard,0px)] z-20 border-t border-line bg-surface px-4 pb-[max(12px,calc(var(--rz-safe-bottom)+4px))] pt-3">
          <div className="mx-auto flex max-w-2xl flex-col gap-2">{actions}</div>
        </div>
      )}
    </div>
  );
}
