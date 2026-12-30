import { readFileSync } from 'node:fs'
import { expect, openSignedIn, test } from './fixtures'

// T4 statistics: "Mijozlar" and "Buyurtmagacha yo'l" tabs of Hisobotlar and the campaign report of Marketing, against the fake's
// fixed figures. Collecting off is a calm empty state, a refusal is explained, never a crash.

test('Mijozlar shows the customers, the cohorts and the regulars, and downloads a file', async ({ page, api, signIn, reverb }) => {
  void reverb
  await openSignedIn(page, signIn, '/reports')
  await page.getByRole('tab', { name: 'Mijozlar' }).click()
  const main = page.getByRole('main')
  await expect(main.getByText('Faol mijozlar')).toBeVisible()
  await expect(main).toContainText('62.5%')
  await expect(page.getByTestId('cohorts')).toContainText('40.0%')
  await expect(page.getByTestId('top-customers')).toContainText('Aziz R.')
  await expect(page.getByTestId('top-customers')).toContainText('+998 90 *** ** 67')
  expect(api.callsTo('GET', '/v1/owner/reports/customers')).not.toHaveLength(0)
  expect(api.callsTo('GET', '/v1/owner/reports/cohorts').at(-1)?.query).toMatchObject({ months: '12' })

  const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'Mijozlar hisoboti CSV' }).click()])
  expect(readFileSync((await file.path())!, 'utf8')).toContain('active,40')
  expect(api.callsTo('GET', '/v1/owner/reports/export').at(-1)?.query).toMatchObject({ report: 'customers', format: 'csv' })
})

test('Mijozlar is calm when statistics are not collected yet', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.customerStats.collecting = false
  await openSignedIn(page, signIn, '/reports')
  await page.getByRole('tab', { name: 'Mijozlar' }).click()
  await expect(page.getByText("Statistika hali yig'ilmayapti")).toBeVisible()
  await expect(page.getByText('Faol mijozlar')).toHaveCount(0)
  await expect(page.locator('main [role=alert]')).toHaveCount(0)
})

test('Voronka shows the steps and the weeks that are not shown, with their reason', async ({ page, api, signIn, reverb }) => {
  void reverb
  await openSignedIn(page, signIn, '/reports')
  await page.getByRole('tab', { name: "Buyurtmagacha yo'l" }).click()
  await expect(page.getByTestId('funnel-step')).toHaveCount(3)
  await expect(page.getByTestId('funnel-step').nth(1)).toContainText('50.0%')
  await expect(page.getByTestId('week-hidden').first()).toContainText("Kam tashrif: ko'rsatilmaydi")
  await expect(page.getByTestId('week-hidden').nth(1)).toContainText('Hafta tugamagan')
  await expect(page.getByTestId('menu-conversion')).toContainText('Lavash')
  const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: "Ko'rilgan va savatga solingan taomlar CSV" }).click()])
  expect(readFileSync((await file.path())!, 'utf8')).toContain('Lavash,80')
  expect(api.callsTo('GET', '/v1/owner/reports/export').at(-1)?.query).toMatchObject({ report: 'menu_conversion' })
})

test('Voronka explains a refusal for a branch-bound caller', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.customerStats.refuseWith = 'store_wide_report'
  await openSignedIn(page, signIn, '/reports')
  await page.getByRole('tab', { name: "Buyurtmagacha yo'l" }).click()
  await expect(page.getByText(/butun restoran uchun/)).toBeVisible()
})

test('the campaign report opens from Marketing', async ({ page, signIn, reverb }) => {
  void reverb
  await openSignedIn(page, signIn, '/marketing')
  await page.getByRole('button', { name: 'Hisobot: Instagram bahor' }).click()
  const panel = page.getByTestId('campaign-report')
  await expect(panel).toContainText('120')
  await expect(panel.getByTestId('campaign-day-bar')).toHaveCount(2)
  await expect(panel).toContainText('Toshkent kuni')
})

test('Mijozlar explains a PIN session refusal', async ({ page, api, signIn, reverb }) => {
  void reverb
  api.customerStats.refuseWith = 'staff_session_not_allowed'
  await openSignedIn(page, signIn, '/reports')
  await page.getByRole('tab', { name: 'Mijozlar' }).click()
  await expect(page.getByText(/PIN bilan kirilganda/).first()).toBeVisible()
  await expect(page.getByText('Faol mijozlar')).toHaveCount(0)
})
