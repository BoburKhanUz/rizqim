import { expect, test } from './fixtures'
import { listManyStores, scrollDownTo, scrollY } from './scrollRestoreFlow'

// Telegram for a computer: a mouse and a scrollbar, which Playwright hides unless told otherwise
test.use({
  isMobile: false,
  hasTouch: false,
  viewport: { width: 420, height: 700 },
  launchOptions: { executablePath: process.env.PW_CHROMIUM_PATH || undefined, ignoreDefaultArgs: ['--hide-scrollbars'] },
})

test('whoever takes the scrollbar while a list is still loading is not moved away from there', async ({ page, api }) => {
  listManyStores(api)
  await page.goto('/')
  await page.getByRole('link', { name: 'Hammasi' }).click()
  await expect(page.getByText('Oshxona 3', { exact: true })).toBeVisible()
  await scrollDownTo(page, 2600)
  await page.locator('a[href^="/store/"]:visible').last().click()
  await expect(page.getByRole('button', { name: 'Menyudan qidirish' })).toBeVisible()

  // Back in the list, with its later pages not there yet: the place cannot be shown, and is waited for
  let open = () => {}
  const held = new Promise<void>((resolve) => (open = resolve))
  await page.route('**/api/v1/stores?**', async (route) => {
    await held
    await route.fallback()
  })
  await page.evaluate(() => {
    // As in a list that is read again: only its first screens are there
    const style = document.createElement('style')
    style.id = 'short'
    style.textContent = '#root { max-height: 1500px; overflow: hidden }'
    document.head.append(style)
  })
  await page.goBack()
  await expect(page.getByText('Oshxona 3', { exact: true })).toBeVisible()

  const bar = await page.evaluate(() => ({ x: (document.documentElement.clientWidth + window.innerWidth) / 2, wide: window.innerWidth - document.documentElement.clientWidth }))
  expect(bar.wide, 'no scrollbar in this browser').toBeGreaterThan(5)
  // The browser moves the page on its own thread: the script sees the last step only when the scroll has ended
  await page.evaluate(() => document.addEventListener('scrollend', () => { document.documentElement.dataset.scrolled = 'yes' }, { once: true }))
  await page.mouse.move(bar.x, 60)
  await page.mouse.down()
  await page.mouse.move(bar.x, 200, { steps: 6 })
  await page.mouse.up()
  await expect(page.locator('html')).toHaveAttribute('data-scrolled', 'yes')
  const chosen = await scrollY(page)
  expect(chosen).toBeGreaterThan(50)

  open()
  await page.evaluate(() => document.getElementById('short')?.remove())
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollHeight)).toBeGreaterThan(3500)
  await page.waitForTimeout(300)
  expect(await scrollY(page)).toBe(chosen)
})
