// What the keyboard leaves of the screen, for the specs of both builds: 300 of a small phone's 640
import type { Locator, Page } from '@playwright/test'
import { expect } from './fixtures'

export const PHONE = { width: 360, height: 640 }
const LEFT = PHONE.height - 300

/**
 * With the keyboard open: what is typed in and the main button are both above it and do not cover each other, the tabs are
 * gone, nothing is wider than the screen, and the way out is there or a scroll away. `resized`: the phone made the page
 * smaller (Telegram, and Android's own keyboard); else the page keeps its size and the keyboard lies over it.
 */
export async function aboveKeyboard(page: Page, name: string, { field, button, out }: { field: Locator; button: Locator; out: Locator }): Promise<void> {
  await expect(page.getByTestId('bottom-dock').getByRole('navigation')).toHaveCount(0)
  await expect(field).toBeFocused()
  await expect(async () => {
    const [typed, main] = [(await field.boundingBox())!, (await button.boundingBox())!]
    expect(typed.y, 'the top of the field').toBeGreaterThanOrEqual(0)
    expect(typed.y + typed.height, 'the field is over the button').toBeLessThanOrEqual(main.y + 1)
    expect(main.y + main.height, 'the button is over the keyboard').toBeLessThanOrEqual(LEFT)
  }).toPass({ timeout: 3_000 })
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0)
  if (process.env.KEYBOARD_SHOTS) await page.screenshot({ path: `${process.env.KEYBOARD_SHOTS}/${name}-keyboard.png`, clip: { x: 0, y: 0, width: PHONE.width, height: LEFT }, animations: 'disabled' })
  await out.scrollIntoViewIfNeeded()
  const way = (await out.boundingBox())!
  expect(way.y >= 0 && way.y + way.height <= LEFT, 'the way out').toBe(true)
}

/** The phone makes the page smaller for the keyboard, as Telegram and Android do. */
export async function type(page: Page, field: Locator): Promise<void> {
  await field.click()
  await page.setViewportSize({ width: PHONE.width, height: LEFT })
}
