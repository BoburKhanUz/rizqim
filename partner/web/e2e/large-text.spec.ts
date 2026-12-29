import type { Page } from '@playwright/test'
import { expect, openSignedIn, test } from './fixtures'

// H2-I: the text of the browser twice as large on a narrow phone (WCAG 1.4.4, 1.4.10): nothing of these pages is wider than the
// screen, a branch's long name included. The board's columns stand side by side and are scrolled; each of them fits.
// SHOTS=<dir> also saves the pictures.

const WIDTH = 360

// What reaches over the right edge of the screen, except inside the board's row of columns
const over = (page: Page) =>
  page.evaluate(() => {
    const edge = document.documentElement.clientWidth
    const names = [...document.querySelectorAll('body *')]
      .filter((el) => !el.closest('.sr-only, svg, [data-testid="board"]') && el.getClientRects().length > 0 && el.getBoundingClientRect().right > edge + 1)
      .map((el) => `${el.tagName} ${(el.textContent ?? '').slice(0, 40)}`)
    return document.documentElement.scrollWidth > edge ? [`the page: ${document.documentElement.scrollWidth} px`, ...names] : names
  })

for (const language of ['uz', 'ru'] as const) {
  test(`the branches, the pause and the board fit with the text twice as large, ${language}`, async ({ page, context, api, signIn, reverb }) => {
    void reverb
    const check = async (name: string) => {
      if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/large-${name}-${language}.png`, fullPage: true, animations: 'disabled' })
      expect.soft(await over(page), name).toEqual([])
    }
    api.partner.on = true
    api.partner.setTime('2027-01-15T08:00:00.000Z')
    api.partner.branch(2).name = "Mirzo Ulug'bek, Buyuk Ipak Yo'li ko'chasi"
    api.partner.pauseBranch(1, 120)
    await context.addCookies([{ name: 'rz_lang', value: language, domain: '127.0.0.1', path: '/' }])
    await page.setViewportSize({ width: WIDTH, height: 800 })
    await page.addInitScript(() => document.addEventListener('DOMContentLoaded', () => (document.documentElement.style.fontSize = '200%')))

    await openSignedIn(page, signIn, '/branches')
    const paused = page.getByRole('listitem').filter({ hasText: '15:00' })
    await expect(paused).toBeVisible()
    await check('branches')
    await paused.getByRole('button').filter({ hasText: /./ }).last().click()
    await expect(page.getByRole('radio')).toHaveCount(5)
    await check('pause')
    await page.keyboard.press('Escape')

    await page.goto('/orders')
    await expect(page.getByTestId('board')).toBeVisible()
    await expect(page.getByRole('region').filter({ hasText: '15:00' }).first()).toBeVisible()
    await check('board')
    const board = (await page.getByTestId('board').boundingBox())!
    for (const column of await page.getByTestId('board').locator('> *').all()) expect((await column.boundingBox())!.width).toBeLessThanOrEqual(board.width)

    await page.goto('/')
    await expect(page.locator('[data-column="new"]')).toBeVisible()
    await check('home')
  })
}
