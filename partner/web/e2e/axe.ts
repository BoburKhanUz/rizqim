// What a screen reader and a keyboard meet on a page: axe's serious and critical findings (the same check the Mini App's
// browser tests make), every one of which is a failure.
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { join } from 'node:path'
import type { Page } from '@playwright/test'

let source: string | undefined

export async function unreadable(page: Page): Promise<string[]> {
  // Judged in its final colours, never on the way from one state to the next
  const still = await page.addStyleTag({ content: '*, ::before, ::after { transition: none !important; animation: none !important }' })
  source ??= readFileSync(createRequire(join(__dirname, 'axe.ts')).resolve('axe-core/axe.min.js'), 'utf8')
  if (!(await page.evaluate(() => 'axe' in window))) await page.evaluate(source)
  const found = await page.evaluate(async () => {
    type Axe = { run(context: Document, options: object): Promise<{ violations: Array<{ id: string; impact: string; nodes: Array<{ html: string; failureSummary: string }> }> }> }
    const { violations } = await (window as unknown as { axe: Axe }).axe.run(document, { resultTypes: ['violations'] })
    return violations
      .filter(({ impact }) => impact === 'serious' || impact === 'critical')
      .flatMap(({ id, impact, nodes }) => nodes.map(({ html, failureSummary }) => `${impact} ${id}: ${html.slice(0, 160)} ${failureSummary.replace(/\s+/g, ' ').slice(0, 200)}`))
  })
  await still.evaluate((style) => style.parentNode?.removeChild(style))
  return found
}
