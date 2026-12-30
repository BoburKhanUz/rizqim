'use client';

import { useEffect, useRef, type ReactNode } from 'react';
import { cx } from '@rizqim/ui';

function markEdges(row: HTMLElement) {
  row.toggleAttribute('data-more-left', row.scrollLeft > 4);
  row.toggleAttribute('data-more-right', row.scrollWidth - row.clientWidth - row.scrollLeft > 4);
}

// Only sideways: scrollIntoView would move the page too
function showOpenTab(row: HTMLElement) {
  const open = row.querySelector<HTMLElement>('[aria-selected="true"], [aria-current="page"]');
  if (open) row.scrollLeft += open.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - open.offsetWidth) / 2;
}

// Page tabs on a phone: one row that scrolls sideways instead of two to five rows above the content. Holds a tablist (the ui
// `Tabs` or a page's own) or a nav of link tabs; from `md` up the tabs wrap as before. The open tab is brought into view and
// the edge fades on the side that has more.
export function TabStrip({ value, children }: { value: string; children: ReactNode }) {
  const box = useRef<HTMLDivElement>(null);

  const seen = useRef({ value: '', width: 0 });

  useEffect(() => {
    const row = box.current?.firstElementChild as HTMLElement | null | undefined;
    if (!row) return;
    const sync = () => markEdges(row);
    row.addEventListener('scroll', sync, { passive: true });
    window.addEventListener('resize', sync);
    return () => {
      row.removeEventListener('scroll', sync);
      window.removeEventListener('resize', sync);
    };
  }, []);

  // After every render: the labels get their counts once the data is in, which moves the open tab. A row the person scrolled
  // stays where it is as long as neither the open tab nor the row's width changed.
  useEffect(() => {
    const row = box.current?.firstElementChild as HTMLElement | null | undefined;
    if (!row || (seen.current.value === value && seen.current.width === row.scrollWidth)) return;
    seen.current = { value, width: row.scrollWidth };
    showOpenTab(row);
    markEdges(row);
  });

  return (
    <div
      ref={box}
      className={cx(
        'max-md:-mx-4 max-md:[&>*]:-my-1 max-md:[&>*]:mb-3 max-md:[&>*]:flex-nowrap max-md:[&>*]:overflow-x-auto max-md:[&>*]:px-4 max-md:[&>*]:py-1 max-md:[&>*]:[scrollbar-width:none]',
        'max-md:[&>*>*]:shrink-0 max-md:[&>*>*]:whitespace-nowrap',
        'max-md:[&>[data-more-right]]:[mask-image:linear-gradient(to_left,transparent,#000_2.5rem)]',
        'max-md:[&>[data-more-left]]:[mask-image:linear-gradient(to_right,transparent,#000_2.5rem)]',
        'max-md:[&>[data-more-left][data-more-right]]:[mask-image:linear-gradient(to_right,transparent,#000_2.5rem,#000_calc(100%-2.5rem),transparent)]',
      )}
    >
      {children}
    </div>
  );
}
