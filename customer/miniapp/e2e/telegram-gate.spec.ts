import { test as base, expect } from '@playwright/test'

// The Telegram build opened in a plain browser, with no Telegram launch at all: the "only in Telegram" notice
// (src/platform/telegram/Gate.tsx), as before the platform split. The installed app's gate is not in this build.
base('outside Telegram the Mini App shows the "only in Telegram" notice', async ({ page }) => {
  const apiCalls: string[] = []
  await page.route('**/api/v1/**', (route) => {
    apiCalls.push(route.request().url())
    return route.fulfill({ status: 500, body: '' })
  })
  // Telegram's own script is not reachable from the test runner: answered empty, the bundled SDK still makes the object
  await page.route('https://telegram.org/**', (route) => route.fulfill({ status: 200, contentType: 'application/javascript', body: '' }))

  await page.goto('/')

  await expect(page.getByRole('heading', { name: 'Telegram Mini App' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Bot orqali ochish' })).toHaveAttribute('href', /^https:\/\/t\.me\//)
  await expect(page.getByTestId('app-sign-in-gate')).toHaveCount(0)
  expect(apiCalls).toEqual([])
})
