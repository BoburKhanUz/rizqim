import { useLayoutEffect, useRef, type ReactNode } from 'react';
import { cx } from '@rizqim/ui';
import { GUARDED } from '../../hooks/pressGuard';
import { useKeyboard } from '../../platform/hooks';

// The main action of a screen that has no dock (the sign-in, a full-screen form) or needs more there than one button (a
// stepper, a second way out): fixed at the bottom, right above an open keyboard. It leaves its own height in the page,
// so the end of the page and a field being typed in are never under it. A page inside the app with one main action uses
// useMainButton instead.
export function ActionBar({ children, line = false, className }: { children: ReactNode; line?: boolean; className?: string }) {
  const ref = useRef<HTMLDivElement>(null);
  const { open: typing } = useKeyboard(); // followed for --rz-keyboard too, also where nothing else asks for it

  useLayoutEffect(() => {
    const element = ref.current;
    if (!element) return;
    const root = document.documentElement;
    const publish = () => root.style.setProperty('--rz-bar-height', `${element.offsetHeight}px`);
    publish();
    const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(publish);
    // With its padding: that is what changes when the keyboard covers the home indicator
    observer?.observe(element, { box: 'border-box' });
    return () => {
      observer?.disconnect();
      root.style.removeProperty('--rz-bar-height');
    };
  }, []);

  return (
    <>
      <div
        ref={ref}
        data-testid="action-bar"
        {...GUARDED}
        // While something is typed the field keeps the focus: else the keyboard goes at the first touch and the button moves
        // away from under the finger before the tap is over
        onMouseDown={typing ? (event) => event.preventDefault() : undefined}
        className={cx(
          'fixed inset-x-0 bottom-[calc(var(--rz-keyboard,0px)+var(--rz-dock-height,0px))] z-40 mx-auto flex w-full max-w-md flex-col gap-2.5 bg-page px-5 pt-3 low:static low:px-0',
          // Its ground goes on down to the edge: an empty dock under it is only the room beside the home indicator
          'after:absolute after:inset-x-0 after:top-full after:h-[var(--rz-dock-height,0px)] after:bg-page',
          // Above the tabs or the keyboard 12px; at the edge of the screen 22px, or the home indicator
          typing ? 'pb-3' : 'pb-[max(12px,calc(22px-var(--rz-dock-height,0px)),calc(var(--rz-inset-bottom)+4px-var(--rz-dock-height,0px)))]',
          line && 'border-t border-line',
          className,
        )}
      >
        {children}
      </div>
      {/* Its room at the end of the page; under it where it is not fixed */}
      <div aria-hidden="true" className="h-[calc(var(--rz-bar-height,0px)+var(--rz-keyboard,0px))]" />
    </>
  );
}
