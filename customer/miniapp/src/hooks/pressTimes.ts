// When the one main button of the screen was last pressed, and when it last stopped offering something else
// (useMainButton.ts). For the whole app, not per screen: the second tap of a double one lands on whatever stands there by then.
// performance.now(): the phone's clock may be put back meanwhile.

export const SETTLE_MS = 700;

// Older than this no press is heard: the number is from another clock
const OLDEST_MS = 10_000;

/** When the finger made the press, by performance.now(): a page that is busy hears it later. Without an event, or a time that can be right: now. */
export function timeOfPress(event?: { timeStamp: number }): number {
  const now = performance.now();
  const at = event?.timeStamp ?? now;
  return at > 0 && at <= now && now - at < OLDEST_MS ? at : now;
}

let pressedAt = -Infinity;
let changedAt = -Infinity; // the last moment another action than the present one was offered
let current: string | null = null;
let previous: { key: string; until: number } | null = null;

/** What the button offers now, also while it runs or waits for an answer; null: nothing (it is hidden, or grey with a reason on it). */
export function noteAction(key: string | null): void {
  if (key === current) return;
  if (current !== null) previous = { key: current, until: performance.now() };
  if (key !== null && previous !== null && previous.key !== key) changedAt = previous.until;
  current = key;
}

/** A press made at that time may have been meant for what stood there before. */
export function isEarly(at: number): boolean {
  return at - pressedAt < SETTLE_MS || at - changedAt < SETTLE_MS;
}

/** A press was taken. An ignored one is not noted: it would start the wait again, and one who taps on and on would never get through. */
export function notePress(at: number): void {
  pressedAt = at;
}

/** Tests only: as if a long moment had passed. */
export function resetPressTimes(): void {
  pressedAt = -Infinity;
  changedAt = -Infinity;
  previous = null;
}
