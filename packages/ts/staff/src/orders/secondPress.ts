const DOUBLE_PRESS_MS = 600;
const SAME_SPOT_PX = 24;

// For a button inside `part` of an order card. The first press on a page also takes the sound hint above the orders away, so
// everything moves up and the second half of a double press would land on the order's next step. For a moment a press on the
// same spot counts only inside `part`; one elsewhere or later counts as always, and a key press (detail 0) has no spot.
export function ignoreSecondPress(first: MouseEvent, part: HTMLElement | null): void {
  if (first.detail === 0) return;
  // No timer: it would go off after the page has gone. The first press after the moment takes the guard away
  const over = performance.now() + DOUBLE_PRESS_MS;
  const page = window;
  const stop = (event: MouseEvent) => {
    if (performance.now() >= over) return page.removeEventListener('click', stop, true);
    if (part?.contains(event.target as Node) || Math.hypot(event.clientX - first.clientX, event.clientY - first.clientY) > SAME_SPOT_PX) return;
    event.stopPropagation();
    event.preventDefault();
  };
  page.addEventListener('click', stop, true);
}
