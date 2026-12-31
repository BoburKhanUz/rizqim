import type { Page } from '@playwright/test'

/** A button that cannot be undone does not answer a press within 0.7 s after it appeared or after another press (src/hooks/useSettled.ts). */
export const settled = (page: Page): Promise<void> => page.waitForTimeout(750)
