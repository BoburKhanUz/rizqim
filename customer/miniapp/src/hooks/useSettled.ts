import { useEffect, useLayoutEffect, useRef } from 'react';

// The second tap of a double one lands on whatever stands there by then. For a button of the page that cannot be undone (the
// page's own main button has the same in useMainButton.ts).
const SETTLE_MS = 700;

/**
 * Whether what stands on the screen has been there long enough for a press to be meant for it. `key`: what is shown; another
 * one starts the time again. So does any other press on the page, unless `afterPresses` is false. Ask it in onClick.
 */
export function useSettled(key: string | number | null, afterPresses = true): () => boolean {
  const shownAt = useRef(0);
  // The press being answered is the last one: what counts is the one before it
  const presses = useRef({ before: 0, last: 0 });

  useLayoutEffect(() => {
    shownAt.current = Date.now();
  }, [key]);
  useEffect(() => {
    const note = () => {
      presses.current = { before: presses.current.last, last: Date.now() };
    };
    document.addEventListener('click', note, { capture: true });
    return () => document.removeEventListener('click', note, { capture: true });
  }, []);

  return () => Date.now() - Math.max(shownAt.current, afterPresses ? presses.current.before : 0) >= SETTLE_MS;
}
