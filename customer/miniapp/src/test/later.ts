import { vi } from 'vitest';

/** As if a moment had passed: a button that cannot be undone does not answer a press right after another (hooks/useSettled.ts). */
export function aMomentLater(ms = 1000): void {
  const now = Date.now() + ms;
  vi.spyOn(Date, 'now').mockReturnValue(now);
}
