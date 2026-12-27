import { useEffect, useRef, type RefObject } from 'react';
import { platform } from '../../platform';

// The installed app closes a bottom sheet by swiping it down (platform.features.sheetSwipeToClose; in Telegram this does
// nothing). The sheet is @rizqim/ui's: it is found from an element inside it and moved by its own `translate`, so the
// look is not touched. A sheet that is scrolled down is scrolled back first.

/** Let go this far down (px), or lower than FLICK_PX and quickly, it closes. */
const CLOSE_PX = 96;
const FLICK_PX = 24;
const FLICK_SPEED = 0.5; // px per ms
// The last move this long before the finger left: it had stopped, no flick
const STOPPED_MS = 100;
const SLOP_PX = 6;

export function useSheetSwipe(inside: RefObject<HTMLElement | null>, onClose: () => void): void {
  const close = useRef(onClose);
  useEffect(() => {
    close.current = onClose;
  });

  useEffect(() => {
    if (!platform.features.sheetSwipeToClose) return;
    const panel = inside.current?.closest<HTMLElement>('[role="dialog"]');
    if (!panel) return;

    let start: { x: number; y: number; id: number } | null = null;
    let swiping = false;
    let offset = 0;
    let speed = 0;
    let movedAt = 0;

    const place = (next: number, smooth: boolean) => {
      panel.style.transition = smooth ? 'translate 0.2s ease-out' : 'none';
      panel.style.translate = next > 0 ? `0 ${Math.round(next)}px` : '';
      offset = next;
    };
    const letBack = () => {
      if (swiping) place(0, true);
      start = null;
      swiping = false;
    };

    const onStart = (event: TouchEvent) => {
      letBack();
      if (event.touches.length !== 1 || panel.scrollTop > 0) return;
      const touch = event.touches[0];
      start = { x: touch.clientX, y: touch.clientY, id: touch.identifier };
      speed = 0;
      movedAt = performance.now();
    };
    const onMove = (event: TouchEvent) => {
      if (!start) return;
      const touch = event.touches[0];
      if (event.touches.length !== 1 || touch.identifier !== start.id) return letBack();
      const dx = touch.clientX - start.x;
      const dy = touch.clientY - start.y;
      if (!swiping) {
        if (Math.abs(dx) < SLOP_PX && Math.abs(dy) < SLOP_PX) return;
        if (dy <= 0 || dy <= Math.abs(dx)) {
          start = null;
          return;
        }
        swiping = true;
      }
      // Ours from the first move on: the browser must not start a scroll of its own
      if (event.cancelable) event.preventDefault();
      const now = performance.now();
      speed = (dy - offset) / Math.max(1, now - movedAt);
      movedAt = now;
      place(Math.max(0, dy), false);
    };
    const onEnd = () => {
      const flick = offset >= FLICK_PX && speed >= FLICK_SPEED && performance.now() - movedAt < STOPPED_MS;
      const closes = swiping && (offset >= CLOSE_PX || flick);
      if (!closes) return letBack();
      start = null;
      swiping = false;
      close.current();
    };

    panel.addEventListener('touchstart', onStart, { passive: true });
    panel.addEventListener('touchmove', onMove, { passive: false });
    panel.addEventListener('touchend', onEnd, { passive: true });
    panel.addEventListener('touchcancel', letBack, { passive: true });
    return () => {
      panel.removeEventListener('touchstart', onStart);
      panel.removeEventListener('touchmove', onMove);
      panel.removeEventListener('touchend', onEnd);
      panel.removeEventListener('touchcancel', letBack);
    };
  }, [inside]);
}
