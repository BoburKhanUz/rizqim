'use client';

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { Language } from '@rizqim/staff';
import { useAccess } from '../AuthProvider';
import type { ImportItem } from './api';
import { withEdit, type Edits } from './check';
import { menuDraft } from './draft';

export interface ItemActions {
  language: Language;
  edit: (item: ImportItem, change: (edits: Edits) => Edits) => void;
  skip: (item: ImportItem, skip: boolean) => void;
  // The next open price or category after this one gets the focus; the field itself only for somebody who is typing
  next: (slot: string, typing: boolean) => void;
  focusField: (slot: string) => void;
  // The dish the person is at: its line is marked on the photo beside
  look: (item: ImportItem) => void;
  see: (item: ImportItem) => void;
  open: (item: ImportItem) => void;
}

const calm = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

function goTo(element: HTMLElement | null | undefined, typing: boolean): void {
  if (!element) return;
  const target = typing && !element.matches('input, select') ? (element.querySelector<HTMLElement>('input') ?? element) : element;
  target.focus({ preventScroll: true });
  target.scrollIntoView?.({ block: 'center', behavior: calm() ? 'auto' : 'smooth' });
}

// The corrections of one import, kept in this browser, and the way from one open price to the next.
export function useCheck(id: number, language: Language, on: { see: (item: ImportItem) => void; open: (item: ImportItem) => void; touched: (item: ImportItem) => void }) {
  const userId = useAccess()?.userId ?? null;
  const draft = useMemo(() => menuDraft(userId), [userId]);
  const [edits, setEdits] = useState<Edits>(() => draft.read(id));
  const [looked, setLooked] = useState<ImportItem | null>(null);
  const list = useRef<HTMLDivElement>(null);
  const status = useRef<HTMLHeadingElement>(null);
  useEffect(() => draft.keep(id, edits), [draft, id, edits]);

  const callbacks = useRef(on);
  useEffect(() => {
    callbacks.current = on;
  });

  const openOnes = () => [...(list.current?.querySelectorAll<HTMLElement>('[data-open]') ?? [])];
  const firstOpen = useCallback((typing: boolean) => goTo(openOnes()[0] ?? status.current, typing), []);
  const next = useCallback((slot: string, typing: boolean) => {
    const from = list.current?.querySelector(`[data-slot="${CSS.escape(slot)}"]`);
    const others = openOnes().filter((one) => one !== from);
    const after = others.find((one) => from && from.compareDocumentPosition(one) & Node.DOCUMENT_POSITION_FOLLOWING);
    goTo(after ?? others[0] ?? status.current, typing);
  }, []);

  const actions = useMemo<ItemActions>(
    () => ({
      language,
      edit: (item, change) => {
        callbacks.current.touched(item);
        setEdits(change);
      },
      skip: (item, skip) => {
        callbacks.current.touched(item);
        setEdits((old) => withEdit(old, item, { skip }));
      },
      next,
      focusField: (slot) => requestAnimationFrame(() => list.current?.querySelector<HTMLElement>(`[data-slot="${CSS.escape(slot)}"] input`)?.focus()),
      look: setLooked,
      see: (item) => {
        setLooked(item);
        callbacks.current.see(item);
      },
      open: (item) => callbacks.current.open(item),
    }),
    [language, next],
  );
  return { edits, setEdits, looked, actions, list, status, firstOpen };
}
