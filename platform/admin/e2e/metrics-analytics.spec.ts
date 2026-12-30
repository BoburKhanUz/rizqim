import type { Page } from '@playwright/test'
import { expect, openSignedIn, test } from './fixtures'

// T4: the Mijozlar, Kogorta and Voronka tabs of Ko'rsatkichlar: the server's figures, dashes for what is not counted, the calm
// "not collected" state, the 93-day limit, the cohort export, who sees the export button, phone width.

async function noHorizontalScroll(page: Page) {
  const { scroll, client } = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }))
  expect(scroll, 'the page scrolls sideways').toBeLessThanOrEqual(client)
}

test('the tabs open Mijozlar, Kogorta and Voronka; the overview stays the first', async ({ page, signIn }) => {
  await openSignedIn(page, signIn, '/metrics')
  const tabs = page.getByRole('tablist', { name: "Ko'rsatkichlar bo'limlari" })
  await expect(tabs.getByRole('tab', { name: 'Umumiy' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('list', { name: "Asosiy ko'rsatkichlar" })).toBeVisible()

  await tabs.getByRole('tab', { name: 'Mijozlar' }).click()
  await expect(page).toHaveURL(/\/metrics\?tab=customers$/)
  const cards = page.getByRole('list', { name: "Mijozlar ko'rsatkichlari" })
  await expect(cards).toBeVisible()
  await expect(cards.getByRole('listitem').filter({ hasText: 'Takroriy mijozlar' })).toContainText('9')
  // Commission LTV is not counted: a dash, not 0
  const ltv = cards.getByRole('listitem').filter({ hasText: 'LTV, komissiya' })
  await expect(ltv).toContainText('—')
  await expect(ltv).not.toContainText("so'm")
  await expect(page.getByRole('table', { name: 'Mijoz qayerdan kelgan' })).toContainText('Do\'st taklifi')

  await tabs.getByRole('tab', { name: 'Mijozlar qaytishi' }).click()
  const table = page.getByRole('table', { name: /^Qaytish/ })
  await expect(table.getByRole('row', { name: /okt 2026/ })).toContainText('100,0%')
  await expect(table.getByRole('row', { name: /sen 2026/ })).toContainText('37,5%')

  await tabs.getByRole('tab', { name: "Buyurtmagacha yo'l" }).click()
  const steps = page.getByRole('list', { name: 'Voronka bosqichlari' })
  await expect(steps.getByRole('listitem')).toHaveCount(7)
  await expect(steps.getByRole('listitem').nth(2)).toContainText('oldingidan 50,0% · birinchidan 40,0%')
  await expect(page.getByText('Mini App va mobil ilova buyurtmalari, hodisasi kelmagan')).toBeVisible()
})

test('a tab opens straight from the address', async ({ page, signIn }) => {
  await openSignedIn(page, signIn, '/metrics?tab=funnel')
  await expect(page.getByRole('tab', { name: "Buyurtmagacha yo'l" })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('list', { name: 'Voronka bosqichlari' })).toBeVisible()
})

test('switched-off statistics are said calmly on all three tabs', async ({ page, api, signIn }) => {
  api.metrics.analyticsOff = true
  for (const tab of ['customers', 'cohorts', 'funnel']) {
    await openSignedIn(page, signIn, `/metrics?tab=${tab}`)
    await expect(page.getByText("Statistika hali yig'ilmayapti")).toBeVisible()
    await expect(page.getByRole('tabpanel').getByRole('alert')).toHaveCount(0)
  }
})

test('the Mini App funnel refuses more than 93 days and sends the filters', async ({ page, api, signIn }) => {
  await openSignedIn(page, signIn, '/metrics?tab=funnel')
  await expect(page.getByRole('list', { name: 'Voronka bosqichlari' })).toBeVisible()
  await page.getByLabel('Platforma').selectOption('2')
  await expect.poll(() => api.callsTo('GET', '/metrics/mini-app-funnel').some((call) => call.query.platform === '2')).toBe(true)

  const before = api.callsTo('GET', '/metrics/mini-app-funnel').length
  await page.getByLabel('Boshlanish sanasi').fill('2025-01-01')
  await expect(page.getByRole('tabpanel').getByRole('alert')).toContainText('93 kun')
  expect(api.callsTo('GET', '/metrics/mini-app-funnel')).toHaveLength(before)
})

test('the cohort table exports with its filters; a member without the export permission has no button', async ({ page, api, signIn }) => {
  await openSignedIn(page, signIn, '/metrics?tab=cohorts')
  await expect(page.getByRole('table', { name: /^Qaytish/ })).toBeVisible()
  await page.getByLabel('Segment').selectOption('referral')
  await expect.poll(() => api.callsTo('GET', '/metrics/cohorts').some((call) => call.query.segment === 'referral')).toBe(true)
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Excel yuklab olish' }).click()
  expect((await download).suggestedFilename()).toBe('rizqim-cohorts-20261028-1200.xlsx')
  expect(api.metrics.exports[0]).toMatchObject({ list: 'cohorts', query: { segment: 'referral', months: '12' } })

  await page.context().clearCookies()
  await openSignedIn(page, signIn, '/metrics?tab=cohorts', 'sardor@rizqim.uz')
  await expect(page.getByRole('table', { name: /^Qaytish/ })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Excel yuklab olish' })).toHaveCount(0)
})

test('the three tabs fit a phone', async ({ page, signIn }) => {
  await page.setViewportSize({ width: 360, height: 740 })
  for (const tab of ['customers', 'cohorts', 'funnel']) {
    await openSignedIn(page, signIn, `/metrics?tab=${tab}`)
    await expect(page.getByRole('tab', { name: 'Umumiy' })).toBeVisible()
    await expect(page.getByRole('table').or(page.getByRole('list', { name: 'Voronka bosqichlari' })).first()).toBeVisible()
    await noHorizontalScroll(page)
  }
})
