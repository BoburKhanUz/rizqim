import type { Page } from '@playwright/test'
import { addLavashToCart, addressRow, mainButton } from './cartFlow'
import { expect, test } from './fixtures'

// Whoever reads with the largest text of the phone, in Russian (the longest words of the three languages), on the narrowest
// common screen: every word of the way to an order is on the screen, whole, inside its own button and not on another word.
// Both builds: Telegram's window takes the system's text size as it is, the installed app takes at most 130% of it.
//
// APP_SHOTS_DIR=<dir> also saves the screens there, at both sizes.

test.use({ viewport: { width: 360, height: 740 } })

const shoot = async (page: Page, name: string) => {
  const dir = process.env.APP_SHOTS_DIR
  if (dir) await page.screenshot({ path: `${dir}/${test.info().project.name}-${name}.png`, fullPage: true, animations: 'disabled' })
}

// The type sizes are px tokens (packages/ts/ui/src/styles.css): a text zoom of 200% is played by doubling them
const doubleText = (page: Page) => page.evaluate(() => {
  const root = document.documentElement
  if (root.dataset.doubled) return
  root.dataset.doubled = 'yes'
  const sizes = new Set<string>()
  const visit = (rules: CSSRuleList) => {
    for (const rule of rules) {
      if (rule instanceof CSSStyleRule) for (const property of rule.style) if (/^--text-[a-z0-9]+(--line-height)?$/.test(property)) sizes.add(property)
      if ('cssRules' in rule) visit((rule as CSSGroupingRule).cssRules)
    }
  }
  for (const sheet of document.styleSheets) visit(sheet.cssRules)
  if (sizes.size === 0) throw new Error('no text sizes found')
  const now = getComputedStyle(root)
  for (const [property, value] of [...sizes].map((size) => [size, now.getPropertyValue(size)])) root.style.setProperty(property, `calc(${value} * 2)`)
})

/** The words that are off the screen, out of their button, cut, or on another word of the same bar. */
const lost = (page: Page) => page.evaluate(() => {
  const width = document.documentElement.clientWidth
  const found: string[] = []
  if (document.documentElement.scrollWidth > width) found.push(`the page is ${document.documentElement.scrollWidth}px wide`)
  const boxOf = (node: Node) => {
    const range = document.createRange()
    range.selectNodeContents(node)
    return range.getBoundingClientRect()
  }
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT)
  for (let node = walker.nextNode(); node; node = walker.nextNode()) {
    const parent = node.parentElement!
    const text = node.textContent!.trim()
    if (!text || !parent.checkVisibility({ visibilityProperty: true, opacityProperty: true }) || parent.closest('.sr-only, .leaflet-container, option')) continue
    const box = boxOf(node)
    if (box.width === 0) continue
    // A row that scrolls sideways may go on beyond the screen; a name cut with "…" says so itself
    let clip: Element | null = parent
    while (clip && !/auto|scroll/.test(getComputedStyle(clip).overflowX)) clip = clip.parentElement
    const ellipsis = parent.closest('.truncate, [class*="line-clamp"]')
    if (!ellipsis && !clip && (box.left < -1 || box.right > width + 1)) found.push(`"${text}" is off the screen (${Math.round(box.left)}..${Math.round(box.right)})`)
    const control = parent.closest('button, a')
    if (control && !ellipsis) {
      const own = control.getBoundingClientRect()
      if (box.left < own.left - 1 || box.right > own.right + 1 || box.top < own.top - 1 || box.bottom > own.bottom + 1) found.push(`"${text}" is out of its button`)
    }
  }
  for (const bar of document.querySelectorAll('nav')) {
    const words = [...bar.querySelectorAll('a')].map((link) => ({ text: link.textContent, box: boxOf(link.lastElementChild ?? link) }))
    for (const [i, one] of words.entries()) if (i > 0 && one.box.left < words[i - 1].box.right && one.box.top < words[i - 1].box.bottom) found.push(`"${one.text}" lies on "${words[i - 1].text}"`)
  }
  return found
})

const inRussian = (page: Page) =>
  page.evaluate(() => localStorage.setItem('restaurant-language-store', JSON.stringify({ state: { language: 'ru' }, version: 0 })))

test('in Russian with the text twice as large every word of the way to an order has room', async ({ page, api }) => {
  // A family's feast: seven digits in the total
  api.products[0].variants[0].price = '1250000.00'
  await addLavashToCart(page)
  await inRussian(page)

  const check = async (name: string) => {
    await shoot(page, name)
    await doubleText(page)
    // The bottom bar measures its words in the frame after
    await page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(() => requestAnimationFrame(done)))))
    expect.soft(await lost(page), name).toEqual([])
    await shoot(page, `${name}-200`)
  }

  await page.goto('/')
  await expect(page.getByRole('heading', { name: 'Evos', level: 3 })).toBeVisible()
  await check('home')

  await page.goto(`/store/${api.store.uuid}`)
  await expect(page.getByRole('heading', { name: 'Evos', level: 1 })).toBeVisible()
  await check('store')

  await page.goto('/cart')
  await expect(addressRow(page)).toBeVisible()
  await check('cart-delivery')
  await page.goto('/cart')
  await addressRow(page).click()
  await expect(mainButton(page)).toBeVisible()
  await expect(page.locator('.leaflet-container')).toBeVisible()
  await check('cart-address')
  await page.goto('/cart')
  await page.getByRole('button', { name: /Самовывоз/ }).click()
  await expect(mainButton(page)).toHaveText(/1\s250\s000/)
  await check('cart-pickup')
  await page.goto('/cart?step=payment')
  await expect(page.getByTestId('checkout-total')).toBeVisible()
  await check('cart-payment')

  await page.goto('/orders')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await check('orders')
  await page.goto('/profile')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await check('profile')
})
