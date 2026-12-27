import { expect, test } from './fixtures'
import { complaintsLinkLeavesTheTextAlone, rankingLinkLeavesTheSearchFieldAlone } from './tapAreasFlow'

for (const width of [320, 390]) {
  test(`the link above the search field of the stores, ${width} px`, async ({ page, api }) => {
    void api
    await rankingLinkLeavesTheSearchFieldAlone(page, width)
  })

  test(`the complaints link in the seller’s text, ${width} px`, async ({ page, api }) => {
    await complaintsLinkLeavesTheTextAlone(page, api.store.uuid, width)
  })
}

test('what a long press on a link shows stays Telegram’s own', async ({ page, api }) => {
  void api
  await page.goto('/')
  await expect(page.getByRole('navigation')).toBeVisible()
  // Chromium does not know the property: read from the file, with the rule it stands in
  const rules = await page.evaluate(async () => {
    const files = [...document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]')].map((link) => link.href).filter((href) => href.startsWith(location.origin))
    const text = (await Promise.all(files.map((href) => fetch(href).then((answer) => answer.text())))).join('')
    return text.match(/[^{}]*\{[^{}]*-webkit-touch-callout:[^{}]*\}/g)
  })
  expect(rules?.length).toBeGreaterThan(0)
  for (const rule of rules ?? []) expect(rule).toMatch(/^html\[data-platform="?app"?\]\{/)
})
