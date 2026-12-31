import { useLayoutEffect, type RefObject } from 'react';

// The tab labels of the bottom bar at the phone's largest text: when the longest word of one has no room under its icon, all
// of them get smaller together, by as little as it takes (--rz-tab-scale, 1 at the usual sizes). Not cut with "…": a tab that
// says "Кор…" says nothing.
export function useLabelScale(bar: RefObject<HTMLElement | null>, labels: string): void {
  useLayoutEffect(() => {
    const nav = bar.current;
    if (!nav) return;
    let frame = 0;
    const measure = () => {
      nav.style.removeProperty('--rz-tab-scale');
      let scale = 1;
      for (const label of nav.querySelectorAll<HTMLElement>('[data-tab-label]')) {
        const room = label.clientWidth;
        if (room > 0 && label.scrollWidth > room) scale = Math.min(scale, room / label.scrollWidth);
      }
      // Rounded down: a word that ends exactly at the edge would still be cut by the fraction of a pixel
      if (scale < 1) nav.style.setProperty('--rz-tab-scale', String(Math.floor(scale * 100) / 100));
    };
    measure();
    // In the next frame: measuring changes the height of the bar that is being watched
    const later = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(measure);
    };
    const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(later);
    observer?.observe(nav);
    // The bar may have room for a larger text and keep its height
    for (const label of nav.querySelectorAll('[data-tab-label]')) observer?.observe(label);
    return () => {
      observer?.disconnect();
      cancelAnimationFrame(frame);
    };
  }, [bar, labels]);
}
