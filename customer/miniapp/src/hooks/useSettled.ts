import { useEffect, useLayoutEffect, useRef } from 'react';
import { SETTLE_MS, timeOfPress } from './pressTimes';

// The second tap of a double one lands on whatever stands there by then. For a button of the page that cannot be undone (the
// page's own main button has the same in useMainButton.ts, and all that stands at the bottom of the screen: pressGuard.ts).

/**
 * Whether what stands on the screen has been there long enough for a press to be meant for it. `key`: what is shown; another
 * one starts the time again. So does any other press on the page, unless `afterPresses` is false, but not one that was
 * ignored: who taps on and on gets through. Ask it in onClick.
 */
export function useSettled(key: string | number | null, afterPresses = true): () => boolean {
  // performance.now(): the phone's clock may be put back meanwhile
  const shownAt = useRef(-Infinity);
  // The press being answered is the last one: what counts is the one before it
  const presses = useRef({ before: -Infinity, last: -Infinity });
  // When the click being answered was made; null: a form sent without one
  const click = useRef<number | null>(null);

  useLayoutEffect(() => {
    shownAt.current = performance.now();
  }, [key]);
  useEffect(() => {
    const note = (event: MouseEvent) => {
      click.current = timeOfPress(event);
      setTimeout(() => {
        click.current = null;
      });
      presses.current = { before: presses.current.last, last: click.current };
    };
    document.addEventListener('click', note, { capture: true });
    return () => document.removeEventListener('click', note, { capture: true });
  }, []);

  return () => {
    const { before } = presses.current;
    const settled = (click.current ?? performance.now()) - Math.max(shownAt.current, afterPresses ? before : -Infinity) >= SETTLE_MS;
    if (!settled) presses.current = { before, last: before };
    return settled;
  };
}
