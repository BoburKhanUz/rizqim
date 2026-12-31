// When the one main button of the screen was last pressed, and when it last stopped offering something else
// (useMainButton.ts). For the whole app, not per screen: the second tap of a double one lands on whatever stands there by then.

export const SETTLE_MS = 700;

let pressedAt = -Infinity;
let changedAt = -Infinity; // the last moment another action than the present one was offered
let current: string | null = null;
let previous: { key: string; until: number } | null = null;

/** What the button offers now; null: nothing (it is hidden, runs, or is grey with a reason on it). */
export function noteAction(key: string | null): void {
  if (key === current) return;
  if (current !== null) previous = { key: current, until: Date.now() };
  if (key !== null && previous !== null && previous.key !== key) changedAt = previous.until;
  current = key;
}

/** A press came. True: the finger may have been meant for what stood there before. */
export function notePress(): boolean {
  const now = Date.now();
  const early = now - pressedAt < SETTLE_MS || now - changedAt < SETTLE_MS;
  pressedAt = now;
  return early;
}

/** Tests only: as if a long moment had passed. */
export function resetPressTimes(): void {
  pressedAt = -Infinity;
  changedAt = -Infinity;
  previous = null;
}
