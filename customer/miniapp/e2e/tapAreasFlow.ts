// Links set as a line of text are hit within a larger area (.tap-area, src/index.css), in both builds: e2e/tap-areas.spec.ts
// and e2e/app/tap-areas.spec.ts. It must end where the next thing begins: a tap on the search field or on the text beside
// the link is never a tap on the link.
import { expect, type Page } from '@playwright/test'

interface Taken {
  /** The points of its neighbours where the link would take the tap. */
  taken: string[]
  /** How high the link is hit, through its middle. */
  height: number
}

const measure = (page: Page, href: string, container: string): Promise<Taken> =>
  page.evaluate(({ href, container }) => {
    const link = [...document.querySelectorAll<HTMLElement>(`a[href="${href}"]`)].find((el) => el.closest(container) && el.offsetParent)!
    link.scrollIntoView({ block: 'center' })
    const hit = (x: number, y: number) => {
      const at = document.elementFromPoint(x, y)
      return at !== null && link.contains(at)
    }
    const taken: string[] = []
    const look = (name: string, box: DOMRect) => {
      if (box.width === 0) return
      for (let y = box.top + 0.5; y < box.bottom; y += 1) {
        for (let x = box.left + 0.5; x < box.right; x += 4) if (hit(x, y)) return taken.push(`${name} at ${Math.round(x - box.left)}, ${Math.round(y - box.top)}`)
      }
    }
    const root = link.closest(container)!
    for (const field of root.querySelectorAll('input, button, summary')) look(field.tagName, field.getBoundingClientRect())
    const texts = document.createTreeWalker(root, NodeFilter.SHOW_TEXT)
    for (let node = texts.nextNode(); node; node = texts.nextNode()) {
      if (link.contains(node) || !node.textContent?.trim()) continue
      const range = document.createRange()
      range.selectNodeContents(node)
      for (const box of range.getClientRects()) look(node.textContent.trim().slice(0, 30), box)
    }
    const line = link.getClientRects()[0]
    const x = line.left + line.width / 2
    let height = 0
    for (let y = line.top - 40; y < line.bottom + 40; y += 1) if (hit(x, y)) height += 1
    return { taken, height }
  }, { href, container })

export async function rankingLinkLeavesTheSearchFieldAlone(page: Page, width: number): Promise<void> {
  await page.setViewportSize({ width, height: 844 })
  await page.goto('/stores')
  await expect(page.getByRole('textbox')).toBeVisible()
  await expect(page.locator('a[href^="/store/"]').first()).toBeVisible()
  const { taken, height } = await measure(page, '/stores/ranking', '#root')
  expect(taken).toEqual([])
  expect(height).toBeGreaterThanOrEqual(36)
}

export async function complaintsLinkLeavesTheTextAlone(page: Page, store: string, width: number): Promise<void> {
  await page.setViewportSize({ width, height: 844 })
  await page.goto(`/store/${store}`)
  const seller = page.getByTestId('store-seller')
  await seller.locator('summary').click()
  await expect(seller.locator('a[href="/complaints"]')).toBeVisible()
  const { taken, height } = await measure(page, '/complaints', '[data-testid="store-seller"]')
  expect(taken).toEqual([])
  expect(height).toBeGreaterThan(0)
}
