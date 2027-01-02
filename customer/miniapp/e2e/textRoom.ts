// The largest text of a phone, played, and the words that then have no room: for the specs of every build
import type { Page } from '@playwright/test'

// The type sizes are px tokens (packages/ts/ui/src/styles.css): a text zoom of 200% is played by doubling them
export const doubleText = (page: Page) => page.evaluate(() => {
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
export const lost = (page: Page) => page.evaluate(() => {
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
